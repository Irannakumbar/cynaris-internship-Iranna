# W10 — Performance & Security Review

## Indexes Added
Migration: `database/migrations/2026_12_27_000001_add_performance_indexes_to_job_matches_table.php`
- `idx_job_matches_user_score` on `job_matches (user_id, match_score)` — accelerates `GET /api/my-matches` sorted by match score descending.
- `idx_job_listings_status_created` on `job_listings (status, created_at)` — accelerates public `GET /api/jobs` filtering active listings newest-first.

## Laravel Security Checklist
- [x] **All models define mass-assignment protection:** `User` (`#[Fillable]`), `JobListing` (`$fillable`), `JobMatch` (`$fillable`), `Student`, `Course`.
- [x] **All inputs validated:** Every `POST`/`PUT` controller action uses `$request->validate(...)`.
- [x] **No raw SQL injection vectors:** All queries use Eloquent ORM with bound parameters (only static `selectRaw('status, COUNT(*) as aggregate')` in `AdminController`).
- [x] **CSRF on all web POST forms:** Enabled by default via Laravel `web` middleware group.
- [x] **Admin routes protected:** `GET /admin/dashboard` protected by `['auth', 'admin']` (`EnsureAdmin` — `401` guests, `403` seekers/employers).
- [x] **Protected API routes:** `auth:sanctum` guards `/api/jobs` (POST), `/api/jobs/{job}/match`, `/api/my-matches`, and `/api/cia/insights`.
- [x] **No secrets committed:** `.env` ignored by Git; credentials excluded from API responses.

## Performance Verification
- `GET /api/my-matches` uses eager loading (`with('jobListing:id,title,company,location,status')`) + `idx_job_matches_user_score` + `take(50)` cap.
- Verified in `W9d1W10ReviewTest::test_my_matches_returns_ordered_results_under_100ms`.
