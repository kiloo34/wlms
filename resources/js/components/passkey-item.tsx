import { KeyRound, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useTranslate } from '@/hooks/useTranslate';
import type { Passkey } from '@/types/auth';

type Props = {
    passkey: Passkey;
    onDelete: (id: number, onError: () => void) => void;
};

export default function PasskeyItem({ passkey, onDelete }: Props) {
    const { t } = useTranslate();
    const [isDeleting, setIsDeleting] = useState(false);

    const handleDelete = () => {
        setIsDeleting(true);
        onDelete(passkey.id, () => setIsDeleting(false));
    };

    return (
        <div className="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div className="flex min-w-0 items-center gap-3.5">
                <div className="bg-muted flex h-9 w-9 shrink-0 items-center justify-center rounded-lg">
                    <KeyRound className="text-muted-foreground h-4 w-4" />
                </div>
                <div className="min-w-0 space-y-0.5">
                    <div className="flex flex-wrap items-center gap-2">
                        <p className="text-foreground truncate text-sm font-medium">
                            {passkey.name}
                        </p>
                        {passkey.authenticator && (
                            <span className="bg-muted text-muted-foreground border-border inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium">
                                {passkey.authenticator}
                            </span>
                        )}
                    </div>
                    <p className="text-muted-foreground text-xs tabular-nums">
                        {t('Added')} {passkey.created_at_diff}
                        {passkey.last_used_at_diff && (
                            <>
                                <span className="text-muted-foreground/50 mx-1.5">
                                    ·
                                </span>
                                {t('Last used')} {passkey.last_used_at_diff}
                            </>
                        )}
                    </p>
                </div>
            </div>

            <Dialog>
                <DialogTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="text-destructive hover:bg-destructive/10 hover:text-destructive min-h-10 w-full shrink-0 sm:min-h-8 sm:w-auto"
                    >
                        <Trash2 className="h-4 w-4" />
                        <span>{t('Remove')}</span>
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>{t('Remove passkey')}</DialogTitle>
                    <DialogDescription>
                        {t(
                            'Are you sure you want to remove this passkey? You will no longer be able to use it to sign in.',
                        )}
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">{t('Cancel')}</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={handleDelete}
                            disabled={isDeleting}
                        >
                            {isDeleting
                                ? t('Removing...')
                                : t('Remove passkey')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
