import json
import unittest

from app.graphs.learning_path_graph import (
    MAX_BUILD_RETRIES,
    generate_mermaid_timeline,
    route_after_validation,
    run_learning_path_workflow,
)
from app.schemas.learning_path_schema import LearnerSkill, LearningPathRequest


def _valid_week(week_num: int) -> dict:
    return {
        "week": week_num,
        "title": f"Week {week_num} Focus",
        "objective": f"Master week {week_num} core concepts",
        "topics": [f"Topic {week_num}A", f"Topic {week_num}B"],
        "project": f"Mini project {week_num}",
        "expected_outcome": f"Deliverable {week_num} complete",
        "assessment_criteria": "All tests pass",
        "days": [
            {
                "day": d,
                "topic": f"W{week_num}D{d} Topic",
                "objective": f"Complete day {d} goal",
                "study_details": "Read docs and implement example",
                "coding_task": f"Build exercise {week_num}.{d}",
                "expected_output": "Working script with tests",
                "estimated_hours": 2.0,
            }
            for d in range(1, 6)
        ],
    }


def _sample_request() -> LearningPathRequest:
    return LearningPathRequest(
        career_goal="Full Stack Developer",
        current_skills=[
            LearnerSkill(name="HTML", level="Intermediate"),
            LearnerSkill(name="JavaScript", level="Beginner"),
        ],
        experience_level="Beginner",
        daily_hours=2.0,
        focus_areas=["Backend APIs", "Testing"],
    )


class TestLearningPathWorkflow(unittest.TestCase):
    def test_five_nodes_happy_path_and_mermaid(self):
        calls = []

        def fake_transport(system_prompt: str, user_prompt: str) -> str:
            calls.append(system_prompt)
            if "technical mentor" in system_prompt:
                return json.dumps(
                    {
                        "current_level": "Beginner",
                        "strengths": ["HTML"],
                        "constraints": "2h/day",
                        "focus_summary": "Build backend fundamentals",
                    }
                )
            if "skill-gap analyst" in system_prompt:
                return json.dumps(
                    {
                        "skill_gaps": [
                            {"skill": "Node.js", "priority": "High", "reason": "Core backend skill"}
                        ]
                    }
                )
            if "8-week progressive roadmap" in system_prompt:
                return json.dumps({"weeks": [_valid_week(i) for i in range(1, 9)]})
            if "Validate roadmap quality" in system_prompt:
                return json.dumps({"valid": True, "issues": []})
            return json.dumps({"final_outcome": "Job-ready full-stack portfolio"})

        result = run_learning_path_workflow(_sample_request(), llm_transport=fake_transport)
        self.assertTrue(result.success)
        self.assertEqual(result.duration_weeks, 8)
        self.assertEqual(len(calls), 5)
        self.assertEqual(result.retries_used, 0)
        self.assertIn("timeline", result.mermaid_timeline)
        self.assertIn("Week 1", result.mermaid_timeline)
        self.assertIn("Week 8", result.mermaid_timeline)

    def test_conditional_retry_edge_on_invalid_first_plan(self):
        build_attempts = {"count": 0}

        def fake_transport(system_prompt: str, user_prompt: str) -> str:
            if "technical mentor" in system_prompt:
                return json.dumps({"current_level": "Beginner", "strengths": [], "constraints": "", "focus_summary": ""})
            if "skill-gap analyst" in system_prompt:
                return json.dumps({"skill_gaps": []})
            if "8-week progressive roadmap" in system_prompt:
                build_attempts["count"] += 1
                if build_attempts["count"] == 1:
                    return json.dumps({"weeks": [_valid_week(1)]})
                return json.dumps({"weeks": [_valid_week(i) for i in range(1, 9)]})
            if "Validate roadmap quality" in system_prompt:
                if build_attempts["count"] == 1:
                    return json.dumps({"valid": False, "issues": ["Need all 8 weeks"]})
                return json.dumps({"valid": True, "issues": []})
            return json.dumps({"final_outcome": "Recovered after retry"})

        result = run_learning_path_workflow(_sample_request(), llm_transport=fake_transport)
        self.assertEqual(build_attempts["count"], 2)
        self.assertEqual(result.retries_used, 1)
        self.assertEqual(result.duration_weeks, 8)

    def test_max_retries_exhausted_raises_value_error(self):
        def always_bad(system_prompt: str, user_prompt: str) -> str:
            if "technical mentor" in system_prompt:
                return json.dumps({"current_level": "Beginner"})
            if "skill-gap analyst" in system_prompt:
                return json.dumps({"skill_gaps": []})
            if "8-week progressive roadmap" in system_prompt:
                return json.dumps({"weeks": [_valid_week(1)]})
            if "Validate roadmap quality" in system_prompt:
                return json.dumps({"valid": False, "issues": ["Incomplete plan"]})
            return json.dumps({"final_outcome": ""})

        with self.assertRaises(ValueError):
            run_learning_path_workflow(_sample_request(), llm_transport=always_bad)

    def test_route_after_validation(self):
        self.assertEqual(route_after_validation({"validation_errors": []}), "output")
        self.assertEqual(
            route_after_validation({"validation_errors": ["err"], "retry_count": MAX_BUILD_RETRIES}),
            "retry",
        )
        self.assertEqual(
            route_after_validation({"validation_errors": ["err"], "retry_count": MAX_BUILD_RETRIES + 1}),
            "failed",
        )

    def test_generate_mermaid_timeline_sanitizes_labels(self):
        mermaid = generate_mermaid_timeline(
            [{"week": 1, "title": "Intro; drop table <script>", "topics": ["APIs: REST & JSON"]}],
            "Full Stack <Dev>",
        )
        self.assertTrue(mermaid.startswith("timeline"))
        self.assertNotIn("<script>", mermaid)
        self.assertNotIn(";", mermaid)


if __name__ == "__main__":
    unittest.main()
