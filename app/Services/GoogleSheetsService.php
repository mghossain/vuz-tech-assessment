<?php

namespace App\Services;

use Google\Client;
use Google\Service\Sheets;
use Google\Service\Sheets\ValueRange;
use Illuminate\Support\Facades\Log;

class GoogleSheetsService
{
    private const BATCH_SIZE = 1000;

    private Sheets $sheetsService;

    private string $spreadsheetId;

    private string $jobId;

    public function __construct(string $spreadsheetId, string $jobId)
    {
        $this->spreadsheetId = $spreadsheetId;
        $this->jobId = $jobId;
        $this->sheetsService = $this->initializeGoogleSheetsClient();
    }

    private function initializeGoogleSheetsClient(): Sheets
    {
        $client = new Client;
        $client->setApplicationName(config('services.google.application_name'));
        $client->setScopes([Sheets::SPREADSHEETS]);
        $client->setAuthConfig(storage_path('app/'.config('services.google.service_account_path')));

        return new Sheets($client);
    }

    public function getSheetMetadata(): array
    {
        try {
            $spreadsheet = $this->sheetsService->spreadsheets->get($this->spreadsheetId);
            $sheet = $spreadsheet->getSheets()[0];
            $properties = $sheet->getProperties();

            Log::info("[Job: {$this->jobId}] Retrieved sheet metadata", [
                'title' => $properties->getTitle(),
                'row_count' => $properties->getGridProperties()->getRowCount(),
            ]);

            return [
                'title' => $properties->getTitle(),
                'row_count' => $properties->getGridProperties()->getRowCount(),
            ];
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Failed to retrieve sheet metadata", [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException("Failed to retrieve sheet metadata: {$e->getMessage()}");
        }
    }

    public function getHeaderRow(): array
    {
        try {
            $range = 'A1:ZZ1';
            $response = $this->sheetsService->spreadsheets_values->get($this->spreadsheetId, $range);
            $headers = $response->getValues()[0] ?? [];

            Log::info("[Job: {$this->jobId}] Retrieved header row", [
                'headers' => $headers,
            ]);

            return $headers;
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Failed to retrieve header row", [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException("Failed to retrieve header row: {$e->getMessage()}");
        }
    }

    public function validateRequiredColumns(array $headers): array
    {
        $dateColumnIndex = array_search('Date', $headers);
        $visitorsColumnIndex = array_search('Visitors', $headers);

        if ($dateColumnIndex === false) {
            throw new \RuntimeException("Required column 'Date' not found in spreadsheet");
        }

        if ($visitorsColumnIndex === false) {
            throw new \RuntimeException("Required column 'Visitors' not found in spreadsheet");
        }

        $movingAverageColumnIndex = array_search('Moving Average', $headers);

        Log::info("[Job: {$this->jobId}] Validated required columns", [
            'date_column' => $dateColumnIndex,
            'visitors_column' => $visitorsColumnIndex,
            'moving_average_column' => $movingAverageColumnIndex !== false ? $movingAverageColumnIndex : 'not found',
        ]);

        return [
            'date' => $dateColumnIndex,
            'visitors' => $visitorsColumnIndex,
            'moving_average' => $movingAverageColumnIndex,
        ];
    }

    public function ensureMovingAverageColumn(array $headers): array
    {
        $movingAverageIndex = array_search('Moving Average', $headers);

        if ($movingAverageIndex !== false) {
            Log::info("[Job: {$this->jobId}] Moving Average column already exists at index {$movingAverageIndex}");

            return [
                'index' => $movingAverageIndex,
                'created' => false,
            ];
        }

        $newColumnIndex = count($headers);
        $columnLetter = $this->getColumnLetter($newColumnIndex);
        $range = "{$columnLetter}1";

        try {
            $valueRange = new ValueRange([
                'values' => [['Moving Average']],
            ]);

            $this->sheetsService->spreadsheets_values->update(
                $this->spreadsheetId,
                $range,
                $valueRange,
                ['valueInputOption' => 'RAW']
            );

            Log::info("[Job: {$this->jobId}] Created Moving Average column at index {$newColumnIndex}");

            return [
                'index' => $newColumnIndex,
                'created' => true,
            ];
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Failed to create Moving Average column", [
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException("Failed to create Moving Average column: {$e->getMessage()}");
        }
    }

    public function findResumePoint(int $movingAverageColumnIndex, int $totalRows): int
    {
        $columnLetter = $this->getColumnLetter($movingAverageColumnIndex);
        $range = "{$columnLetter}2:{$columnLetter}{$totalRows}";

        try {
            $response = $this->sheetsService->spreadsheets_values->get($this->spreadsheetId, $range);
            $values = $response->getValues() ?? [];

            $lastFilledRow = 2;
            foreach ($values as $index => $row) {
                if (! empty($row[0]) && trim($row[0]) !== '') {
                    $lastFilledRow = $index + 2;
                }
            }

            Log::info("[Job: {$this->jobId}] Found resume point at row {$lastFilledRow}");

            return $lastFilledRow;
        } catch (\Exception $e) {
            Log::warning("[Job: {$this->jobId}] Could not determine resume point, starting from beginning", [
                'error' => $e->getMessage(),
            ]);

            return 2;
        }
    }

    public function readBatch(array $columnIndices, int $startRow, int $windowSize): array
    {
        $endRow = $startRow + self::BATCH_SIZE - 1;
        $paddingStart = max(2, $startRow - $windowSize + 1);

        $dateColumn = $this->getColumnLetter($columnIndices['date']);
        $visitorsColumn = $this->getColumnLetter($columnIndices['visitors']);

        $ranges = [
            "{$dateColumn}{$paddingStart}:{$dateColumn}{$endRow}",
            "{$visitorsColumn}{$paddingStart}:{$visitorsColumn}{$endRow}",
        ];

        try {
            $response = $this->sheetsService->spreadsheets_values->batchGet($this->spreadsheetId, [
                'ranges' => $ranges,
            ]);

            $dateValues = $response->getValueRanges()[0]->getValues() ?? [];
            $visitorValues = $response->getValueRanges()[1]->getValues() ?? [];

            $processedData = [];
            $paddingRows = $startRow - $paddingStart;

            for ($i = 0; $i < count($dateValues); $i++) {
                $processedData[] = [
                    'date' => $dateValues[$i][0] ?? '',
                    'visitors' => $visitorValues[$i][0] ?? 0,
                    'is_padding' => $i < $paddingRows,
                ];
            }

            Log::info("[Job: {$this->jobId}] Read batch", [
                'start_row' => $startRow,
                'end_row' => $endRow,
                'padding_rows' => $paddingRows,
                'total_rows' => count($processedData),
            ]);

            return $processedData;
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Failed to read batch", [
                'start_row' => $startRow,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException("Failed to read batch starting at row {$startRow}: {$e->getMessage()}");
        }
    }

    public function writeBatch(int $movingAverageColumnIndex, int $startRow, array $movingAverages): void
    {
        $columnLetter = $this->getColumnLetter($movingAverageColumnIndex);
        $endRow = $startRow + count($movingAverages) - 1;
        $range = "{$columnLetter}{$startRow}:{$columnLetter}{$endRow}";

        $values = array_map(fn ($value) => [$value], $movingAverages);

        try {
            $valueRange = new ValueRange([
                'values' => $values,
            ]);

            $this->sheetsService->spreadsheets_values->update(
                $this->spreadsheetId,
                $range,
                $valueRange,
                ['valueInputOption' => 'RAW']
            );

            Log::info("[Job: {$this->jobId}] Wrote batch to Moving Average column", [
                'start_row' => $startRow,
                'end_row' => $endRow,
                'count' => count($movingAverages),
            ]);
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Failed to write batch", [
                'start_row' => $startRow,
                'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException("Failed to write batch starting at row {$startRow}: {$e->getMessage()}");
        }
    }

    private function getColumnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr($index % 26 + 65).$letter;
            $index = intval($index / 26) - 1;
        }

        return $letter;
    }
}
