<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $contactChanged = $this->contactDetailsChanged($user, $validated);

        if ($contactChanged && ! $this->hasRecentBiometricVerification($request, $user)) {
            return to_route('profile.edit')->withErrors([
                'biometric' => __('Fingerprint and face verification are required before changing email or phone.'),
            ]);
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($contactChanged) {
            $request->session()->forget('profile.biometric');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        DB::transaction(function () use ($user): void {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Determine whether a contact detail is changing.
     *
     * @param  array<string, mixed>  $validated
     */
    private function contactDetailsChanged(User $user, array $validated): bool
    {
        return (array_key_exists('email', $validated) && $validated['email'] !== $user->email)
            || (array_key_exists('phone', $validated) && $validated['phone'] !== $user->phone);
    }

    /**
     * Check that both biometric factors were verified recently.
     */
    private function hasRecentBiometricVerification(Request $request, User $user): bool
    {
        $verification = $request->session()->get('profile.biometric', []);

        if (! is_array($verification)) {
            return false;
        }

        if ((string) ($verification['user_id'] ?? '') !== (string) $user->getAuthIdentifier()) {
            return false;
        }

        $cutoff = now()->subMinutes(5)->timestamp;

        foreach (['fingerprint_verified_at', 'face_verified_at'] as $factor) {
            $timestamp = $verification[$factor] ?? null;

            if ((! is_int($timestamp) && ! is_string($timestamp)) || (int) $timestamp < $cutoff) {
                return false;
            }
        }

        $fingerprintPasskey = $verification['fingerprint_passkey_id'] ?? null;
        $facePasskey = $verification['face_passkey_id'] ?? null;

        return is_string($fingerprintPasskey)
            && is_string($facePasskey)
            && $fingerprintPasskey !== $facePasskey;
    }
}
