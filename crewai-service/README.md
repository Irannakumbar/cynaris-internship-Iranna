# Cynaris CrewAI Career Recommendation Service (W9D3)

Python FastAPI microservice orchestrating a sequential **CrewAI** `CareerAdvisorAgent` to produce **exactly 3 structured career recommendations** for authenticated CIA Career Intelligence candidates.

## Architecture

```mermaid
flowchart LR
    UI["CIA Career Tab (Blade/Chart.js)"] --> Laravel["Laravel CareerRecommendationService"]
    Laravel -- "POST /recommendations + X-Service-Key" --> FastAPI["FastAPI CrewAI Microservice"]
    FastAPI --> Agent["CareerAdvisorAgent (Sequential Crew)"]
    Agent --> LLM["Groq LLM"]
    Laravel --> DB[("cia_search_logs")]
```

## Setup & Run Locally

```powershell
cd D:\cynaris-internship-Iranna\crewai-service
pip install -r requirements.txt
copy .env.example .env   # fill GROQ_API_KEY & CREWAI_SERVICE_API_KEY
uvicorn app.main:app --host 127.0.0.1 --port 8010 --reload
```

## Automated Tests

```powershell
python -m unittest discover -s tests -v
```
