# W8D3 — CIA Career Intelligence Admin Dashboard

Admin-only Laravel dashboard inside `student-api/` displaying four core platform metrics:

1. **Total Users (Job Seekers):** `User::where('role', 'seeker')->count()`
2. **Total Jobs:** `JobListing::count()` with grouped `active`, `inactive`, and `expired` breakdowns
3. **Total Matches:** `JobMatch::count()` (enforced unique per `user_id` + `job_listing_id`)
4. **Top Demanded Skills:** Normalizes case/whitespace, deduplicates per job listing, ranks top 10 by listing frequency, and computes listing share percentage

## Access Control

- Middleware alias `admin` (`App\Http\Middleware\EnsureAdmin`) applied to `GET /admin/dashboard` alongside `auth`.
- Guests receive HTTP `401`; authenticated `seeker` and `employer` accounts receive HTTP `403`.

## Running Tests

```powershell
cd D:\cynaris-internship-Iranna\student-api
php artisan test --filter=AdminDashboardTest
```

Latest result: **5/5 passed (25 assertions, 2.06s)**.

## CIA Notebook Insight

*(Log your live CIA mentor insight here after reviewing the dashboard with your mentor.)*
