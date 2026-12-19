import { Form, Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import SecurityController from '@/actions/App/Modules/Identity/Presentation/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/security';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
    CardFooter,
} from '@/components/ui/card';
import { useTranslate } from '@/hooks/useTranslate';
import { cn } from '@/lib/utils';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

export default function Security(props: Props) {
    const { t } = useTranslate();
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    const [newPassword, setNewPassword] = useState('');

    const passwordChecks = [
        {
            key: 'len',
            label: t('12+ characters'),
            met: newPassword.length >= 12,
        },
        {
            key: 'case',
            label: t('Upper & lowercase'),
            met: /[a-z]/.test(newPassword) && /[A-Z]/.test(newPassword),
        },
        {
            key: 'num',
            label: t('Contains a number'),
            met: /\d/.test(newPassword),
        },
        {
            key: 'sym',
            label: t('Contains a symbol'),
            met: /[^A-Za-z0-9]/.test(newPassword),
        },
    ];

    const showTwoFactorStatus = Boolean(props.canManageTwoFactor);
    const showPasskeysStatus = Boolean(props.canManagePasskeys);
    const passkeyCount = props.passkeys?.length ?? 0;
    const postureCols =
        1 + Number(showTwoFactorStatus) + Number(showPasskeysStatus);

    return (
        <>
            <Head title={t('Security settings')} />

            <div className="space-y-5 sm:space-y-6">
                {/* Security Posture Strip */}
                <section
                    aria-label={t('Account security status')}
                    className={cn(
                        'bg-card border-border divide-border grid grid-cols-1 divide-y overflow-hidden rounded-xl border shadow-xs sm:divide-x sm:divide-y-0',
                        postureCols === 3 && 'sm:grid-cols-3',
                        postureCols === 2 && 'sm:grid-cols-2',
                    )}
                >
                    <div className="flex items-center justify-between gap-3 px-4 py-3 sm:flex-col sm:items-start sm:justify-start sm:gap-1 sm:px-5 sm:py-3.5">
                        <span className="text-muted-foreground text-xs">
                            {t('Password policy')}
                        </span>
                        <span className="text-foreground inline-flex items-center gap-2 text-sm font-medium tabular-nums">
                            <span
                                className="h-2 w-2 shrink-0 rounded-full bg-emerald-600 dark:bg-emerald-500"
                                aria-hidden="true"
                            />
                            {t('12+ chars enforced')}
                        </span>
                    </div>

                    {showTwoFactorStatus && (
                        <div className="flex items-center justify-between gap-3 px-4 py-3 sm:flex-col sm:items-start sm:justify-start sm:gap-1 sm:px-5 sm:py-3.5">
                            <span className="text-muted-foreground text-xs">
                                {t('Two-factor auth')}
                            </span>
                            <span className="text-foreground inline-flex items-center gap-2 text-sm font-medium">
                                <span
                                    className={cn(
                                        'h-2 w-2 shrink-0 rounded-full',
                                        props.twoFactorEnabled
                                            ? 'bg-emerald-600 dark:bg-emerald-500'
                                            : 'bg-amber-500',
                                    )}
                                    aria-hidden="true"
                                />
                                {props.twoFactorEnabled
                                    ? t('Active (TOTP)')
                                    : t('Not enabled')}
                            </span>
                        </div>
                    )}

                    {showPasskeysStatus && (
                        <div className="flex items-center justify-between gap-3 px-4 py-3 sm:flex-col sm:items-start sm:justify-start sm:gap-1 sm:px-5 sm:py-3.5">
                            <span className="text-muted-foreground text-xs">
                                {t('Passkeys')}
                            </span>
                            <span className="text-foreground inline-flex items-center gap-2 text-sm font-medium tabular-nums">
                                <span
                                    className={cn(
                                        'h-2 w-2 shrink-0 rounded-full',
                                        passkeyCount > 0
                                            ? 'bg-emerald-600 dark:bg-emerald-500'
                                            : 'bg-muted-foreground/60',
                                    )}
                                    aria-hidden="true"
                                />
                                {passkeyCount > 0
                                    ? `${passkeyCount} ${t('registered')}`
                                    : t('None registered')}
                            </span>
                        </div>
                    )}
                </section>

                {/* Section 1: Password Card */}
                <Card className="gap-0 overflow-hidden py-0">
                    <CardHeader className="border-b px-4 py-4 sm:px-6 sm:py-5">
                        <CardTitle className="text-base font-semibold">
                            {t('Update Password')}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                'Ensure your account is using a long, random password to stay secure.',
                            )}
                        </CardDescription>
                    </CardHeader>

                    <Form
                        {...SecurityController.update.form()}
                        options={{
                            preserveScroll: true,
                        }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onSuccess={() => setNewPassword('')}
                        onError={(errors) => {
                            setNewPassword('');

                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                    >
                        {({ errors, processing }) => (
                            <>
                                <CardContent className="space-y-4 px-4 py-5 sm:px-6">
                                    <div className="w-full space-y-2 md:w-[calc(50%-0.5rem)]">
                                        <Label htmlFor="current_password">
                                            {t('Current password')}
                                        </Label>
                                        <PasswordInput
                                            id="current_password"
                                            ref={currentPasswordInput}
                                            name="current_password"
                                            className="h-11 w-full text-base sm:h-10 sm:text-sm"
                                            autoComplete="current-password"
                                            placeholder={t('Current password')}
                                        />
                                        <InputError
                                            message={errors.current_password}
                                        />
                                    </div>

                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <div className="min-w-0 space-y-2">
                                            <Label htmlFor="password">
                                                {t('New password')}
                                            </Label>
                                            <PasswordInput
                                                id="password"
                                                ref={passwordInput}
                                                name="password"
                                                value={newPassword}
                                                onChange={(e) =>
                                                    setNewPassword(
                                                        e.target.value,
                                                    )
                                                }
                                                className="h-11 w-full text-base sm:h-10 sm:text-sm"
                                                autoComplete="new-password"
                                                placeholder={t('New password')}
                                                passwordrules={
                                                    props.passwordRules
                                                }
                                            />
                                            <InputError
                                                message={errors.password}
                                            />
                                        </div>

                                        <div className="min-w-0 space-y-2">
                                            <Label htmlFor="password_confirmation">
                                                {t('Confirm password')}
                                            </Label>
                                            <PasswordInput
                                                id="password_confirmation"
                                                name="password_confirmation"
                                                className="h-11 w-full text-base sm:h-10 sm:text-sm"
                                                autoComplete="new-password"
                                                placeholder={t(
                                                    'Confirm password',
                                                )}
                                                passwordrules={
                                                    props.passwordRules
                                                }
                                            />
                                            <InputError
                                                message={
                                                    errors.password_confirmation
                                                }
                                            />
                                        </div>
                                    </div>

                                    {/* Live Password Requirements Strip (flex-wrap prevents collisions at any width) */}
                                    <div
                                        className="border-border bg-muted/40 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-lg border px-3.5 py-2.5"
                                        aria-label={t('Password requirements')}
                                    >
                                        {passwordChecks.map((item) => (
                                            <span
                                                key={item.key}
                                                className={cn(
                                                    'inline-flex items-center gap-2 text-xs transition-colors',
                                                    item.met
                                                        ? 'text-emerald-700 dark:text-emerald-400'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                <span
                                                    className={cn(
                                                        'h-1.5 w-1.5 shrink-0 rounded-full transition-colors',
                                                        item.met
                                                            ? 'bg-emerald-600 dark:bg-emerald-500'
                                                            : 'bg-muted-foreground/50',
                                                    )}
                                                    aria-hidden="true"
                                                />
                                                {item.label}
                                            </span>
                                        ))}
                                    </div>
                                </CardContent>

                                <CardFooter className="bg-muted/20 flex flex-col-reverse gap-3 border-t px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                                    <p className="text-muted-foreground text-center text-xs sm:text-left">
                                        {t(
                                            'Other active sessions will be signed out after password change',
                                        )}
                                    </p>
                                    <Button
                                        disabled={processing}
                                        data-test="update-password-button"
                                        className="min-h-11 w-full sm:min-h-9 sm:w-auto"
                                    >
                                        {t('Save Password')}
                                    </Button>
                                </CardFooter>
                            </>
                        )}
                    </Form>
                </Card>

                {/* Section 2: 2FA Card */}
                <ManageTwoFactor
                    canManageTwoFactor={props.canManageTwoFactor}
                    requiresConfirmation={props.requiresConfirmation}
                    twoFactorEnabled={props.twoFactorEnabled}
                />

                {/* Section 3: Passkeys Card */}
                <ManagePasskeys
                    canManagePasskeys={props.canManagePasskeys}
                    passkeys={props.passkeys}
                />
            </div>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit(),
        },
    ],
};
