# Restaurant QR menu and ordering

**Live demo:** https://restaurant.mishradigitalsolutions.com (staff sign-in: `staff@saffron.demo` / `saffron-demo`). The demo uses fictional data and resets every night.

A reusable, single-location dine-in template based on the official Laravel 13 React starter kit. It uses Inertia 3, React 19, TypeScript, Tailwind CSS 4, and SQLite by default.

Guests scan a table-specific QR code, browse or search the menu, and place an order with an optional kitchen note. They can also call their server or ask for the bill. The receipt follows the order through service. Guests pay their server at the table.

Staff get:

- **Orders** (`/staff`): today's orders, revenue and best sellers, tables waiting for service, the order list, and table QR codes.
- **Kitchen** (`/staff/kitchen`): a full-screen, large-text view of orders still to make, oldest first. Orders waiting 15 minutes or more are highlighted.
- **Menu** (`/staff/menu`): add, edit and delete dishes, upload photos, and mark dishes sold out. Changes show on guests' phones straight away.
- A chime and a "(2) New" tab title when orders or table requests arrive. Select **Sound off** once on each device to turn the sound on, because browsers only allow sound after a tap.

## Quick start

Requirements for the included lockfiles are PHP 8.4.1 or newer, Composer 2, Node.js 22.20 or newer, and PHP's PDO SQLite extension for the default database.

```sh
composer install
php -r "file_exists('.env') || copy('.env.example', '.env');"
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan key:generate
php artisan migrate
npm ci
npm run build
php artisan restaurant:demo
php artisan serve
```

Visit http://localhost:8000 to browse. Open one of the printed demo table links to place a sample order.

### Staff access

Public sign-up is turned off. Create each staff account from the command line:

```sh
php artisan restaurant:staff person@example.com
```

The command asks for a name and password, then the person signs in at `/login` and lands on `/staff`. Running it for an existing account gives that account staff access.

## Make it yours

- Change the restaurant name, currency, locale and time zone with `RESTAURANT_NAME`, `RESTAURANT_CURRENCY`, `RESTAURANT_LOCALE` and `RESTAURANT_TIMEZONE` in `.env`. Use an ISO 4217 currency code, a locale such as `en-US`, and a time zone such as `Asia/Kolkata`. The time zone decides when "today" starts in the daily summary.
- Edit dishes, prices, photos and sold-out status at `/staff/menu`. The dishes in `config/restaurant.php` are only a starter menu, copied into the database the first time migrations run. Existing orders keep a snapshot of their original dish names, prices, and currency.
- Change menu categories, the hero text and photo in `config/restaurant.php`, and the palette in `resources/css/restaurant.css`.
- Uploaded dish photos are saved in `public/menu/uploads`. Keep that folder when you redeploy.

## Going live

1. **Host it with HTTPS.** Use a PHP 8.4+ server with its document root set to `public/`.
2. **Use production settings.** Copy `.env.production.example` to `.env` on the server, set `APP_URL` to the HTTPS address guests will open, and run `php artisan key:generate`. It already sets `APP_ENV=production`, `APP_DEBUG=false` and secure cookies.
3. **Install and build:**
    ```sh
    composer install --no-dev --optimize-autoloader
    php artisan migrate --force
    npm ci && npm run build
    php artisan optimize
    ```
4. **Turn on daily backups.** `php artisan restaurant:backup` saves a copy of the SQLite database to `storage/app/backups` and keeps the newest 14 (`RESTAURANT_BACKUPS_TO_KEEP`). The scheduler runs it every day at 03:00 restaurant time once this cron entry is added on the server:
    ```
    * * * * * cd /path/to/restaurant-qr && php artisan schedule:run >> /dev/null 2>&1
    ```
    Copy the backups off the server now and then, for example with your host's file backups.
5. **Print QR codes last.** Create your tables at `/staff` while signed in at the real HTTPS address. Codes made on `localhost` don't work on phones. If a code is lost or photographed, select **New link** next to the table and print the new code.

## Checks

```sh
npm run types:check
npm run check
php artisan test
```

Built from [Laravel's official React starter kit](https://github.com/laravel/react-starter-kit/tree/50a9f6c). The included Saffron & Stone branding, catalog, and generated dish photography are demo content.
