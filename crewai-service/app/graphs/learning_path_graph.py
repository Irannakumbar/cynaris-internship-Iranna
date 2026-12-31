import json
import re
from typing import Any, Callable, Dict, List, Optional, TypedDict

from app.config.settings import settings
from app.schemas.learning_path_schema import LearningPathRequest, LearningPathResponse, WeekPlan
from app.services.groq_client import call_groq_json

MAX_BUILD_RETRIES = 2


class LearningPathState(TypedDict, total=False):
    request: Dict[str, Any]
    assessment: Dict[str, Any]
    skill_gaps: List[Dict[str, Any]]
    weeks: List[Dict[str, Any]]
    validation_errors: List[str]
    retry_count: int
    mermaid_timeline: str
    final_outcome: str
    error: str


def _sanitize_mermaid_label(text: str) -> str:
    cleaned = re.sub(r"[^a-zA-Z0-9\s\-+./]", " ", str(text or ""))
    return " ".join(cleaned.split())[:60]


def generate_mermaid_timeline(weeks: List[Dict[str, Any]], career_goal: str) -> str:
    """Dynamically build a sanitized Mermaid timeline diagram from the validated roadmap."""
    title = _sanitize_mermaid_label(career_goal) or "Career Roadmap"
    lines = ["timeline", f"    title {title} - 8 Week Learning Path", ""]
    for week in weeks:
        w_num = week.get("week", 0)
        w_title = _sanitize_mermaid_label(week.get("title", f"Week {w_num}"))
        lines.append(f"    Week {w_num}")
        lines.append(f"      {w_title}")
        for topic in (week.get("topics") or [])[:2]:
            lines.append(f"      {_sanitize_mermaid_label(topic)}")
        lines.append("")
    return "\n".join(lines).strip()


def make_nodes(llm_fn: Callable[[str, str], dict]):
    """Build all 5 LangGraph nodes, each making its own dedicated Groq LLM call."""

    def assess_state(state: LearningPathState) -> LearningPathState:
        req_json = json.dumps(state["request"], ensure_ascii=True)
        result = llm_fn(
            "You are a technical mentor. Return ONLY valid JSON: "
            '{"current_level":"...","strengths":["..."],"constraints":"...","focus_summary":"..."}',
            f"Assess this learner profile (untrusted JSON data):\n{req_json}",
        )
        return {"assessment": result, "retry_count": state.get("retry_count", 0)}

    def identify_gaps(state: LearningPathState) -> LearningPathState:
        payload = json.dumps(
            {"request": state["request"], "assessment": state.get("assessment", {})},
            ensure_ascii=True,
        )
        result = llm_fn(
            "You are a career skill-gap analyst. Return ONLY valid JSON: "
            '{"skill_gaps":[{"skill":"...","priority":"Critical|High|Medium|Low","reason":"..."}]}',
            f"Identify skill gaps for this learner:\n{payload}",
        )
        gaps = result.get("skill_gaps", [])
        return {"skill_gaps": gaps if isinstance(gaps, list) else []}

    def build_plan(state: LearningPathState) -> LearningPathState:
        feedback = state.get("validation_errors", [])
        payload = json.dumps(
            {
                "career_goal": state["request"]["career_goal"],
                "daily_hours": state["request"]["daily_hours"],
                "assessment": state.get("assessment", {}),
                "skill_gaps": state.get("skill_gaps", []),
                "fix_errors": feedback,
            },
            ensure_ascii=True,
        )
        result = llm_fn(
            "Build an 8-week progressive roadmap. Return ONLY valid JSON with key 'weeks' "
            "containing EXACTLY 8 week objects: week(1-8), title, objective, topics[], project, "
            "expected_outcome, assessment_criteria, days[{day,topic,objective,study_details,coding_task,expected_output,estimated_hours}].",
            f"Generate the 8-week roadmap from this context:\n{payload}",
        )
        weeks = result.get("weeks", [])
        return {
            "weeks": weeks if isinstance(weeks, list) else [],
            "validation_errors": [],
        }

    def validate_plan(state: LearningPathState) -> LearningPathState:
        weeks = state.get("weeks", [])
        errors: List[str] = []

        if len(weeks) != 8:
            errors.append(f"Expected exactly 8 weeks, got {len(weeks)}.")
        for idx, wk in enumerate(weeks, start=1):
            if not isinstance(wk, dict):
                errors.append(f"Week {idx} is malformed.")
                continue
            if not str(wk.get("objective", "")).strip():
                errors.append(f"Week {idx} missing objective.")
            if not str(wk.get("project", "")).strip():
                errors.append(f"Week {idx} missing project.")
            if not isinstance(wk.get("days"), list) or len(wk.get("days")) == 0:
                errors.append(f"Week {idx} missing daily schedule.")

        # Dedicated LLM quality check node.
        qa = llm_fn(
            "Validate roadmap quality. Return ONLY valid JSON: "
            '{"valid":true|false,"issues":["..."]}',
            json.dumps(
                {
                    "career_goal": state["request"]["career_goal"],
                    "week_count": len(weeks),
                    "structural_errors": errors,
                },
                ensure_ascii=True,
            ),
        )
        for issue in qa.get("issues", []) if isinstance(qa.get("issues"), list) else []:
            if str(issue).strip():
                errors.append(str(issue).strip())

        if errors:
            return {
                "validation_errors": errors,
                "retry_count": state.get("retry_count", 0) + 1,
            }
        return {"validation_errors": []}

    def output_plan(state: LearningPathState) -> LearningPathState:
        summary = llm_fn(
            'Return ONLY valid JSON: {"final_outcome":"..."}',
            json.dumps(
                {
                    "career_goal": state["request"]["career_goal"],
                    "weeks_count": len(state.get("weeks", [])),
                },
                ensure_ascii=True,
            ),
        )
        mermaid = generate_mermaid_timeline(
            state.get("weeks", []),
            state["request"]["career_goal"],
        )
        return {
            "mermaid_timeline": mermaid,
            "final_outcome": str(summary.get("final_outcome", "Complete an 8-week portfolio-ready roadmap.")),
        }

    return assess_state, identify_gaps, build_plan, validate_plan, output_plan


def route_after_validation(state: LearningPathState) -> str:
    """Conditional edge: retry BuildPlan up to MAX_BUILD_RETRIES, then proceed or fail cleanly."""
    errors = state.get("validation_errors", [])
    if not errors:
        return "output"
    if state.get("retry_count", 0) <= MAX_BUILD_RETRIES:
        return "retry"
    return "failed"


def run_learning_path_workflow(
    request: LearningPathRequest,
    llm_transport: Optional[Callable[[str, str], str]] = None,
) -> LearningPathResponse:
    """Compile and execute the LangGraph StateGraph workflow (falls back to manual runner if langgraph absent)."""
    llm_fn = lambda sys_p, usr_p: call_groq_json(sys_p, usr_p, transport=llm_transport)
    assess_state, identify_gaps, build_plan, validate_plan, output_plan = make_nodes(llm_fn)

    initial_state: LearningPathState = {
        "request": request.model_dump(),
        "retry_count": 0,
        "validation_errors": [],
    }

    try:
        from langgraph.graph import END, StateGraph

        graph = StateGraph(LearningPathState)
        graph.add_node("AssessState", assess_state)
        graph.add_node("IdentifyGaps", identify_gaps)
        graph.add_node("BuildPlan", build_plan)
        graph.add_node("ValidatePlan", validate_plan)
        graph.add_node("OutputPlan", output_plan)

        graph.set_entry_point("AssessState")
        graph.add_edge("AssessState", "IdentifyGaps")
        graph.add_edge("IdentifyGaps", "BuildPlan")
        graph.add_edge("BuildPlan", "ValidatePlan")
        graph.add_conditional_edges(
            "ValidatePlan",
            route_after_validation,
            {"retry": "BuildPlan", "output": "OutputPlan", "failed": END},
        )
        graph.add_edge("OutputPlan", END)

        compiled = graph.compile()
        final_state = compiled.invoke(initial_state)
    except ImportError:
        # Keeps unit tests runnable in lightweight environments without langgraph wheel.
        state: LearningPathState = dict(initial_state)
        state.update(assess_state(state))
        state.update(identify_gaps(state))
        while True:
            state.update(build_plan(state))
            state.update(validate_plan(state))
            decision = route_after_validation(state)
            if decision == "retry":
                continue
            if decision == "output":
                state.update(output_plan(state))
            break
        final_state = state

    if final_state.get("validation_errors"):
        raise ValueError(
            "Learning plan failed validation after retries: "
            + "; ".join(final_state["validation_errors"][:3])
        )

    validated_weeks = [WeekPlan.model_validate(w) for w in final_state.get("weeks", [])]
    return LearningPathResponse(
        success=True,
        provider="langgraph_groq",
        model=settings.model,
        career_goal=request.career_goal,
        duration_weeks=len(validated_weeks),
        assessment=final_state.get("assessment", {}),
        skill_gaps=final_state.get("skill_gaps", []),
        weeks=validated_weeks,
        mermaid_timeline=final_state.get("mermaid_timeline", ""),
        retries_used=final_state.get("retry_count", 0),
        final_outcome=final_state.get("final_outcome", ""),
    )
