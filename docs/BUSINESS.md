# Business Documentation

## Overview

The Moving Average Calculator is a Laravel-based application that automatically calculates moving averages for website visitor data stored in Google Sheets. It helps organizations analyze traffic trends over time by computing rolling averages that smooth out daily fluctuations.

## What Problem Does It Solve?

### Business Challenge

Website analytics teams often need to:
- **Identify traffic trends** beyond daily noise
- **Smooth out weekend/holiday dips** in visitor numbers
- **Create dashboards** showing meaningful patterns
- **Forecast future traffic** based on historical patterns
- **Report to stakeholders** with clear visualizations

Raw daily visitor counts can be erratic, making it hard to spot genuine trends. Moving averages provide a clearer signal by averaging recent days together.

### Solution

This application:
1. Reads visitor data from your existing Google Sheets
2. Calculates moving averages automatically
3. Writes results back to the same spreadsheet
4. Handles large datasets efficiently (thousands of rows)
5. Resumes processing if interrupted

## Key Features

### Automated Calculation

No manual Excel formulas required. The application:
- Processes all historical data
- Updates moving averages in bulk
- Can be scheduled to run daily/weekly

### Flexible Window Sizes

Choose the averaging period that fits your needs:
- **7-day average** (default): Weekly trends, smooths weekday/weekend variation
- **14-day average**: Bi-weekly patterns
- **30-day average**: Monthly trends
- **Custom windows**: Any number of days (3, 10, 60, 90, etc.)

### Intelligent Handling of Initial Rows

For the first few days where a full window isn't available:
- Row 1: Average of 1 day
- Row 2: Average of 2 days
- Row 3: Average of 3 days
- ...
- Row 7+: Full 7-day moving average

This ensures every row has a meaningful value instead of showing "N/A" for the first week.

### Resilient Processing

If the job fails partway through (network issues, API limits):
- Automatically retries up to 3 times
- Resumes from where it left off
- Doesn't duplicate work already completed

### Large Dataset Support

Designed to handle sheets with:
- **1,000 rows**: Processes in seconds
- **10,000 rows**: Processes in under a minute
- **100,000+ rows**: Processes in batches without memory issues

## Use Cases

### Marketing Analytics

**Scenario:** Marketing team tracks campaign effectiveness via website traffic.

**Problem:** Daily spikes from email blasts obscure underlying trends.

**Solution:** 7-day moving average shows sustained impact vs one-time spikes.

**Example:**
```
Date       | Visitors | 7-Day MA
-----------|----------|----------
2024-01-01 | 100      | 100
2024-01-02 | 150      | 125
2024-01-03 | 200      | 150
...
2024-01-10 | 5000     | 890  ← Email campaign spike
2024-01-11 | 300      | 950
2024-01-12 | 350      | 1100
2024-01-17 | 400      | 657  ← True sustained increase visible
```

### E-commerce Performance

**Scenario:** Online store monitors daily traffic to forecast inventory needs.

**Problem:** Weekend traffic differs from weekdays, complicating predictions.

**Solution:** 7-day moving average balances weekday/weekend patterns.

**Business Value:** Better inventory planning reduces stockouts and overstock.

### Content Performance

**Scenario:** Media site publishes daily and tracks reader engagement.

**Problem:** Viral articles create temporary spikes that skew analysis.

**Solution:** 30-day moving average reveals genuine growth vs viral noise.

**Business Value:** Editorial team focuses on sustainable content strategies.

### SaaS Metrics

**Scenario:** SaaS company tracks free trial signups.

**Problem:** Month-end campaigns cause irregular patterns.

**Solution:** 14-day moving average smooths campaign cycles.

**Business Value:** CFO sees true growth rate for investor reporting.

## How to Use

### Prerequisites

1. **Google Spreadsheet** with visitor data
2. **Required Columns:**
   - "Date": Date of the measurement
   - "Visitors": Number of visitors that day
3. **Google Service Account** with edit access to the spreadsheet

### Step 1: Prepare Your Spreadsheet

Ensure your sheet has this structure:

| Date       | Visitors | Other Data (optional) |
|------------|----------|-----------------------|
| 2024-01-01 | 100      | Campaign A            |
| 2024-01-02 | 150      | Campaign A            |
| 2024-01-03 | 200      | Campaign B            |

**Important:**
- Dates must be in chronological order (oldest to newest)
- "Date" and "Visitors" columns are required
- Column order doesn't matter
- Additional columns won't affect processing

### Step 2: Share Spreadsheet with Service Account

1. Get your service account email (looks like: `project-name@project-id.iam.gserviceaccount.com`)
2. Open your Google Sheet
3. Click "Share"
4. Add service account email
5. Grant "Editor" permissions

### Step 3: Find Your Spreadsheet ID

From your sheet URL:
```
https://docs.google.com/spreadsheets/d/1a2b3c4d5e6f7g8h9i0j/edit
                                       ^^^^^^^^^^^^^^^^^
                                       This is your ID
```

### Step 4: Run the Command

**Default (7-day moving average):**
```bash
php artisan moving-average:compute 1a2b3c4d5e6f7g8h9i0j
```

**Custom window size (e.g., 30-day):**
```bash
php artisan moving-average:compute 1a2b3c4d5e6f7g8h9i0j --window=30
```

### Step 5: Check Results

The application will:
1. Add a "Moving Average" column to your sheet (if it doesn't exist)
2. Fill it with calculated values
3. Log progress to console and log files

**Your sheet after processing:**

| Date       | Visitors | Other Data | Moving Average |
|------------|----------|------------|----------------|
| 2024-01-01 | 100      | Campaign A | 100.00         |
| 2024-01-02 | 150      | Campaign A | 125.00         |
| 2024-01-03 | 200      | Campaign B | 150.00         |
| 2024-01-04 | 180      | Campaign B | 157.50         |
| ...        | ...      | ...        | ...            |
| 2024-01-07 | 220      | Campaign C | 171.43         |
| 2024-01-08 | 240      | Campaign C | 184.29         |

## Understanding Moving Averages

### What is a Moving Average?

A moving average smooths data by averaging values over a sliding window of time.

**Example with 3-day window:**
```
Day 1: 100 visitors → MA = 100 (only 1 day available)
Day 2: 150 visitors → MA = 125 (average of 100, 150)
Day 3: 200 visitors → MA = 150 (average of 100, 150, 200)
Day 4: 180 visitors → MA = 176.67 (average of 150, 200, 180)
Day 5: 220 visitors → MA = 200 (average of 200, 180, 220)
```

Notice how the window "moves" forward each day.

### Why Use Moving Averages?

**Removes Noise:** Daily fluctuations are averaged out
**Reveals Trends:** Underlying patterns become visible
**Forecasting:** Smoother data improves predictions
**Benchmarking:** Compare current performance to average

### Choosing the Right Window Size

| Window Size | Use Case | Pros | Cons |
|-------------|----------|------|------|
| 3-7 days | Short-term trends, responsive to changes | Quick to show changes | More volatile |
| 7-14 days | Weekly patterns, balanced view | Good for most businesses | Standard lag |
| 30+ days | Long-term trends, strategic planning | Very smooth, clear direction | Slow to respond to changes |

**General Rule:** Longer windows = smoother curves but slower response to changes.

## Data Requirements

### Minimum Requirements

- At least 1 row of data (Date + Visitors)
- Dates in recognizable format
- Visitor counts as numbers (or will be treated as 0)

### Supported Date Formats

The application automatically recognizes:
- `2024-01-15` (ISO format)
- `01/15/2024` (US format)
- `15/01/2024` (European format)
- `2024/01/15`
- `15-01-2024`
- `01-15-2024`

### Data Quality Tips

**Best Practices:**
1. **Consistent dates:** Use same format throughout
2. **No gaps:** Every day should have an entry (use 0 for no data)
3. **Chronological order:** Oldest first, newest last
4. **Clean visitor counts:** Numbers only, no commas or text

**What If Data Has Issues?**
- **Missing visitor count:** Treated as 0
- **Invalid date:** Job will fail with clear error message
- **Non-numeric visitors:** Converted to 0 (e.g., "N/A" becomes 0)

## Scheduling & Automation

### Daily Updates

To automatically update moving averages daily:

**1. Use Laravel Scheduler**

Edit `app/Console/Kernel.php`:
```php
protected function schedule(Schedule $schedule)
{
    $schedule->command('moving-average:compute YOUR_SHEET_ID')
             ->daily()
             ->at('02:00');
}
```

**2. Set up Cron Job**
```bash
* * * * * cd /path-to-project && php artisan schedule:run >> /dev/null 2>&1
```

### Weekly/Monthly Updates

```php
$schedule->command('moving-average:compute YOUR_SHEET_ID')
         ->weekly()    // or ->monthly()
         ->mondays()
         ->at('06:00');
```

## Performance & Limitations

### Processing Speed

| Rows | Estimated Time | Memory Usage |
|------|----------------|--------------|
| 100 | < 5 seconds | < 10 MB |
| 1,000 | 5-10 seconds | 50 MB |
| 10,000 | 30-60 seconds | 50 MB |
| 100,000 | 5-10 minutes | 50 MB |

**Note:** Times vary based on network speed and Google API latency.

### Google Sheets API Limits

- **Quota:** 100 requests per 100 seconds per user
- **Batch size:** 1000 rows per request
- **Max cells:** Application handles sheets with millions of cells

**If you hit limits:**
- Job will retry automatically
- Reduce batch size in technical settings
- Wait for quota reset (100 seconds)

### Best Practices

**For Large Datasets (50,000+ rows):**
- Run during off-peak hours
- Use database queue instead of sync
- Monitor logs for progress

**For Multiple Sheets:**
- Run commands sequentially to avoid API limits
- Consider separate service accounts for different sheets

## Troubleshooting

### Common Issues

**Problem:** "Required column 'Date' not found"
**Solution:** Ensure your sheet has a column header exactly named "Date"

**Problem:** "Required column 'Visitors' not found"
**Solution:** Ensure your sheet has a column header exactly named "Visitors"

**Problem:** "Permission denied"
**Solution:**
- Share sheet with service account email
- Grant "Editor" permissions (not just "Viewer")

**Problem:** "Invalid date format in row X"
**Solution:**
- Check date in that row
- Ensure it matches supported formats
- Fix typos or formatting issues

**Problem:** Command hangs or times out
**Solution:**
- Check network connection
- Verify service account JSON path is correct
- For very large sheets, use database queue

### Getting Help

**Check Logs:**
```bash
tail -f storage/logs/laravel.log
```

**Or use real-time log viewer:**
```bash
php artisan pail
```

**Look for lines with your job ID:**
```
[Job: 550e8400-...] Starting moving average computation
[Job: 550e8400-...] Processing batch starting at row 2
```

## Cost Considerations

### Google Sheets API

- **Free tier:** Sufficient for most use cases
- **Quota:** 100 requests per 100 seconds
- **Billing:** Only charged if exceeding generous free limits

### Infrastructure

- **Server resources:** Minimal (50-100MB memory)
- **Processing time:** Pay only for execution duration
- **Storage:** Google Sheets storage (free up to 15GB per account)

### Cost Optimization

- **Batch processing:** Reduces API calls
- **Resume capability:** Avoid reprocessing on failures
- **Scheduled runs:** Process during off-peak hours

## Security & Privacy

### Data Handling

- **No data stored:** Application reads, calculates, writes back
- **No local copies:** Data remains in your Google Sheet
- **Secure connection:** HTTPS to Google APIs
- **Service account:** No human access to credentials in runtime

### Access Control

- **Service account only:** No personal Google accounts used
- **Minimum permissions:** Service account needs only "Editor" on specific sheet
- **Key rotation:** Rotate service account keys periodically

### Compliance

- **GDPR:** No visitor PII required (only aggregate counts)
- **Data residency:** Data stays in Google's infrastructure
- **Audit trail:** All operations logged with job IDs

## Future Enhancements

### Potential Features

- Multiple sheets in single spreadsheet
- Weighted moving averages
- Exponential moving averages
- Slack/email notifications on completion
- Web dashboard for monitoring jobs
- Support for multiple data columns (pageviews, conversions, etc.)

### Feedback

For feature requests or issues, contact your development team with:
- Spreadsheet ID (if applicable)
- Error messages from logs
- Expected vs actual behavior
