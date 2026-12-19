# SUN Alumni: Soroti University Alumni Tracking, Engagement and Tracer Study Information System

Implementation of `SUN-ATES_Engineering_Specification.pdf` (v1.0). This repository currently contains
**Phase 1** (alumni directory, self-service registration, staff console), **Phase 2** (tracer-study surveys and
SMS/WhatsApp nudges), **Phase 3** (outcome dashboards and employer credential verification) and **Phase 4** (the
SorotiUniERP hook, and the staff follow-up route that stands in for LinkedIn monitoring).

| Folder | What it is | Stack (per spec section 8) |
|---|---|---|
| `backend/` | REST API for the alumni app **and** the staff console | Laravel 13, PHP 8.3, PostgreSQL 17 on Supabase (MySQL 8.x also works), Sanctum, Livewire 4 |
| `pwa/` | Installable alumni app | Vue 3 + Vite, Workbox service worker |
| `scripts/` | `dev.ps1` starts/stops the local stack on Windows | PowerShell |

## What is built

| Spec | Status | Where |
|---|---|---|
| FR-1 Directory and search, filter, export | Done | Console: *Alumni directory* (search, School → Department → Programme, year, status, teaching-assistant candidates, CSV export) |
| FR-2 Alumni self-service and identity check | Done | PWA registration matches student number + surname + graduation year against Registrar records, **then proves it with a one-time code sent to the phone or email the Registrar holds**; profile and work history editing; forgotten-password reset by email |
| FR-3 Automated tracer surveys + TA flag | Done | Surveys at 6 months, 1 year and 3 years, sent by WhatsApp/SMS link; answered in the PWA; strong, available graduates flagged for teaching-assistant consideration |
| FR-7 Data-freshness nudges | Done (consent-based) | Weekly WhatsApp/SMS nudge to alumni who have not confirmed their record for a year. LinkedIn is **not** consulted (see *LinkedIn* below for why) |
| FR-4 Outcome dashboards | Done | Console: *Graduate outcomes*: employment, further study and entrepreneurship by School / Department / Programme / year, with export. Small groups are withheld |
| FR-6 Credential verification | Done | `/verify` web page and `POST /api/v1/verification/lookup` for employers and partners; alumni can give an employer a private verification link; "ask the Registrar" escalation |
| FR-8 Admin console, bulk import | Done | Console: CSV import with preview, verification queue, staff accounts, surveys, message log, employer enquiries |
| FR-9 SorotiUniERP hook | Built, **not yet run against the real ERP** | `ERP_DRIVER` = `none` (standalone, the default), `rest` or `database`. A daily sync turns graduating students into alumni records by the same rules as a spreadsheet import. Console: *SorotiUniERP sync* (test connection, preview, sync now, history) |
| LinkedIn cross-check (spec 7.4) | **Partly built; needs sign-off** | LinkedIn's official sign-in cannot show job changes, so a consent-based "periodic check" is not buildable as written. Built instead: an optional LinkedIn address the alumnus can give, and a staff *Follow-up list* for the manual search the spec allows |
| FR-5 Engagement (events, mentorship, jobs) | Done (students staff-managed) | Console: *Jobs and internships*, *Events* (each aimed at all alumni, a school, department or programme, and/or graduation years) and *Mentorship* (staff record current students and match them with alumni who offered). PWA: *Jobs & events* tab; *Mentor a current student* card on the profile. In-app only: no SMS/WhatsApp alerts for postings |
| Staff audit trail (spec Figure 1, section 9) | Done | Console: *Activity log* (ICT): record edits (field names only), verification decisions, imports, exports, staff-account changes, mentorship |
| Deployment kit, backups, ERD, handover (spec 6, 9, 10, 13) | Prepared, **not yet run on a server** | `deploy/` (Nginx, Supervisor, cron, encrypted backup script, production `.env` template), `docs/erd.md`, `docs/handover.md`, `docs/testing-checklist.md`, `docs/srs-compliance.md` |

## Easy launch (after the setup below has been done once)

Double-click **`start.cmd`** in the project folder: it builds the alumni app if needed, starts everything and opens
<http://127.0.0.1:8000>. Double-click **`stop.cmd`** to stop. Nothing to type.

## Local setup

Requires **PHP 8.3+** (with `pdo_pgsql`, or `pdo_mysql` if you stay on MySQL, `mbstring`, `intl`, `sodium`, `zip`, `gd`, `fileinfo`), **Composer 2**,
a **Supabase** project (or MySQL 8.x) and **Node 22+**.

```powershell
# 1. Backend
cd backend
composer install
copy .env.example .env          # then fill in the DB_ lines (see "Database: Supabase")
php artisan key:generate
php artisan migrate --seed      # schema, the four fixed roles, and the three survey questionnaires
php artisan sunates:create-staff you@soroti.ac.ug --role=ict_admin --name="Your Name"   # prompts for a password

# 2. Alumni PWA
cd ..\pwa
npm install

# 3. Run everything (Windows)
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 start
#   Staff console  http://127.0.0.1:8000/admin
#   Alumni PWA     http://127.0.0.1:5173   (Vite proxies /api and /u to :8000)
```

`dev.ps1` runs MySQL, Laravel, Vite, **a queue worker and the scheduler**. Surveys and nudges are queued jobs, so
without a worker they would sit unsent. On other platforms run `php artisan serve`, `php artisan queue:work`,
`php artisan schedule:work` and `npm run dev` yourself.

### One server, one sign-in (current setup)

The alumni/student app is compiled into the Laravel server, so everyone uses **one address**:

```powershell
cd pwa     ; npm run build                                     # once, and again after changing anything in pwa\
cd backend ; php artisan serve --host=127.0.0.1 --port=8000
```

Open <http://127.0.0.1:8000>: the homepage, then **Sign in**. Alumni and students go to the app (`/app`), staff are
handed to the dashboard (`/admin`). The build lands in `backend\public\app` (git-ignored, so each clone builds it once).
Student numbers use the university format `YY01600NNN` (cohort, university code `01600`, own 3 digits).
`npm run dev` on :5173 still works for live-reload while editing the app.

Optional fake data for local development (refuses to run outside `local`/`testing`; the people are invented, the
schools and programmes are Soroti University's):

```powershell
php artisan db:seed --class=DemoDataSeeder
```

### Database: Supabase

The app connects to Supabase as an ordinary PostgreSQL database; it does not use Supabase's web API, keys or sign-in.

1. Create a project with the **Data API off** and **automatic row level security on**.
2. From **Connect > Session pooler** copy the host, port (5432) and username into `backend/.env`, with the database
   password in quotes and `DB_SSLMODE=require`. Never commit `.env`.
3. `php artisan migrate --seed` creates the tables and reference data.

The free plan pauses a project that is not used for a week and keeps no backups. The app makes its own every night
(`php artisan sunates:backup`, restored with `sunates:restore`; see `BACKUP_PATH` in `.env.example`).

**Moving a MySQL site to Supabase:** `php artisan sunates:copy-to-supabase` copies every record, with its id, and checks
nothing is missing. Step-by-step for the person who runs the site: [docs/moving-to-supabase.md](docs/moving-to-supabase.md).

For a check that the connection really goes to Supabase (not only that it is encrypted), download the project's
certificate (Project Settings > Database > SSL) and set `DB_SSLMODE=verify-full` and `DB_SSLROOTCERT` to its path.

`dev.ps1` and `start.cmd` still start the portable MySQL if it is installed; it is simply unused once `.env` points at Supabase.

### Without `dev.ps1` (installed PHP and MySQL, e.g. MySQL80 service on port 3306)

Create the databases once in MySQL (`CREATE DATABASE sunates; CREATE DATABASE sunates_testing;` and grant your user
access), set `DB_PORT=3306`, `DB_USERNAME`, `DB_PASSWORD` in `backend\.env`, then run each of these in its own terminal:

```powershell
cd backend ; php artisan serve --host=127.0.0.1 --port=8000   # 1. API + staff console
cd backend ; php artisan queue:work                            # 2. sends queued messages
cd backend ; php artisan schedule:work                         # 3. daily/weekly jobs
cd pwa     ; npm run dev -- --host 127.0.0.1                   # 4. alumni app (proxies /api, /u, /verify to :8000)
```

Staff console: <http://127.0.0.1:8000/admin> · Alumni app: <http://127.0.0.1:5173> · Employer check: <http://127.0.0.1:8000/verify>.
Registration codes and password-reset links appear in `backend\storage\logs\laravel.log` in development.
`--host 127.0.0.1` matters on Windows: plain `npm run dev` listens on IPv6 `localhost` only, so `http://127.0.0.1:5173`
(the default `SUNATES_PWA_URL`, used in survey and reset links) would not open. If the alumni app shows "Something went
wrong" on every action, the backend (terminal 1) is not running: Vite answers 502 for `/api` when nothing is on :8000.

`dev.ps1` expects portable PHP and MySQL under `%USERPROFILE%\tools` (`php\`, `mysql-8.4.11-winx64\`, `mysql-8.4.ini`,
MySQL on port **3307** so it can sit beside another MySQL). Pass `-Tools <folder>` to point elsewhere. Logs go to
`%TEMP%\sunates-dev\`.

### Tests

```powershell
# a throwaway PostgreSQL for the tests (docker works the same as podman)
podman run -d --rm --name sunates-test-pg -p 127.0.0.1:54329:5432 -e POSTGRES_PASSWORD=localtest -e POSTGRES_DB=sunates_testing postgres:17-alpine

cd backend ; php artisan test     # needs that container (unit tests alone: --testsuite=Unit)
cd pwa     ; npm test             # Node's built-in runner
cd pwa     ; npm run build        # production bundle in backend\public\app (served at /app)
```

The tests wipe their database, so `phpunit.xml` pins the whole address to that local container: settings in `.env` are
ignored and the tests cannot touch Supabase. Tests use fake SMS/WhatsApp gateways and a frozen clock: nothing
is ever sent.

## Registration, verification and import (Phase 1)

**Registration (FR-2).** Registrar records are imported as `unclaimed` profiles. When an alumnus registers, student
number, surname and graduation year must all match one unclaimed record (case and extra spaces ignored). Those three
facts are often known to classmates, so a match alone does **not** claim the record: a 6-digit code is sent to the
**phone (WhatsApp, then SMS) or email the Registrar already holds for that record** (never to what the person typed),
and only that code, typed back within 15 minutes, claims and verifies it. Five wrong tries end a code; a record is sent
at most five codes a day; a new code can be asked for after a minute. Nothing is created until the code comes back, and
the chosen password is stored only as a hash, encrypted, in the meantime. A matching record **with no phone or email**,
and anything that does not match, becomes a self-declared claim in `pending` status, shown as "waiting for the
Registrar", and appears in the console's **Verification queue**, where staff *link* it to the right record (e.g. a
misspelt surname), *approve it as new*, or *reject* it. In development the code is written to
`storage/logs/laravel.log` (log drivers); nothing is sent.

**Accounts.** *Forgot your password?* in the app emails a link (60 minutes, one per minute per account) to the PWA's
*Choose a new password* screen; the reset signs the alumnus out on every device. The answer is the same whether or not
the email has an account. Changing the sign-in email in the app needs the current password; staff changing a registered
alumnus's email in the console changes their sign-in email too.

**Bulk import (FR-8).** *Import from spreadsheet* takes a CSV export. Required columns: Student number, First name,
Surname. Optional: Other names, Gender, School, Department, Programme, Graduation year/date (dd/mm/yyyy or
yyyy-mm-dd), Class of award, Date of birth, Email, Phone. Headings are matched loosely ("Reg No", "Faculty",
"Course"). *Preview* runs the whole import in a transaction and rolls it back, so the report is exactly what committing
would do. Rows are matched on student number, so re-importing is safe: Registrar-owned fields are refreshed,
alumni-entered contact details are never overwritten, and blank cells never erase data.

## Tracer surveys (FR-3, Phase 2)

**The cycle.** Every morning (09:00 Uganda time) `php artisan sunates:surveys` runs:

1. closes invitations whose window has passed;
2. invites everyone whose **6-month, 1-year or 3-year** milestone has arrived (graduation date + 6/12/36 months; if the
   Registrar only has a year, the end of that year is assumed so nobody is surveyed early);
3. sends reminders (day 7 and day 21 after the first message) to those who have not answered.

It is safe to run repeatedly: there is one invitation per alumnus per milestone, so nobody is messaged twice. An invitation
stays open for **90 days** after its milestone. **Only invitations whose window is still open are created**, so switching the
system on does not message everyone who graduated years ago (there is deliberately no back-fill; see *To confirm*). Use
`php artisan sunates:surveys --dry-run` to see exactly who would be invited before going live; the console's **Tracer
surveys** page shows the same counts plus who reaches each milestone in the next 30 days.

**The message.** WhatsApp first, falling back to SMS, with a link `…/s/<private token>`. Opening it works on any phone
with no sign-in; the token is the credential, shows only the person's first name, and is rate-limited. Registered
alumni also see waiting surveys on their profile. A message that cannot be sent (no number, opted out, provider refuses)
never blocks the survey: it stays open in the app and the failure is listed under **Messages** in the console.

**The form.** Questions appear or disappear as answers change (e.g. employer questions only for people who work).
Submissions are **idempotent**: the phone picks a submission id first, so a retry after a dropped connection is
recognised instead of duplicated. If the connection is lost, answers are **queued on the phone and sent automatically**
when the app opens, when the connection returns, or when the app comes back to the foreground, so iPhones (which cannot
retry in the background) are covered. Confirmed answers are deleted from the phone at once.

**Questionnaires** live in `backend/config/tracer_surveys.php`. They are a **starting point, not the official NCHE
instrument** (the spec does not include it). Have the QA Directorate compare them with NCHE's guidance, edit the file,
then run `php artisan sunates:sync-surveys`. Each change creates a new immutable version; answers already collected stay
attached to the exact wording they were given for, and the console shows and exports them that way.

**What an answer does.** It is stored, and also updates the alumnus's employment and further-study status on their
profile and counts as them confirming their record (so they are not nudged). **Teaching-assistant flag:** a graduate whose
class of award is *First Class* or *Second Class Upper* (`ta_eligible_classes` in `config/sunates.php`) who answers yes
to the TA question is flagged; staff can filter the directory by it. Individual answers and the CSV export (one column
per question, for NCHE reporting) are visible to Registrar and ICT staff only; QA/Dean viewers see response *rates*.

## Messages and nudges (Phase 2)

All messages go through one service (`NotificationService`): it works out which channels a person can be reached on,
respects opt-outs, tries WhatsApp then SMS, and logs every attempt (channel, template, status). The message text is
deliberately **not** stored, because survey messages contain a private link.

- **Quiet hours:** nothing is sent 19:00 to 08:00 Uganda time; queued messages wait for the morning.
- **Stopping messages:** every SMS ends with a link to a "stop" page (opening it changes nothing until the button is
  pressed, because messaging apps pre-fetch links); replying STOP on WhatsApp stops every channel; alumni can switch SMS
  and WhatsApp off in the app; staff can record a request made by phone. SMS and WhatsApp can be stopped independently.
- **Failures:** a temporary provider problem (timeout, rate limit, expired token) retries with back-off and does *not*
  fall through to the other channel, to avoid messaging someone twice; a permanent refusal (not on WhatsApp, bad
  number) moves to the next channel.
- **Nudges (FR-7):** `php artisan sunates:nudges` runs weekly. A record is stale if the alumnus has not edited it or
  answered a survey for **a year**. At most one nudge per quarter and three a year; nothing to anyone who heard from us
  in the last 14 days; a cap of 200 per weekly run (`NUDGES_DAILY_LIMIT`, named before the run became weekly) protects
  the SMS budget; `--dry-run` shows who would be nudged.
- **Delivery receipts:** WhatsApp reports by webhook (signature-checked, receipts that arrive out of order never move a
  message backwards). MTN is polled every 15 minutes (`sunates:sync-delivery-status`).
- **Console → Messages** shows the log, 30-day counts, and (ICT) a **send a test message** form for checking credentials.

### Going live with MTN SMS and WhatsApp

Messaging runs in **log-only mode** (`SMS_DRIVER=log`, `WHATSAPP_DRIVER=log`) until configured: messages are written
to `storage/logs/laravel.log` and nothing is sent. To go live, with the Directorate of ICT:

1. **MTN:** register on developers.mtn.com, subscribe to the SMS API, put the credentials in `backend/.env`
   (`MTN_SMS_CLIENT_ID`, `MTN_SMS_CLIENT_SECRET`, `MTN_SMS_SENDER`; override `MTN_SMS_BASE_URL` / `MTN_SMS_TOKEN_URL` if
   MTN gives sandbox values), set `SMS_DRIVER=mtn`, then use **Messages → Send a test message**.
2. **WhatsApp:** create a Meta Business app with the WhatsApp Cloud API, fill `WHATSAPP_PHONE_NUMBER_ID`,
   `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_APP_SECRET`, choose a `WHATSAPP_VERIFY_TOKEN`, and set `WHATSAPP_DRIVER=cloud`.
   Register the webhook `https://<your-domain>/api/webhooks/whatsapp` (subscribe to *messages*).
3. **Create five message templates** in Meta Business Manager (business-initiated messages must use approved templates;
   names are configurable in `config/sunates.php`). Suggested bodies, with `{{n}}` filled in this order:
   `sunates_survey_invite`: "Hi {{1}}, Soroti University would like to hear how you are doing {{2}} after graduating. It
   takes 2 minutes: {{3}}" · `sunates_survey_reminder`: "Hi {{1}}, your Soroti University graduate survey is still open.
   It takes 2 minutes: {{2}}" · `sunates_profile_nudge`: "Hi {{1}}, please confirm your Soroti University alumni details
   are up to date: {{2}}" · `sunates_register_invite`: "Hi {{1}}, join the Soroti University alumni network and keep
   your details current: {{2}}" · `sunates_registration_code` (*authentication* category, one parameter: the code; Meta
   supplies the wording for authentication templates). Add a footer such as "Reply STOP to stop messages" to the first
   four. Meta decides each template's category and therefore its price; confirm with ICT.
4. Set `SUNATES_PWA_URL` and `APP_URL` to the real https addresses (survey links and the stop link are built from them).

> **Honesty note:** both provider adapters are built to the providers' published API documentation and tested against
> faked HTTP responses. They have **not** been run against live MTN or Meta accounts (that needs the university's
> credentials). Use the test-message form before relying on them; every URL is configurable.

### Production: the two background processes

Surveys, reminders and nudges only happen if both of these are running:

```
# cron, every minute: runs the daily/weekly jobs
* * * * * cd /var/www/sunates/backend && php artisan schedule:run >> /dev/null 2>&1

# Supervisor (or systemd): keeps the queue worker alive
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

After each deployment: `php artisan migrate --force && php artisan sunates:sync-surveys`.

## Outcome dashboards (FR-4, Phase 3)

*Graduate outcomes* in the console shows what graduates are doing: **employment** (employed, self-employed, seeking
work, studying full time, other), **further study** (studying now or planning to) and **entrepreneurship** (started a
business), as stat tiles, a stacked bar per group and a full table. Compare by School, Department, Programme or
graduation year; narrow by any of those and by graduation-year range; export exactly what is on screen to CSV. It is open
to every staff role (Deans, QA and Top Management use the QA/Dean viewer role) because it shows aggregates only.

- **Two data sources.** *Tracer surveys* (the rigorous one: pick the 6-month, 1-year or 3-year survey, or each alumnus's
  most recent answer, so people are counted once, not once per survey) or *alumni profiles* (the latest status graduates
  recorded themselves, available from day one before any survey has come back; it has no "started a business" figure).
- **Small groups are withheld.** A group with fewer than **5** respondents (`DASHBOARD_MIN_CELL_SIZE`) is shown as
  "fewer than 5" with no percentages, on screen and in the export, so a table cut finely enough cannot reveal what one
  identifiable graduate said. The same rule hides a whole view that is too small.
- **Response rate** is answered / *closed* surveys (answered + expired); surveys still open are not counted as missed.
  For the profile source the equivalent is "graduate records with a known status".
- Charts use a colour-blind-checked palette (see `public/css/admin.css`); every figure is also in the table and in
  hover/keyboard tooltips, and each bar has a text equivalent for screen readers.

## Credential verification (FR-6, Phase 3)

Employers and partner institutions can check that someone graduated, without contacting the Registrar.

- **The page** is `/verify` (server-rendered, no sign-in, no app). Enter the organisation, the graduate's full name and,
  optionally, programme and year. **Partners** can call `POST /api/v1/verification/lookup` with the same fields.
- **What comes back** is `verified` / `not_found` / `ambiguous`, and for a verified graduate **programme and graduation
  year only**: never a student number, contact details, class of award or school (spec section 9).
- **Only Registrar-held records can be verified:** a record with a student number whose graduation has happened. A claim
  someone typed in themselves, even one staff approved as new, is never confirmed.
- **It never lists candidates.** If a name fits several graduates the answer is "ambiguous" and describes none of them;
  adding programme and year usually settles it. Names match in any order, ignoring case, accents, hyphens and
  apostrophes, as whole words ("Amina" does not match "Aminata"). A single name or initials are refused as too vague.
- **Not found or unclear?** The page offers "Ask the Registrar's office to check". The enquiry (organisation, contact
  details, what was asked) appears under **Employer enquiries** in the console for Registrar/ICT staff, who reply from
  their own email and mark it dealt with.
- **Alumni can give employers a link.** In the app, a verified graduate creates a private link (`/verify/<token>`,
  90 days, up to 5 at a time, withdrawable). The employer sees their name, programme and year confirmed. The alumnus
  sees how often each was opened. Links stop working if the graduate can no longer be confirmed.
- **Abuse limits:** the lookup is unauthenticated, so it is limited to 20 per minute and 200 per day per address,
  enquiries to 5 per hour, and enquiries carry a hidden bot trap. Every lookup is logged, including ones that find nobody.
- **The log is kept apart from profile data** (spec section 9): `credential_verification_requests` holds only who asked,
  what they typed and what we answered, with no profile data and no foreign keys, so it can be moved to its own database
  by setting `VERIFICATION_DB_CONNECTION` to a second connection in `config/database.php`. It is deleted after 730 days
  (`sunates:prune-verification-data`, monthly), along with resolved enquiries and long-dead links; unresolved enquiries
  are never pruned.
- **Production routing:** `/verify` and `/u` are served by Laravel, not the PWA. Route them (with `/api`, `/admin` and
  `/livewire`) to PHP-FPM in Nginx, and everything else to the PWA's `index.html`.

## SorotiUniERP hook (FR-9, Phase 4)

SUN Alumni runs standalone at launch (spec section 2.4): `ERP_DRIVER=none`, alumni come from Registrar spreadsheets, and
nothing below runs. Once SorotiUniERP is in active use, ICT switches the hook on and a graduating student's ERP
record becomes an alumni record without anyone typing it again. The ERP is read behind one interface
(`GraduateSource`), so going live is a setting, not a code change, and nothing in the profile or survey code knows
the ERP exists. **This has been tested against a stand-in ERP (a paged REST API with its own field names, and a
database view), not against SorotiUniERP itself, whose interface was not available.**

**Two ways to read it** (spec section 7.1), chosen with `ERP_DRIVER` in `backend/.env`:

| `ERP_DRIVER` | Reads from | Settings |
|---|---|---|
| `none` | nothing (standalone) | none |
| `rest` | the ERP's REST API | `ERP_REST_BASE_URL` (must be `https://`), `ERP_REST_PATH`, `ERP_REST_TOKEN`, `ERP_REST_AUTH` (`bearer`, `header` or `none`), `ERP_REST_TOKEN_HEADER`, `ERP_REST_DATA_KEY`, `ERP_REST_SINCE_PARAM`, `ERP_REST_PAGE_PARAM`, `ERP_REST_SIZE_PARAM`, `ERP_REST_PAGE_SIZE` |
| `database` | a read-only view in the ERP database | `ERP_DB_CONNECTION` (a connection you add to `config/database.php`, ideally with a read-only user), `ERP_DB_TABLE` |

The ERP's field names are mapped with `ERP_FIELD_MAP`, a JSON object of *our column → the ERP's field*, for example
`ERP_FIELD_MAP='{"student_number":"regNo","last_name":"familyName","programme":"course.name","status":"state","updated_at":"modifiedAt"}'`
(dot notation reaches nested JSON; `null` means the ERP does not have it). Our columns are `student_number`, `first_name`,
`last_name`, `other_names`, `gender`, `date_of_birth`, `school`, `department`, `programme`, `graduation_year`,
`graduation_date`, `class_of_award`, `email`, `phone`, plus `status` (see below) and `updated_at`.

**What the ERP team needs to provide (REST).** One authenticated `GET` that pages and, ideally, filters by change date:

```
GET {ERP_REST_BASE_URL}{ERP_REST_PATH}?page=1&per_page=200&updated_since=2026-09-30T08:00:00+03:00
Authorization: Bearer <token>

200 {"data": [ {"student_number": "SU/2026/001", "first_name": "...", "last_name": "...", "programme": "...", ... } ]}
```

It is read page by page until an empty page, so an ERP that caps its page size is still read in full. If the ERP also
holds students who have not graduated, map `status`: only records whose status is one of `graduated`, `alumnus`, `alumna`,
`alumni` (any case; `graduated_values` in `config/sunates.php`) are taken. With no status field, every record the ERP
exposes is assumed to be a graduate, so expose graduates only.

**The rules are the spreadsheet import's** (`AlumniImportService`), so a record means the same whichever way it arrived:
matched on student number; names, programme, graduation details and class of award are refreshed from the ERP; an
alumnus's own email and phone are never overwritten; a blank ERP field never erases what we hold; nothing is deleted;
a record the Registrar deleted is not brought back; new schools, departments and programmes are created. New records are
*unclaimed* (the graduate claims theirs when they register), and the sync never changes the alumnus's "last confirmed"
date, so it neither counts as a confirmation nor starts any messaging.

**Safety.**
- The whole feed is read **before** anything is saved: if the ERP fails half-way, nothing is saved and the run says why.
- A record that cannot be used (no surname, bad year) is turned away **by student number** and the rest still go in.
  While anything is being turned away, the next sync re-reads from the same point instead of skipping past it.
- Each sync asks only for records changed since the last good one, less a 24-hour overlap (so clock or time-zone
  differences cannot drop a change); "Re-read everything" ignores that. Without an `updated_at` mapping every sync
  reads everything, which is fine, just slower.
- Only one sync runs at a time; a run left "running" by a stopped worker is written off after 30 minutes.
- A feed larger than `ERP_MAX_RECORDS` (default 100,000), an ERP that ignores paging, or a credential that would travel
  over plain `http://` to another machine are all refused.
- Credentials are never shown on the console page or in error messages.

**Running it.** `php artisan sunates:sync-erp` (`--dry-run` to preview, `--full` to re-read everything) runs daily at
`ERP_SYNC_AT` (default 02:30 Uganda time) through the scheduler, and does nothing while the integration is off. Console
page **SorotiUniERP sync** (Registrar and ICT can read it; only ICT can run anything): shows whether the hook is on and where
it reads from, *Test the connection* (checks the first record has the fields we need, without saving anything),
*Preview*, *Sync now*, *Re-read everything*, and the history of every run with its counts and problems. Syncs started
from the console run on the queue worker.

## LinkedIn (spec section 7.4): what is and is not built

The spec's design is an opt-in where an alumnus connects their LinkedIn account and we periodically check their own
profile for changes. **That cannot work with LinkedIn's official API**, going by LinkedIn's own documentation (Microsoft
Learn, *Sign In with LinkedIn using OpenID Connect* and *3-legged OAuth*, read 1 Oct 2026):
- the official sign-in returns only the member's name, photo, locale and email. It returns no employer, job title or
  headline, so there is nothing to compare and a job change would never show up;
- access tokens last 60 days and programmatic refresh is offered to "a limited set of partners", so an ordinary app
  could only re-check someone who signs in to LinkedIn through us again every two months.

Building the connection anyway would collect LinkedIn credentials and data and gain nothing from them, so it was **not
built**. The spec asks for this feature to be flagged to the Registrar and the Directorate of ICT before development,
and this is that flag. What is built is the spec's own fallback, kept careful:
- **An optional LinkedIn address** in the alumnus's profile (PWA, "LinkedIn profile (optional)"). It is checked to be
  a real `linkedin.com/in/...` address and stored in one fixed form; only Registrar and ICT staff ever see it; nothing
  ever contacts LinkedIn about them. The wording tells them exactly what it is for.
- **A staff *Follow-up list*** (Registrar and ICT) of graduates who are *genuinely* non-responsive, for the occasional
  manual search. Someone is listed only if the Registrar's records confirm they graduated, they have not confirmed their
  own record for over a year, they have **not** asked to stop all messages, and nobody has looked for them in the last
  180 days; and either we messaged them at least twice in the last year and heard nothing (*Did not respond*), or we hold no
  phone number for them (*No phone number*). Staff search by hand on LinkedIn's own website (a ready-made search link is
  provided, or the address the graduate gave), record what they found (found and updated / already right / not found /
  not sure), and the person drops off the list. A look is never counted as the alumnus confirming their record, so we keep
  asking them. The record page shows who looked and what they found.

If LinkedIn later grants this project access to richer, consented profile data, a connection can be added as a new
source without touching the rest; until then the above is what the spec's own fallback calls for.

## Access (spec section 9)

| | Alumni PWA / API | Directory (names, programme, outcomes) | Contact details, editing | Verification queue, import, **individual survey answers, message log, employer enquiries** | Outcome dashboards, surveys overview | Staff accounts, test messages |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| Alumni | own record only | | | | | |
| Registrar | | yes | yes | yes | yes | |
| ICT admin | | yes | yes | yes | yes | yes |
| QA / Dean viewer | | yes (read-only) | **no** | **no** | yes | |
| Employer / partner (no account) | | | | | | `/verify` only |

The *SorotiUniERP sync* page and the *Follow-up list* are Registrar/ICT pages (QA/Dean viewers cannot open either);
only ICT can start an ERP sync. *Jobs and internships*, *Events* and *Mentorship* (FR-5) are Registrar/ICT pages;
the *Activity log* (audit trail) is ICT only.

Alumni use the API with bearer tokens (30 days, one per device). Staff use session sign-in to the console; staff cannot
use the alumni API and alumni cannot enter the console. QA/Dean viewers deliberately receive no personal contact details
(not in pages, search, exports or the browser payload). Confirm this with the Registrar and QA Directorate.

### API (`/api/v1`)

Public: `GET reference/programmes`, `GET reference/options`, `POST auth/register` (5/min/IP; 202 with a `challenge` when a
code was sent to the record's contact, 201 with a token for a pending claim), `POST auth/register/verify` (the 6-digit
code; 10/min/IP), `POST auth/register/resend` (5/min/IP), `POST auth/login` (5/min per email+IP and 20/min per IP),
`POST auth/forgot-password` and `POST auth/reset-password` (5/min/IP), `GET surveys/{token}` and
`POST surveys/{token}/responses` (30/min/IP; the token is the credential).
Alumni (bearer token, 60/min per account): `POST auth/logout`, `GET me`, `GET|PUT me/profile` (including the optional
`linkedin_url`; changing `email` needs `current_password`), `GET|POST me/employment-records`,
`PUT|DELETE me/employment-records/{id}`, `GET me/surveys`, `GET|PUT me/notification-preferences`, `GET me/jobs`,
`GET me/events`, `GET|PUT me/mentoring`.
Employer verification (no sign-in, rate-limited): `POST verification/lookup`. Alumni also: `GET|POST me/credential-links`, `DELETE me/credential-links/{id}`.
Provider callbacks: `GET|POST /api/webhooks/whatsapp` (verify token + `X-Hub-Signature-256`). Server-rendered:
`GET|POST /u/{token}` ("stop messaging me"), `GET|POST /verify`, `POST /verify/enquiry`, `GET /verify/{token}`.

## Design decisions worth knowing

- **Freshness date.** `alumni_profiles.profile_updated_at` means "the alumnus themselves confirmed this" (a profile
  edit or a survey answer). Staff edits do not move it. The nudge engine depends on that.
- **Nothing personal is cached on the phone.** The service worker caches the app shell and the public reference lists
  only; the token is the only thing kept in `localStorage`, plus survey answers that are waiting to send (deleted once
  confirmed). Alumni often use shared phones. The browser end-to-end runs check this.
- **App-level offline queue, not Workbox Background Sync.** It works identically on Android and iOS and avoids storing
  credentials in a service-worker queue.
- **Export safety.** CSV cells beginning `= + - @` are prefixed with `'` so spreadsheet formulas typed by alumni cannot run
  when staff open an export (real phone numbers are left alone).
- **CORS** is limited to `CORS_ALLOWED_ORIGINS`. In production, serve the PWA from the same origin as the API.
- **No default credentials anywhere.** Staff accounts come from `sunates:create-staff` or the console.

## To confirm with the Registrar / QA Directorate / ICT

- **The questionnaires** are a draft, not the NCHE instrument (see above).
- **Contacting alumni who have not registered.** By default they are neither surveyed nor nudged
  (`SURVEY_INCLUDE_UNCLAIMED`, `NUDGES_INCLUDE_UNCLAIMED`), because they have not been through the consent step. Most of
  the alumni base starts in this state, so this decides how many people the first survey reaches. Decide it as part of
  the data-protection review (spec section 4).
- **No back-fill.** Graduates whose 6-month/1-year/3-year window closed before launch are never surveyed. A one-off
  survey for them is possible but is a separate decision.
- **Timing and limits:** 90-day window, reminders at day 7 and 21, quiet hours 19:00 to 08:00, nudges after a year of
  silence, one per quarter, three per year, at most 200 per weekly run. All in `config/sunates.php`.
- **Teaching-assistant criteria:** First Class / Second Class Upper plus a yes. Confirm the class-of-award wording the
  Registrar actually uses.
- **Survey answers update the profile** (employment and further-study status) and count as confirming the record.
- **WhatsApp first, then SMS.** Reverse the order in `channel_priority` if SMS is cheaper or more reliable.

## To confirm for Phase 3

- **No opt-out from employer verification.** Graduation is a Registrar fact, so any employer can confirm it from a name
  (without ever seeing more than programme and year). Alumni can choose *not* to hand out links, but cannot stop a
  lookup. Confirm this with the data-protection review; adding an opt-out is small.
- **Employers are not identified beyond what they type.** There is no sign-in, email confirmation or CAPTCHA, only rate
  limits and the log. If misuse appears, ICT can add a CAPTCHA to the page or issue API keys to partner institutions.
- **Verification log retention (730 days)** and where it lives (same database unless `VERIFICATION_DB_CONNECTION` is set).
- **Dashboard small-group threshold (5)** and the **profile-status data source**, which is broader but less rigorous than
  the surveys.
- **Outcome definitions:** "in work" = employed + self-employed; "further study" = studying now or planning to;
  "started a business" = the survey's yes/no question.

## To confirm for Phase 4

- **The ERP interface.** Which mode (REST or database view), the exact endpoint, how to authenticate, what the ERP calls
  each field, and how a graduate is told apart from a current student. The hook is built to a plain contract (above) and a
  field map; once SorotiUniERP is live, run *Test the connection* and *Preview* before the first real sync.
- **ERP wins for Registrar-owned fields.** Once the ERP is connected, names, programme, graduation details and class of
  award are refreshed from it whenever it changes, overwriting spreadsheet imports and manual console edits to those
  fields. Alumni-maintained details are never overwritten. Confirm that the ERP is to be the authority.
- **New ERP graduates are not contacted.** They arrive as unclaimed records and only receive surveys and nudges if
  `SURVEY_INCLUDE_UNCLAIMED` / `NUDGES_INCLUDE_UNCLAIMED` are switched on after the data-protection review.
- **LinkedIn.** Sign off the departure from spec section 7.4 explained above, the follow-up thresholds (two unanswered
  nudges; 180 days before someone is suggested again; anyone who stopped all messages is never suggested) and whether
  staff searching for named graduates by hand is acceptable under the data-protection review. The wording next to the
  LinkedIn address field in the app is a draft for that review.

## Open items

- **Current students have no accounts.** Mentorship works with a staff-kept student list because no process for
  verifying a current student's identity has been decided. If students should sign in, that needs a decision (and a
  data-protection check) first.
- **Job and event alerts are in-app only.** Sending them by SMS/WhatsApp would need new Meta-approved templates and an
  SMS budget decision.
- **The SorotiUniERP hook has not been run against SorotiUniERP**, and the MTN SMS and WhatsApp adapters have not been
  run against live accounts (MTN's SMS API needs OAuth client credentials from developers.mtn.com; MTN MoMo payment
  sandbox keys are a different product and cannot send SMS).

- Spreadsheet import is CSV only; add `.xlsx` if the Registrar's files cannot easily be saved as CSV UTF-8.
- Production hosting, domain, TLS and backups (spec section 10) are still to be confirmed with ICT. The kit in `deploy/`
  is prepared but has not been run on a server.
- The data-protection review should complete before alumni data is collected at scale. The consent wording on the
  registration screen is a draft for that review.
- Reference-data screens (rename or merge schools, departments, programmes) are not built; the import creates them.
- Registration codes and password resets need a working mail relay (`MAIL_*`) and, for WhatsApp, the approved
  `sunates_registration_code` template before go-live.
- Surveys are in English only; Luganda/Ateso translations would need per-language questionnaire versions.
