// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { evaluatePermission } from '../usePermission';

describe('evaluatePermission', () => {
    it('grants workspace-scoped permission only for the matching workspace', () => {
        const scoped = {
            'WORKSPACE:ws-1': ['projects:create', 'projects:view'],
        };

        expect(
            evaluatePermission([], [], scoped, 'projects:create', {
                workspaceId: 'ws-1',
            }),
        ).toBe(true);
        expect(
            evaluatePermission([], [], scoped, 'projects:create', {
                workspaceId: 'ws-2',
            }),
        ).toBe(false);
        expect(evaluatePermission([], [], scoped, 'projects:create')).toBe(
            false,
        );
    });

    it('expands :manage inside scoped workspace permissions without leaking globally', () => {
        const scoped = {
            'WORKSPACE:ws-1': ['projects:manage'],
        };

        expect(
            evaluatePermission([], [], scoped, 'projects:create', {
                workspaceId: 'ws-1',
            }),
        ).toBe(true);
        expect(
            evaluatePermission([], [], scoped, 'projects:delete', {
                workspaceId: 'ws-2',
            }),
        ).toBe(false);
    });
});
