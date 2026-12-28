# API Documentation — CIA Career Intelligence Platform (`student-api`)

Base URL (local): `http://127.0.0.1:8000`

## Authentication
Protected API routes use **Laravel Sanctum** Bearer tokens:
```http
Authorization: Bearer <token>
Accept: application/json
```
Unauthenticated requests receive HTTP `401`. Unauthorized role access returns HTTP `403`.

---

## Endpoint Summary

| Method | Endpoint | Description | Auth | Parameters / Body |
| --- | --- | --- | --- | --- |
| `POST` | `/api/register` | Register user & issue token | Public | `name`, `email`, `password` (min 8) |
| `POST` | `/api/login` | Login & issue Sanctum token | Public | `email`, `password` |
| `POST` | `/api/logout` | Revoke current token | Sanctum | — |
| `GET` | `/api/jobs` | List active public job postings | Public | — |
| `POST` | `/api/jobs` | Create job posting | Sanctum (`employer`/`admin`) | `title`, `company`, `required_skills[]`, `location?`, `status?` |
| `POST` | `/api/jobs/{job}/match` | Calculate & save match score | Sanctum | `skills[]` |
| `GET` | `/api/my-matches` | List user's matches sorted by score | Sanctum | — |
| `GET` | `/api/cia/insights` | Career intelligence summary | Sanctum | — |
| `GET/POST/PUT/DELETE` | `/api/students` | Manage students CRUD | Sanctum | Student fields |
| `GET/POST/PUT/DELETE` | `/api/courses` | Manage courses CRUD | Sanctum | Course fields |
| `POST/GET/DELETE` | `/api/enrollments` | Manage student-course enrolments | Sanctum | `student_id`, `course_id` |
| `GET` | `/admin/dashboard` | Admin metrics & top skills UI | Session (`admin`) | — |
| `GET/POST` | `/cia/career/*` | 7 W9D1 planned sub-routes | Session | Returns HTTP `501` stub |

---

## Example Requests & Responses

### `POST /api/login`
```json
// Request
{ "email": "user@example.com", "password": "Password123!" }

// 200 Response
{
  "message": "Login successful",
  "user": { "id": 1, "name": "Iranna", "email": "user@example.com", "role": "seeker" },
  "token": "1|example-sanctum-token"
}
```

### `POST /api/jobs/{job}/match`
```json
// Request
{ "skills": ["php", "laravel", "docker"] }

// 200 Response
{
  "success": true,
  "score": 50,
  "matched_skills": ["php", "laravel"],
  "missing_skills": ["javascript", "sql"],
  "match": { "id": 1, "user_id": 1, "job_listing_id": 2, "match_score": 50, "status": "matched" }
}
```

### `GET /api/cia/insights`
```json
{
  "success": true,
  "user_role": "seeker",
  "metrics": { "active_jobs": 5, "my_matches": 2 },
  "top_skills": [{ "key": "php", "name": "PHP", "count": 4, "percentage": 80.0 }]
}
```

### Error Responses
- `401 Unauthorized` — missing/invalid Bearer token or session
- `403 Forbidden` — authenticated user lacks required role (`admin` / `employer`)
- `422 Unprocessable Entity` — validation failure with field-level `errors` object
- `501 Not Implemented` — planned W9D1 `/cia/career/*` architecture stub
