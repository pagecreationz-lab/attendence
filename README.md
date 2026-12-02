# Revampfy Attendance

Revampfy uses Laravel 12 for the admin panel and CodeIgniter 4 for the employee clock. Both apps read and write the same MySQL database. The interface uses HTML, CSS, Blade and vanilla JavaScript.

## Local setup

Install PHP 8.2 or later with the Laravel extensions plus `intl`, `mysqli` and `pdo_mysql`. Install Composer 2 and start MySQL. The setup below uses PowerShell from the project root.

1. Create the database and a local database account as a MySQL administrator. Enter your own password.

   ```sql
   CREATE DATABASE revampfy_attendance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'revampfy'@'localhost' IDENTIFIED BY 'replace-with-a-strong-password';
   GRANT ALL PRIVILEGES ON revampfy_attendance.* TO 'revampfy'@'localhost';
   ```

2. Copy the environment templates.

   ```powershell
   Copy-Item admin/.env.example admin/.env
   Copy-Item employee/.env.example employee/.env
   ```

   Set `DB_PASSWORD` in `admin/.env` and `database.default.password` in `employee/.env` to the database password. The two apps must point to the same database.

3. Install dependencies, migrate the shared schema, and create your administrator. The command prompts for a password without displaying it.

   ```powershell
   cd admin
   composer install --no-dev
   php artisan key:generate
   php artisan migrate --force
   php artisan revampfy:admin admin@example.com
   cd ../employee
   composer install --no-dev
   cd ..
   ```

4. Start each app in a separate terminal from the project root.

   ```powershell
   cd admin
   php artisan serve --host=127.0.0.1 --port=8000
   ```

   ```powershell
   cd employee
   php spark serve --host 127.0.0.1 --port 8081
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

For deployment, serve each application's `public` directory from a PHP host, set each public URL in its environment file, enable HTTPS, and configure secure session cookies. Run schema migrations from the Laravel app only.

## Restart with XAMPP on Windows

If PHP is available through XAMPP but absent from PATH, start MySQL in the XAMPP Control Panel. Run each block in a separate PowerShell terminal from the project root.

```powershell
cd admin/public
& C:\xampp\php\php.exe -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

```powershell
cd employee/public
& C:\xampp\php\php.exe -d extension=intl -S 127.0.0.1:8081 -t . ../vendor/codeigniter4/framework/system/rewrite.php
```
