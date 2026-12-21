// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { extractInitials } from '../use-initials';

describe('extractInitials', () => {
    it('strips parenthetical role suffixes like "John (Superadmin)"', () => {
        expect(extractInitials('John (Superadmin)')).toBe('J');
        expect(extractInitials('Robi Wahyu Leksono (Admin)')).toBe('RL');
    });

    it('extracts first and last initials for standard multi-word names', () => {
        expect(extractInitials('Robi Wahyu Leksono')).toBe('RL');
        expect(extractInitials('Noviardi')).toBe('N');
        expect(extractInitials('   ')).toBe('');
    });
});
