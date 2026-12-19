import { Form } from '@inertiajs/react';
import { Eye, EyeOff, LockKeyhole, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import { useTranslate } from '@/hooks/useTranslate';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorRecoveryCodes({
    recoveryCodesList,
    fetchRecoveryCodes,
    errors,
}: Props) {
    const { t } = useTranslate();
    const [codesAreVisible, setCodesAreVisible] = useState<boolean>(false);
    const codesSectionRef = useRef<HTMLDivElement | null>(null);
    const canRegenerateCodes = recoveryCodesList.length > 0 && codesAreVisible;

    const toggleCodesVisibility = useCallback(async () => {
        if (!codesAreVisible && !recoveryCodesList.length) {
            await fetchRecoveryCodes();
        }

        setCodesAreVisible(!codesAreVisible);

        if (!codesAreVisible) {
            setTimeout(() => {
                codesSectionRef.current?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'nearest',
                });
            });
        }
    }, [codesAreVisible, recoveryCodesList.length, fetchRecoveryCodes]);

    useEffect(() => {
        if (!recoveryCodesList.length) {
            void fetchRecoveryCodes();
        }
    }, [recoveryCodesList.length, fetchRecoveryCodes]);

    const RecoveryCodeIconComponent = codesAreVisible ? EyeOff : Eye;

    return (
        <div className="border-border bg-muted/25 space-y-4 rounded-lg border p-4 sm:p-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 space-y-1">
                    <h4 className="text-foreground flex items-center gap-2 text-sm font-medium">
                        <LockKeyhole
                            className="text-muted-foreground h-4 w-4 shrink-0"
                            aria-hidden="true"
                        />
                        {t('2FA recovery codes')}
                    </h4>
                    <p className="text-muted-foreground max-w-xl text-xs sm:text-sm">
                        {t(
                            'Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.',
                        )}
                    </p>
                </div>

                <div className="flex flex-col gap-2 select-none sm:flex-row sm:items-center">
                    <Button
                        variant="outline"
                        onClick={toggleCodesVisibility}
                        className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                        aria-expanded={codesAreVisible}
                        aria-controls="recovery-codes-section"
                    >
                        <RecoveryCodeIconComponent
                            className="h-4 w-4"
                            aria-hidden="true"
                        />
                        {codesAreVisible
                            ? t('Hide recovery codes')
                            : t('View recovery codes')}
                    </Button>

                    {canRegenerateCodes && (
                        <Form
                            {...regenerateRecoveryCodes.form()}
                            options={{ preserveScroll: true }}
                            onSuccess={fetchRecoveryCodes}
                            className="w-full sm:w-auto"
                        >
                            {({ processing }) => (
                                <Button
                                    variant="secondary"
                                    type="submit"
                                    disabled={processing}
                                    aria-describedby="regenerate-warning"
                                    className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                                >
                                    <RefreshCw className="h-4 w-4" />
                                    {t('Regenerate codes')}
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            </div>

            {codesAreVisible && (
                <div id="recovery-codes-section" className="space-y-3">
                    {errors?.length ? (
                        <AlertError errors={errors} />
                    ) : (
                        <>
                            <div
                                ref={codesSectionRef}
                                className="bg-background border-border grid grid-cols-1 gap-x-6 gap-y-1.5 rounded-lg border p-4 font-mono text-sm tabular-nums sm:grid-cols-2"
                                role="list"
                                aria-label={t('Recovery codes')}
                            >
                                {recoveryCodesList.length ? (
                                    recoveryCodesList.map((code, index) => (
                                        <div
                                            key={index}
                                            role="listitem"
                                            className="select-text"
                                        >
                                            {code}
                                        </div>
                                    ))
                                ) : (
                                    <div
                                        className="text-muted-foreground col-span-full text-xs"
                                        aria-label={t('Loading recovery codes')}
                                    >
                                        {t('Loading recovery codes...')}
                                    </div>
                                )}
                            </div>

                            <p
                                id="regenerate-warning"
                                className="text-muted-foreground text-xs select-none"
                            >
                                {t(
                                    'Each recovery code can be used once to access your account and will be removed after use. Regenerate codes if you need a fresh set.',
                                )}
                            </p>
                        </>
                    )}
                </div>
            )}
        </div>
    );
}
