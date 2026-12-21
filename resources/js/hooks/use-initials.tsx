import { useCallback } from 'react';

export type GetInitialsFn = (fullName: string) => string;

function getInitial(name: string): string {
    return Array.from(name)[0] ?? '';
}

export function extractInitials(fullName: string): string {
    // Bersihkan sufiks dalam tanda kurung (mis. "John (Superadmin)") dan simbol non-alfanumerik
    const cleaned = fullName
        .replace(/\([^)]*\)/g, ' ')
        .replace(/[^\p{L}\p{N}\s]/gu, ' ')
        .trim();

    const names = cleaned.split(/\s+/u).filter(Boolean);

    if (names.length === 0) {
        return '';
    }

    if (names.length === 1) {
        return getInitial(names[0]).toUpperCase();
    }

    const firstInitial = getInitial(names[0]);
    const lastInitial = getInitial(names[names.length - 1]);

    return `${firstInitial}${lastInitial}`.toUpperCase();
}

export function useInitials(): GetInitialsFn {
    return useCallback((fullName: string): string => {
        return extractInitials(fullName);
    }, []);
}
