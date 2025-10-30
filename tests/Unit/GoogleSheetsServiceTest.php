<?php

namespace Tests\Unit;

use App\Services\GoogleSheetsService;
use Google\Service\Sheets;
use Mockery;
use Tests\TestCase;

class GoogleSheetsServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_get_column_letter_conversion(): void
    {
        $reflection = new \ReflectionClass(GoogleSheetsService::class);
        $service = $reflection->newInstanceWithoutConstructor();

        $method = $reflection->getMethod('getColumnLetter');
        $method->setAccessible(true);

        $this->assertEquals('A', $method->invoke($service, 0));
        $this->assertEquals('B', $method->invoke($service, 1));
        $this->assertEquals('Z', $method->invoke($service, 25));
        $this->assertEquals('AA', $method->invoke($service, 26));
        $this->assertEquals('AB', $method->invoke($service, 27));
        $this->assertEquals('AZ', $method->invoke($service, 51));
        $this->assertEquals('BA', $method->invoke($service, 52));
    }

    public function test_validate_required_columns_success(): void
    {
        $headers = ['Date', 'Visitors', 'Other Column'];

        $mockSheetsService = Mockery::mock(Sheets::class);
        $service = Mockery::mock(GoogleSheetsService::class, ['test-sheet-id', 'test-job-id'])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $result = $service->validateRequiredColumns($headers);

        $this->assertEquals(0, $result['date']);
        $this->assertEquals(1, $result['visitors']);
        $this->assertFalse($result['moving_average']);
    }

    public function test_validate_required_columns_with_moving_average(): void
    {
        $headers = ['Date', 'Visitors', 'Moving Average'];

        $service = Mockery::mock(GoogleSheetsService::class, ['test-sheet-id', 'test-job-id'])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $result = $service->validateRequiredColumns($headers);

        $this->assertEquals(0, $result['date']);
        $this->assertEquals(1, $result['visitors']);
        $this->assertEquals(2, $result['moving_average']);
    }

    public function test_validate_required_columns_missing_date(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Required column 'Date' not found");

        $headers = ['Visitors', 'Other'];

        $service = Mockery::mock(GoogleSheetsService::class, ['test-sheet-id', 'test-job-id'])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $service->validateRequiredColumns($headers);
    }

    public function test_validate_required_columns_missing_visitors(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Required column 'Visitors' not found");

        $headers = ['Date', 'Other'];

        $service = Mockery::mock(GoogleSheetsService::class, ['test-sheet-id', 'test-job-id'])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $service->validateRequiredColumns($headers);
    }

    public function test_ensure_moving_average_column_already_exists(): void
    {
        $headers = ['Date', 'Visitors', 'Moving Average'];

        $service = Mockery::mock(GoogleSheetsService::class, ['test-sheet-id', 'test-job-id'])
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $result = $service->ensureMovingAverageColumn($headers);

        $this->assertEquals(2, $result['index']);
        $this->assertFalse($result['created']);
    }
}
