# Railway Deployment Guide (`student-api`)

> **Status:** Ready to deploy using `Dockerfile` and `railway.json`. Not deployed yet.

1. Log in at https://railway.app and click **New Project → Deploy from GitHub repo**.
2. Select `Irannakumbar/cynaris-internship-Iranna` and set **Root Directory** to `student-api`.
3. Railway detects `Dockerfile` and `railway.json` automatically.
4. Set environment variables in Railway **Variables**:
   - `APP_NAME=CIA Career Intelligence`
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_KEY=` *(generate locally via `php artisan key:generate --show`)*
   - `APP_URL=https://<your-railway-domain>`
   - `DB_CONNECTION=sqlite` *(or add Railway PostgreSQL/MySQL and set `DB_*`)*
   - `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`
5. Attach a persistent volume if using SQLite (`/app/database`) or switch to a managed Railway PostgreSQL service.
6. Generate a public domain under **Settings → Networking**.
7. Verify health endpoint: `GET https://<your-railway-domain>/up` returns `200`.
8. Check **Deployments → Logs** for any migration or PHP errors.
