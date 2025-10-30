<?php

namespace Tests\Unit;

use App\Jobs\ComputeMovingAverage;
use App\Services\GoogleSheetsService;
use App\Services\MovingAverageCalculatorService;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class ComputeMovingAverageTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_job_has_correct_properties(): void
    {
        $job = new ComputeMovingAverage('test-spreadsheet-id', 7);

        $this->assertEquals(3, $job->tries);
        $this->assertEquals(3, $job->maxExceptions);
    }

    public function test_job_generates_unique_id(): void
    {
        $job1 = new ComputeMovingAverage('test-spreadsheet-id', 7);
        $job2 = new ComputeMovingAverage('test-spreadsheet-id', 7);

        $this->assertNotEquals($job1->getJobId(), $job2->getJobId());
    }

    public function test_handle_successful_execution(): void
    {
        $this->expectNotToPerformAssertions();

        Log::shouldReceive('info')->times(7);

        $mockGoogleSheets = Mockery::mock(GoogleSheetsService::class);
        $mockGoogleSheets->shouldReceive('getSheetMetadata')
            ->once()
            ->andReturn(['title' => 'Test Sheet', 'row_count' => 10]);

        $mockGoogleSheets->shouldReceive('getHeaderRow')
            ->once()
            ->andReturn(['Date', 'Visitors']);

        $mockGoogleSheets->shouldReceive('validateRequiredColumns')
            ->once()
            ->with(['Date', 'Visitors'])
            ->andReturn(['date' => 0, 'visitors' => 1, 'moving_average' => false]);

        $mockGoogleSheets->shouldReceive('readBatch')
            ->once()
            ->andReturn([
                ['date' => '2024-01-01', 'visitors' => 100, 'is_padding' => false],
                ['date' => '2024-01-02', 'visitors' => 200, 'is_padding' => false],
            ]);

        $mockGoogleSheets->shouldReceive('ensureMovingAverageColumn')
            ->once()
            ->andReturn(['index' => 2, 'created' => true]);

        $mockGoogleSheets->shouldReceive('findResumePoint')
            ->once()
            ->andReturn(2);

        $mockGoogleSheets->shouldReceive('readBatch')
            ->once()
            ->andReturn([
                ['date' => '2024-01-01', 'visitors' => 100, 'is_padding' => false],
                ['date' => '2024-01-02', 'visitors' => 200, 'is_padding' => false],
            ]);

        $mockCalculator = Mockery::mock(MovingAverageCalculatorService::class);
        $mockCalculator->shouldReceive('calculateForBatch')
            ->once()
            ->andReturn([100.0, 150.0]);

        $mockGoogleSheets->shouldReceive('writeBatch')
            ->once();

        $mockGoogleSheets->shouldReceive('readBatch')
            ->once()
            ->andReturn([]);

        $job = new ComputeMovingAverage('test-spreadsheet-id', 7);

        $job->handle($mockGoogleSheets, $mockCalculator);
    }

    public function test_handle_throws_exception_on_missing_required_column(): void
    {
        $this->expectException(\RuntimeException::class);

        Log::shouldReceive('info')->once();
        Log::shouldReceive('error')->once();

        $mockGoogleSheets = Mockery::mock(GoogleSheetsService::class);
        $mockGoogleSheets->shouldReceive('getSheetMetadata')
            ->once()
            ->andReturn(['title' => 'Test Sheet', 'row_count' => 10]);

        $mockGoogleSheets->shouldReceive('getHeaderRow')
            ->once()
            ->andReturn(['Date']);

        $mockGoogleSheets->shouldReceive('validateRequiredColumns')
            ->once()
            ->andThrow(new \RuntimeException("Required column 'Visitors' not found"));

        $mockCalculator = Mockery::mock(MovingAverageCalculatorService::class);

        $job = new ComputeMovingAverage('test-spreadsheet-id', 7);
        $job->handle($mockGoogleSheets, $mockCalculator);
    }

    public function test_is_valid_date_recognizes_valid_formats(): void
    {
        $job = new ComputeMovingAverage('test-spreadsheet-id', 7);
        $reflection = new \ReflectionClass($job);
        $method = $reflection->getMethod('isValidDate');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($job, '2024-01-15'));
        $this->assertTrue($method->invoke($job, '01/15/2024'));
        $this->assertTrue($method->invoke($job, '15/01/2024'));
        $this->assertTrue($method->invoke($job, '2024/01/15'));
        $this->assertTrue($method->invoke($job, '15-01-2024'));
        $this->assertTrue($method->invoke($job, '01-15-2024'));
    }

    public function test_is_valid_date_rejects_invalid_formats(): void
    {
        $job = new ComputeMovingAverage('test-spreadsheet-id', 7);
        $reflection = new \ReflectionClass($job);
        $method = $reflection->getMethod('isValidDate');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($job, 'invalid-date'));
        $this->assertFalse($method->invoke($job, '2024-13-01'));
        $this->assertFalse($method->invoke($job, '32/01/2024'));
        $this->assertFalse($method->invoke($job, '2024'));
        $this->assertFalse($method->invoke($job, ''));
    }
}
