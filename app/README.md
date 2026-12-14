# SmartCampus K12 app

The new, simpler school system. It runs at `/app/` alongside RosarioSIS and
uses the same database, accounts and passwords. Each group of users moves
over when their pages are ready; RosarioSIS is removed at the end.

| Who | Menu |
|---|---|
| Students | Home, Grades & Report Card, Attendance, Class Schedule, Calendar & Announcements |
| Teachers | Home, My Classes, Take Attendance, Enter Grades, Student List, Enrollment, My Section, DepEd Forms, Announcements |
| Registrar / Admin | Home, Enrollment, Students, Sections & Schedules, School Year & Quarters, Users & Passwords, DepEd Forms, Announcements |

There is no parent role: the app is for enrollment staff and students. Parents and guardians apply on the public site; their contact details stay on the application and get the SMS updates. An old parent account that signs in is told it is not active.

## Layout

- `index.php`: every page goes through here (`/app/?page=...`).
- `src/`: `Auth` (sign-in rules), `PdoAccountStore` (SQL), `Menu` (pages per role),
  `Session`, `Csrf`, `View`, `Http`, `Db`; `StudentPages`/`StudentRecords` and
  `TeacherPages`/`TeacherRecords`/`AttendanceTaker`/`ClassAnnouncements`/`GradePages`/`Gradebook`; `AdminPages` with `StudentDirectory`/`UserAccounts`/`SchoolAnnouncements` for each role.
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
- Phase 3a (done): teacher pages My Classes, Take Attendance, Student List,
  Announcements. `TeacherRecords` only returns the teacher's own classes
  (main or secondary teacher). `AttendanceTaker` follows RosarioSIS Take
  Attendance's rules and saves the same records, and `DailyAttendance`
  recalculates the daily totals as RosarioSIS does (`UpdateAttendanceDaily`).
  Schools with rotating schedule days are not supported yet. Class
  announcements are stored in `class_announcements` (migration 015) and shown
  on the student Calendar & Announcements page.
- Phase 3b (done): Enter Grades, the DepEd class record (DepEd Order 8,
  s. 2015). `DepEdGrading` has the weights per learning area and the
  transmutation table; `Gradebook` keeps components, activities and scores in
  RosarioSIS's gradebook tables (assignment types, assignments, grades) and
  posts the quarterly grade to `student_report_card_grades` the way Input
  Final Grades does. No new tables.
- Phase 4a (done): admin Students (`StudentDirectory`: search, correct names,
  LRN, sex, birthdate), Users & Passwords (`UserAccounts`: new passwords with
  `password_hash()`, which RosarioSIS's `crypt()` check also accepts; new
  teacher/admin accounts) and school-wide Announcements
  (`SchoolAnnouncements`, migration 009, same rules as `announcements.php`).
- Phase 4b (done): Enrollment (`Enrollment`: approve / reject / enroll online
  applications, same rules and guardian SMS as `enroll_api.php`), Sections &
  Schedules (`SchoolSetup`: wraps the `school_setup.php` helpers, and changes a
  class's teacher, time slot, days and room) and School Year & Quarters
  (`SchoolYear`: dates, grade posting dates; periods stay inside their parent
  and don't overlap). The SmartCampus helpers use `pg_*`, so these pages also
  open a pgsql connection (`Db::pgConnectFromEnv()`).
- Phase 4c (done): DepEd Forms (`FormPages`, `DepEdForms`, `Sf9Grades`): SF1
  School Register and SF2 Daily Attendance (ported from `sf1.php` and
  `sf2.php`, with CSV), and the SF9 report card (posted quarterly grades,
  final grade and general average per DepEd Order 8 s. 2015, monthly
  attendance). Print with the browser's Print; the print stylesheet hides
  the app's menus. Admins open every section and whole-grade SF1; teachers
  open the sections they advise.
- Phase 5a (done): sign-in is this app. Apache redirects `/login.php`, the
  RosarioSIS screens (`index.php`, `Modules.php`, …) and the old staff pages
  (`dashboard.php`, `announcements.php`, `school_setup.php`, `sf1.php`,
  `sf2.php`, `admin_enroll.php`, `view_students_application.php`) to their
  pages here. The public site and enrollment pages are unchanged.
- Phase 5b (done): the RosarioSIS code is removed (core files, modules,
  functions, classes, plugins, locale, its themes and JS). Its tables stay:
  this app uses them, and the database is shared with other projects. The
  public endpoints start with `public_bootstrap.php` (config, `db_start()`,
  time zone); the 3 SmartCampus helpers stay in `ProgramFunctions/`.

- Enrollment focus 1 (done): Enrollment dates (`EnrollmentPeriods`,
  Enrollment → Change enrollment dates) per school year in
  `enrollment_periods`. `SmartCampusEnrollmentWindow()`
  (`ProgramFunctions/SmartCampusEnrollmentPeriod.fnc.php`) picks today's
  window (open, else next to open, else last closed); the homepage,
  `enroll_api.php` and the Enrollment page all use it. The homepage hides the
  form unless enrollment is open, and the API takes the school year from the
  open window rather than the form.

- Enrollment focus 2 (done): the public form asks who the learner is
  (`Enrollment::TYPES`: New, Transferee, Returning, Continuing; old
  "Transfer" rows read as Transferee) and saves the documents the family
  has; staff tick the documents they've checked (`documents`,
  `documents_received`, migration 020). Transferees and returning learners
  must name their previous school.

- Enrollment focus 3 (done): staff can mark an application under review,
  reject it with a short reason (`decision_note`, migration 021; sent in the
  SMS), choose the section when enrolling, and enroll a learner who is
  already in the system (same LRN, or same name and birth date:
  `SmartCampusMatchingStudents`) on their existing record instead of making
  a second one.

- Enrollment focus 4 (done): School Year & Quarters → Next school year
  (`NewSchoolYear`). Starting it copies the school, staff accounts (they
  sign in per school year), terms a year later, calendar, time slots,
  attendance and enrollment codes and settings into the next year, and
  enrolls every learner not dropped in the next grade (`next_grade_id`, else
  the next grade in order; the last grade graduates). Staff then set the
  grade of anyone who repeats. Applications for a later school year enroll
  into it once it is started (`SmartCampusApplicationContext`). Users switch
  over when `DEFAULT_SYEAR` is changed on the server.

- Enrollment focus 5 (done): the admin home page starts with an enrollment
  overview (`AdminOverview`): whether the online form is open, what is
  waiting (new, under review, approved but not enrolled, learners without a
  section; each a link), and learners per grade and section.

- Teachers and enrollment (done): every teacher opens Enrollment and sees
  every application: review, approve, reject, check documents and enroll
  (an adviser's own section is pre-selected). Enrollment dates and the next
  school year stay with admins.

- Enrollment audit (done): approving or rejecting records `decided_by` /
  `decided_at`, enrolling records `enrolled_by` / `enrolled_at` (staff ids,
  migration 022); the application page shows "Approved by … on …".

- Change password (done): every signed-in user (student, teacher, admin)
  changes their own password from the top bar (`?page=password`,
  `UserAccounts::changeOwnPassword`): current password, then the new one
  twice. A staff account's rows for later school years change too.

- Student home (done): a signed-in student's home page starts with this
  year's enrollment: grade, section and adviser (`StudentPages::enrolledIn`,
  `StudentRecords::section`, read from the advisory class they're scheduled
  in). With no section yet it says so.

- Enrolled ahead (done): a learner enrolled for a later date or school year
  who signs in with the right password is told when they can sign in
  ("Your enrollment starts on ..."), not "do not match"
  (`AccountStore::findUpcomingStudent`, `LoginResult::NOT_YET`). Staff see
  "They can sign in from ..." when they enroll such a learner.

- Walk-in applications (done): admins enter an application for a family at
  the office (Enrollment → Add walk-in application, `WalkInApplication`),
  with the same rules as the online form, even while online enrollment is
  closed. It is marked `source = 'walk_in'` with `created_by` (migration
  023), and the documents brought are recorded as received.

- End enrollment (done): on a learner's record, admins end this year's
  enrollment as Transferred out, Dropped out or Enrolled by mistake
  (`EnrollmentEnd`; drop codes from migration 024). Enrollment and class
  rows get an end date, so grades and attendance stay; classes not begun
  and any next-year enrollment are removed. After the last day the learner
  leaves class lists and can't sign in.

- Remove staff access (done): on a teacher's or admin's account, admins
  remove access for someone who left (`UserAccounts::removeAccess`): the
  profile becomes RosarioSIS's `none`, also for later school years already
  started. They are signed out on their next page and can't sign in;
  their classes, grades and decisions stay. Listed as "No access";
  choosing a role gives access back. Not on your own account.

- DepEd enrollment form fields (done): the online and walk-in forms ask
  the rest of the BEEF (DO 017 s.2025 Annex B): PSA certificate no.,
  mother tongue, religion, IP, 4Ps, permanent address, father, mother,
  guardian, disability, last school year and School ID, and the Senior High
  semester and track (`BeefFields`, migration 025). All optional except the
  Senior High semester and track for Grades 11-12. Shown on the application
  page; SF1 fills mother tongue, IP, religion and parents from them.

- Enrollment privacy (done): families agree to the privacy notice on the
  online form (staff record it on walk-ins; `consent_at`). Religion, IP,
  4Ps, disability and PSA no. open only for admins and the learner's
  adviser, each opening recorded (`SensitiveDetails`). Admins clear the
  personal details of applications a year old that did not lead to
  enrollment (`ApplicationRetention`, typed-number confirmation). Migration
  026; the privacy page says the same.

- Enrolled-learner follow-up (done): an enrolled learner missing the PSA
  certificate or SF9 (and transfer credentials for transferees) shows as
  "temporarily enrolled: documents pending", due by October 31 of the school
  year, coral once overdue. Staff mark learners as encoded in LIS (migration
  027). The Enrollment list has "Documents pending" and "Not yet in LIS".

- LIS helpers (done): DepEd Forms has a Quick Count sheet for admins
  (learners enrolled today by grade and sex, Senior High by Academic /
  Tech-Pro track, CSV too) and a "list for LIS encoding" CSV per section
  (LIS column order, names split). SF1 is labelled a pre-encoding draft,
  on screen and in print: the official SF1 comes from LIS.

- Confirmation slip (done): while next school year's enrollment dates are
  upcoming or open, an enrolled learner (not in the last grade, not yet
  enrolled ahead) answers on Home whether they will continue here, and can
  change it until the dates close (`ContinuingConfirmation`, migration
  028). The admin overview shows answers per section.

- Confirmation page and texts (done): after applying online, the page shows
  the reference number large and "what happens next" with the documents
  date. SMS texts put the news first, give dates ("by Tue Jun 30",
  "classes start ..."), use the first name only, and add the school's
  number when `SCHOOL_PHONE` is set and it fits in one SMS.

- Online form usability (done): optional questions say "(optional)" instead
  of starring required ones; date of birth is three boxes; the parent's
  number has a hint and a PH mobile check. Next checks the step and shows
  "There is a problem" with links to each field and a message beside it;
  the last step is "Check your answers" with Change links. The server
  still checks everything.

- Staff Home "needs attention" (done): each queue says how long its oldest
  application has waited and is marked Overdue (coral bar + the word) past
  3 days new / 7 days under review / 7 days approved-not-enrolled, or past
  October 31 for documents. Overdue items come first. Teachers see the same
  list on Home without the admin-only items. Waiting lists (New, Under
  review, Approved) now show the oldest first. Admin Home adds horizontal
  bars of learners per grade above the table.

- Status changes from one table (done): `Enrollment::TRANSITIONS` lists the
  only moves (new -> under review / approved / rejected; under review ->
  approved / rejected; approved -> enrolled). The updates, the enroll step
  and the buttons on the application page all check it, so a decision
  stands and a cleared application can't change. "Enroll this learner"
  first shows a preview (record, section size after, documents missing,
  the exact text to the guardian); "Confirm and enroll" saves it.

- Early registration (done, migration 029): a school year can also have
  early registration dates (DepEd, around February), ending before
  enrollment opens. The online form is open in either window; the public
  page says which, and who early registration is for. Each application
  records the window it came in through (`intake`); staff see an "Early
  registration" tag and an "Early registration only" filter. Walk-ins get
  the window open that day.

- Status check needs the phone too (done): /enroll_status.php asks for the
  reference number and the last 4 digits of the guardian's mobile number
  (sent by POST, CSRF-checked). A wrong reference and wrong digits get the
  same answer. Failed tries are limited per hour: 20 per address, 10 per
  reference. A rejection shows its reason. The JSON API
  (POST enroll_api.php?action=status) uses the same check.

- Sharing and page weight (done): shared links show a 1200x630 photo of the
  school (public/assets/images/og-school-1200x630.jpg, ~100 KB), on the
  homepage and the status page. apple-touch-icon.png was an 845px JPEG
  (531 KB) named .png; it is now a real 180px PNG (21 KB) of the seal on
  the site's background. The status page loads the same two font families
  as the homepage (was three families, nine weights). Homepage first load
  is ~87 KB gzipped before fonts. tests/Unit/SharePreviewTest.php keeps the
  image and icon honest. The public scripts use no syntax newer than old
  Android WebViews (Facebook and Messenger's in-app browser) understand.
  To check by hand on a phone, after a deploy:
  1. Paste the site link in Messenger: the preview shows the school photo.
  2. Open the link from Messenger (in-app browser) and fill in the form to
     the "Check your answers" step; submit; the reference shows.
  3. Open /enroll_status.php in the same in-app browser and check with the
     reference and the last 4 digits.
  4. On an iPhone, Share > Add to Home Screen: the seal shows, no
     checkered corners.

- Visit times (done, migration 030): admins set times families can come in
  with documents (Enrollment > Visit times: a day, several times at once,
  families per time) and see who picked each; only empty times can be
  removed. Families pick or change a time on the status page after the
  reference + phone check (remembered for 30 minutes in that browser).
  Booking locks the time, so it never overfills. The application page shows
  the time picked.

- Bulk follow-up (done): on "Not yet in LIS" and "Documents pending", tick
  learners (or "Mark all N listed") to mark them encoded in LIS, or their
  required documents received. Only learners still on that list change;
  each can be undone on the learner's application. Admins and teachers.

## Time zone

"Today" is the school's day: `Asia/Manila` unless `APP_TIMEZONE` names another
time zone. It is set for PHP in `bootstrap.php` and for the database session
in `Db::connect()`.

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
