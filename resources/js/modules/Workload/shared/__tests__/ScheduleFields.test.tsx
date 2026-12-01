import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import '@testing-library/jest-dom/vitest';
import { ScheduleFields } from '../ScheduleFields';

vi.mock('@/hooks/useTranslate', () => ({
    useTranslate: () => ({
        t: (key: string) => key,
        locale: 'en',
    }),
}));

describe('ScheduleFields', () => {
    it('renders flexible Issued Date input without min/max and emits updates', () => {
        const onIssuedDateChange = vi.fn();

        render(
            <ScheduleFields
                idPrefix="issue"
                issuedDate="2026-12-01"
                onIssuedDateChange={onIssuedDateChange}
                startDate="2026-12-05"
                endDate="2026-12-10"
                onChange={vi.fn()}
            />,
        );

        const issuedInput = screen.getByLabelText('Issued Date');
        expect(issuedInput).toHaveValue('2026-12-01');
        expect(issuedInput).not.toHaveAttribute('min');
        expect(issuedInput).not.toHaveAttribute('max');

        fireEvent.change(issuedInput, { target: { value: '2024-05-01' } });
        expect(onIssuedDateChange).toHaveBeenCalledWith('2024-05-01');

        fireEvent.change(issuedInput, { target: { value: '2026-12-25' } });
        expect(onIssuedDateChange).toHaveBeenCalledWith('2026-12-25');
    });

    it('omits Issued Date field when onIssuedDateChange is not provided', () => {
        render(
            <ScheduleFields
                idPrefix="project"
                startDate="2026-12-05"
                endDate="2026-12-10"
                onChange={vi.fn()}
            />,
        );

        expect(screen.queryByLabelText('Issued Date')).not.toBeInTheDocument();
        expect(screen.getByLabelText('Start Date')).toBeInTheDocument();
    });
});
