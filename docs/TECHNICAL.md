# Technical Documentation

## Architecture Overview

This application calculates moving averages for website visitor data stored in Google Sheets using a batch processing architecture designed for scalability and resilience.

### System Components

```
ComputeMovingAverageCommand (Console)
           ↓
    ComputeMovingAverage (Job)
           ↓
    ┌──────────────────┐
    ↓                  ↓
GoogleSheetsService    MovingAverageCalculatorService
```

## Core Components

### 1. Command Layer

**File:** `app/Console/Commands/ComputeMovingAverageCommand.php`

**Responsibility:** CLI entry point for initiating moving average calculations.

**Signature:**
```bash
php artisan moving-average:compute {spreadsheet_id} [--window=7]
```

**Arguments:**
- `spreadsheet_id` (required): Google Sheets spreadsheet ID
- `--window` (optional, default: 7): Window size for moving average calculation

**Flow:**
1. Validates window size (must be ≥ 1)
2. Dispatches `ComputeMovingAverage` job to queue
3. Returns success/failure status

### 2. Job Layer

**File:** `app/Jobs/ComputeMovingAverage.php`

**Responsibility:** Orchestrates the moving average computation workflow with retry logic.

**Key Properties:**
- `$tries = 3`: Maximum retry attempts on failure
- `$maxExceptions = 3`: Maximum exceptions before marking as failed
- `$jobId`: UUID for tracking and logging

**Execution Flow:**
1. **Initialize Services**
   - Creates GoogleSheetsService instance
   - Creates MovingAverageCalculatorService instance

2. **Validate Sheet Structure**
   - Retrieves sheet metadata (row count, title)
   - Fetches header row
   - Validates presence of "Date" and "Visitors" columns
   - Validates date formats in first 10 rows

3. **Prepare Moving Average Column**
   - Checks if "Moving Average" column exists
   - Creates column if missing
   - Returns column index

4. **Resume Point Detection**
   - Scans "Moving Average" column for last filled cell
   - Determines starting row for processing
   - Enables resumability on failure

5. **Batch Processing**
   - Processes data in 1000-row batches
   - Fetches padding rows for sliding window context
   - Calculates moving averages
   - Writes results back to sheet
   - Continues until all rows processed

6. **Error Handling**
   - Logs all operations with job ID
   - Throws exceptions on failure
   - Retries up to 3 times via Laravel queue system

### 3. Service Layer

#### GoogleSheetsService

**File:** `app/Services/GoogleSheetsService.php`

**Responsibility:** Manages all interactions with Google Sheets API.

**Configuration:**
- Reads credentials from `config/services.php`
- Uses Service Account authentication
- Requires `GOOGLE_SERVICE_ACCOUNT_PATH` environment variable

**Key Methods:**

**`initializeGoogleSheetsClient(): Sheets`**
- Creates authenticated Google Sheets client
- Sets application name and scopes
- Loads service account credentials

**`getSheetMetadata(): array`**
- Returns: `['title' => string, 'row_count' => int]`
- Retrieves first sheet properties

**`getHeaderRow(): array`**
- Fetches row 1 (A1:ZZ1)
- Returns array of column headers

**`validateRequiredColumns(array $headers): array`**
- Checks for "Date" and "Visitors" columns
- Checks for optional "Moving Average" column
- Returns: `['date' => int, 'visitors' => int, 'moving_average' => int|false]`
- Throws `RuntimeException` if required columns missing

**`ensureMovingAverageColumn(array $headers): array`**
- Returns existing column index if present
- Creates new column at end if missing
- Returns: `['index' => int, 'created' => bool]`

**`findResumePoint(int $columnIndex, int $totalRows): int`**
- Scans Moving Average column for last filled row
- Returns row number to resume from
- Returns 1 if column is empty (start from beginning)

**`readBatch(array $columnIndices, int $startRow, int $windowSize): array`**
- Reads 1000 rows starting from `$startRow`
- Includes padding rows for sliding window context
- Returns array of `['date' => string, 'visitors' => mixed, 'is_padding' => bool]`

**`writeBatch(int $columnIndex, int $startRow, array $values): void`**
- Writes moving average values to column
- Uses batch update API
- Writes in single API call for efficiency

**`getColumnLetter(int $index): string`**
- Converts numeric index to Excel column letter (0='A', 25='Z', 26='AA')

#### MovingAverageCalculatorService

**File:** `app/Services/MovingAverageCalculatorService.php`

**Responsibility:** Pure calculation logic for moving averages.

**Key Methods:**

**`calculateForBatch(array $visitorData, int $windowSize, int $startIndex): array`**
- Primary calculation method
- For rows 0 to `windowSize-2`: Uses cumulative average
- From row `windowSize-1` onwards: Uses sliding window average
- Returns array of floats rounded to 2 decimal places

**`calculateCumulativeAverage(array $data, int $currentIndex): float`**
- Calculates average of all values from index 0 to `currentIndex`
- Used for first `windowSize-1` rows

**`calculateSlidingWindowAverage(array $data, int $currentIndex, int $windowSize): float`**
- Calculates average of last `windowSize` values
- Uses window from `currentIndex - windowSize + 1` to `currentIndex`

**`normalizeVisitorValue(mixed $value): float`**
- Converts numeric strings to floats
- Returns 0.0 for non-numeric values (null, empty, invalid)

**`prepareDataForCalculation(array $rowsData, int $windowSize): array`**
- Helper method for converting row data to visitor values
- Calls `calculateForBatch` with extracted visitor data

## Batch Processing Architecture

### Why Batch Processing?

Large Google Sheets can contain hundreds of thousands of rows. Loading all data into memory would:
- Exhaust PHP memory limits
- Cause slow response times
- Risk timeout failures

### Batch Processing Strategy

**Batch Size:** 1000 rows per iteration

**Process Flow:**
```
Batch 1: Rows 2-1001
         ↓ Read (with padding)
         ↓ Calculate
         ↓ Write
Batch 2: Rows 1002-2001
         ↓ Read (with padding)
         ↓ Calculate
         ↓ Write
...continues until all rows processed
```

**Padding Mechanism:**

To calculate moving averages correctly, each batch needs context from previous rows:

Example with 7-day window:
```
Batch starting at row 100:
- Reads rows 94-99 (padding, not written)
- Reads rows 100-1099 (actual batch, written)
- Uses rows 94-99 for calculating moving average of row 100
```

### Resumability

**Problem:** If batch 5 fails, we don't want to reprocess batches 1-4.

**Solution:** Resume point detection
1. Before processing, scan "Moving Average" column
2. Find last row with filled value
3. Start processing from next empty row
4. Batch 1-4 already have values → skipped
5. Batch 5 empty → resumes here

**Implementation:** `findResumePoint()` method

## Error Handling

### Retry Strategy

Jobs automatically retry on failure:
- **Attempts:** 3 tries total
- **Backoff:** Laravel default exponential backoff
- **Queue Connection:** Sync (immediate) or Database (async)

### Validation Errors

**Missing Columns:**
```php
RuntimeException: "Required column 'Date' not found in spreadsheet"
RuntimeException: "Required column 'Visitors' not found in spreadsheet"
```

**Invalid Dates:**
```php
RuntimeException: "Invalid date format in row 5: 2024-13-45"
```

**Supported Date Formats (12 total):**

Zero-padded formats:
- `Y-m-d` (2024-01-15)
- `m/d/Y` (01/15/2024)
- `d/m/Y` (15/01/2024)
- `Y/m/d` (2024/01/15)
- `d-m-Y` (15-01-2024)
- `m-d-Y` (01-15-2024)

Non-zero-padded formats:
- `Y-n-j` (2024-1-15)
- `n/j/Y` (1/15/2024)
- `j/n/Y` (15/1/2024)
- `Y/n/j` (2024/1/15)
- `j-n-Y` (15-1-2024)
- `n-j-Y` (1-15-2024)

### API Errors

**Sheet Not Found:**
```php
RuntimeException: "Failed to retrieve sheet metadata: ..."
```

**Permission Denied:**
Service account must have edit access to spreadsheet.

## Logging Strategy

All operations logged with job ID for traceability:

```
[Job: 550e8400-e29b-41d4-a716-446655440000] Starting moving average computation
[Job: 550e8400-e29b-41d4-a716-446655440000] Retrieved header row
[Job: 550e8400-e29b-41d4-a716-446655440000] Validated required columns
[Job: 550e8400-e29b-41d4-a716-446655440000] Processing batch starting at row 2
[Job: 550e8400-e29b-41d4-a716-446655440000] Read batch (start: 2, end: 1001)
[Job: 550e8400-e29b-41d4-a716-446655440000] Wrote batch (start: 2, end: 1001)
```

**Log Locations:**
- Default: `storage/logs/laravel.log`
- Real-time: `php artisan pail`

## Configuration

### Environment Variables

**Required:**
```env
GOOGLE_SERVICE_ACCOUNT_PATH=/path/to/service-account.json
```

**Optional:**
```env
GOOGLE_APPLICATION_NAME="Laravel Moving Average Calculator"
QUEUE_CONNECTION=sync
```

### Google Service Account Setup

1. Create service account in Google Cloud Console
2. Download JSON key file
3. Share spreadsheet with service account email
4. Grant "Editor" permissions
5. Set `GOOGLE_SERVICE_ACCOUNT_PATH` to JSON file path

### Queue Configuration

**Sync (Default):**
- Jobs execute immediately
- Blocks until complete
- Good for testing

**Database:**
- Jobs queued in database
- Requires `php artisan queue:work` running
- Recommended for production
- Change `.env`: `QUEUE_CONNECTION=database`

## Testing

### Test Structure

```
tests/
├── Unit/
│   ├── MovingAverageCalculatorServiceTest.php  (13 tests)
│   ├── GoogleSheetsServiceTest.php             (7 tests)
│   └── ComputeMovingAverageTest.php            (6 tests)
└── Feature/
    └── ComputeMovingAverageCommandTest.php     (6 tests)
```

### Running Tests

```bash
php artisan test                                    # All tests
php artisan test --filter MovingAverageCalculator  # Specific test
php artisan test tests/Unit                        # Unit tests only
```

### Test Coverage

**MovingAverageCalculatorService:**
- Cumulative average calculation (first 6 rows)
- Sliding window average calculation (row 7+)
- Non-numeric value handling (null, invalid strings)
- Zero value handling
- Different window sizes (3, 7, 14)
- Large batch processing (1000 rows)

**GoogleSheetsService:**
- Column letter conversion (A-Z, AA-ZZ)
- Required column validation
- Missing column error handling
- Moving Average column creation

**ComputeMovingAverage Job:**
- Job property configuration
- UUID generation
- Successful execution flow
- Exception handling
- Date validation

**ComputeMovingAverageCommand:**
- Default window size (7)
- Custom window sizes
- Invalid window validation
- Required argument validation

## Performance Considerations

### Memory Usage

- **Batch Size:** 1000 rows ≈ 50KB memory
- **Sliding Window:** Max 7-365 values in memory
- **Large Sheets:** 100,000 rows = 100 batches, memory stays constant

### API Call Optimization

**Batch Updates:** Single API call per 1000 rows instead of 1000 individual calls

**Read Operations:**
- `batchGet()` for reading multiple columns simultaneously
- Reduces API calls by 50%

**Write Operations:**
- `update()` with range for batch writes
- 1 API call per batch vs 1000 per batch

### Time Estimates

**Sheet Size vs Processing Time:**
- 1,000 rows: ~5-10 seconds
- 10,000 rows: ~30-60 seconds
- 100,000 rows: ~5-10 minutes

**Bottlenecks:**
- Network latency to Google Sheets API
- API rate limits (100 requests per 100 seconds per user)
- Batch size can be tuned in `GoogleSheetsService::BATCH_SIZE`

## Troubleshooting

### Common Issues

**1. "Service account credentials not found"**
- Check `GOOGLE_SERVICE_ACCOUNT_PATH` is correct
- Verify file exists and is readable
- Use absolute path

**2. "Permission denied"**
- Share spreadsheet with service account email
- Grant "Editor" role
- Check spreadsheet ID is correct

**3. "Invalid date format"**
- Ensure dates in sheet match supported formats
- Check for typos or malformed dates
- Validation happens on first 10 rows

**4. Job stuck in queue**
- For database queue: Ensure `php artisan queue:work` is running
- Check `jobs` table for pending jobs
- View failed jobs: `php artisan queue:failed`

**5. Memory exhaustion**
- Reduce `BATCH_SIZE` constant in `GoogleSheetsService`
- Check PHP `memory_limit` setting
- Increase with `php -d memory_limit=512M artisan ...`

## Extension Points

### Adding New Calculation Methods

Extend `MovingAverageCalculatorService` with additional methods:
- Exponential moving average (EMA)
- Weighted moving average (WMA)
- Custom aggregations

### Supporting Additional Date Formats

Add formats to `SUPPORTED_DATE_FORMATS` constant in `ComputeMovingAverage`:
```php
private const SUPPORTED_DATE_FORMATS = [
    'Y-m-d',
    'Y-n-j',
    'm/d/Y',
    'n/j/Y',
    // ... existing formats
    'Your-Custom-Format',  // Add your new format here
];
```

The `isValidDate()` method automatically uses all formats from this constant with Laravel's `date_format` validation rule.

### Custom Column Names

Modify `validateRequiredColumns()` to accept configurable column names:
```php
$dateColumn = env('DATE_COLUMN_NAME', 'Date');
$visitorsColumn = env('VISITORS_COLUMN_NAME', 'Visitors');
```

### Multiple Sheets Per Spreadsheet

Add sheet selection parameter:
```php
public function __construct(
    string $spreadsheetId,
    string $sheetName,
    int $windowSize = 7
)
```

## Security Considerations

### Service Account Permissions

- Grant minimum required permissions (Edit on specific sheet)
- Do not use personal Google accounts
- Rotate service account keys periodically
- Never commit JSON key files to version control

### Environment File Protection

```bash
# .gitignore
.env
*.json  # Service account keys
```

### Input Validation

- Spreadsheet ID validated by Google API
- Window size validated (must be ≥ 1)
- Date formats validated before processing
- Visitor values normalized (non-numeric → 0)

## Deployment Checklist

1. ✅ Install dependencies: `composer install`
2. ✅ Copy environment file: `cp .env.example .env`
3. ✅ Generate app key: `php artisan key:generate`
4. ✅ Create Google service account
5. ✅ Download service account JSON key
6. ✅ Set `GOOGLE_SERVICE_ACCOUNT_PATH` in `.env`
7. ✅ Share spreadsheet with service account email
8. ✅ Run migrations: `php artisan migrate`
9. ✅ Run tests: `php artisan test`
10. ✅ For database queue: Start worker `php artisan queue:work`
11. ✅ Test command: `php artisan moving-average:compute {sheet_id}`
