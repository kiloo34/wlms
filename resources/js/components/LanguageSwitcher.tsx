import { usePage } from '@inertiajs/react';
import { Globe } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTranslate } from '@/hooks/useTranslate';

interface LanguageSwitcherProps {
    locale?: string;
    onChange: (lang: string) => void;
}

const FALLBACK_LOCALES: Record<string, string> = {
    en: 'English',
    id: 'Indonesia',
};

export function LanguageSwitcher({ locale, onChange }: LanguageSwitcherProps) {
    const { t } = useTranslate();
    const { props } = usePage<{ available_locales?: Record<string, string> }>();
    const availableLocales =
        props?.available_locales &&
        Object.keys(props.available_locales).length > 0
            ? props.available_locales
            : FALLBACK_LOCALES;

    const activeCode = (locale || 'en').toUpperCase();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="h-11 min-w-11 gap-1.5 px-2.5 sm:h-9 sm:min-w-9 sm:px-2"
                    aria-label={t('Language')}
                    title={t('Language')}
                >
                    <Globe className="h-4 w-4 shrink-0" />
                    <span className="text-xs font-semibold tracking-wide">
                        {activeCode}
                    </span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="min-w-36">
                {Object.entries(availableLocales).map(([code, label]) => (
                    <DropdownMenuItem
                        key={code}
                        onClick={() => onChange(code)}
                        className={
                            locale === code ? 'bg-muted font-medium' : ''
                        }
                    >
                        <span className="text-muted-foreground mr-2 font-mono text-[11px] uppercase">
                            {code}
                        </span>
                        <span>{label}</span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
