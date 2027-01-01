# CIA Career Intelligence Platform (`student-api`)

A Laravel 13 full-stack API and web platform connecting **job seekers**, **employers**, and **administrators** — combining student/course management, job postings, deterministic skill-based job matching, an admin intelligence dashboard, and the W9D1 CIA Career Intelligence architecture contracts.

---

## 1. Project Overview
- **Project Name:** CIA Career Intelligence Platform (`student-api`)
- **Problem Statement:** Learners and job seekers need a unified platform to track courses, compare their skills against real job requirements, and monitor hiring demand — while administrators need accurate, real-time platform KPIs.
- **Target Users:** Job Seekers (`seeker`), Employers (`employer`), and Administrators (`admin`).
- **How It Works:** REST API endpoints secured with Laravel Sanctum serve JSON payloads for authentication, student/course enrolments, job listings, skill matching, and career insights. Administrators access a dedicated Blade dashboard protected by `auth` + `admin` middleware.

---

## 2. Features

### Implemented Features
- **Authentication (Sanctum):** Registration, login, and logout issuing Bearer API tokens.
- **Students, Courses & Enrolments:** Full CRUD API for students and courses, plus many-to-many enrolment management.
- **Public Job Portal (`GET /api/jobs`):** Unauthenticated read access to active job listings only.
- **Job Posting (`POST /api/jobs`):** Role-restricted (`employer` / `admin`) creation with strict validation.
- **Job Matching (`POST /api/jobs/{job}/match` & `GET /api/my-matches`):** Normalized skill-overlap scoring (`0–100%`), saved uniquely per `(user_id, job_listing_id)` and queried using the composite index `idx_job_matches_user_score`.
- **CIA Insights (`GET /api/cia/insights`):** Authenticated summary of active jobs, user matches, and top demanded skills.
- **Admin Dashboard (`GET /admin/dashboard`):** Admin-only responsive Blade dashboard displaying total seekers, total jobs (with `active` / `inactive` / `expired` breakdown), unique matches, and normalized Top 10 Demanded Skills.

### Planned Features (Architecture Stubs Only)
- **7 CIA Career Mode Sub-Routes (`/cia/career/*`):** Auth-protected stubs returning HTTP `501 Not Implemented` until implemented in upcoming sprints. See [docs/w9d1-api-contracts.md](./docs/w9d1-api-contracts.md) and [docs/chromadb_schema.py](./docs/chromadb_schema.py).

---

## 3. Technology Stack

| Layer | Technology |
| --- | --- |
| Backend Framework | Laravel `^13.17` |
| Programming Language | PHP `^8.3` (tested on `8.5.12`) |
| Frontend | Blade Templates, HTML5, CSS3, JavaScript, Vite `^8.0`, Tailwind CSS `^4.0` |
| Database | SQLite (default local/testing); compatible with PostgreSQL/MySQL |
| Authentication | Laravel Sanctum `^4.0` (Bearer Tokens) + Web Session Auth |
| Testing | PHPUnit `^12.5` (`RefreshDatabase`, SQLite `:memory:`) |
| Deployment Targets | Docker (`Dockerfile`), Railway (`railway.json`), Render (`render.yaml`) |

---

## 4. System Architecture

```mermaid
flowchart LR
    Client["Browser / API Client"] --> Routes["routes/web.php & routes/api.php"]
    Routes --> Middleware["Sanctum Auth / EnsureAdmin"]
    Middleware --> Controllers["API & Admin Controllers"]
    Controllers --> Services["JobMatchingService"]
    Controllers --> Models["Eloquent Models"]
    Services --> Models
    Models --> DB[("SQLite / PostgreSQL Database")]
```

---

## 5. Entity Relationship Diagram

```mermaid
erDiagram
    users ||--o{ job_listings : posts
    users ||--o{ job_matches : receives
    job_listings ||--o{ job_matches : matched_in
    students ||--o{ course_student : enrolled
    courses ||--o{ course_student : contains

    users {
        bigint id PK
        string name
        string email UK
        string role
        string password
    }
    job_listings {
        bigint id PK
        bigint employer_id FK
        string title
        string company
        json required_skills
        string status
        timestamp expires_at
    }
    job_matches {
        bigint id PK
        bigint user_id FK
        bigint job_listing_id FK
        decimal match_score
        string status
    }
    students {
        bigint id PK
        string name
        string email
    }
    courses {
        bigint id PK
        string title
    }
    course_student {
        bigint id PK
        bigint student_id FK
        bigint course_id FK
    }
```

---

## 6. Local Installation and Setup

1. **Prerequisites:** PHP `8.3+`, Composer `2+`, Node.js `18+` & npm, SQLite extension enabled.
2. **Clone & enter project:**
   ```bash
   git clone https://github.com/Irannakumbar/cynaris-internship-Iranna.git
   cd cynaris-internship-Iranna/student-api
   ```
3. **Install dependencies:**
   ```bash
   composer install
   npm install
   ```
4. **Configure environment:**
   ```bash
   copy .env.example .env    # Windows (use cp on Linux/macOS)
   php artisan key:generate
   ```
5. **Create SQLite DB & run migrations:**
   ```bash
   php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
   php artisan migrate
   ```
6. **Build frontend assets & run server:**
   ```bash
   npm run build
   php artisan serve
   ```
7. Open `http://127.0.0.1:8000` (or `http://127.0.0.1:8000/admin/dashboard` as an admin user).

---

## 7. Environment Variables
See [.env.example](./.env.example) for every variable (`APP_*`, `DB_*`, `SESSION_*`, `QUEUE_CONNECTION`, `CACHE_STORE`, `MAIL_*`, `VITE_APP_NAME`). **Never commit `.env` or real secrets.**

---

## 8. Running Tests
```bash
php artisan test
```
Verified test suites:
- `tests/Feature/IntegrationFeatureTest.php` — 10 W9 integration tests
- `tests/Feature/W9d1W10ReviewTest.php` — 7 CIA stub routes, DB indexes, `/api/my-matches` `< 100ms`
- `tests/Feature/AdminDashboardTest.php` — RBAC (`401`/`403`/`200`), real metrics, skill deduplication
- `tests/Feature/StudentApiTest.php` & `ExampleTest.php`

---

## 9. Documentation & Deployment Guides
- **Complete API Reference:** [API.md](./API.md)
- **W9D1 CIA Career Contracts:** [docs/w9d1-api-contracts.md](./docs/w9d1-api-contracts.md)
- **W10 Performance & Security Review:** [docs/w10-performance-security-review.md](./docs/w10-performance-security-review.md)
- **Railway Deployment Guide:** [RAILWAY_DEPLOY.md](./RAILWAY_DEPLOY.md) ([railway.json](./railway.json))
- **Render Deployment Guide:** [RENDER_DEPLOY.md](./RENDER_DEPLOY.md) ([render.yaml](./render.yaml))

## W9D2 — Skill Gap Analysis (Module 1)
- **Routes:** `POST /candidate/cia/career/skill-gap` & `GET /candidate/cia/career` (`auth` middleware).
- **Pipeline:** `SkillGapService` queries real DB courses/job matches (`average_score`, `skills[]`), prompts Groq for `{gaps[], score, priority_learning[]}`, and falls back cleanly to rule-based analysis when unconfigured/offline.
- **UI:** Responsive Plum & Mauve **Chart.js radar chart** in `resources/views/cia/career.blade.php`.

## W9D3 — Career Recommendation Engine (CrewAI)
- **Python Microservice:** `../crewai-service/` (FastAPI + CrewAI `CareerAdvisorAgent` + Pydantic strict 3-item schema + `X-Service-Key` auth).
- **Laravel Integration:** `cia_search_logs` migration, `CiaSearchLog` model, `CareerRecommendationService`, and `POST /candidate/cia/career/recommendations`.
- **UI:** 3 expandable CrewAI recommendation cards added inside `resources/views/cia/career.blade.php`.

## W9D4 — Internship Matching Using ChromaDB Vector Search (Module 3)
Flow:
`Candidate Profile -> Validation -> Skill Normalization -> Embedding Generation -> ChromaDB Vector Search (cia_internship_roles) -> Cosine Similarity -> Weighted Matching Engine -> Skill Gap Analysis -> Top 5 Internship Recommendations -> CIA Career Mode UI`

- **20 Seed Roles:** `../crewai-service/data/internship_roles.json` (`ROLE001`–`ROLE020`, clearly marked sample demo companies).
- **Endpoints:** `POST /api/internships/match` (auth), `GET /api/internships/roles`, `GET /api/internships/roles/{role_id}`, `POST /api/internships/seed` (admin), `GET /api/internships/health`.
- **UI:** Ranked Top-5 cards with match progress bars, skill gaps, and learning paths in `resources/views/cia/career.blade.php`.

## W9D5 — Learning Path Generator Using LangGraph Workflow (Module 4)
```mermaid
flowchart LR
    A[AssessState] --> B[IdentifyGaps]
    B --> C[BuildPlan]
    C --> D[ValidatePlan]
    D -->|invalid & retries <= 2| C
    D -->|valid| E[OutputPlan]
    D -->|retries exhausted| F[Failed 422/503]
    E --> G[Mermaid Timeline + 8-Week Roadmap]
```
- **Python LangGraph Service:** `../crewai-service/app/graphs/learning_path_graph.py` (`POST /learning-path/generate`, `X-Service-Key` protected). Each of the 5 nodes performs its own Groq LLM call via `groq_client.py`.
- **Laravel Endpoints (`auth:sanctum` & web session proxy):**
  - `POST /api/cia/career/learning-path/generate`
  - `GET /api/cia/career/learning-path/{id}`
  - `GET /api/cia/career/learning-path/{id}/gaps`
  - `GET /api/cia/career/learning-path/{id}/progress`
  - `PATCH /api/cia/career/learning-path/{id}/progress`
- **UI:** Interactive assessment form, skill gaps badges, rendered **Mermaid `timeline`** with safe `<pre>` fallback, expandable 8-week schedule, and live **Mark Day Complete** checkboxes in `resources/views/cia/career.blade.php`.

## W10D1 — Resume Intelligence Using Docling + Groq ATS Scoring (Module 5)
```mermaid
flowchart LR
    A[PDF Upload] --> B[Docling Extractor]
    B --> C[Structured Resume JSON]
    C --> D[JD Validation]
    D --> E[Groq ATS Evaluator]
    E --> F[Backend Overall Score Calculation]
    F --> G[ATS Dashboard UI]
```
- **Python Service (`../crewai-service/`):**
  - `POST /resume/extract` — Validates PDF bytes (`%PDF-`, size limit) and extracts structured sections via **Docling**.
  - `POST /resume/analyze` — Compares extracted resume vs Job Description via **Groq**, validates strict JSON with retry (`MAX_ATS_RETRIES = 2`), and computes `overall = round((keyword_match + formatting + experience + skills_match) / 4)` in backend code.
- **Laravel Endpoints (`auth:sanctum` & web session proxy):**
  - `POST /api/career/resume/upload`
  - `POST /api/career/resume/analyze`
  - `GET /api/career/resume/history`
- **Env Variables:** `GROQ_API_KEY`, `CREWAI_SERVICE_URL`, `CREWAI_SERVICE_API_KEY`, `RESUME_MAX_FILE_SIZE`, `RESUME_STORAGE_PATH`.
- **UI:** PDF upload, JD input, 4-score ATS progress bars, Chart.js bar chart, matched/missing keywords & skills, strengths/weaknesses, and truthful section-wise suggestions in `resources/views/cia/career.blade.php`.
