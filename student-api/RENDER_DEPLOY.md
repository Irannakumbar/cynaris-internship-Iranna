# Render Deployment Guide (`student-api`)

> **Status:** Ready to deploy using `Dockerfile` and `render.yaml`. Not deployed yet.

1. Log in at https://dashboard.render.com and click **New → Web Service** (or **Blueprint**).
2. Connect `Irannakumbar/cynaris-internship-Iranna` and set **Root Directory** to `student-api`.
3. Select **Runtime: Docker** (`./Dockerfile`).
4. Set **Environment Variables**:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_KEY=` *(generate via `php artisan key:generate --show`)*
   - `APP_URL=https://<your-render-service>.onrender.com`
   - `DB_CONNECTION=sqlite` *(mount a persistent disk at `/app/database`)* or provision Render PostgreSQL.
5. Add a **Pre-Deploy / Start Command**: `php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=$PORT`.
6. Verify `GET https://<your-render-service>.onrender.com/up` returns HTTP `200`.
7. Check Render **Logs** to confirm migrations and routes booted without errors.

## Common Troubleshooting
- **500 Server Error:** Confirm `APP_KEY` is set and `storage/` + `bootstrap/cache/` are writable.
- **SQLite data reset on redeploy:** Mount a persistent disk or switch to managed PostgreSQL.
