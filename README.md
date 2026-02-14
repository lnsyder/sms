# SMS Log Processing System

A Symfony CLI application that manages SMS message queuing and sending with timezone-aware delivery windows. Built with Symfony 7.1, PHP 8.5, MySQL 8.0, and Docker.

## Setup

### 1. Clone and start Docker

```bash
git clone https://github.com/lnsyder/sms.git
cd sms
docker compose up -d --build
```

This starts three containers:
- **sms-php** — PHP 8.5-FPM (timezone: Australia/Melbourne)
- **sms-nginx** — Nginx on port `8080`
- **sms-mysql** — MySQL 8.0 on port `3307` (timezone: Australia/Melbourne, charset: utf8mb4)

### 2. Install dependencies

```bash
docker compose exec php composer install
```

### 3. Run database migration

```bash
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
```

This creates the `logs_sms` table with 20 columns and 6 indexes (including covering indexes for query optimization).

## Usage

### Populate test data

Inserts 1,000,000 rows with `status=1` and 50,000 rows with `status=0` into the `logs_sms` table. Truncates existing data first.

```bash
docker compose exec php php bin/console app:populate-random-data
```

### Retrieve messages to send

Fetches up to 5 pending messages (`status=0`, `provider=inhousesms`, `send_after <= NOW()`) where the row's timezone is within the 9 AM - 11 PM local sending window. Retrieved rows are atomically marked as sent (`status=1`, `sent=1`, `sent_at=NOW()`) using `SELECT ... FOR UPDATE SKIP LOCKED`.

```bash
docker compose exec php php bin/console app:get-messages-to-send
```

### Inspect query plan

View the EXPLAIN output without modifying any data:

```bash
docker compose exec php php bin/console app:get-messages-to-send --explain
```

## Running Tests & Static Analysis

```bash
# Unit tests (40 tests, 150 assertions)
docker compose exec php vendor/bin/phpunit

# PHPStan (level max)
docker compose exec php vendor/bin/phpstan analyse --memory-limit=256M

# Psalm
docker compose exec php vendor/bin/psalm

# Code style check
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run

# Code style fix
docker compose exec php vendor/bin/php-cs-fixer fix
```

## Database Connection

From host machine:
- **Host**: `127.0.0.1`
- **Port**: `3307`
- **User**: `root`
- **Password**: `root`
- **Database**: `sms_app`

## Cleanup

```bash
docker compose down -v --rmi all
```
