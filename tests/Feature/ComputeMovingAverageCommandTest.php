<?php

namespace Tests\Feature;

use App\Jobs\ComputeMovingAverage;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ComputeMovingAverageCommandTest extends TestCase
{
    public function test_command_dispatches_job_with_default_window(): void
    {
        Queue::fake();

        $this->artisan('moving-average:compute', ['spreadsheet_id' => 'test-sheet-id'])
            ->expectsOutput('Dispatching moving average calculation job...')
            ->expectsOutput('Spreadsheet ID: test-sheet-id')
            ->expectsOutput('Window Size: 7')
            ->expectsOutput('Job dispatched successfully!')
            ->assertExitCode(0);

        Queue::assertPushed(ComputeMovingAverage::class, function ($job) {
            return $job->getJobId() !== null;
        });
    }

    public function test_command_dispatches_job_with_custom_window(): void
    {
        Queue::fake();

        $this->artisan('moving-average:compute', [
            'spreadsheet_id' => 'test-sheet-id',
            '--window' => 14,
        ])
            ->expectsOutput('Window Size: 14')
            ->assertExitCode(0);

        Queue::assertPushed(ComputeMovingAverage::class);
    }

    public function test_command_rejects_invalid_window_size(): void
    {
        Queue::fake();

        $this->artisan('moving-average:compute', [
            'spreadsheet_id' => 'test-sheet-id',
            '--window' => 0,
        ])
            ->expectsOutput('Window size must be at least 1')
            ->assertExitCode(1);

        Queue::assertNothingPushed();
    }

    public function test_command_rejects_negative_window_size(): void
    {
        Queue::fake();

        $this->artisan('moving-average:compute', [
            'spreadsheet_id' => 'test-sheet-id',
            '--window' => -5,
        ])
            ->expectsOutput('Window size must be at least 1')
            ->assertExitCode(1);

        Queue::assertNothingPushed();
    }

    public function test_command_requires_spreadsheet_id(): void
    {
        $this->expectException(\Symfony\Component\Console\Exception\RuntimeException::class);
        $this->expectExceptionMessage('Not enough arguments (missing: "spreadsheet_id")');

        $this->artisan('moving-average:compute');
    }

    public function test_command_accepts_various_window_sizes(): void
    {
        Queue::fake();

        $windowSizes = [1, 3, 7, 14, 30, 365];

        foreach ($windowSizes as $windowSize) {
            $this->artisan('moving-average:compute', [
                'spreadsheet_id' => 'test-sheet-id',
                '--window' => $windowSize,
            ])
                ->expectsOutput("Window Size: {$windowSize}")
                ->assertExitCode(0);
        }

        Queue::assertPushed(ComputeMovingAverage::class, count($windowSizes));
    }
}
