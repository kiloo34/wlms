<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Shared CSV/XLSX tabular exporter with spreadsheet formula-injection sanitization.
 */
final class TabularReportExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
    ) {}

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public static function download(array $headings, array $rows, string $baseName, ?string $format = 'xlsx'): BinaryFileResponse
    {
        $ext = strtolower((string) $format) === 'csv' ? 'csv' : 'xlsx';
        $writerType = $ext === 'csv' ? ExcelFormat::CSV : ExcelFormat::XLSX;
        $timestamp = now()->format('Ymd_His');

        return Excel::download(new self($headings, $rows), "{$baseName}_{$timestamp}.{$ext}", $writerType);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        return array_map(
            static fn (array $row): array => array_map([self::class, 'sanitizeCell'], $row),
            $this->rows,
        );
    }

    public static function sanitizeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
