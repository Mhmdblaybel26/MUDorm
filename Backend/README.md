# MU Dorm — Laravel backend (REST API)

The server side of the Al Maaref University Dormitory Management System.
Laravel 13 (PHP 8.4+), MySQL, Laravel Sanctum. The website itself (public homepage,
log-in page, administrator console, student portal) is the `FRONTEND` folder and talks to
this API over HTTP.

```
Browser ── MU Dorm website (FRONTEND) ──HTTP/JSON──> this API (BACKEND, Laravel) ──> MySQL (WAMP)
```

The dormitory is free: there is no payment, fee or invoice anywhere.
The complete guide (installation, administration, frontend, backend, maintenance) is in the
`DOCUMENTATION` folder, in English and Arabic.

## Install on a Windows computer (WampServer)

Requirements: WampServer with PHP 8.4 or newer and MySQL. Nothing has to be downloaded:
the PHP packages (`vendor/`) and the settings file (`.env`) are already here.

1. Start WampServer and wait until its icon is green.
2. Keep the `FRONTEND` and `BACKEND` folders side by side.
3. Double-click `BACKEND\INSTALL.bat`.

The installer copies `BACKEND` to `C:\wamp64\www\MU-Dorm-Backend` and `FRONTEND` to
`C:\wamp64\www\mudorm`, creates the database `mu_dorm_app` and its tables, links the photo
folder, creates the administrator account and shows its first sign-in details (also saved on
the Desktop), then opens `http://localhost/mudorm/login/`. It never overwrites anything, so it
is safe to run again.

The same steps by hand (after copying the two folders with those names):

```powershell
cd C:\wamp64\www\MU-Dorm-Backend
# create the database mu_dorm_app (utf8mb4_unicode_ci) in phpMyAdmin first
php artisan migrate --seed      # tables + reference data (roles, standard application form)
php artisan storage:link        # photos uploaded by users
php artisan mudorm:create-admin # the one administrator account (prints its initial password)
```

WAMP's Apache serves `public/` at `http://localhost/MU-Dorm-Backend/public`, so the API is at
`http://localhost/MU-Dorm-Backend/public/api`. The `.htaccess` in this folder refuses every
request outside `public/` (no one can open `.env`, `vendor/` or `storage/`).

The database starts empty: no students, rooms, applications or other records are seeded.
E-mail is off until `GMAIL_APP_PASSWORD` in `.env` holds the dorm Gmail account's App Password;
until then e-mails are written to `storage/logs/laravel.log`, and the console shows each new
student's username and temporary password on screen.

## Accounts

- **Administrator** — exactly one, created by `php artisan mudorm:create-admin` on the server
  (`--username=` and `--password=` are optional; without a password a strong one is generated
  and printed once). The API has no way to create another administrator.
  At the first sign-in the console shows a popup that cannot be closed: full name, personal
  username and new password. Until it is saved every console endpoint answers
  `403 setupRequired`; afterwards the installation username and password no longer work and
  other sessions opened with them are signed out.
  `php artisan mudorm:create-admin --reset` gives the administrator new initial credentials
  (forgotten password) and asks for the setup again.
- **Students** — only the administrator creates them (Students → Add student, or by accepting a
  housing application). Username = university ID; e-mail = the student's personal address
  (for example `name@gmail.com`), the one given in the application, unique per account. The
  first password is temporary; until the student replaces it the portal answers
  `403 passwordChangeRequired`. There is no sign-up endpoint.

Tokens are Sanctum personal access tokens (stored hashed), sent as `Authorization: Bearer …`,
valid `DORM_TOKEN_HOURS` hours (or `DORM_REMEMBER_DAYS` days with "Keep me signed in"), revoked
at sign-out, password change, password reset and when an account is disabled. Five wrong
passwords lock the username for a minute (plus 20 attempts per minute per IP address).

## API

All responses are JSON. Lists are paginated (`?page=`, `?per_page=` up to 500) and return
`{ data, meta, links }`. A refused business rule answers 4xx with
`{ message, code, params }` (for example `roomFull`, `mealClosed`); invalid input answers 422
with `{ message, errors }`.

| Group | Endpoints (prefix `/api`) | Who |
|---|---|---|
| Public | `GET public/site`, `POST applications` | anyone |
| Auth | `POST auth/login`, `GET auth/me`, `POST auth/logout`, `POST auth/setup`, `POST auth/password` | signed in |
| Live updates | `GET sync`, `GET notifications`, `POST notifications/{id}/read`, `POST notifications/read-all` | both roles |
| Students | `GET students` (a student gets residents of their wings: name, photo, room only), `POST students`, `GET/PUT students/{id}`, `PATCH students/{id}/status`, `POST students/{id}/reset-password`, `POST students/{id}/email` (a message to the student's personal e-mail, sent at once) | admin (list: both) |
| Rooms | `GET rooms`, `POST rooms`, `POST/PUT rooms/{id}`, `DELETE rooms/{id}` | admin (list: both) |
| Room assignments | `GET room-assignments`, `POST room-assignments`, `POST room-assignments/{id}/end` | admin (list: both) |
| Applications | `GET applications`, `GET applications/{id}`, `POST applications/{id}/accept` (needs `meeting_date` Y-m-d and `meeting_time` H:i, not in the past: the meeting at the dorm office sent in the welcome e-mail), `…/reject`, `…/account`, `DELETE applications/{id}` | admin |
| Application form | `POST application-form`, `PUT application-form/{id}`, `DELETE application-form/{id}`, `PUT application-form/order`, `POST application-form/reset` | admin |
| Meals | `GET meals/menus`, `GET meals/orders`, `PUT meals/orders` (student), `DELETE meals/orders/{date}` (student), `POST/PUT/DELETE meals/menus`, `GET meals/summary`, `PUT meals/cutoff` (admin) | both |
| Maintenance | `GET maintenance`, `GET maintenance/{id}`, `POST maintenance`, `POST maintenance/{id}`, `DELETE maintenance/{id}` (student), `PUT maintenance/{id}` (admin), `technicians` CRUD (admin) | both |
| Announcements | `GET announcements`, `POST/PUT/DELETE announcements` | both / admin |
| Rules | `GET rules`, `POST/PUT/DELETE rules`, `PUT rules/order` | both / admin |
| Leave requests | `GET leave-requests`, `POST/PUT/DELETE leave-requests` (student), `POST leave-requests/{id}/decision` (admin) | both |
| Room swaps | `GET room-swaps`, `POST/DELETE room-swaps` (student), `POST room-swaps/{id}/decision` (admin) | both |
| Health | `GET health/requests`, `POST health/requests`, `POST …/{id}/cancel` (student), `PUT health/requests/{id}`, `GET/PUT health/profiles`, `PUT health/clinic` (admin) | both |
| Emergency cases | `apiResource emergency-cases` | admin only |
| Ratings | `GET room-ratings`, `POST/PUT/DELETE room-ratings` | both / admin |
| Academic | `GET academic`, `POST/PUT/DELETE academic/{courses,study,achievements,exams}` (student), `GET academic/summary` (admin) | both |
| Console | `GET dashboard`, `GET activity`, `POST activity/seen`, `PATCH profile`, `GET email-logs`, `POST mail/test` (a test e-mail, sent at once) | admin |
| Profile | `POST/DELETE profile/avatar`, `PATCH me`, `GET me/pass` (student) | signed in |

`php artisan route:list --path=api` prints every route with its middleware.

## Rules enforced by the server (and the database)

- A room never gets more residents than its capacity; closed rooms (maintenance, unavailable,
  uninhabitable) take nobody; capacity cannot drop below the residents; a room with residents
  cannot be deleted — `AllocationService`, inside a transaction that locks the room row.
- One active stay per student — also a UNIQUE index on a generated column of `room_assignments`.
- One reservation per student, meal and date — UNIQUE `(student_id, date, meal)` on
  `meal_reservations`; at most two portions per meal; requests close at the cutoff time the day
  before; only residents with a room — `MealService`.
- Students only ever read and change their own records; other residents are visible only by
  name, photo and room. Emergency cases are administrator-only.
- Uploads are images only (JPEG, PNG, WebP, GIF), at most 2 MB, stored under
  `storage/app/public` with random names.

## Notifications

- **In the app**: Laravel database notifications. Open pages poll `GET /api/sync` every
  8 seconds; a change of the data version reloads the page's lists, a new notification rings the
  bell and shows a toast.
- **Browser notifications**: shown by the page (Notification API) when the tab is in the
  background and the user allowed them in Settings.
- **E-mail** (to each student's personal address, for example `name@gmail.com`): on acceptance
  one welcome e-mail with the acceptance, the meeting day and time, the username and the
  temporary password (`application_welcome`); password e-mails, application decisions, and copies of the main notifications, sent after the
  response so a missing mail server never breaks anything; plus messages the office writes on
  the Students page and test e-mails from Settings, sent at once so the console can say whether
  they went out. Every e-mail comes from the dorm's Gmail account `mudorm.office@gmail.com`
  (`MAIL_MAILER=gmail`, `GMAIL_ADDRESS`; the same address is `DORM_OFFICE_EMAIL`, the contact
  address in each e-mail) — the `gmail` mailer in `config/mail.php` (smtp.gmail.com, port 587,
  STARTTLS). Sending starts as soon as `GMAIL_APP_PASSWORD` holds that account's App Password;
  while it is empty (or with `MAIL_MAILER=log`) e-mails are written to `storage/logs/laravel.log`. Every attempt is listed in `email_logs` and on
  the console's Settings page, failures with the reason (`mailAuth`: Gmail refused the address
  or App Password, `mailOffline`: Gmail could not be reached). `DORM_MAIL_NOTIFICATIONS=false`
  turns the notification copies off.
  Every e-mail is a designed HTML letter (`resources/views/mail/dorm.blade.php`): the dorm's logo
  embedded in the message (`resources/mail/logo.png`, a small copy of `logoM.png`), Arabic then
  English, framed boxes for details (appointment, username, password), and named buttons
  ("Sign in to the student portal") instead of bare links; it is 600 px wide at most and stacks
  on a phone. A plain-text copy goes with it (`mail/dorm-text.blade.php`). The buttons open
  `FRONTEND_URL`: on a public server set it to the site's public address, otherwise they point to
  `localhost`, which only works on the server itself.
- **Exam reminders**: two days before each exam. `php artisan mudorm:exam-reminders` (scheduled
  hourly); locally the API also sends due reminders when students' pages poll.

## Tests

The `vendor/` folder here holds only what the system needs to run. The tests need the
developer tools too, so install them first (Composer and an internet connection):

```powershell
composer install
php artisan test
```

Feature tests run against the MySQL database `mu_dorm_app_test` (see `phpunit.xml`): the first
login and mandatory setup, account creation and access control, rate limiting, room and
capacity rules (including the database constraints), meal reservation rules, and the
application, maintenance, leave (temporary and final), swap, announcement, emergency and exam
reminder workflows.

## Code map

```
app/Console/Commands      mudorm:create-admin, mudorm:exam-reminders
app/Http/Controllers/Api  one controller per endpoint group
app/Http/Middleware       role, active, setup.complete, password.changed
app/Http/Resources        the JSON shapes the website reads
app/Models                one model per table
app/Services              AllocationService, AccountService, MealService, ApplicationIntake,
                          DashboardStats, Notifier, Mailer, Activity, ExamReminders, PassCode
app/Support               Term (semesters), ApiError, FormErrors, DataVersion, DefaultForm
config/dorm.php           the dormitory's reference data and limits
database/migrations       the schema (users, roles, students, rooms, room_assignments, …)
lang/{en,ar}/mail.php     e-mail texts in English and Arabic (title, paragraphs, boxes, button)
resources/views/mail      the designed e-mail (dorm.blade.php) and its plain-text copy
resources/mail/logo.png   the logo inside every e-mail
```
