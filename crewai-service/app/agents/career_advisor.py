from app.config.settings import settings


def create_career_advisor_agent():
    """Create the CrewAI CareerAdvisorAgent with delegation disabled and safe iteration cap."""
    from crewai import Agent, LLM

    llm = LLM(
        model=settings.model,
        api_key=settings.groq_api_key or None,
        temperature=0.2,
    )

    return Agent(
        role="Professional Career Intelligence Advisor",
        goal=(
            "Analyze candidate profiles and verified skill gaps to generate exactly three "
            "realistic, personalized, entry-level-appropriate career recommendations."
        ),
        backstory=(
            "An experienced technical career advisor with deep knowledge of software engineering "
            "roles, industry stacks, and structured learning pathways for MCA graduates and interns."
        ),
        llm=llm,
        verbose=False,
        allow_delegation=False,
        max_iter=3,
    )
