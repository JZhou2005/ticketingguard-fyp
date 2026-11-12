# TicketingGuard public deployment

The recommended FYP setup is a persistent Laravel service plus a private MySQL service on Railway. A Cloudflare Quick Tunnel is useful only when a temporary public demonstration link is needed from the local computer.

## Before publishing

1. Keep `.env` private. Never upload it to GitHub.
2. Change or remove the seeded `admin@fyp.test` and `user@fyp.test` passwords before allowing general Internet access.
3. Do not run k6 or any flood test against Railway, Cloudflare, or another provider without written authorization. Keep load tests on the local environment.
4. Use `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, secure session cookies, and a fresh production `APP_KEY`.

## Railway deployment

This folder does not currently contain a Git repository, so create a private GitHub repository first and push only the project files allowed by `.gitignore`.

1. In Railway, create a new project from the private GitHub repository.
2. Add a MySQL database service to the same Railway project.
3. In the Laravel service, add the variables from `.env.production.example`. If the database service is not named `MySQL`, replace that name in references such as `${{MySQL.MYSQLHOST}}`.
4. Generate the application key locally and copy the result into Railway as `APP_KEY`:

   ```powershell
   php artisan key:generate --show
   ```

5. Configure the Laravel service commands:

   - Build: `composer install --no-dev --optimize-autoloader && php artisan optimize`
   - Pre-deploy: `php artisan migrate --force`
   - Start: `php artisan serve --host=0.0.0.0 --port=$PORT`
   - Health check: `/up`

6. Run the demonstration seed once from the Railway service shell:

   ```sh
   php artisan db:seed --force
   ```

7. In Railway Networking, generate a public domain. Set `APP_URL` to that HTTPS URL if it is not already using `${{RAILWAY_PUBLIC_DOMAIN}}`.
8. Test registration, login, event selection, payment simulation, adaptive challenge, successful purchase, QR verification, and admin-only pages using the public URL.

## Temporary public preview from this computer

Keep the Laravel server running on port 8001, install `cloudflared`, and open a second PowerShell window:

```powershell
cloudflared tunnel --url http://127.0.0.1:8001
```

Cloudflare prints a temporary `trycloudflare.com` address. It changes each time, stops when PowerShell or the local computer stops, and is not a production deployment.

## Production notes

- The `/up` endpoint is Laravel's health check.
- The application trusts the hosting proxy so HTTPS URLs and client addressing work behind the platform proxy.
- MySQL must remain private; the browser never connects directly to it.
- The payment choices are an FYP simulation and do not contact TNG, Boost, FPX, or card networks.
- For a longer-lived deployment, add a custom domain and edge WAF/rate-limiting rules after the Railway version is stable.
