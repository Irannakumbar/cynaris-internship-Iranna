# Cynaris AI-Powered Quiz Generation System

Converts course descriptions, lesson notes, and PDFs into validated single-correct MCQs using the **Groq LLM API**, stores them in a **MongoDB Question Bank**, flags duplicates, and publishes real interactive quizzes into **Moodle `5.2.6+`** via the `local_cynaris_quizbridge` REST plugin.

## Architecture

- **`backend/` (Node.js + Express + MongoDB + Mongoose)**
  - Auth & RBAC (`JWT` + `bcryptjs`, `instructor` / `student`)
  - 8 MongoDB collections: `User`, `Course`, `Lesson`, `QuestionBank`, `GeneratedQuizJob`, `MoodleIntegration`, `QuizRecord`, `ActivityLog`
  - Groq MCQ Engine (`src/services/groqQuizService.js`) with timeout, exponential backoff, rate-limit handling, malformed JSON recovery, and missing-question recovery
  - Strict Zod schema & integrity validation (`src/services/validationService.js`)
  - 3-level duplicate detection (`src/services/duplicateService.js`): exact, normalized, Jaccard token similarity (flags for review, never auto-deletes)
  - Real Moodle REST client (`src/services/moodleService.js`) calling `local_cynaris_quizbridge_*` (token kept server-side only)
- **`frontend/` (React + Vite + Axios — Plum & Mauve UI)**
  - Dashboard, AI Quiz Generator (text + PDF upload), Question Preview (Edit / Approve / Reject / Delete), Question Bank (Search / Filter / Bulk Actions), and Moodle Quiz Creator
- **Moodle Bridge Plugin:** `D:\moodle-development\moodle\public\local\cynaris_quizbridge\` (branch `feat/w8d2-3m-iranna`)
  - Exposes `local_cynaris_quizbridge_get_courses`, `import_questions` (idempotent via `question_bank_entries.idnumber`), `create_quiz`, and `get_quiz`

## Setup & Run Locally

1. **Backend:**
   ```powershell
   cd D:\cynaris-internship-Iranna\ai-quiz-generator\backend
   copy .env.example .env   # add GROQ_API_KEY, JWT_SECRET, MOODLE_WS_TOKEN
   npm install
   npm test
   npm start
   ```
2. **Frontend:**
   ```powershell
   cd D:\cynaris-internship-Iranna\ai-quiz-generator\frontend
   npm install
   npm run dev
   ```
3. **Moodle Web Services (one-time admin setup):**
   - Enable Web Services & REST protocol in Moodle Site Administration.
   - Create a token for the **Cynaris AI Quiz Bridge** (`cynaris_quizbridge`) service and paste it into `backend/.env` as `MOODLE_WS_TOKEN`.

## Key API Endpoints

- `POST /api/auth/register`, `POST /api/auth/login`, `GET /api/auth/me`
- `GET /api/courses`, `POST /api/courses`, `GET /api/courses/stats/overview`
- `POST /api/ai-quiz/generate` (supports JSON or multipart PDF/TXT upload), `POST /api/ai-quiz/validate`
- `GET /api/questions` (paginated + filtered; hides `correctAnswer` for students), `GET/PUT/DELETE /api/questions/:id`, `POST /api/questions/approve`, `POST /api/questions/bulk-approve`, `POST /api/questions/bulk-delete`
- `POST /api/moodle/connect`, `GET /api/moodle/courses`, `POST /api/moodle/questions/import`, `POST /api/moodle/quizzes/create`, `GET /api/moodle/quizzes`, `GET /api/moodle/quizzes/:id`
