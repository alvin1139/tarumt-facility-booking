# TAR UMT Facility Booking System

BMIT3173 group assignment: a Laravel 13 web application for booking TAR UMT facilities. It has four modules that share one database. They exchange data as XML through the web services listed under [Web services](#web-services) (for example, a new booking asks the Facility module whether the facility is open), and they also read shared records, such as bookings, directly from the database.

| Module | Owner | Design pattern |
|---|---|---|
| Facility Management | Alvin Tey | Facade |
| Booking Management | Goh Jia Zhe | State |
| Attendance Management | Chan Soon Kit | Observer |
| Booking Reports | Wilson Tey | Builder |

## What you need

- PHP 8.3 or newer with the `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo` and `curl` extensions. XAMPP with PHP 8.3 works.
- [Composer](https://getcomposer.org/)
- MySQL 8, or the MariaDB that comes with XAMPP
- Git

Node.js is not needed: the CSS and JavaScript are plain files in `public/`.

## Set up after cloning

Run these commands in PowerShell inside the project folder.

1. Install the PHP packages:

   ```powershell
   composer install
   ```

2. Create your own `.env` file and app key:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

3. In `.env`, give each of the five token secrets a random value: `BOOKING_SERVICE_TOKEN`, `BOOKING_ATTENDANCE_TOKEN`, `ATTENDANCE_REPORTS_TOKEN`, `BOOKING_REPORTS_TOKEN` and `FACILITY_SERVICE_TOKEN`. Run this once for each secret and paste the result:

   ```powershell
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

   The modules never send these secrets: they sign tokens with them that expire after 5 minutes (see [Service tokens](#service-tokens)). A module's API refuses every call (HTTP 401) while its secret is empty.

4. In `.env`, set `DB_USERNAME` and `DB_PASSWORD` to your MySQL account. XAMPP's default is `root` with no password.

5. Create the database tables and the starting data (facility categories and booking rules). Either let Laravel do it:

   ```powershell
   php artisan migrate --seed
   ```

   If the `tarumt_facility_booking` database does not exist yet, Laravel asks whether to create it: answer yes.
   Or run the three scripts in `database/sql/` in order (`01`, `02`, `03`) in phpMyAdmin or MySQL Workbench.

6. Create accounts to sign in with. Each command asks you to type a password of at least 12 characters twice:

   ```powershell
   php artisan facility:staff "Staff Name" staff@example.com
   php artisan facility:student "Student Name" student@example.com
   ```

## Run the system

Start MySQL (from the XAMPP Control Panel, or the MySQL service), then double-click `start-system.bat`. It first checks the setup steps above (PHP packages, `.env`, app key, tokens and database) and says what to fix. If the database is missing newer table changes, it offers to run `php artisan migrate` for you. Then it opens three windows and the website:

| Window | Address | What it does |
|---|---|---|
| Website | http://127.0.0.1:8000 | The site users open in the browser. Sign in at `/login`. |
| Module API server | http://127.0.0.1:8001 | The modules call each other's web services here. |
| Scheduler | - | Every minute: marks missed bookings as No-show, checks out members who are still checked in when their booking ends, and completes bookings that were checked out. |

Keep the three windows open while you use the system, and close them to stop it. Every call between modules is recorded in `storage/logs/webservice.log`, with the XML it sent and received.

Members make, cancel and delete their own bookings. Staff accounts can view every booking, but cannot make bookings or cancel anyone's booking.

### Demo mode for presentations

Staff can check a booking in only after it starts and within its check-in grace period (the first 15 minutes), and members can book only times that have not started yet. To show check-in without waiting, set `DEMO_MODE=true` in `.env`. The **New booking** page then shows a **Start a booking now** panel, which books the chosen facility from the current minute for 15, 30 or 60 minutes. Staff can check that booking in at once. Every other booking rule still applies, including opening hours, closures, overlaps and booking limits.

Demo mode also shows staff a **Start demo attendance mode** button on the **Attendance** page. While demo attendance mode is on, staff can check any booking in at any time until it ends, so the presentation does not have to reach the Attendance page within 15 minutes, and a booking that nobody checks in becomes a no-show only when it ends. The page shows who turned it on and when. **End demo attendance mode** brings back the normal grace period, so you can show the normal rule before or after. Turning it on and off is saved in the `attendance_demo_sessions` table, so run `php artisan migrate` after pulling this change. Check-out completes the booking, as usual. After the presentation, end demo attendance mode and set `DEMO_MODE=false` again.

## Web services

The modules exchange XML. A `GET` sends its fields in the query string, and a `POST` sends an XML `<request>` document (`Content-Type: application/xml`). Every answer is an XML `<response>` document. Every service needs a bearer token that expires (see [Service tokens](#service-tokens)), and every request and response carries `requestId`, `timestamp` and `status`.

| Service | Provided by | Called by | Secret in `.env` | Token made for |
|---|---|---|---|---|
| `GET /api/v1/facilities/availability` | Facility | Booking | `FACILITY_SERVICE_TOKEN` | `api.facilities.availability` |
| `GET /api/v1/bookings/confirmed-slots` | Booking | Facility | `BOOKING_SERVICE_TOKEN` | `api.bookings.confirmed-slots` |
| `POST /api/v1/bookings/closure-cancellations` | Booking | Facility | `BOOKING_SERVICE_TOKEN` | `api.bookings.closure-cancellations` |
| `POST /api/v1/bookings/no-show` | Booking | Attendance | `BOOKING_ATTENDANCE_TOKEN` | `api.bookings.no-show` |
| `POST /api/v1/bookings/completed` | Booking | Attendance | `BOOKING_ATTENDANCE_TOKEN` | `api.bookings.completed` |
| `GET /api/v1/attendance/records` | Attendance | Reports | `ATTENDANCE_REPORTS_TOKEN` | `api.attendance.records` |
| `GET /api/v1/reports/{report}` | Reports | Other systems | `BOOKING_REPORTS_TOKEN` | `api.reports.show` |

An answer looks like this. A field that is not text names its type (`integer`, `float`, `boolean` or `list`), and an empty field is written as `nil="true"`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<response>
  <status>S</status>
  <timestamp>2030-01-07T02:00:00+00:00</timestamp>
  <requestId>facility-check-1</requestId>
  <data>
    <facilityId type="integer">3</facilityId>
    <bookings type="list">
      <booking>
        <startsAt>2030-01-07T10:00:00+08:00</startsAt>
        <endsAt>2030-01-07T11:00:00+08:00</endsAt>
      </booking>
    </bookings>
  </data>
</response>
```

`app/Http/Responses/XmlMessage.php` writes these documents with XMLWriter and reads them with SimpleXML. A request body with a `<!DOCTYPE>` declaration, more than 64 KB or broken XML is refused.

While the system is running, `php artisan integration:demo` calls the four read-only services on the module API server (port 8001) and shows each response's `requestId`, `status` and `timestamp`. Add `--xml` to also print the XML document each service answered with.

### Service tokens

A module never sends the secret in `.env`. For every call it makes a new token from the secret, in this form:

```text
v1.<expiry>.<signature>
```

- `<expiry>` is the Unix time at which the token stops working: `SERVICE_TOKEN_LIFETIME` seconds (300 by default, so 5 minutes) after it was made.
- `<signature>` is the HMAC-SHA256 of `v1|<service>|<expiry>`, keyed with the secret and written in lowercase hex. `<service>` is the name in the table's last column.

A service accepts a token only for itself and only until the token expires, so a token copied from a request stops working within minutes and cannot be used on another service. An expired token gets HTTP 401 with the message `The service token has expired.`, and any other wrong token gets `Authentication is required.` The clocks of the calling and the providing module may differ by at most 30 seconds.

To call a service by hand, for example from Postman, make a token in `php artisan tinker` and send it as `Authorization: Bearer <token>` within 5 minutes:

```php
App\Services\ServiceToken::issue(config('services.reports.token'), 'api.reports.show')
```

For another service, use its name from the table and the config key of its secret in `config/services.php`.

## Tests

```powershell
php artisan test
```

The tests use an in-memory SQLite database, so they never change your MySQL data.

## Keep secrets out of Git

Never commit `.env`: it holds your app key, database password and tokens. `.gitignore` already leaves it out.
