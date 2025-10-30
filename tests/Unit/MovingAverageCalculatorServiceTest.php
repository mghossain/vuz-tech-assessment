<?php

namespace Tests\Unit;

use App\Services\MovingAverageCalculatorService;
use PHPUnit\Framework\TestCase;

class MovingAverageCalculatorServiceTest extends TestCase
{
    private MovingAverageCalculatorService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new MovingAverageCalculatorService;
    }

    public function test_calculate_cumulative_average_for_first_row(): void
    {
        $visitorData = [100, 200, 300];
        $windowSize = 7;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(100.0, $result[0]);
    }

    public function test_calculate_cumulative_average_for_first_six_rows(): void
    {
        $visitorData = [100, 200, 300, 400, 500, 600];
        $windowSize = 7;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(100.0, $result[0]);
        $this->assertEquals(150.0, $result[1]);
        $this->assertEquals(200.0, $result[2]);
        $this->assertEquals(250.0, $result[3]);
        $this->assertEquals(300.0, $result[4]);
        $this->assertEquals(350.0, $result[5]);
    }

    public function test_calculate_sliding_window_average_from_seventh_row(): void
    {
        $visitorData = [100, 200, 300, 400, 500, 600, 700, 800];
        $windowSize = 7;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(400.0, $result[6]);
        $this->assertEquals(500.0, $result[7]);
    }

    public function test_handle_non_numeric_visitor_values(): void
    {
        $visitorData = [100, 'invalid', null, 400];
        $windowSize = 7;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(100.0, $result[0]);
        $this->assertEquals(50.0, $result[1]);
        $this->assertEquals(33.33, $result[2]);
        $this->assertEquals(125.0, $result[3]);
    }

    public function test_calculate_with_window_size_three(): void
    {
        $visitorData = [100, 200, 300, 400, 500];
        $windowSize = 3;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(100.0, $result[0]);
        $this->assertEquals(150.0, $result[1]);
        $this->assertEquals(200.0, $result[2]);
        $this->assertEquals(300.0, $result[3]);
        $this->assertEquals(400.0, $result[4]);
    }

    public function test_calculate_with_different_start_index(): void
    {
        $visitorData = [800, 900];
        $windowSize = 7;
        $startIndex = 7;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(114.29, $result[0]);
        $this->assertEquals(242.86, $result[1]);
    }

    public function test_handle_zero_values(): void
    {
        $visitorData = [0, 0, 0, 100];
        $windowSize = 7;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertEquals(0.0, $result[0]);
        $this->assertEquals(0.0, $result[1]);
        $this->assertEquals(0.0, $result[2]);
        $this->assertEquals(25.0, $result[3]);
    }

    public function test_prepare_data_for_calculation(): void
    {
        $rowsData = [
            ['date' => '2024-01-01', 'visitors' => 100],
            ['date' => '2024-01-02', 'visitors' => 200],
            ['date' => '2024-01-03', 'visitors' => 300],
        ];
        $windowSize = 7;

        $result = $this->service->prepareDataForCalculation($rowsData, $windowSize);

        $this->assertCount(3, $result);
        $this->assertEquals(100.0, $result[0]);
        $this->assertEquals(150.0, $result[1]);
        $this->assertEquals(200.0, $result[2]);
    }

    public function test_handle_missing_visitors_key(): void
    {
        $rowsData = [
            ['date' => '2024-01-01'],
            ['date' => '2024-01-02', 'visitors' => 200],
        ];
        $windowSize = 7;

        $result = $this->service->prepareDataForCalculation($rowsData, $windowSize);

        $this->assertEquals(0.0, $result[0]);
        $this->assertEquals(100.0, $result[1]);
    }

    public function test_large_batch_calculation(): void
    {
        $visitorData = array_fill(0, 1000, 100);
        $windowSize = 7;
        $startIndex = 0;

        $result = $this->service->calculateForBatch($visitorData, $windowSize, $startIndex);

        $this->assertCount(1000, $result);
        $this->assertEquals(100.0, $result[0]);
        $this->assertEquals(100.0, $result[500]);
        $this->assertEquals(100.0, $result[999]);
    }
}
