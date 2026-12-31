import unittest

from app.schemas.internship_schema import CandidateMatchRequest
from app.services.internship_matcher import (
    collect_candidate_skills,
    cosine_distance_to_similarity,
    normalize_skill,
    score_role,
)
from app.services.internship_store import load_seed_roles


class TestInternshipMatching(unittest.TestCase):
    def test_seed_dataset_has_20_unique_roles(self):
        roles = load_seed_roles()
        self.assertEqual(len(roles), 20)
        ids = {r.role_id for r in roles}
        self.assertEqual(len(ids), 20)

    def test_skill_normalization_and_deduplication(self):
        self.assertEqual(normalize_skill("JS"), "javascript")
        self.assertEqual(normalize_skill("Node"), "node.js")
        self.assertEqual(normalize_skill("  Py  "), "python")
        profile = CandidateMatchRequest(skills=["Python", "py", "JS", "JavaScript"])
        _, keys = collect_candidate_skills(profile)
        self.assertEqual(keys, {"python", "javascript"})

    def test_cosine_distance_conversion_bounds(self):
        self.assertAlmostEqual(cosine_distance_to_similarity(0.0), 1.0)
        self.assertAlmostEqual(cosine_distance_to_similarity(1.0), 0.0)
        self.assertAlmostEqual(cosine_distance_to_similarity(-0.2), 1.0)

    def test_weighted_score_and_skill_gap_breakdown(self):
        roles = {r.role_id: r for r in load_seed_roles()}
        profile = CandidateMatchRequest(
            skills=["HTML", "CSS", "JavaScript", "React", "MongoDB"],
            education="MCA",
            projects=["Quiz App", "Portfolio"],
            interests=["Full Stack"],
        )
        _, keys = collect_candidate_skills(profile)
        result = score_role(profile, keys, roles["ROLE002"], semantic_sim=0.88, rank=1)

        self.assertGreater(result.match_percentage, 70.0)
        self.assertLessEqual(result.match_percentage, 100.0)
        self.assertIn("Node.js", result.missing_required_skills)
        self.assertIn("REST API", result.missing_required_skills)
        self.assertIn("Docker", result.missing_preferred_skills)
        self.assertIn("React", result.matching_skills)


if __name__ == "__main__":
    unittest.main()
