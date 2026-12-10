# My Stock Project

A Laravel 8 web application for importing stock-screening data, browsing filtered stock lists, maintaining a watch list, and generating AI-assisted stock research reports.

## Features

- Import CSV data into an existing database table or create a new table from a CSV file.
- Browse stock tables, filter records by date, sort columns, and combine duplicate symbols.
- Open **Investment Stock** from the sidebar to fetch stocks above EMA and browse the result by expandable EMA group.
- Use **Add** on an Investment Stock row to create a trading journal entry with the stock symbol, today's date, current price as the entry price, and the EMA name as the entry reason.
- Show a blinking Buy alert for qualifying stocks with sustained presence, high volume, and a positive average change.
- Add individual stocks to the watch list from the Stock List page.
- Sync the latest NSE indicator values from a local stock service, including current price, 9 EMA, 21 EMA, and 30-week EMA.
- Apply a stock-list filter to sync matching rows to the watch list. Existing symbols are updated instead of duplicated.
- View volume-based watch-list summaries for today, this week, this month, two weeks, the current quarter, the last six months, and this year.
- Generate an OpenAI-powered company scorecard report using current web-search results.
- Manage users through the standard Laravel resource routes.
- Create, view, edit, and delete Knowledge Center entries with a PMS ID, long-form messages, and multiple images.
- Maintain user-linked accounts and reusable investment-type master records.
- Create, view, edit, and delete portfolio entries for stocks, mutual funds, PF, FD, PPF, SSC, and other investment types.

## Technology

- PHP 7.3+ or PHP 8.x
- Laravel 8
- MySQL-compatible database
- Blade templates with Laravel Mix assets
- OpenAI Responses API for reports (optional)
- Local stock indicator service at `http://127.0.0.1:8001` for watch-list syncing

## Setup

1. Install PHP dependencies:

   ```bash
   composer install
   ```

2. Create and configure the environment file:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

   Set the database values in `.env`, for example:

   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=my_stock_project
   DB_USERNAME=your_database_user
   DB_PASSWORD=your_database_password
   ```

3. Create the database and run migrations:

   ```bash
   php artisan migrate
   ```

4. Install and build frontend assets:

   ```bash
   npm install
   npm run dev
   ```

5. Start the application:

   ```bash
   php artisan serve
   ```

   Open `http://127.0.0.1:8000` in a browser.

## Portfolio management

The **Portfolio** section in the sidebar contains three CRUD pages:

- **Accounts** (`/accounts`): associate account names and optional account numbers with a user, and set the account status.
- **Investment Types** (`/investment-types`): maintain types such as Mutual Fund, PF, FD, Stock, PPF, or SSC.
- **Portfolio** (`/portfolio`): record an investment under an account and investment type, including symbol, quantity, prices, total investment, P/L, and status.

Create users, accounts, and investment types before adding portfolio entries. Each account belongs to one user, and each portfolio row belongs to one account and one investment type. A user can have multiple accounts; an account and an investment type can each be referenced by many portfolio rows. Deleting an account also deletes its portfolio rows. An investment type cannot be deleted while portfolio rows still reference it.

The migration `2026_10_08_000000_create_portfolio_master_tables.php` creates:

| Table | Main columns |
| --- | --- |
| `account_master` | `user_id`, `acc_name`, `acc_number`, `status` |
| `investment_type_master` | `name`, `status` |
| `portfolio` | `account_master_id`, `investment_type_master_id`, `symbol`, `qty`, `investement_price`, `current_price`, `total_investment`, `total_PL`, `status` |

All three tables include `id`, `created_at`, and `updated_at`. Status is stored as enum values `0` (inactive) and `1` (active). Account records include `user_id` so portfolio data remains associated with its owner.

## Knowledge Center

Use **Knowledge Center** in the sidebar (`/knowledge-center`) to create, view, edit, and delete reference entries. Each entry contains a name, type, optional PMS ID, and three optional long-text messages.

Multiple images can be uploaded for an entry. Image files are stored on Laravel's `public` filesystem disk under `knowledge-center/`; the `images` column stores their paths as a comma-separated string. Configure public image access with:

```bash
php artisan storage:link
```

When editing an entry, uploading new images replaces the existing images and deletes their files from storage. If no new images are uploaded, existing images remain unless individually selected for removal. Deleting an entry also deletes its stored image files.

The migrations `2026_10_09_000000_create_knowledge_center_table.php` and `2026_10_09_180000_add_images_and_pms_id_to_knowledge_center_table.php` create and extend the table:

| Table | Main columns |
| --- | --- |
| `knowledge_center` | `name`, `type`, `message1`, `message2`, `message3`, `images`, `PMS_id`, `created_date`, `updated_date` |

The message fields use long-text storage. `images` and `PMS_id` are nullable. Run `php artisan migrate` to apply these migrations.

## Watch-list database requirements

The application stores watch-list data in the existing `whatch_list` table (the spelling is retained for compatibility with the application code).

The table must include these columns:

| Column | Purpose |
| --- | --- |
| `symbol` | NSE stock symbol |
| `price` | Price supplied by the selected stock-list row |
| `current_price` | Latest price from the sync service |
| `9ema` | 9-period EMA |
| `21ema` | 21-period EMA |
| `30wema` | 30-week EMA |
| `10wema` | 10-week EMA |
| `created_at`, `updated_at` | Laravel timestamps |

The current database already has the `9ema` column. For a fresh database created from the original watch-list migration, add this column before using the watch-list feature:

```sql
ALTER TABLE whatch_list ADD COLUMN `9ema` DECIMAL(15,2) NULL AFTER current_price;
ALTER TABLE whatch_list ADD COLUMN `10wema` DECIMAL(15,2) NULL AFTER `21ema`;
```

## External services

### Stock sync service

Clicking **Sync** in the Add to Watch List modal calls:

```text
GET http://127.0.0.1:8001/api/v1/stocks?symbol={SYMBOL}&exchange=NSE
```

The service must return a JSON object (or a `data`/`result` wrapper) containing current price, 9 EMA, 21 EMA, 10-week EMA, and 30-week EMA. The application accepts common field variants such as `9ema`, `ema_9`, `21ema`, `ema_21`, `ema_10_week`, `10wema`, and `30wema`.

Ensure this service is running before using manual sync or **Apply Filter** watch-list syncing.

### OpenAI reports

The Report page requires an OpenAI API key. Add it to `.env`:

```dotenv
OPENAI_API_KEY=your_api_key
OPENAI_MODEL=gpt-5.6-terra
```

The report request uses the OpenAI Responses API with web search to produce an educational company scorecard. It is not personalized financial advice.

## Main pages and routes

| Page | Method and URI | Name |
| --- | --- | --- |
| Dashboard | `GET /` | — |
| Users | Resource `/users` | `users.*` |
| CSV Import | `GET/POST /csv-import` | `csv.import.*` |
| Stock List | `GET /stock-list` | `stock.list.index` |
| Add to Watch List | `POST /stock-list/watch-list` | `stock.list.watch-list.store` |
| Fetch stock indicators | `GET /stock-list/sync` | `stock.list.sync` |
| Watch List | `GET /watch-list` | `watch.list.index` |
| Reports | `GET /report`, `POST /report/generate` | `report.*` |
| Trading Journal | `GET/POST /trading-journals` | `trading-journals.*` |
| Knowledge Center | Resource `/knowledge-center` (except `show`) | `knowledge-center.*` |
| Accounts | Resource `/accounts` | `accounts.*` |
| Investment Types | Resource `/investment-types` | `investment-types.*` |
| Portfolio | Resource `/portfolio` | `portfolio.*` |

## CSV import notes

- The first CSV row is used as the column header row.
- When creating a new table, the importer normalizes names and infers basic column types.
- Imported records receive the current date/time in `created_at`; a `created_at` value in the CSV is ignored.
- CSVs used by stock-list features should include a `symbol` column. `price`, `close`, `volume`, and `created_at` are used when available.
- The importer uses MySQL table discovery (`SHOW TABLES`), so a MySQL-compatible connection is required.

## Buy alert criteria

The Stock List page displays a **Buy alert** beside a stock when all of the following conditions are met:

- The stock appears in the selected table on at least four consecutive calendar days, including the selected date (or the latest available date when no date is selected).
- Its total volume on that date is greater than `65,000`.
- The average of its historical `chang` values in that table is greater than zero.

For this feature, the source table must contain `symbol`, `volume`, `chang`, and `created_at` columns. Rows with a non-numeric `chang` value are excluded from the average.

## Tests

Run the automated test suite with:

```bash
php artisan test
```

## Useful development commands

```bash
php artisan route:list
php artisan config:clear
php artisan cache:clear
npm run watch
```

## License

This project follows the MIT license declared by its Laravel foundation.


php artisan serve --host=127.0.0.1 --port=8000
