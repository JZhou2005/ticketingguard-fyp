# SentinelCart FYP Setup and Testing Guide

This Laravel prototype demonstrates the **Core Backend Infrastructure and Threat Mitigation Engine** through a small limited-ticket transaction website.

## First-time setup

1. Open the XAMPP Control Panel and start **MySQL**.
2. From PowerShell, open the project:

   ```powershell
   cd "C:\Users\User\OneDrive\Documents\ChatGPT\FYP"
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan serve
   ```

3. Open <http://127.0.0.1:8000>.

The database is `fyp_security_engine`. The timezone is `Asia/Kuala_Lumpur`. No npm build is required because the stylesheet is served directly from `public/css/app.css`.

## Demonstration accounts

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@fyp.test` | `Admin123!` |
| Normal user | `user@fyp.test` | `User123!` |

These credentials are for a local demonstration only.

## Main demonstration

1. Log in as the normal user.
2. Add a limited item to the cart.
3. Submit checkout. Laravel starts a database transaction and reads each inventory row with `lockForUpdate()`.
4. Available stock is committed atomically; unavailable stock causes a complete rollback.
5. Log in as the administrator to inspect metrics, audit events, blacklist records, thresholds, and transaction outcomes.

## Automated tests

Tests use an isolated in-memory SQLite database:

```powershell
php artisan test
```

## Important implementation locations

- `app/Http/Middleware/ThreatMonitoring.php`: blacklist, velocity, rate limiting, and escalation
- `app/Http/Controllers/Auth/LoginController.php`: authentication and failed-login blacklisting
- `app/Http/Controllers/CheckoutController.php`: transaction locking, commit, and rollback
- `app/Services/AuditLogger.php`: forensic-event recording
- `app/Http/Controllers/Admin`: dashboard and administrator controls
- `database/migrations`: application and security schema
