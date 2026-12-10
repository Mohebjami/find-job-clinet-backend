# mb-backend

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## JWT authentication API

### MySQL with Docker and Kiri

The Compose setup runs Laravel and MySQL 8.4. Set these values in your ignored `.env` file:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=my_project
DB_USERNAME=laravel
DB_PASSWORD=your-random-application-password
MYSQL_ROOT_PASSWORD=your-different-random-root-password
```

The running project has generated passwords in `.env`. For a new setup, generate each password with `openssl rand -hex 32`. The Laravel container connects to `mysql:3306`; PHP commands and database clients on your Mac connect to `127.0.0.1:3307`. The Dockerfile includes the `pdo_mysql` extension. Compose waits for MySQL to accept the application credentials before starting Laravel and running its migrations.

```sh
docker --context kiri compose build --builder kiri-build
docker --context kiri compose up -d
docker --context kiri compose exec app php artisan migrate:status
```

Registering through `/api/v1/auth/register` writes the new user into MySQL's `users` table and the hashed refresh token into `refresh_tokens`. The existing `User::create()` call uses Laravel's configured database connection, so the registration controller needs no database-specific code. Passwords stay hashed.

To inspect the records, open a MySQL shell and query the non-sensitive fields:

```sh
docker --context kiri compose exec mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"'
```

```sql
SELECT id, name, email, created_at FROM users;
```

MySQL stores data in the named `mysql-data` volume, which survives container rebuilds, restarts, and `docker compose down`. The Docker volume names remain `my-project_mysql-data` and `my-project_app-storage` so the renamed project reuses the existing data. `docker compose down -v` removes database volumes and their data. The previous SQLite file remains in `app-storage`; changing the connection does not copy SQLite records into MySQL. The running container's SQLite database had no registered users when MySQL was configured.

### Authentication endpoints

Run `composer install` and `php artisan migrate` before using the API. Create an account through the registration endpoint, then use its returned tokens or log in later.

| Method | Endpoint | Input / authentication |
| --- | --- | --- |
| POST | `/api/v1/auth/register` | JSON `name`, `email`, `password`, and `password_confirmation` |
| POST | `/api/v1/auth/login` | JSON `email` and `password` |
| POST | `/api/v1/auth/refresh` | Automatically reads the refresh cookie, or accepts JSON `refresh_token` |
| GET | `/api/v1/auth/me` | `Authorization: Bearer <access_token>` |
| POST | `/api/v1/auth/logout` | `Authorization: Bearer <access_token>` |

Registration returns **201**, creates the account, and signs the user in immediately. Emails are trimmed, lowercased, and checked for duplicates without regard to case. Passwords must match their confirmation, contain at least 8 characters, and fit within bcrypt's 72 byte limit. Passwords are stored as hashes. Registration accepts only name, email, and password for account creation.

Registration, login, and refresh return `access_token`, `token_type`, `expires_in` (seconds), `refresh_token`, `refresh_expires_in` (seconds), and `user`. Refresh tokens are random opaque credentials; access tokens are signed HS256 JWTs. Passwords are never returned.

Defaults are a 15 minute access token and a 7 day refresh session. Each refresh rotates the refresh token, making the previous refresh token unusable, without extending the session's original expiration. Refresh tokens are stored as SHA-256 hashes. Logout immediately revokes the current session's access and refresh tokens; other login sessions stay active.

### Automatic refresh in the browser

Login automatically sets a refresh cookie with `HttpOnly` and `SameSite=Strict`. `Secure` is enabled outside the local environment. The refresh endpoint reads this cookie automatically, so browser code does not need to read or store the refresh token.

Use the included helper for same-origin API requests:

```js
import { login, apiFetch, logout } from './api.js';

const response = await login('user@example.com', 'your-password');

if (!response.ok) {
    throw new Error((await response.json()).message);
}

const profile = await (await apiFetch('/api/v1/auth/me')).json();
await logout();
```

The helper keeps the access token in memory. When a protected request returns 401, it refreshes through the cookie and retries once. Concurrent requests share one refresh operation. After a page reload it restores the session through the cookie before making a protected request. The helper rejects URLs outside the current origin. API consumers without cookies should send the latest `refresh_token` to the refresh endpoint and replace both tokens from its response.

### Login limits and configuration

After 5 failed login attempts for the same normalized email and IP, further attempts return **429** for the remainder of the 60 second window, including a `Retry-After` header and `retry_after` in the JSON body. Successful login clears that email/IP counter. A separate limit of 30 login requests per minute per IP prevents bypassing this limit by changing email addresses. Refresh requests are also limited to 30 per minute per IP.

Configure these defaults with the `JWT_*` variables in `.env.example`. Token lifetimes use minutes; `JWT_LOGIN_DECAY_SECONDS` uses seconds. Use a persistent shared cache store, such as the default database store or Redis, so login limits are shared across requests and application instances.

Registration has its own limit of 5 requests per minute per IP, including invalid submissions, configurable through `JWT_REGISTER_MAX_ATTEMPTS`. In the browser, `register(name, email, password, passwordConfirmation)` from `resources/js/api.js` saves the returned access token so subsequent `apiFetch` requests authenticate immediately and use the existing automatic refresh flow.

Set `JWT_SECRET` to a random secret of at least 32 bytes, or leave it empty to derive a signing key from the existing `APP_KEY`. A fresh project needs `php artisan key:generate` if `APP_KEY` is not set. HTTPS environments should keep secure cookies enabled. Changes to environment settings require clearing or rebuilding Laravel's configuration cache.

Invalid credentials or tokens return **401**, invalid request fields return **422**, and rate limits return **429**. All API errors are JSON, including requests without an `Accept` header.

Run authentication checks with:

```sh
php artisan test --compact tests/Feature/AuthApiTest.php
node --test tests/JavaScript/api.test.js
```

## Store and grocery catalog API

The catalog supports administrator management and public browsing of stores, store-specific departments, and sellable item SKUs. It uses the existing `/api/v1/auth` JWT authentication. Each package size or product variant is a separate item with its own SKU, price, stock, and attributes. Cart, checkout, orders, payments, and delivery dispatch are separate future features.

### Installation and administrator access

```sh
php artisan migrate
php artisan catalog:admin admin@example.com
```

The account must already exist. The command grants access to the entire catalog; there are no store-manager roles. Remove access with `php artisan catalog:admin admin@example.com --revoke`. Registration always creates a regular customer, even if the payload contains `is_admin` or `role`. No default administrator credentials are installed. After promotion, the account can use its existing access token or log in normally.

For the Docker setup, rebuild the application image to include the new code and migrations, then restart the application; its existing startup command applies pending migrations. Run the administrator command inside the application container.

Admin requests require `Authorization: Bearer <access_token>` and JSON bodies. Public browsing does not require a token. Admin responses use `Cache-Control: no-store, private`. Limits are 120 public requests per minute per IP and 120 admin requests per minute per account.

### Endpoints

All path identifiers are numeric IDs. Nested category and item IDs must belong to the store in the URL, otherwise the API returns **404**.

| Method | Path | Result |
| --- | --- | --- |
| GET | `/api/v1/admin/stores` | Paginated stores, including drafts and inactive stores |
| POST | `/api/v1/admin/stores` | Create store (**201**) |
| GET | `/api/v1/admin/stores/{store}` | Store details |
| PATCH / PUT | `/api/v1/admin/stores/{store}` | Update supplied store fields |
| DELETE | `/api/v1/admin/stores/{store}` | Soft-delete store (**204**) |
| GET | `/api/v1/admin/stores/{store}/categories` | Paginated store categories |
| POST | `/api/v1/admin/stores/{store}/categories` | Create category (**201**) |
| GET | `/api/v1/admin/stores/{store}/categories/{category}` | Category details |
| PATCH / PUT | `/api/v1/admin/stores/{store}/categories/{category}` | Update supplied category fields |
| DELETE | `/api/v1/admin/stores/{store}/categories/{category}` | Soft-delete empty category (**204**) |
| GET | `/api/v1/admin/stores/{store}/items` | Paginated store items, including drafts and archived items |
| POST | `/api/v1/admin/stores/{store}/items` | Create item (**201**) |
| GET | `/api/v1/admin/stores/{store}/items/{item}` | Item details |
| PATCH / PUT | `/api/v1/admin/stores/{store}/items/{item}` | Update supplied item fields |
| DELETE | `/api/v1/admin/stores/{store}/items/{item}` | Soft-delete item (**204**) |
| GET | `/api/v1/admin/stores/{store}/products` | Paginated store products, including drafts and archived products |
| POST | `/api/v1/admin/stores/{store}/products` | Create product (**201**) |
| GET | `/api/v1/admin/stores/{store}/products/{item}` | Product details |
| PATCH / PUT | `/api/v1/admin/stores/{store}/products/{item}` | Update supplied product fields |
| DELETE | `/api/v1/admin/stores/{store}/products/{item}` | Soft-delete product (**204**) |
| GET | `/api/v1/stores` | Paginated active stores |
| GET | `/api/v1/stores/{store}` | Active store with its active categories |
| GET | `/api/v1/stores/{store}/categories` | Paginated active categories |
| GET | `/api/v1/stores/{store}/categories/{category}` | Active category details |
| GET | `/api/v1/stores/{store}/items` | Paginated active items |
| GET | `/api/v1/stores/{store}/items/{item}` | Published item details and effective price |
| GET | `/api/v1/stores/{store}/products` | Paginated active products |
| GET | `/api/v1/stores/{store}/products/{item}` | Published product details and effective price |

The `/products` endpoints use the same records, numeric IDs, validation, filters, and response fields as `/items`. Products are saved in `store_items`, so products created through either endpoint also appear in the existing admin application. The `{item}` parameter is the product ID. Each product belongs to the store in the URL; a `store_id` in the body cannot override it.

To define a product, send `POST /api/v1/admin/stores/{store}/products` with the administrator's bearer token and a JSON body:

```json
{
  "name": "Red Apples",
  "sku": "APPLE-1",
  "price_amount": 1299,
  "stock_quantity": 20,
  "status": "active"
}
```

Only `name`, `sku`, and `price_amount` are required. Prices use the store currency's minor unit. Omit `status` to create a draft. Supply `category_id` to assign a category belonging to that store. Product details, images, sale prices, measurement units, and inventory options use the item fields documented below. The public product endpoints require both an active store and a published product.

Public routes hide draft/inactive/deleted stores, draft/archived/deleted items, and items assigned to inactive/deleted categories. Admins use the admin routes to preview unpublished content. An active item without a category can appear publicly. Unavailable and out-of-stock items remain visible with `is_in_stock: false`; use `in_stock=1` to hide them.

Deleting a store makes all of its nested endpoints inaccessible. Deleting a category with undeleted items returns **422**; move those items to another category, clear their `category_id`, or delete them first. Slugs and SKUs remain reserved after soft deletion. There is no restore or permanent-delete API.

### Store fields

Required on creation: `name`, `address_line_1`, `city`, `country_code`. If omitted on creation, `slug` is generated from the name. Slugs are stable on name updates and can be changed explicitly. Conflicting slugs return **422**, allowing the administrator to choose a different slug.

| Fields | Type and rules |
| --- | --- |
| `name`, `slug` | Strings, max 255; slug is unique globally and uses lowercase letters, digits, and single hyphens |
| `description` | Nullable text, max 10,000 characters |
| `logo_url`, `cover_url` | Nullable HTTP(S) URLs, max 2,048 characters |
| `phone`, `email` | Nullable strings; phone max 40, valid email max 255 |
| `address_line_1`, `address_line_2` | Strings, max 255; second line is nullable |
| `city`, `state`, `postal_code` | City/state max 120, postal code max 30; state and postal code are nullable |
| `country_code` | Two-letter uppercase country code; lowercase input is normalized |
| `latitude`, `longitude` | Nullable numeric coordinates in geographic ranges; supply or clear both together |
| `timezone` | IANA timezone, default `UTC` |
| `currency` | Uppercase three-letter currency code, default `USD`; lowercase input is normalized |
| `status` | `draft` (default), `active`, or `inactive` |
| `is_featured` | Boolean, default `false` |
| `delivery_enabled`, `pickup_enabled` | Booleans, defaults `true` and `false` |
| `minimum_order_amount`, `delivery_fee_amount` | Integer money amounts, default `0` |
| `delivery_min_minutes`, `delivery_max_minutes` | Integers from 1 to 10,080, defaults 30/60; maximum must be at least minimum |
| `delivery_radius_km` | Nullable positive decimal, max `99999.99`, up to 2 decimal places |
| `opening_hours` | Nullable list of up to 7 `{day, opens_at, closes_at}` records; day 0 is Sunday, day 6 is Saturday; times use `HH:mm` |

Each weekday can occur once. Omitted weekdays are closed. A closing time earlier than the opening time means closing on the next day. Equal opening and closing times are rejected. Hours, delivery radius, fees, and delivery estimates are catalog configuration; the API does not calculate geographic serviceability or live opening status.

All money fields ending in `_amount` are integers in the store currency's minor unit, from **0 to 2,000,000,000**. For a currency with two fractional digits, `1299` means `12.99`; clients must use the selected currency's minor-unit convention. Item prices inherit the store currency. The currency cannot be changed after any item has been added, including soft-deleted items. Prices and fees are stored exactly, without floating-point arithmetic.

Example `POST /api/v1/admin/stores`:

```json
{
  "name": "Fresh Market",
  "description": "Fresh groceries and everyday essentials",
  "address_line_1": "Street 1",
  "city": "Kabul",
  "country_code": "AF",
  "latitude": 34.5553,
  "longitude": 69.2075,
  "timezone": "Asia/Kabul",
  "currency": "AFN",
  "status": "active",
  "delivery_enabled": true,
  "pickup_enabled": true,
  "minimum_order_amount": 50000,
  "delivery_fee_amount": 2500,
  "delivery_min_minutes": 30,
  "delivery_max_minutes": 60,
  "delivery_radius_km": "10.00",
  "opening_hours": [
    {"day": 0, "opens_at": "08:00", "closes_at": "22:00"}
  ]
}
```

### Category fields

Create a category under the returned store ID with `POST /api/v1/admin/stores/{store}/categories`:

```json
{
  "name": "Fruit and Vegetables",
  "slug": "produce",
  "description": "Fresh seasonal produce",
  "image_url": "https://example.com/produce.jpg",
  "sort_order": 0,
  "is_active": true
}
```

Only `name` is required; `slug` defaults from the name. Name max 120, slug max 160 and unique within the store, description max 10,000, optional image URL max 2,048. `sort_order` is an integer from 0 to 1,000,000 (default 0). `is_active` defaults to true. Categories are ordered by `sort_order`, name, and ID. Categories are flat departments belonging to one store.

### Item fields

Required on creation: `name`, `sku`, `price_amount`. `slug` defaults from the name. Each SKU and slug must be unique within its store. Image files are hosted separately; this API accepts image URLs and does not upload or fetch image files.

| Fields | Type and rules |
| --- | --- |
| `name`, `slug` | Strings, max 255; slug uses lowercase letters, digits, and single hyphens |
| `sku`, `barcode` | SKU required, barcode nullable; max 100 each |
| `category_id` | Nullable ID of an undeleted category in the same store |
| `brand`, `size` | Nullable strings, max 120; size is a package/display label |
| `description`, `ingredients`, `storage_instructions` | Nullable text, max 10,000 each |
| `price_amount` | Required nonnegative integer money amount per one selling unit |
| `sale_price_amount` | Nullable nonnegative integer money amount, strictly below the regular price; `0` is allowed |
| `sale_starts_at`, `sale_ends_at` | Nullable date/time strings from year 1000 through 9999; use ISO 8601 with an offset; stored and returned in UTC at whole-second precision |
| `sold_by` | `unit` (default), `weight`, or `volume` |
| `unit` | `each`/`pack` for unit sales; `kg`/`g`/`lb`/`oz` for weight; `l`/`ml` for volume; default `each` |
| `quantity_increment`, `minimum_quantity` | Positive decimal quantities, up to 3 decimal places; defaults `1.000` |
| `maximum_quantity` | Nullable positive decimal quantity; must be at least the minimum |
| `stock_quantity` | Nonnegative decimal quantity, default `0.000`; expressed in the same selling unit |
| `track_inventory` | Boolean, default `true`; false means stock does not limit availability |
| `is_available`, `is_featured` | Booleans, defaults `true` and `false` |
| `status` | `draft` (default), `active`, or `archived` |
| `tax_rate_basis_points` | Integer from 0 to 10,000, default 0; `500` represents 5%; stored as configuration, not added to displayed prices |
| `country_of_origin` | Nullable two-letter uppercase code; lowercase input is normalized |
| `images` | Nullable ordered list of up to 10 `{url, alt}` records; HTTP(S) URL required, optional alt max 255; first image is primary |
| `attributes` | Nullable list of up to 50 `{name, value}` records; name max 100 and unique, value string max 500 |
| `nutrition` | Nullable list of up to 50 `{name, amount, unit}` records; name max 100 and unique, amount 0–1,000,000 with up to 3 decimals, unit max 30 |
| `dietary_tags`, `allergens` | Nullable lists of up to 30 unique strings, max 60 characters each |

Quantities cannot exceed `999999999.999`. Minimum and maximum quantities must be multiples of `quantity_increment`. Items sold by `unit` require whole-number increments, limits, and stock. Each quantity and coordinate is returned as a fixed-precision decimal string. List fields return `[]` when empty. Nested object keys are validated; unsupported nested keys return **422**. Supplied list fields replace the entire saved list.

An item is in stock when `is_available` is true and either inventory is untracked or stock meets `minimum_quantity`. The catalog does not reserve or decrement stock; those operations belong in a future checkout flow.

A sale is effective at or after its start and strictly before its end. Either boundary may be omitted. Dates require a sale price, and an end must be after the start when both exist. Clearing a scheduled sale requires sending `sale_price_amount`, `sale_starts_at`, and `sale_ends_at` as null together. Partial updates validate against the stored fields, preventing a regular-price update from invalidating an existing sale.

Example `POST /api/v1/admin/stores/{store}/items` (replace `category_id` with the category returned above):

```json
{
  "category_id": 1,
  "name": "Organic Red Apples",
  "sku": "APPLE-RED-KG",
  "barcode": "1234567890123",
  "brand": "Farm Fresh",
  "description": "Fresh red apples sold by weight",
  "size": "Price per kg",
  "price_amount": 1299,
  "sale_price_amount": 999,
  "sold_by": "weight",
  "unit": "kg",
  "quantity_increment": "0.250",
  "minimum_quantity": "0.500",
  "maximum_quantity": "10.000",
  "stock_quantity": "25.750",
  "track_inventory": true,
  "is_available": true,
  "is_featured": true,
  "status": "active",
  "tax_rate_basis_points": 0,
  "country_of_origin": "AF",
  "ingredients": "Apples",
  "storage_instructions": "Keep refrigerated",
  "images": [{"url": "https://example.com/apples.jpg", "alt": "Organic red apples"}],
  "attributes": [{"name": "Color", "value": "Red"}, {"name": "Organic", "value": "Yes"}],
  "nutrition": [{"name": "Energy per 100 g", "amount": 52, "unit": "kcal"}],
  "dietary_tags": ["vegan", "organic"],
  "allergens": []
}
```

### Browsing, responses, and errors

List endpoints accept `page` (default 1) and `per_page` (default 20, maximum 100). Store filters: `q`, `city`, `featured`, `delivery_enabled`, `pickup_enabled`. Category filters: `q`; administrators can also filter `is_active`. Item filters: `q` (name, description, brand, exact SKU/barcode), `category_id`, `brand`, `featured`, `in_stock`, `min_price_amount`, `max_price_amount`. Boolean query values use `0`/`1`. Admin store/item lists also accept `status`. Public queries cannot override publication restrictions.

Store sort values: `name`, `-name`, `newest`, `featured` (default). Item sorts additionally support `price`, `-price` (default is `name`). Price filtering and sorting use the **currently effective sale price**. Pagination always includes an ID tie-breaker for equal sort values. Categories use their configured display order. Filters unrelated to an endpoint have no effect.

Example mobile request:

```text
GET /api/v1/stores/{store}/items?q=apple&in_stock=1&sort=price&per_page=20&page=1
```

Single resources and successful writes are wrapped in `{"data": {...}}`. Store detail includes `categories`; item responses include category details, inherited `currency`, `effective_price_amount`, `is_on_sale`, and `is_in_stock`, alongside the saved fields. Resources include `id`, `created_at`, and `updated_at`. Lists return `data`, `links`, and `meta` containing page information and total count. Deletions return an empty body with **204**.

Errors are JSON: **401** missing/invalid JWT, **403** authenticated account without administrator access, **404** missing/hidden/deleted/cross-store resource, **422** invalid fields or category deletion conflict, **429** rate limit. For example:

```json
{
  "message": "Sale price must be less than the regular price.",
  "errors": {"sale_price_amount": ["Sale price must be less than the regular price."]}
}
```

Updates accept only supplied fields; omitted fields retain their values. Nullable fields can be cleared with null. IDs, store ownership, administrator flags, and timestamps cannot be set through catalog payloads. Writes use transactions and a per-store database row lock to keep category assignments, currency, and inventory configuration consistent during concurrent admin edits. Database unique constraints back up slug/SKU validation.

Run the catalog feature tests:

```sh
php artisan test --compact tests/Feature/StoreCatalogApiTest.php
php artisan test --compact tests/Feature/StoreProductApiTest.php
```

Optional local sample catalog (creates one active demo store with three categories and nine items; it is not included in the default seeder):

```sh
php artisan db:seed --class=StoreSeeder
```

### React administration project

The separate `../mb-admin-client` project uses React, TypeScript, and Vite. It includes administrator sign-in, cookie-based session restoration, store management, per-store categories, and product management with pricing, discounts, inventory, images, custom attributes, nutrition, dietary tags, and allergens.

```sh
cd ../mb-admin-client
npm install
npm run dev
```

Vite runs on port **5174** and proxies `/api` to the backend URL configured by `BACKEND_URL` in the admin project's ignored `.env` file (default `http://127.0.0.1:8080`). The production preview uses the same proxy configuration. A deployed static build needs the hosting server to proxy `/api` to Laravel on the same origin.

Create a separate administrator account using `php artisan catalog:create-admin admin@mb.local` from the backend directory. The command generates a password, prints it once, and refuses to modify an existing account. The local account requested during setup has its email and generated password in `mb-admin-client/.env` under `LOCAL_ADMIN_EMAIL` and `LOCAL_ADMIN_PASSWORD`. These variables are local references for the developer; they are not prefixed with `VITE_` and are not bundled into the browser application. Sign-in requires entering those credentials. Application tokens stay in memory, with session restoration through the existing HttpOnly refresh cookie.

Run `npm test` for the admin API client and form tests, and `npm run build` for TypeScript and the production build. The backend account provisioning tests are in `tests/Feature/AdminAccountCommandTest.php`.
