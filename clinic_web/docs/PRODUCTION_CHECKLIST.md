# Best Clinic System – Production Deployment & Go-Live Checklist

Target: Ubuntu 22.04/24.04 VPS with Nginx, PHP 8.4-FPM, MySQL 8, Supervisor and cron.
All server tooling is in `deploy/`.

| Path | Purpose |
| --- | --- |
| `deploy/scripts/provision.sh` | One-time server setup (packages, MySQL, TLS, firewall, Supervisor, cron, logrotate) |
| `deploy/scripts/build-release.sh` | Build a release tarball (tests, `composer --no-dev`, Vite build) |
| `deploy/scripts/deploy.sh` | Atomic deploy with migrations, cache warm-up, health check and auto-rollback |
| `deploy/scripts/rollback.sh` | Switch back to the previous release |
| `deploy/scripts/backup.sh` / `restore.sh` / `test-restore.sh` | Encrypted backups, restore, weekly restore drill |
| `deploy/scripts/smoke-test.sh` | Post-deploy checks: HTTPS, headers, API, legal pages, webhook |
| `deploy/env.production.example` | Production `.env` template (provision fills in the secrets) |

Server layout: `/var/www/clinic-saas/{releases/<ts>,shared/{.env,storage},current}`.
Ops settings are in `/etc/clinic-saas/ops.env`. The backup key is `/etc/clinic-saas/backup.key`.

---

## 1. Provision the server (once)

- [ ] DNS `A` record for the domain points to the VPS.
- [ ] Upload a release (or `git clone`) to the server, then run:
      `sudo deploy/scripts/provision.sh --domain bestclinicsys.com --email ops@example.com`
- [ ] **Copy `/etc/clinic-saas/backup.key` to a password manager.** Backups cannot be decrypted without it.
- [ ] Note the generated MySQL password. It is in `shared/.env`, which is `600`.
- [ ] SSH: key-only login, `PasswordAuthentication no`, root login disabled.
- [ ] `ufw status` shows only 22, 80 and 443 open. `fail2ban-client status` shows the sshd and nginx-limit-req jails.

## 2. Configure `shared/.env`

Provision already sets `APP_ENV=production`, `APP_DEBUG=false`, a fresh `APP_KEY`, DB credentials and `HEALTH_CHECK_TOKEN`.

- [ ] `APP_URL=https://<domain>`, `APP_NAME`
- [ ] Mail (SMTP over TLS) and `MAIL_FROM_ADDRESS`
- [ ] Razorpay **live** `RAZORPAY_KEY`, `RAZORPAY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`; keep `RAZORPAY_ALLOW_MANUAL_ACTIVATION=false`
- [ ] FCM: `FCM_PROJECT_ID`, plus `FCM_CREDENTIALS` pointing at the service-account JSON (e.g. `/etc/clinic-saas/firebase.json`, `root:clinic 640`)
- [ ] WhatsApp Cloud API (optional): `WHATSAPP_*`, using approved templates only
- [ ] `BILLING_*` seller GSTIN, address and invoice prefix
- [ ] `LEGAL_*`: company name, address, support e-mail, Grievance Officer name/e-mail, jurisdiction city, effective date
- [ ] Alerts: `MONITOR_ALERT_EMAIL`, and `LOG_STACK=daily,slack` with `LOG_SLACK_WEBHOOK_URL`
- [ ] `TRUSTED_PROXIES` **only** if a load balancer or Cloudflare sits in front of Nginx
- [ ] Confirm `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true` and `SECURITY_HSTS=true`

## 3. Deploy

- [ ] On a build machine run `deploy/scripts/build-release.sh`, then copy `build/release-*.tar.gz` to the server.
- [ ] First deploy: `sudo deploy/scripts/deploy.sh release-*.tar.gz --first-install`. This seeds plans, permissions and CMS pages.
- [ ] Later deploys: `sudo deploy/scripts/deploy.sh release-*.tar.gz` (add `--maintenance` for heavy migrations).
- [ ] Create the Super Admin account: `sudo -u clinic php /var/www/clinic-saas/current/artisan app:create-super-admin`. It prompts for the password.
      Never run `db:seed` without `--class`, because the default seeder creates demo users.
- [ ] `supervisorctl status` shows 2 `clinic-saas-worker` processes RUNNING.
- [ ] `sudo -u clinic php /var/www/clinic-saas/current/artisan schedule:list` lists the reminder, expiry, pruning and monitor jobs.

## 4. Final go-live checklist

### HTTPS
- [ ] `http://` returns a 301 redirect to `https://`. The certificate is valid, and TLS 1.0/1.1 are rejected (smoke test).
- [ ] HSTS, `X-Content-Type-Options`, `X-Frame-Options` and a `Secure` session cookie are present (smoke test).
- [ ] Auto-renewal works: `certbot renew --dry-run`.
- [ ] Optional: [SSL Labs](https://www.ssllabs.com/ssltest/) grade A.

### Database backups
- [ ] Run `sudo deploy/scripts/backup.sh` once by hand; files appear in `/var/backups/clinic-saas/daily/`.
- [ ] Cron runs it nightly at 02:30 IST (`/etc/cron.d/clinic-saas`). The `/api/health` `backup` check is `ok`.
- [ ] Off-site copy: `rclone config`, then set `RCLONE_REMOTE` in `ops.env` (e.g. an S3/B2 bucket in India).
- [ ] Rotation: 14 daily, 8 weekly, 12 monthly (`KEEP_*` in `ops.env`).

### Restore testing
- [ ] `sudo deploy/scripts/test-restore.sh` passes: row counts match the manifest and the document count matches.
- [ ] The weekly drill runs on Sundays at 04:00. The `/api/health` `restore_test` check is `ok`.
- [ ] Do a full manual restore once on a staging server:
      `restore.sh <prefix> --database clinic_saas --documents --production`.
- [ ] Record the recovery time and recovery point (RTO/RPO). The RPO is 24 h with nightly backups.

### Privacy policy, Terms and Data retention
- [ ] `/privacy-policy`, `/terms` and `/data-retention` load. The smoke test fails while `[placeholders]` remain.
- [ ] **Have a lawyer review the text** (DPDP Act 2023, IT Act / SPDI Rules 2011, consumer law). Edit it in Super Admin → CMS.
- [ ] Add the privacy policy URL to the Google Play listing and the Data safety form.
- [ ] Retention: `data:prune` runs daily at 03:15 IST. Medical records are never auto-deleted.
      Check the periods in `config/retention.php` / `RETENTION_*`.
- [ ] Clinic onboarding includes the data processing terms, since the clinic is the Data Fiduciary for patient data.

### Error monitoring
- [ ] Production logs go to `storage/logs/laravel-YYYY-MM-DD.log`, kept 30 days at level `warning` or above.
- [ ] Slack: `php artisan tinker --execute 'Log::error("Slack test");'` posts to the channel.
- [ ] Alerts: `monitor:check` runs every 5 minutes and e-mails `MONITOR_ALERT_EMAIL` on failures and recoveries.
      To test it, stop the workers (`supervisorctl stop all`), wait about 10 minutes, then start them again.
- [ ] External uptime monitor (UptimeRobot, Better Uptime, etc.):
      `GET https://<domain>/api/health` with header `X-Health-Token: <HEALTH_CHECK_TOKEN>`, alerting on anything other than 200.
- [ ] Mobile crashes: release builds post to `/api/v1/client-errors` and appear in the log as `Mobile app error`.
      Use `build/symbols/<version>` to de-obfuscate them (`flutter symbolize`).
- [ ] Server: PHP-FPM slow log at `/var/log/php-fpm/`, worker log at `/var/log/clinic-saas/worker.log`, deploy log at `/var/log/clinic-saas/deploy.log`.

### Payment webhook testing
- [ ] Razorpay Dashboard → Webhooks: URL `https://<domain>/webhooks/razorpay`, with the secret equal to `RAZORPAY_WEBHOOK_SECRET`.
      Events: `payment.authorized`, `payment.captured`, `payment.failed`, `order.paid`.
- [ ] `smoke-test.sh --webhook-secret ...` confirms bad signatures get 400 and a signed test event gets 200.
- [ ] In **test mode** on staging, pay for a plan; the subscription activates **only** after the webhook or server verification. Then repeat with a failed payment.
- [ ] Use the Razorpay "Send test webhook" button and check the response is 200.
- [ ] Make one small live payment, check the GST invoice PDF, then refund it from the Razorpay dashboard.

### Production API testing
- [ ] Run `SMOKE_LOGIN=qa@... SMOKE_PASSWORD=... deploy/scripts/smoke-test.sh --url https://<domain> --health-token <token> --webhook-secret <secret>`.
      It must report **0 failed**. Use a dedicated low-privilege QA account.
- [ ] Mobile release build against production: login, clinic switch, appointments, patient search, prescription PDF, notifications and logout.
- [ ] Rate limiting: repeated wrong logins return 429. Cross-clinic access returns 404 (covered by `CrossClinicAccessTest`).
- [ ] Run the smoke test after **every** deploy.

## 5. Android release (Flutter, `clinic_mobile/`)

- [ ] `cp env/production.example.json env/production.json` and set `API_BASE_URL=https://<domain>`.
      Release builds refuse to start without an https URL.
- [ ] Firebase: add `android/app/google-services.json` (the Gradle plugin is applied automatically) and set `"ENABLE_FIREBASE": "true"`.
- [ ] Signing: `android/key.properties` points to the upload key `~/.android-keystores/clinic_mobile-upload.jks`.
      **Back up the keystore and `key.properties` passwords.** Enrol in Play App Signing.
- [ ] Bump `version:` in `pubspec.yaml`. The build number must increase on every Play upload.
- [ ] `tool/build_release.sh` runs analyze and tests, then builds the obfuscated, signed AAB and APK.
- [ ] Upload `build/app/outputs/bundle/release/app-release.aab` to the Internal testing track first.
- [ ] Play Console: privacy policy URL, Data safety (health info, contact info, encrypted in transit, deletion on request), content rating and target audience (not children).
- [ ] Icon and splash: edit `assets/branding/*.png`, then run `dart run flutter_launcher_icons` and `dart run flutter_native_splash:create`.

## 6. Routine operations

| Task | Command |
| --- | --- |
| Deploy | `sudo deploy/scripts/deploy.sh release.tar.gz` |
| Roll back code | `sudo deploy/scripts/rollback.sh` (migrations are not reversed) |
| Health | `curl -H "X-Health-Token: $TOKEN" https://<domain>/api/health` |
| Maintenance mode | `sudo -u clinic php current/artisan down --retry=60` / `up` |
| Failed jobs | `artisan queue:failed`, `artisan queue:retry all` |
| Restore | `sudo deploy/scripts/restore.sh <prefix> --database <db> [--documents] [--production]` |

`DB::prohibitDestructiveCommands()` blocks `migrate:fresh`, `migrate:reset`, `db:wipe` and similar commands in production.
