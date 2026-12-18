<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\SecurityEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Passkeys para la app: las mismas credenciales y acciones que la web (laravel/passkeys),
 * con el reto guardado en caché (la API no tiene sesión) y de un solo uso.
 */
class PasskeyController extends Controller
{
    public function loginOptions(GenerateVerificationOptions $generate): JsonResponse
    {
        $options = $generate();

        return $this->challenge('login', WebAuthn::toJson($options), WebAuthn::toBrowserArray($options));
    }

    public function login(Request $request, VerifyPasskey $verify, AuthController $auth, SecurityEventRecorder $events): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'device_name' => ['required', 'string', 'max:120'],
            'credential' => ['required', 'array'],
        ]);
        $options = $this->pullChallenge('login', $data['challenge_id'], PublicKeyCredentialRequestOptions::class);

        try {
            $passkey = $verify($this->credential($data['credential'], 'assertion'), $options);
        } catch (InvalidPasskeyException $exception) {
            $events->record('mobile_passkey_failed', null, ['device_name' => $data['device_name']], 'warning');

            throw ValidationException::withMessages(['credential' => [$exception->getMessage()]]);
        }
        /** @var User $user */
        $user = $passkey->user;
        if (! Passkeys::allowsLogin($request, $passkey)) {
            throw ValidationException::withMessages(['credential' => [__('Unable to sign in with this account.')]]);
        }

        // La passkey verifica al usuario en el dispositivo: cuenta como segundo factor.
        return $auth->issueToken($user, $data['device_name'], $events, 'passkey');
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->passkeys()->latest('id')->get()
            ->map(fn (Passkey $passkey) => $this->passkey($passkey))->all()]);
    }

    public function registrationOptions(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        // Como en la web (confirmPassword): un token robado no basta para añadir una passkey.
        $data = $request->validate(['password' => ['required', 'string']]);
        if (! Hash::check($data['password'], $request->user()->password)) {
            throw ValidationException::withMessages(['password' => [__('The provided password is incorrect.')]]);
        }
        $options = $generate($request->user());

        return $this->challenge('register:'.$request->user()->id, WebAuthn::toJson($options), WebAuthn::toBrowserArray($options));
    }

    public function store(Request $request, StorePasskey $store, SecurityEventRecorder $events): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'credential' => ['required', 'array'],
        ]);
        $options = $this->pullChallenge('register:'.$request->user()->id, $data['challenge_id'], PublicKeyCredentialCreationOptions::class);

        try {
            $passkey = $store($request->user(), $data['name'], $this->credential($data['credential'], 'attestation'), $options);
        } catch (InvalidPasskeyException $exception) {
            throw ValidationException::withMessages(['credential' => [$exception->getMessage()]]);
        }
        $events->record('mobile_passkey_registered', $request->user(), ['name' => $data['name']]);

        return response()->json(['data' => $this->passkey($passkey)], 201);
    }

    public function destroy(Request $request, Passkey $passkey, DeletePasskey $delete, SecurityEventRecorder $events): JsonResponse
    {
        abort_unless((string) $passkey->user_id === (string) $request->user()->getKey(), 404);
        $delete($request->user(), $passkey);
        $events->record('mobile_passkey_deleted', $request->user(), ['name' => $passkey->name]);

        return response()->json(status: 204);
    }

    /** @param array<string, mixed> $publicKey */
    private function challenge(string $scope, string $serialized, array $publicKey): JsonResponse
    {
        $id = (string) Str::uuid();
        $ttl = (int) ceil(Passkeys::timeout() / 1000) + 60;
        Cache::put($this->cacheKey($scope, $id), $serialized, $ttl);

        return response()->json(['data' => ['challenge_id' => $id, 'public_key' => $publicKey]]);
    }

    /**
     * @template T
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function pullChallenge(string $scope, string $id, string $class): mixed
    {
        $serialized = Cache::pull($this->cacheKey($scope, $id));
        if (! is_string($serialized)) {
            throw ValidationException::withMessages(['challenge_id' => [__('The passkey challenge has expired. Please try again.')]]);
        }

        return WebAuthn::fromJson($serialized, $class);
    }

    private function cacheKey(string $scope, string $id): string
    {
        return "mobile-passkey:{$scope}:{$id}";
    }

    /**
     * Admite el JSON estándar de WebAuthn (rawId, clientDataJSON…) y la variante snake_case de la app.
     *
     * @param  array<string, mixed>  $input
     */
    private function credential(array $input, string $kind): PublicKeyCredential
    {
        $response = (array) ($input['response'] ?? []);
        $pick = fn (string $camel, string $snake) => $response[$camel] ?? $response[$snake] ?? null;
        $normalized = [
            'id' => $input['id'] ?? null,
            'rawId' => $input['rawId'] ?? $input['raw_id'] ?? null,
            'type' => $input['type'] ?? 'public-key',
            'response' => array_filter($kind === 'assertion' ? [
                'clientDataJSON' => $pick('clientDataJSON', 'client_data_json'),
                'authenticatorData' => $pick('authenticatorData', 'authenticator_data'),
                'signature' => $pick('signature', 'signature'),
                'userHandle' => $pick('userHandle', 'user_handle'),
            ] : [
                'clientDataJSON' => $pick('clientDataJSON', 'client_data_json'),
                'attestationObject' => $pick('attestationObject', 'attestation_object'),
                'transports' => $pick('transports', 'transports'),
            ], fn ($value) => $value !== null),
        ];

        try {
            return WebAuthn::fromJson(json_encode($normalized, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
        } catch (Throwable) {
            throw ValidationException::withMessages(['credential' => [__('Invalid credential format.')]]);
        }
    }

    /** @return array<string, mixed> */
    private function passkey(Passkey $passkey): array
    {
        return [
            'id' => $passkey->id,
            'name' => $passkey->name,
            'authenticator' => $passkey->authenticator,
            'created_at' => $passkey->created_at?->toISOString(),
            'last_used_at' => $passkey->last_used_at?->toISOString(),
        ];
    }
}
