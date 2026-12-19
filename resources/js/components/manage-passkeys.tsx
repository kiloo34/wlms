import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import PasskeyItem from '@/components/passkey-item';
import PasskeyRegistration from '@/components/passkey-register';
import { useTranslate } from '@/hooks/useTranslate';
import type { Passkey } from '@/types/auth';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

const EmptyState = () => {
    const { t } = useTranslate();

    return (
        <div className="px-4 py-5 sm:px-6">
            <div className="border-border bg-muted/30 flex items-start gap-3 rounded-lg border border-dashed px-4 py-4">
                <div className="bg-background border-border flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border">
                    <KeyRound className="text-muted-foreground h-4 w-4" />
                </div>
                <div className="min-w-0 space-y-0.5">
                    <p className="text-foreground text-sm font-medium">
                        {t('No passkeys yet')}
                    </p>
                    <p className="text-muted-foreground text-xs sm:text-sm">
                        {t('Add a passkey to sign in without a password')}
                    </p>
                </div>
            </div>
        </div>
    );
};

export default function ManagePasskeys(props: Props) {
    const { t } = useTranslate();
    const passkeys = props.passkeys ?? [];

    const handleDelete = (id: number, onError: () => void) => {
        router.delete(destroy.url(id), {
            preserveScroll: true,
            onError,
        });
    };

    const handleRegisterSuccess = () => {
        router.reload();
    };

    if (!(props.canManagePasskeys ?? false)) {
        return null;
    }

    return (
        <Card className="gap-0 overflow-hidden py-0">
            <CardHeader className="border-b px-4 py-4 sm:px-6 sm:py-5">
                <CardTitle className="text-base font-semibold">
                    {t('Passkeys')}
                </CardTitle>
                <CardDescription>
                    {t('Manage your passkeys for passwordless sign-in.')}
                </CardDescription>
            </CardHeader>

            <CardContent className="p-0">
                {passkeys.length > 0 ? (
                    <div className="divide-border divide-y">
                        {passkeys.map((passkey) => (
                            <PasskeyItem
                                key={passkey.id}
                                passkey={passkey}
                                onDelete={handleDelete}
                            />
                        ))}
                    </div>
                ) : (
                    <EmptyState />
                )}
            </CardContent>

            <CardFooter className="bg-muted/20 block border-t px-4 py-4 sm:px-6">
                <PasskeyRegistration onSuccess={handleRegisterSuccess} />
            </CardFooter>
        </Card>
    );
}
