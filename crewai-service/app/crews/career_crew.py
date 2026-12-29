from app.agents.career_advisor import create_career_advisor_agent
from app.tasks.career_tasks import create_recommendation_task
from app.schemas.career_schema import CandidateProfileRequest


def run_career_crew(profile: CandidateProfileRequest) -> str:
    """Execute CrewAI sequentially with a single advisor agent and strict output."""
    from crewai import Crew, Process

    agent = create_career_advisor_agent()
    task = create_recommendation_task(agent, profile)

    crew = Crew(
        agents=[agent],
        tasks=[task],
        process=Process.sequential,
        verbose=False,
    )
    result = crew.kickoff()
    return str(result)
