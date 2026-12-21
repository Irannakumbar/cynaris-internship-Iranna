import { z } from 'zod';

const OPTION_LETTERS = ['A', 'B', 'C', 'D', 'E', 'F'];

export function sanitizeText(value) {
  if (typeof value !== 'string') return '';
  return value.replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, '').trim();
}

export function normalizeQuestionText(value) {
  return sanitizeText(value)
    .toLowerCase()
    .replace(/[^a-z0-9\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

export const optionSchema = z.object({
  id: z.string().min(1).max(2),
  text: z.string().min(1).max(1000),
});

export const mcqItemSchema = z.object({
  question: z.string().min(8).max(2000),
  options: z.array(optionSchema).min(2).max(6),
  correctAnswer: z.string().min(1).max(2),
  explanation: z.string().min(5).max(3000),
  difficulty: z.enum(['Easy', 'Medium', 'Hard']),
  topic: z.string().min(1).max(200),
  learningObjective: z.string().min(1).max(500).optional().default('Verify understanding of the concept'),
});

export const quizPayloadSchema = z.object({
  course: z.string().min(1).max(200),
  totalQuestions: z.number().int().min(1).max(30).optional(),
  questions: z.array(mcqItemSchema).min(1),
});

/**
 * Validate a single MCQ against strict schema and logical integrity rules.
 * Rejects duplicate option IDs, duplicate option text, or invalid correctAnswer.
 */
export function validateMcqItem(raw, expectedOptionCount = 4) {
  const cleaned = {
    question: sanitizeText(raw?.question),
    options: Array.isArray(raw?.options)
      ? raw.options.map((opt, idx) => ({
          id: sanitizeText(opt?.id || OPTION_LETTERS[idx] || '').toUpperCase(),
          text: sanitizeText(opt?.text),
        }))
      : [],
    correctAnswer: sanitizeText(raw?.correctAnswer).toUpperCase(),
    explanation: sanitizeText(raw?.explanation),
    difficulty: ['Easy', 'Medium', 'Hard'].includes(raw?.difficulty) ? raw.difficulty : 'Medium',
    topic: sanitizeText(raw?.topic || 'General'),
    learningObjective: sanitizeText(raw?.learningObjective || 'Understand the core concept'),
  };

  const parsed = mcqItemSchema.safeParse(cleaned);
  if (!parsed.success) {
    return { valid: false, error: parsed.error.issues.map((i) => `${i.path.join('.')}: ${i.message}`).join('; ') };
  }

  const item = parsed.data;
  if (expectedOptionCount && item.options.length !== expectedOptionCount) {
    return { valid: false, error: `Expected ${expectedOptionCount} options, got ${item.options.length}` };
  }

  const ids = new Set();
  const texts = new Set();
  for (const opt of item.options) {
    if (ids.has(opt.id)) {
      return { valid: false, error: `Duplicate option ID '${opt.id}'` };
    }
    const normText = normalizeQuestionText(opt.text);
    if (texts.has(normText)) {
      return { valid: false, error: `Duplicate option text '${opt.text}'` };
    }
    ids.add(opt.id);
    texts.add(normText);
  }

  if (!ids.has(item.correctAnswer)) {
    return { valid: false, error: `correctAnswer '${item.correctAnswer}' does not match any option ID` };
  }

  return { valid: true, question: item };
}

/**
 * Parse raw LLM text into JSON safely (strips ```json fences if present).
 */
export function parseJsonFromLlm(rawText) {
  if (typeof rawText !== 'string' || !rawText.trim()) {
    throw new Error('AI returned an empty response.');
  }

  let candidate = rawText.trim();
  const fenceMatch = candidate.match(/```(?:json)?\s*([\s\S]*?)```/i);
  if (fenceMatch && fenceMatch[1]) {
    candidate = fenceMatch[1].trim();
  }

  try {
    return JSON.parse(candidate);
  } catch {
    const firstBrace = candidate.indexOf('{');
    const lastBrace = candidate.lastIndexOf('}');
    if (firstBrace >= 0 && lastBrace > firstBrace) {
      return JSON.parse(candidate.slice(firstBrace, lastBrace + 1));
    }
    throw new Error('AI response could not be parsed as valid JSON.');
  }
}

export function validateAiQuizPayload(rawObj, { expectedOptionCount = 4 } = {}) {
  if (!rawObj || typeof rawObj !== 'object' || !Array.isArray(rawObj.questions)) {
    return { valid: false, validQuestions: [], errors: ['Response missing questions array'] };
  }

  const validQuestions = [];
  const errors = [];
  rawObj.questions.forEach((item, index) => {
    const check = validateMcqItem(item, expectedOptionCount);
    if (check.valid) {
      validQuestions.push(check.question);
    } else {
      errors.push(`Question ${index + 1}: ${check.error}`);
    }
  });

  return {
    valid: validQuestions.length > 0 && errors.length === 0,
    validQuestions,
    errors,
  };
}
