# TicketingGuard public deployment

The recommended FYP setup is a persistent Laravel service plus a private MySQL service on Railway. A Cloudflare Quick Tunnel is useful only when a temporary public demonstration link is needed from the local computer.

## Before publishing

1. Keep `.env` private. Never upload it to GitHub.
2. Change or remove the seeded `admin@fyp.test` and `user@fyp.test` passwords before allowing general Internet access.
3. Do not run k6 or any flood test against Railway, Cloudflare, or another provider without written authorization. Keep load tests on the local environment.
4. Use `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, secure session cookies, and a fresh production `APP_KEY`.

## Railway deployment

Deploy the reviewed GitHub commit to a test environment first. Keep its database separate from production.

1. In Railway, create a new project from the private GitHub repository.
2. Add a MySQL database service to the same Railway project.
3. In the Laravel service, add the variables from `.env.production.example`. If the database service is not named `MySQL`, replace that name in references such as `${{MySQL.MYSQLHOST}}`. Set `APP_URL` to this environment's own public URL, not the production URL. Set `SECURITY_CLIENT_IP_SOURCE=railway_edge` only when the app is reachable through Railway's public HTTP edge; do not accept direct private HTTP ingress to the app from untrusted services.
4. Generate the application key locally and copy the result into Railway as `APP_KEY`:

   ```powershell
   php artisan key:generate --show
   ```

5. Configure the Laravel service commands:

   - Build: `composer install --no-dev --optimize-autoloader && php artisan optimize`
   - Pre-deploy: `php artisan migrate --force`
   - Start: `php artisan serve --host=0.0.0.0 --port=$PORT`
   - Health check: `/up`

6. On a **new, empty test database only**, run the demonstration seed once from the Railway service shell:

   ```sh
   php artisan db:seed --force
   ```

   Do not re-run the seeder on a populated or production database: it updates demonstration users and configuration. Normal upgrades need only the migration in step 5.
7. If the Railway database already contains the older catalog but is missing the newer local concerts, run this additive sync from the Railway service shell:

   ```sh
   php artisan db:seed --class=RailwayCatalogSeeder --force
   ```

   This command adds missing upcoming concerts, categories, items, and the existing synthetic demo seat configuration. It does not reset existing item stock, passwords, orders, pending holds, sold seats, or security settings. It is safe to run again if the command is interrupted.
8. In Railway Networking, generate a public domain. Confirm `APP_URL` is that environment's HTTPS URL.
9. Test registration, login, event selection, payment simulation, adaptive challenge, successful purchase, QR verification, and admin-only pages using the public URL.

## Temporary public preview from this computer

Keep the Laravel server running on port 8001, install `cloudflared`, and open a second PowerShell window:

```powershell
cloudflared tunnel --url http://127.0.0.1:8001
```

Cloudflare prints a temporary `trycloudflare.com` address. It changes each time, stops when PowerShell or the local computer stops, and is not a production deployment.

## Production notes

- The `/up` endpoint is Laravel's health check.
- The app does **not** trust every proxy. In Railway edge mode it reads the edge-overwritten `X-Real-IP` header and ignores client-supplied `X-Forwarded-For`; without that mode it uses the direct connection address. Recheck this assumption if the hosting or ingress path changes.
- Identity-aware controls give each browser a random first-party device cookie. IP blocks are a last escalation when several identities on a network are abusive. Previously trusted devices can bypass an automatic IP block, but not a manual block or their own device/account block.
- Block expiry is checked on each request; no scheduled unblock job is needed. The oldest request and assessment records are pruned after 30 days, and inactive device records after 90 days.
- MySQL must remain private; the browser never connects directly to it.
- The payment choices are an FYP simulation and do not contact TNG, Boost, FPX, or card networks.
- For a longer-lived deployment, add a custom domain and edge WAF/rate-limiting rules after the Railway version is stable.
