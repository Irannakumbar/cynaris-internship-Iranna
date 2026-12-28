# W9D1 — CIA Career Intelligence Mode: API Contracts

All 7 routes are defined as architecture stubs under `/cia/career` in `routes/web.php` (`auth` middleware). Each stub currently returns HTTP `501 Not Implemented` with `{ "status": "planned", "route": "..." }` until implemented in upcoming sprints.

## Common Auth & Error Envelope
- **Authentication:** Session (`auth`) or Sanctum token (`auth:sanctum`). Unauthenticated requests return HTTP `401`.
- **Standard Error Envelope:**
  ```json
  {
    "success": false,
    "error": {
      "code": "VALIDATION_ERROR",
      "message": "Human-readable message",
      "details": {}
    }
  }
  ```

---

## 7 CIA Career Intelligence Sub-Routes

### 1. `GET /cia/career/profile` (`cia.career.profile`)
- **Auth:** Required (`seeker`, `admin`)
- **Response (`200`):**
  ```json
  { "candidate_id": 12, "role_target": "Full Stack Developer", "skills": ["PHP", "Laravel"], "scores": { "avg_quiz": 82.5 }, "updated_at": "2026-12-27T15:00:00Z" }
  ```

### 2. `POST /cia/career/skills-gap` (`cia.career.skills-gap`)
- **Auth:** Required
- **Request:** `{ "target_role": "Backend Engineer", "current_skills": ["PHP", "SQL"] }`
- **Response (`200`):** `{ "matched_skills": ["PHP"], "missing_skills": ["Docker", "Redis"], "readiness_score": 50.0 }`

### 3. `GET /cia/career/roadmap` (`cia.career.roadmap`)
- **Auth:** Required
- **Response (`200`):** `{ "target_role": "Backend Engineer", "milestones": [{ "week": 1, "topic": "Redis Caching", "status": "pending" }] }`

### 4. `POST /cia/career/resume-review` (`cia.career.resume-review`)
- **Auth:** Required
- **Request:** `{ "resume_text": "...", "target_role": "Full Stack Developer" }`
- **Response (`200`):** `{ "ats_score": 78, "strengths": ["..."], "improvements": ["..."] }`

### 5. `POST /cia/career/interview-prep` (`cia.career.interview-prep`)
- **Auth:** Required
- **Request:** `{ "role": "Laravel Developer", "difficulty": "medium", "count": 5 }`
- **Response (`200`):** `{ "questions": [{ "question": "...", "focus_area": "Eloquent", "sample_hint": "..." }] }`

### 6. `GET /cia/career/job-recommendations` (`cia.career.job-recommendations`)
- **Auth:** Required
- **Response (`200`):** `{ "recommendations": [{ "job_id": 7, "title": "Junior PHP Developer", "match_score": 85.0 }] }`

### 7. `GET /cia/career/progress` (`cia.career.progress`)
- **Auth:** Required
- **Response (`200`):** `{ "completed_milestones": 4, "total_milestones": 10, "recent_history": [] }`

---

## ChromaDB Collection Schema: `cynaris_intern_profiles`
See [chromadb_schema.py](./chromadb_schema.py) for the executable schema setup script defining:
- `candidate_id` (`string`, unique document ID)
- `skills` (`string`, comma-normalized skill list for metadata filtering)
- `scores` (`string`, JSON-encoded score summary)
- `history` (`string`, JSON-encoded recent career interaction summary)
