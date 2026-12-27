import type { UrlMethodPair } from '@inertiajs/core';
import { useState } from 'react';
import { Fingerprint, ScanFace, ShieldCheck } from 'lucide-react';
import PasskeyVerify from '@/components/passkey-verify';

type Factor = 'fingerprint' | 'face';

const routePair = (
    factor: Factor,
): {
    options: UrlMethodPair;
    submit: UrlMethodPair;
} => ({
    options: {
        url: `/settings/profile/biometric/${factor}/options`,
        method: 'get',
    },
    submit: {
        url: `/settings/profile/biometric/${factor}`,
        method: 'post',
    },
});

export default function ContactBiometricVerification() {
    const [fingerprintVerified, setFingerprintVerified] = useState(false);
    const [faceVerified, setFaceVerified] = useState(false);
    const factor: Factor = fingerprintVerified ? 'face' : 'fingerprint';

    if (faceVerified) {
        return (
            <div className="flex items-center gap-2 text-sm text-green-600">
                <ShieldCheck className="h-4 w-4" />
                Fingerprint and face verification completed.
            </div>
        );
    }

    return (
        <div className="space-y-3 rounded-lg border border-border p-4">
            <div className="flex items-start gap-3">
                {factor === 'fingerprint' ? (
                    <Fingerprint className="mt-0.5 h-5 w-5" />
                ) : (
                    <ScanFace className="mt-0.5 h-5 w-5" />
                )}
                <div>
                    <p className="font-medium">
                        {factor === 'fingerprint'
                            ? 'Verify your fingerprint'
                            : 'Verify your face'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Complete both device biometric checks before changing
                        your email or phone number. Register two passkeys in
                        Security settings if your account does not have both.
                    </p>
                </div>
            </div>

            <PasskeyVerify
                key={factor}
                routes={routePair(factor)}
                label={
                    factor === 'fingerprint'
                        ? 'Verify fingerprint'
                        : 'Verify face'
                }
                loadingLabel="Verifying..."
                showSeparator={false}
                onSuccess={() => {
                    if (factor === 'fingerprint') {
                        setFingerprintVerified(true);
                    } else {
                        setFaceVerified(true);
                    }
                }}
            />
        </div>
    );
}
