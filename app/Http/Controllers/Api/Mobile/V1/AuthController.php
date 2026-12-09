<?php

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Mobile\MobileTokenLifetime;
use App\Services\Security\SecurityEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request, TwoFactorAuthenticationProvider $twoFactor, SecurityEventRecorder $events): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
            'two_factor_code' => ['nullable', 'string', 'digits:6'],
        ]);
        // Sin distinguir mayúsculas; si dos cuentas solo se diferencian en eso, la que coincide exactamente.
        $email = trim($data['email']);
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->orderByRaw('case when email = ? then 0 else 1 end', [$email])->orderBy('id')->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            $events->record('mobile_login_failed', $user, ['device_name' => $data['device_name']], 'warning');
            throw ValidationException::withMessages(['email' => [__('The provided credentials are incorrect.')]]);
        }
        if ($user->two_factor_confirmed_at && (! isset($data['two_factor_code']) || ! $twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $data['two_factor_code']))) {
            $events->record('mobile_two_factor_failed', $user, ['device_name' => $data['device_name']], 'warning');
            throw ValidationException::withMessages(['two_factor_code' => [__('A valid two-factor authentication code is required.')]]);
        }

        return $this->issueToken($user, $data['device_name'], $events, 'password');
    }

    /** Emite el token del dispositivo; misma respuesta para contraseña y passkey. */
    public function issueToken(User $user, string $deviceName, SecurityEventRecorder $events, string $method): JsonResponse
    {
        abort_unless(Gate::forUser($user)->allows('manage-operations'), 403);
        $user->tokens()->where('name', $deviceName)->delete();
        $expiresAt = MobileTokenLifetime::expiresAt();
        $token = $user->createToken($deviceName, ['mobile'], $expiresAt);
        $events->record('mobile_login_succeeded', $user, [
            'device_name' => $deviceName,
            'method' => $method,
            'token_expires_at' => $expiresAt->toIso8601String(),
        ]);

        return response()->json([
            'data' => ['token' => $token->plainTextToken, 'expires_at' => $expiresAt->toIso8601String(), 'user' => $this->user($user)],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        return response()->json(['data' => [
            ...$this->user($request->user()),
            'token_expires_at' => $token instanceof PersonalAccessToken && $token->exists ? $token->expires_at?->toIso8601String() : null,
        ]]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token && method_exists($token, 'getKey'), 401);
        $request->user()->tokens()->whereKey($token->getKey())->delete();

        return response()->json(status: 204);
    }

    /** @return array{id: int, name: string, email: string, role: string} */
    private function user(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'role']);
    }
}
