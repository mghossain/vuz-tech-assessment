<?php

namespace App\Console\Commands;

use App\Jobs\ComputeMovingAverage;
use Exception;
use Illuminate\Console\Command;

class ComputeMovingAverageCommand extends Command
{
    protected $signature = 'moving-average:compute
                            {spreadsheet_id : The Google Sheets spreadsheet ID}
                            {--window=7 : The window size for moving average calculation}';

    protected $description = 'Calculate moving average of daily visitors from Google Sheets';

    public function handle(): int
    {
        $spreadsheetId = $this->argument('spreadsheet_id');
        $windowSize = (int) $this->option('window');

        if ($windowSize < 1) {
            $this->error('Window size must be at least 1');

            return self::FAILURE;
        }

        $this->info('Dispatching moving average calculation job...');
        $this->info("Spreadsheet ID: $spreadsheetId");
        $this->info("Window Size: $windowSize");

        try {
            ComputeMovingAverage::dispatch($spreadsheetId, $windowSize);

            $this->info('Job dispatched successfully!');

            return self::SUCCESS;
        } catch (Exception $e) {
            $this->error("Failed to dispatch job: {$e->getMessage()}");

            return self::FAILURE;
        }
    }
}
