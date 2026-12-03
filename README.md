# Lagoon Bay Transient House: API (Laravel)

The booking API for Lagoon Bay Transient House in Tingloy Island, Batangas.
It is used by the Nuxt website in the **lagoon-bay-tingloy** repo.

Laravel 13 · MySQL (XAMPP) · Sanctum token auth for admin.

## Run locally

1. Start **MySQL** in the XAMPP Control Panel.
2. First time:
   ```sh
   composer install
   cp .env.example .env && php artisan key:generate
   # .env: DB_CONNECTION=mysql, DB_DATABASE=lagoon_bay, FRONTEND_URL=http://localhost:3000
   # create databases `lagoon_bay` and `lagoon_bay_test` in phpMyAdmin (utf8mb4_unicode_ci)
   php artisan migrate --seed
   ```
3. `php artisan serve` → http://localhost:8000
4. Tests: `php artisan test` (uses `lagoon_bay_test`).

Default admin: `admin@lagoonbay.test` / `lagoonbay123`. Set `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env` before seeding,
or change the password in the admin Settings page.

## Booking flow

1. Guest picks dates → `GET /api/availability` → picks rooms, pax, aircon, activities → `POST /api/quote`.
2. `POST /api/bookings` creates a **pending** booking (rooms are held). Guest gets reference `LB-XXXXXX`.
3. Guest pays the downpayment via GCash and uploads a screenshot: `POST /api/bookings/{ref}/payment-proof`.
4. Owner checks it in the admin panel and confirms. Cancelled bookings free the rooms.

A stay is [check_in, check_out): someone can check in on the day another guest checks out.
Room locking inside a DB transaction prevents two guests from booking the same room at the same time.

## Pricing (editable in Settings)

| Per room, per night | No aircon | With aircon |
|---|---|---|
| 2 pax or fewer (flat) | ₱1,500 | ₱2,000 |
| 3+ pax (per pax) | ₱500 | ₱700 |

Activities per pax: Snorkeling ₱500, Island Hopping ₱1,000. Downpayment 50%, non-refundable.
Logic: `app/Services/BookingService.php`.

## Endpoints

Public: `GET /api/info`, `GET /api/availability`, `POST /api/quote`, `POST /api/bookings`,
`GET /api/bookings/{ref}?phone=`, `POST /api/bookings/{ref}/payment-proof`.

Admin (Bearer token from `POST /api/admin/login`): `me`, `logout`, `change-password`, `dashboard`, `calendar`,
`bookings` (list/create/show/update/payment-proof), `rooms`, `activities`, `settings`.
Run `php artisan route:list --path=api` for the full list.
