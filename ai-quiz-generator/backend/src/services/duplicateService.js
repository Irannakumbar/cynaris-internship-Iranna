import { normalizeQuestionText } from './validationService.js';

const STOP_WORDS = new Set([
  'the', 'is', 'in', 'of', 'to', 'a', 'an', 'and', 'or', 'for', 'with', 'on', 'at', 'by', 'from',
  'as', 'be', 'are', 'was', 'were', 'what', 'which', 'who', 'when', 'where', 'why', 'how', 'that',
  'this', 'these', 'those', 'does', 'do', 'did', 'can', 'used', 'using', 'following',
]);

function tokenize(text) {
  return normalizeQuestionText(text)
    .split(' ')
    .filter((token) => token.length > 1 && !STOP_WORDS.has(token));
}

/**
 * Compute Jaccard token similarity between two questions (0.0 to 1.0).
 */
export function computeTokenSimilarity(a, b) {
  const setA = new Set(tokenize(a));
  const setB = new Set(tokenize(b));
  if (setA.size === 0 || setB.size === 0) return 0;

  let intersection = 0;
  for (const token of setA) {
    if (setB.has(token)) intersection++;
  }
  const union = setA.size + setB.size - intersection;
  return union === 0 ? 0 : Number((intersection / union).toFixed(3));
}

/**
 * Check a candidate question against existing questions using 3 levels:
 * 1) Exact match, 2) Normalized match, 3) Token-similarity match (>= threshold).
 * Never deletes questions automatically; returns flags for instructor review.
 */
export function detectDuplicates(candidateText, existingQuestions = [], similarityThreshold = 0.72) {
  const rawCandidate = String(candidateText || '').trim();
  const normCandidate = normalizeQuestionText(rawCandidate);
  const flags = [];

  for (const existing of existingQuestions) {
    const rawExisting = String(existing.question || '').trim();
    const normExisting = existing.normalizedQuestion || normalizeQuestionText(rawExisting);
    if (!normExisting) continue;

    if (rawCandidate === rawExisting) {
      flags.push({
        matchType: 'exact',
        score: 1,
        matchedQuestionId: existing._id || null,
        matchedQuestionText: rawExisting,
      });
      continue;
    }

    if (normCandidate === normExisting) {
      flags.push({
        matchType: 'normalized',
        score: 0.99,
        matchedQuestionId: existing._id || null,
        matchedQuestionText: rawExisting,
      });
      continue;
    }

    const score = computeTokenSimilarity(normCandidate, normExisting);
    if (score >= similarityThreshold) {
      flags.push({
        matchType: 'similarity',
        score,
        matchedQuestionId: existing._id || null,
        matchedQuestionText: rawExisting,
      });
    }
  }

  return flags;
}
