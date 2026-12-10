<?php

namespace Tests\Feature\Api;

use App\Models\Permission;
use App\Models\PermissionProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Passkey;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

class MobilePasskeyTest extends TestCase
{
    use RefreshDatabase;

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function clientData(string $type): string
    {
        return self::b64(json_encode(['type' => $type, 'challenge' => self::b64(random_bytes(32)), 'origin' => 'https://localhost']));
    }

    /** Credencial con la forma de la app (snake_case) y estructura válida; la verificación criptográfica se simula. */
    private function assertion(): array
    {
        return [
            'id' => 'Y3JlZA', 'raw_id' => 'Y3JlZA', 'type' => 'public-key',
            'response' => [
                'client_data_json' => self::clientData('webauthn.get'),
                'authenticator_data' => self::b64(str_repeat("\0", 32)."\x05"."\0\0\0\x01"),
                'signature' => self::b64('sig'), 'user_handle' => self::b64('user'),
            ],
        ];
    }

    private function attestation(): array
    {
        // CBOR {fmt: "none", attStmt: {}, authData: <37 bytes>}
        $authData = str_repeat("\0", 32)."\x05"."\0\0\0\0";
        $cbor = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x58\x25".$authData;

        return ['id' => 'Y3JlZA', 'raw_id' => 'Y3JlZA', 'type' => 'public-key', 'response' => ['client_data_json' => self::clientData('webauthn.create'), 'attestation_object' => self::b64($cbor)]];
    }

    private function passkey(User $user): Passkey
    {
        $passkey = new Passkey(['name' => 'iPhone', 'credential_id' => self::b64(random_bytes(16)), 'credential' => []]);
        $passkey->user()->associate($user);
        $passkey->save();

        return $passkey;
    }

    private function fakeVerification(?Passkey $passkey, bool $fails = false): void
    {
        $verify = Mockery::mock(VerifyPasskey::class);
        $expectation = $verify->shouldReceive('__invoke')
            ->with(Mockery::type(PublicKeyCredential::class), Mockery::type(PublicKeyCredentialRequestOptions::class));
        $fails ? $expectation->andThrow(InvalidPasskeyException::make('Passkey not recognized.')) : $expectation->andReturn($passkey);
        $this->app->instance(VerifyPasskey::class, $verify);
    }

    public function test_login_with_passkey_issues_a_mobile_token_without_two_factor(): void
    {
        $user = User::factory()->create(['role' => 'technician', 'two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('secret')]);
        $this->fakeVerification($this->passkey($user));

        $options = $this->postJson('/api/mobile/v1/auth/passkeys/options')
            ->assertOk()
            ->assertJsonPath('data.public_key.allowCredentials', [])
            ->assertJsonPath('data.public_key.userVerification', 'required');
        $challengeId = $options->json('data.challenge_id');
        $this->assertNotEmpty($options->json('data.public_key.challenge'));

        $this->postJson('/api/mobile/v1/auth/passkeys/login', ['challenge_id' => $challengeId, 'device_name' => 'iPhone', 'credential' => $this->assertion()])
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user']]);
        $this->assertSame(['mobile'], $user->tokens()->firstOrFail()->abilities);
        $this->assertDatabaseHas('security_events', ['type' => 'mobile_login_succeeded', 'user_id' => $user->id]);

        // El reto es de un solo uso.
        $this->postJson('/api/mobile/v1/auth/passkeys/login', ['challenge_id' => $challengeId, 'device_name' => 'iPhone', 'credential' => $this->assertion()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['challenge_id']);
    }

    public function test_passkey_login_rejects_unknown_credentials_and_users_without_mobile_access(): void
    {
        $this->fakeVerification(null, fails: true);
        $challengeId = $this->postJson('/api/mobile/v1/auth/passkeys/options')->json('data.challenge_id');
        $this->postJson('/api/mobile/v1/auth/passkeys/login', ['challenge_id' => $challengeId, 'device_name' => 'iPhone', 'credential' => $this->assertion()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credential']);
        $this->assertDatabaseHas('security_events', ['type' => 'mobile_passkey_failed']);

        $finance = User::factory()->create(['role' => 'commercial']);
        $finance->permissionOverrides()->attach(Permission::where('key', 'manage-operations')->firstOrFail(), ['allowed' => false]);
        $finance->update(['permission_profile_id' => PermissionProfile::where('slug', 'finance')->value('id')]);
        $this->fakeVerification($this->passkey($finance));
        $challengeId = $this->postJson('/api/mobile/v1/auth/passkeys/options')->json('data.challenge_id');
        $this->postJson('/api/mobile/v1/auth/passkeys/login', ['challenge_id' => $challengeId, 'device_name' => 'iPhone', 'credential' => $this->assertion()])
            ->assertForbidden();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registration_requires_password_and_a_fresh_challenge(): void
    {
        $user = User::factory()->create(['role' => 'technician', 'password' => 'secret-password']);
        Sanctum::actingAs($user, ['mobile']);

        $this->postJson('/api/mobile/v1/passkeys/options', ['password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $options = $this->postJson('/api/mobile/v1/passkeys/options', ['password' => 'secret-password'])
            ->assertOk()
            ->assertJsonPath('data.public_key.user.name', $user->email);

        $store = Mockery::mock(StorePasskey::class);
        $store->shouldReceive('__invoke')
            ->with(Mockery::on(fn ($u) => $u->is($user)), 'iPhone de Joaquín', Mockery::type(PublicKeyCredential::class), Mockery::type(PublicKeyCredentialCreationOptions::class))
            ->andReturnUsing(fn () => $this->passkey($user));
        $this->app->instance(StorePasskey::class, $store);
        $attestation = $this->attestation();

        $this->postJson('/api/mobile/v1/passkeys', ['challenge_id' => $options->json('data.challenge_id'), 'name' => 'iPhone de Joaquín', 'credential' => $attestation])
            ->assertCreated()
            ->assertJsonPath('data.name', 'iPhone');
        $this->postJson('/api/mobile/v1/passkeys', ['challenge_id' => $options->json('data.challenge_id'), 'name' => 'Otra', 'credential' => $attestation])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['challenge_id']);
    }

    public function test_passkeys_can_be_listed_and_deleted_only_by_their_owner(): void
    {
        $user = User::factory()->create(['role' => 'technician']);
        $other = User::factory()->create(['role' => 'technician']);
        $mine = $this->passkey($user);
        $theirs = $this->passkey($other);
        Sanctum::actingAs($user, ['mobile']);

        $this->getJson('/api/mobile/v1/passkeys')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->deleteJson("/api/mobile/v1/passkeys/{$theirs->id}")->assertNotFound();
        $this->deleteJson("/api/mobile/v1/passkeys/{$mine->id}")->assertNoContent();
        $this->assertDatabaseMissing('passkeys', ['id' => $mine->id]);
        $this->assertDatabaseHas('passkeys', ['id' => $theirs->id]);
    }

    public function test_apple_app_site_association_lists_the_ios_app(): void
    {
        $this->get('/.well-known/apple-app-site-association')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson(['webcredentials' => ['apps' => ['WUD9845E2R.com.arevantes.mobile']]]);
    }
}
