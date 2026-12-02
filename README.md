# Restaurant QR menu and ordering

A reusable, single-location dine-in template based on the official Laravel 13 React starter kit. It uses Inertia 3, React 19, TypeScript, Tailwind CSS 4, and SQLite by default.

Guests scan a table-specific QR code, browse or search the menu, and place an order with an optional kitchen note. The receipt follows the order through service. Staff create tables, download QR codes, and prepare, serve, or cancel orders. Guests pay their server at the table.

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

1. Create an account at `/register`.
2. Run `php artisan restaurant:staff person@example.com` for an account whose owner you have verified.
3. Sign in and visit `/staff` to manage orders and tables. Select **QR code** next to a table to download its PNG.

Public registration never grants staff access. The grant command marks the verified staff account's email as verified so a local mail server is unnecessary.

## Make it yours

- Change the restaurant name, currency, and locale with `RESTAURANT_NAME`, `RESTAURANT_CURRENCY`, and `RESTAURANT_LOCALE` in `.env`. Use an ISO 4217 currency code and a locale such as `en-US`.
- Edit `config/restaurant.php` for descriptions, categories, dishes, dietary tags, and prices. Use stable item IDs and store prices in hundredths of the configured currency. Existing orders keep a snapshot of their original dish names, prices, and currency.
- Place your food photography in `public/menu` and update item paths in the menu configuration. Update the hero text and photo in the restaurant configuration and the palette in `resources/css/restaurant.css`.
- Create your real tables from `/staff`. Set `APP_URL` to the HTTPS address guests will use and access the staff dashboard at that address before printing codes. A phone cannot use a QR code pointing to the computer's localhost.
- Host on a PHP-capable server with its document root set to `public/`. Set `APP_DEBUG=false`, configure your production database, run migrations, compile assets, and keep the database backed up.

## Checks

```sh
npm run types:check
php artisan test
```

Built from [Laravel's official React starter kit](https://github.com/laravel/react-starter-kit/tree/50a9f6c). The included Saffron & Stone branding, catalog, and generated dish photography are demo content.
