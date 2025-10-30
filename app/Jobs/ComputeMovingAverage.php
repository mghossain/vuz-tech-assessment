<?php

namespace App\Jobs;

use App\Services\GoogleSheetsService;
use App\Services\MovingAverageCalculatorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ComputeMovingAverage implements ShouldQueue
{
    use Queueable;

    private const DEFAULT_WINDOW_SIZE = 7;

    private const SUPPORTED_DATE_FORMATS = [
        'Y-m-d',
        'Y-n-j',
        'm/d/Y',
        'n/j/Y',
        'd/m/Y',
        'j/n/Y',
        'Y/m/d',
        'Y/n/j',
        'd-m-Y',
        'j-n-Y',
        'm-d-Y',
        'n-j-Y',
    ];

    public int $tries = 3;

    public int $maxExceptions = 3;

    private string $spreadsheetId;

    private int $windowSize;

    private string $jobId;

    public function __construct(string $spreadsheetId, int $windowSize = self::DEFAULT_WINDOW_SIZE)
    {
        $this->spreadsheetId = $spreadsheetId;
        $this->windowSize = $windowSize;
        $this->jobId = (string) Str::uuid();
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(
        $googleSheetsService = null,
        $calculatorService = null
    ): void {
        $googleSheetsService = $googleSheetsService ?? new GoogleSheetsService($this->spreadsheetId, $this->jobId);
        $calculatorService = $calculatorService ?? new MovingAverageCalculatorService;

        Log::info("[Job: {$this->jobId}] Starting moving average computation", [
            'spreadsheet_id' => $this->spreadsheetId,
            'window_size' => $this->windowSize,
        ]);

        try {
            $sheetMetadata = $googleSheetsService->getSheetMetadata();
            $headers = $googleSheetsService->getHeaderRow();
            $columnIndices = $googleSheetsService->validateRequiredColumns($headers);

            $this->validateDateColumn($googleSheetsService, $columnIndices);

            $movingAverageColumn = $googleSheetsService->ensureMovingAverageColumn($headers);
            $movingAverageColumnIndex = $movingAverageColumn['index'];

            $resumeRow = $googleSheetsService->findResumePoint($movingAverageColumnIndex, $sheetMetadata['row_count']);

            if ($resumeRow > 1) {
                Log::info("[Job: {$this->jobId}] Resuming from row {$resumeRow}");
            }

            $this->processBatches(
                $googleSheetsService,
                $calculatorService,
                $columnIndices,
                $movingAverageColumnIndex,
                $resumeRow,
                $sheetMetadata['row_count']
            );

            Log::info("[Job: {$this->jobId}] Successfully completed moving average computation");
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Failed to compute moving average", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    private function validateDateColumn(GoogleSheetsService $googleSheetsService, array $columnIndices): void
    {
        try {
            $response = $googleSheetsService->readBatch($columnIndices, 2, 1);
            $dateValues = array_slice($response, 0, min(10, count($response)));

            foreach ($dateValues as $index => $row) {
                $dateValue = $row['date'] ?? '';

                if (empty($dateValue)) {
                    continue;
                }

                if (! $this->isValidDate($dateValue)) {
                    throw new \RuntimeException('Invalid date format in row '.($index + 2).": {$dateValue}");
                }
            }

            Log::info("[Job: {$this->jobId}] Date column validation passed");
        } catch (\Exception $e) {
            Log::error("[Job: {$this->jobId}] Date column validation failed", [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    private function isValidDate(string $dateString): bool
    {
        $formats = implode(',', self::SUPPORTED_DATE_FORMATS);

        $validator = Validator::make(
            ['date' => $dateString],
            ['date' => [
                "date_format:$formats",
                'filled',
            ]]
        );

        return $validator->passes();
    }

    private function processBatches(
        GoogleSheetsService $googleSheetsService,
        MovingAverageCalculatorService $calculatorService,
        array $columnIndices,
        int $movingAverageColumnIndex,
        int $startRow,
        int $totalRows
    ): void {
        $currentRow = $startRow;

        while ($currentRow <= $totalRows) {
            Log::info("[Job: {$this->jobId}] Processing batch starting at row {$currentRow}");

            $batchData = $googleSheetsService->readBatch($columnIndices, $currentRow, $this->windowSize);

            if (empty($batchData)) {
                Log::info("[Job: {$this->jobId}] No more data to process");
                break;
            }

            $nonPaddingData = array_filter($batchData, fn ($row) => ! $row['is_padding']);
            $nonPaddingData = array_values($nonPaddingData);

            if (empty($nonPaddingData)) {
                break;
            }

            $allVisitorData = array_map(fn ($row) => $row['visitors'], $batchData);
            $paddingCount = count($batchData) - count($nonPaddingData);
            $globalStartIndex = $currentRow - 2 + $paddingCount;

            $movingAverages = $calculatorService->calculateForBatch(
                $allVisitorData,
                $this->windowSize,
                $globalStartIndex
            );

            $movingAveragesForNonPadding = array_slice($movingAverages, $paddingCount);

            $googleSheetsService->writeBatch(
                $movingAverageColumnIndex,
                $currentRow,
                $movingAveragesForNonPadding
            );

            $currentRow += count($nonPaddingData);
        }
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }
}
