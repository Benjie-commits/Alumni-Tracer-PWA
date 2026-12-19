# Moving the site from MySQL to Supabase

For whoever runs the live site on Windows. It takes about 30 minutes; the site is offline for a few of them.

**What happens:** every record (alumni, staff and alumni accounts with their passwords, survey answers, jobs,
events, mentorships, the activity log) is copied from MySQL into Supabase, and the site then uses Supabase.
Your MySQL database is only read, never changed. If anything looks wrong, you can switch back in one line.

Do it at a quiet time (evening), on the computer that runs the site.

---

## 1. Get the latest version

In the project folder (`Alumni-Tracer-PWA`), in a terminal:

```
git checkout main
git pull
cd backend
php artisan migrate
cd ..\pwa
npm run build
cd ..
```

## 2. Let PHP talk to Supabase (once)

1. Open `php.ini` in your PHP folder (with the portable setup: `%USERPROFILE%\tools\php\php.ini`).
2. Find these two lines and delete the `;` at the start of each:
   ```
   ;extension=pdo_pgsql
   ;extension=pgsql
   ```
3. Save. In a new terminal, `php -m | findstr pgsql` must show `pdo_pgsql` and `pgsql`.

## 3. Your Supabase access (once)

1. Accept the Supabase invitation sent to your email, and sign in.
2. Open the project. Note: it is the **live** database from now on; testing happens elsewhere.
3. **Set your own database password:** Project Settings → Database → **Reset database password**. Save it in your
   password manager. Nobody else needs it, and it is never sent by email or chat.
4. **Download the certificate:** Project Settings → Database → SSL Configuration → **Download certificate**.
   Save it as `backend\storage\supabase-ca.crt` in the project folder.
5. On the same page, switch on **Enforce SSL on incoming connections**.
6. Click **Connect** (top of the page) → **Session pooler**. Keep this open: you need the host, port and user.

## 4. Add the Supabase details to `backend\.env`

Open `backend\.env` in Notepad. **Leave the existing `DB_` lines as they are.** Add at the end, with your values:

```
SUPABASE_DB_HOST=aws-0-eu-west-2.pooler.supabase.com
SUPABASE_DB_PORT=5432
SUPABASE_DB_DATABASE=postgres
SUPABASE_DB_USERNAME=postgres.abcdefghijklmnop
SUPABASE_DB_PASSWORD="the password from step 3"
SUPABASE_DB_SSLMODE=verify-full
SUPABASE_DB_SSLROOTCERT="C:/full/path/to/Alumni-Tracer-PWA/backend/storage/supabase-ca.crt"
```

Use forward slashes `/` in the certificate path, and keep the password in quotes. Save.

## 5. Copy the records

With the site running as usual, in a terminal in the `backend` folder:

```
php artisan config:clear
php artisan down
php artisan sunates:copy-to-supabase
```

- `php artisan down` shows visitors a "back soon" page and pauses background jobs, so nothing changes during the copy.
- The copy shows what it will copy from and to, and asks **Copy every record now?** Type `yes`.
- At the end there is a table: every line must say **ok**, followed by **Every record was copied.**
- Making the tables takes a few minutes, longer on a slow connection. If nothing moves for 10 minutes, the internet
  connection probably dropped: press Ctrl+C and run `php artisan sunates:copy-to-supabase --replace` (the half-made
  copy in Supabase is erased and made again; MySQL is never changed).

If it says anything else, stop here, run `php artisan up` (the site carries on with MySQL as before), and send a
screenshot.

## 6. Switch the site to Supabase

1. In `backend\.env` change the line `DB_CONNECTION=mysql` to:
   ```
   DB_CONNECTION=supabase
   ```
2. Save, then in the `backend` folder:
   ```
   php artisan config:clear
   php artisan up
   ```
3. Restart the site: run `stop.cmd`, then `start.cmd`.

## 7. Check

- Sign in to the staff console. Staff sign in again once; alumni on phones stay signed in.
- The dashboard shows the same numbers as before (alumni records, registered, surveys).
- Open an alumni record and the Activity log.

## 8. Backups

Supabase's free plan keeps **no backups**. The site makes one itself every night at 01:30 while it is running,
into `backend\storage\app\private\backups` (the newest 14 are kept).

- Make one now, after the switch: `php artisan sunates:backup`.
- **Strongly recommended:** keep a copy off this computer. Add to `backend\.env` a folder that OneDrive or Google
  Drive syncs, then `php artisan config:clear`:
  ```
  BACKUP_PATH="C:/Users/YOU/OneDrive/SUN Alumni backups"
  ```
- The files contain personal data. Do not email them or put them anywhere public.
- To put a backup back (only if something has gone badly wrong): `php artisan sunates:restore`. It uses the newest
  file, asks before changing anything, and refuses to erase a database that holds records unless `--replace` is added.

## Going back to MySQL

Set `DB_CONNECTION=mysql` in `backend\.env`, then `php artisan config:clear` and restart. MySQL has everything as
it was at the moment of the copy. Anything added after the switch is only in Supabase.

## Good to know

- Supabase pauses a free project after a week without use. A site in daily use stays awake; if it is ever paused,
  sign in to Supabase and press **Restore**.
- Keep the MySQL folder for a few weeks after the switch, as an extra copy.
- If Supabase ever replaces its certificate, download the new one (step 3.4) over the old file.
