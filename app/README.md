# SmartCampus K12 app

The new, simpler school system. It runs at `/app/` alongside RosarioSIS and
uses the same database, accounts and passwords. Each group of users moves
over when their pages are ready; RosarioSIS is removed at the end.

| Who | Menu |
|---|---|
| Students | Home, Grades & Report Card, Attendance, Class Schedule, Calendar & Announcements |
| Teachers | Home, My Classes, Take Attendance, Enter Grades, Student List, Announcements |
| Registrar / Admin | Home, Enrollment, Students, Sections & Schedules, School Year & Quarters, Users & Passwords, DepEd Forms, Announcements |

Parent accounts cannot sign in.

## Layout

- `index.php`: every page goes through here (`/app/?page=...`).
- `src/`: `Auth` (sign-in rules), `PdoAccountStore` (SQL), `Menu` (pages per role),
  `Session`, `Csrf`, `View`, `Http`, `Db`.
- `views/`: page templates. Escape everything with `View::e()`.
- `assets/`: stylesheet and logo. Colours and fonts come from `/css/tokens.css`.

`src/`, `views/` and `bootstrap.php` are blocked from the web in `.htaccess`.

## Status

- Phase 1 (done): sign-in, roles, menus, layout.
- Phase 2 (done): student pages. `StudentRecords` reads only the signed-in
  student's own records; `StudentPages` builds the pages.
  Attendance is counted per class from `attendance_period`, because the
  SmartCampus Take Attendance page does not update the daily totals
  (`attendance_day`).
- Next: teacher pages, then registrar/admin pages.

## Adding a page

1. Set `'ready' => true` for it in `src/Menu.php`.
2. Add `views/<page>.php` and route it in `renderReadyPage()` in `index.php`.
3. Add unit tests under `tests/Unit/App/`, and an integration test for any SQL
   (see `tests/Integration/AppStudentRecordsTest.php`, which loads the real
   `rosariosis.sql` schema into a throwaway schema).

## Run locally

```sh
DB_SERVER=localhost DB_PORT=5432 DB_USER=... DB_PASSWORD=... \
SUPABASE_SSL_MODE=disable DEFAULT_SYEAR=2026 \
php -S 127.0.0.1:8099
# open http://127.0.0.1:8099/app/
```

Point it at a local or test database, never production.

## Tests

```sh
php bbnihs/vendor/bin/phpunit
# Integration tests need a disposable database:
TEST_DB_HOST=localhost TEST_DB_PORT=5432 TEST_DB_SSLMODE=disable php bbnihs/vendor/bin/phpunit tests/Integration
```
