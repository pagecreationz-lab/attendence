# Revampfy Attendance

Revampfy uses Laravel 12 for the admin panel and stores attendance in Supabase Postgres. The CodeIgniter employee portal is disabled. The interface uses HTML, CSS, Blade and vanilla JavaScript.

## Configure Supabase

1. Open your Supabase project and go to **Connect → Session pooler**. Copy the Postgres URI on port `5432`. Replace the password placeholder with your database password, percent-encoding reserved characters in the password.
2. In the Supabase SQL Editor, create the app schema. Keep this schema outside the Data API's exposed schemas.

   ```sql
   CREATE SCHEMA IF NOT EXISTS attendance;
   ```

3. Use these settings in `admin/.env` for local access and in **Vercel → Settings → Environment Variables** for production.

   | Variable | Value |
   | --- | --- |
   | `DB_CONNECTION` | `pgsql` |
   | `DB_URL` | The Session pooler URI, with the database password filled in. Store it as a secret. |
   | `DB_SCHEMA` | `attendance` |
   | `DB_SSLMODE` | `require` |

   Use the Session pooler because Laravel sets the schema search path when it connects. Give Preview deployments a separate database if you enable them.

If you are switching from a populated MySQL database, back it up and transfer your existing records before cutting over. Laravel migrations create the PostgreSQL tables and do not transfer MySQL data.

## Local setup

Install PHP 8.2 or later with the Laravel extensions and `pdo_pgsql`, and install Composer 2. If you also run the disabled employee portal, enable `intl` and `pgsql`. The setup below uses PowerShell from the project root.

1. Copy the environment template if you don't have an `admin/.env` file.

   ```powershell
   Copy-Item admin/.env.example admin/.env
   ```

   Fill in the Supabase settings above. Run `php artisan config:clear` from `admin` if you previously cached the Laravel configuration.

2. Install dependencies and run the migrations. For a fresh database, the last command creates the `superadmin` user and prompts for its password.

   ```powershell
   cd admin
   composer install --no-dev
   php artisan key:generate
   php artisan migrate --force
   php artisan revampfy:admin admin@example.com
   ```

3. Start the admin panel from the project root.

   ```powershell
   cd admin
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   Open [Admin panel](http://127.0.0.1:8000/) and sign in. Create shifts and assign one when adding each employee. Employee self-service login is disabled; attendance is entered by authorized Super Admin and Manager accounts.

## Attendance behavior

- Attendance is admin-controlled. Administrators record punch-in, break start/end, permission start/end, punch-out, absence and leave; the employee portal is view-only.
- Each employee is assigned to a configurable shift. Worked days are marked Late automatically when punch-in is after the shift start plus its grace period.
- Administrators and authorized Managers record Punch in, Punch out and On leave. Late is calculated automatically from the assigned shift. Days without a record display as Unmarked.
- Filter by date, status, employee name, code or department. CSV export uses the selected filters and includes notes.
- Employee self-service login is disabled. Employee records do not require passwords.
- Portal roles are **Super Admin** and **Manager**. Super Admin signs in with username `superadmin` and creates username-based Manager accounts. Each Manager receives only the selected menu/function permissions: Overview, Attendance, Shift & Timings, Reports, and/or Employees.
- Bulk employee CSV headers are `code,name,department,shift,joined_on`. The shift value must match a configured shift name.

## Deploy the admin panel to Vercel

1. Import the repository into Vercel with **Root Directory** set to `admin` and **Framework Preset** set to **Container**. Vercel uses `admin/Dockerfile.vercel`.
2. In Production environment variables, add the Supabase settings above, set `APP_URL` to the public HTTPS URL, and set `APP_KEY` to a persistent key generated with `php artisan key:generate --show` from `admin`.
3. Run `php artisan migrate --force` from `admin` in a terminal configured for the target Supabase database. Deploy or redeploy, then check `/up` and sign in at `/login` to verify the database connection.

## Restart with XAMPP on Windows

If PHP is available through XAMPP but absent from PATH, enable `extension=pdo_pgsql` in `C:\xampp\php\php.ini` or load it with `-d extension=pdo_pgsql` as shown below. Run each block from the project root.

```powershell
cd admin/public
& C:\xampp\php\php.exe -d extension=pdo_pgsql -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

```powershell
cd employee/public
& C:\xampp\php\php.exe -d extension=intl -S 127.0.0.1:8081 -t . ../vendor/codeigniter4/framework/system/rewrite.php
```
