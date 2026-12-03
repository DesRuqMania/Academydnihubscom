# Deploying DNI Hub Academy on WhoGoHost (cPanel)

## 1. Upload
1. Zip is already structured as `dni-hub-academy/`. Upload it with cPanel > File Manager and extract it.
2. Move the **contents** of that folder so they sit directly in `public_html/academy.dnihubs.com/`
   (so that `public_html/academy.dnihubs.com/public/index.php` exists).

## 2. Document root
cPanel > Domains > Manage `academy.dnihubs.com` > set Document Root to
`public_html/academy.dnihubs.com/public`.
(A root `.htaccess` is included as a safety net if you leave it pointing at the project folder.)

## 3. PHP
cPanel > Select PHP Version: choose **8.1 or newer** and enable `pdo_mysql`, `mbstring`, `iconv`, `dom`, `gd`
(also `pdo_sqlite` if you want to import the bundled SQLite data).

## 4. Database and `.env`
1. cPanel > MySQL Database Wizard: create a database and a user, give it ALL PRIVILEGES.
2. Edit `.env`: `DB_HOST=localhost`, and set `DB_NAME` / `DB_USER` / `DB_PASSWORD` exactly as cPanel shows
   them, **including the cPanel prefix** (your cPanel account is `dnihubs1`, so names look like `dnihubs1_academy`).
3. Set `ADMIN_PASSWORD` to something strong before the first run.

## 5. Certificates and email libraries (Composer)
`vendor/` is not included. Run `composer install --no-dev --optimize-autoloader` either in cPanel Terminal
inside the project folder, or on your computer, then upload the generated `vendor/` folder.
Without it the site works, but certificate PDFs and SMTP email will not.

## 6. Create the tables (two ways)
**A. Keep your existing course content** (needs Terminal or a one-time cron job, and the `pdo_sqlite` PHP extension):
run `php scripts/import-sqlite.php` FIRST, before anyone visits the site. `data/academy.db` holds the previous
installation (5 courses, 25 lessons, 30 questions, 2 users). The importer creates the tables itself. Delete the
`data/` folder afterwards.

**B. Start fresh:** just visit the site once. The app creates its tables, the admin account and four sample courses
(set `SEED_SAMPLE=false` in `.env` to skip the samples). Or run `php scripts/init-db.php`.

Do not mix the two: importing into a database that already has accounts or sample courses skips conflicting rows.

## 7. SSL
cPanel > SSL/TLS Status > run AutoSSL. `COOKIE_SECURE=true` needs HTTPS to keep logins.

## Troubleshooting
Set `APP_DEBUG=true` temporarily to see the real error on screen, and check cPanel > Errors.
Switch it back to `false` afterwards.
