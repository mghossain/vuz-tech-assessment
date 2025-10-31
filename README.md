# Moving Average Calculator for Google Sheets

A Laravel application that calculates moving averages for website visitor data stored in Google Sheets using batch processing for scalability and fault tolerance.

## Quick Start

### Installation
1. ✅ Install dependencies: `composer install`
2. ✅ Copy environment file: `cp .env.example .env`
3. ✅ Generate app key: `php artisan key:generate`
4. ✅ Create Google service account
5. ✅ Download service account JSON key
6. ✅ Set `GOOGLE_SERVICE_ACCOUNT_PATH` in `.env`
7. ✅ Share spreadsheet with service account email
8. ✅ Create DB
9. ✅ Run migrations: `php artisan migrate`
10. ✅ Run tests: `php artisan test`
11. ✅ For database queue: Start worker `php artisan queue:work`

### Commands
```bash
# Calculate moving averages (default 7-day window)
php artisan moving-average:compute {spreadsheet_id}

# Or with custom window size
php artisan moving-average:compute {spreadsheet_id} --window=30
```

## Documentation

This project has comprehensive documentation for different audiences:

### 📊 For Business Users & Product Managers
**→ [Business Documentation](docs/BUSINESS.md)**

Read this if you want to understand:
- What the application does and why it's useful
- Real-world use cases (Marketing, E-commerce, SaaS)
- How to use the application (step-by-step guide)
- How moving averages work and when to use them
- How to schedule automated calculations

### 🔧 For Developers & Technical Teams
**→ [Technical Documentation](docs/TECHNICAL.md)**

Read this if you want to understand:
- System architecture and design decisions
- Complete API reference for all components
- Batch processing strategy and resumability
- Error handling and troubleshooting
- Performance optimization details
- How to extend and customize the application

## Requirements

- PHP 8.2+
- Composer
- Google Cloud Service Account with Google Sheets API access
- Laravel 12.0

## Key Features

- ✅ Batch processing (handles sheets with 100,000+ rows)
- ✅ Resumable on failure (continues from last processed row)
- ✅ Configurable window size (3-day, 7-day, 30-day, etc.)
- ✅ Automatic retry with exponential backoff
- ✅ Support for 12 date formats
- ✅ Comprehensive error handling and logging
- ✅ 32 passing tests (100% coverage of core logic)

## Testing

```bash
# Run all tests
php artisan test

# Run specific test suite
php artisan test tests/Unit
php artisan test tests/Feature
```

## License

This project is built with [Laravel](https://laravel.com), which is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
