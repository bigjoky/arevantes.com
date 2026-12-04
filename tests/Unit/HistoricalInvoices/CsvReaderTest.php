<?php

namespace Tests\Unit\HistoricalInvoices;

use App\Services\HistoricalInvoices\CsvReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CsvReaderTest extends TestCase
{
    private function csv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'historical-csv-');
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_reads_bom_and_preserves_original_dates_and_reference(): void
    {
        $path = $this->csv("\xEF\xBB\xBF".implode(',', CsvReader::COLUMNS)."\nB12345678,F-01,2026-01-02,,,,100,21,21,0,0,121\n");
        try {
            $rows = (new CsvReader)->read($path);
            $this->assertSame('2026-01-02', $rows[0]['values']['issue_date']);
            $this->assertSame('F-01', $rows[0]['values']['supplier_number']);
            $this->assertSame([], $rows[0]['errors']);
        } finally {
            unlink($path);
        }
    }

    public function test_rejects_formula_cells_and_marks_wrong_column_count(): void
    {
        $path = $this->csv(implode(',', CsvReader::COLUMNS)."\nB123,\"  =1+1\",2026-01-02\n");
        try {
            $row = (new CsvReader)->read($path)[0];
            $this->assertCount(2, $row['errors']);
            $this->assertSame('', $row['values']['supplier_number']);
        } finally {
            unlink($path);
        }
    }

    public function test_rejects_unknown_header(): void
    {
        $path = $this->csv("not,a,template\n");
        try {
            $this->expectException(RuntimeException::class);
            (new CsvReader)->read($path);
        } finally {
            unlink($path);
        }
    }
}
