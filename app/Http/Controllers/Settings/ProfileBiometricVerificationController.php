<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use RuntimeException;

class ProfileBiometricVerificationController extends Controller
{
    /**
     * Generate options for one contact-change biometric verification.
     */
    public function options(string $factor, Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $this->ensureFactor($factor);
        $user = $this->user();
        $options = $generate($user);

        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return response()->json([
            'options' => WebAuthn::toBrowserArray($options),
        ]);
    }

    /**
     * Verify and record one contact-change biometric factor.
     */
    public function verify(
        string $factor,
        PasskeyVerificationRequest $request,
        VerifyPasskey $verify,
    ): JsonResponse {
        $this->ensureFactor($factor);

        $user = $this->user();
        $passkey = $verify(
            $request->credential(),
            $request->verificationOptions(),
            $user,
        );

        $verification = $request->session()->get('profile.biometric', []);
        $verification = is_array($verification) ? $verification : [];

        if ($factor === 'fingerprint') {
            $verification = [];
        }

        if (isset($verification['user_id'])
            && (string) $verification['user_id'] !== (string) $user->getAuthIdentifier()) {
            $verification = [];
        }

        $passkeyId = $passkey->getKey();

        if (! is_scalar($passkeyId)) {
            throw new RuntimeException('The verified passkey has no scalar identifier.');
        }

        if ($factor === 'face') {
            if (! array_key_exists('fingerprint_verified_at', $verification)) {
                throw ValidationException::withMessages([
                    'biometric' => __('Fingerprint verification must be completed first.'),
                ]);
            }

            if ((string) ($verification['fingerprint_passkey_id'] ?? '') === (string) $passkeyId) {
                throw ValidationException::withMessages([
                    'biometric' => __('Use a different passkey for face verification.'),
                ]);
            }
        }

        $verification[$factor.'_verified_at'] = now()->timestamp;
        $verification[$factor.'_passkey_id'] = (string) $passkeyId;
        $verification['user_id'] = (string) $user->getAuthIdentifier();
        $request->session()->put('profile.biometric', $verification);

        return response()->json([
            'factor' => $factor,
            'verified' => true,
        ]);
    }

    /**
     * Resolve the authenticated passkey-capable user.
     */
    private function user(): PasskeyUser
    {
        $user = Auth::guard(Config::string('passkeys.guard'))->user();

        if (! $user instanceof PasskeyUser) {
            throw new AuthenticationException;
        }

        return $user;
    }

    /**
     * Ensure that only the two required factors can be recorded.
     */
    private function ensureFactor(string $factor): void
    {
        if (! in_array($factor, ['fingerprint', 'face'], true)) {
            abort(404);
        }
    }
}
