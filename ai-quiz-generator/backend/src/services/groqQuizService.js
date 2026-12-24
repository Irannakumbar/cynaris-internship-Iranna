import axios from 'axios';
import crypto from 'crypto';
import { env } from '../config/env.js';
import { parseJsonFromLlm, sanitizeText, validateAiQuizPayload } from './validationService.js';
import { detectDuplicates } from './duplicateService.js';

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function buildSystemPrompt({ course, topic, difficulty, optionCount, language }) {
  return [
    'You are an expert academic assessment designer.',
    'Generate strictly factual, unambiguous single-correct Multiple Choice Questions (MCQs) derived ONLY from the provided learning content.',
    `Course: ${course}`,
    `Topic: ${topic}`,
    `Difficulty: ${difficulty} (if Mixed, balance Easy, Medium, and Hard)`,
    `Options per question: exactly ${optionCount} labeled A, B, C, D...`,
    `Language: ${language}`,
    'Every question must include a clear explanation and learningObjective.',
    'Return ONLY valid JSON matching this exact schema:',
    '{"course":"...","totalQuestions":number,"questions":[{"question":"...","options":[{"id":"A","text":"..."}],"correctAnswer":"A","explanation":"...","difficulty":"Easy|Medium|Hard","topic":"...","learningObjective":"..."}]}',
  ].join('\n');
}

function isRetryableStatus(status) {
  return status === 408 || status === 429 || status >= 500;
}

/**
 * Call Groq Chat Completions API with timeout, exponential backoff retries,
 * JSON schema validation, duplicate flagging, and missing-question recovery.
 */
export async function generateMcqQuiz(
  {
    course,
    content,
    topic = 'General',
    questionCount = 5,
    difficulty = 'Mixed',
    optionCount = 4,
    language = 'English',
    existingQuestions = [],
    excludeQuestions = [],
  },
  deps = {}
) {
  const apiKey = (deps.apiKey ?? env.groqApiKey).trim();
  const model = (deps.model ?? env.groqModel).trim();
  const apiUrl = (deps.apiUrl ?? env.groqApiUrl).trim();
  const timeoutMs = deps.timeoutMs ?? env.aiRequestTimeoutMs;
  const maxRetries = deps.maxRetries ?? env.aiMaxRetries;
  const httpPost = deps.httpPost ?? ((url, body, config) => axios.post(url, body, config));
  const waitFn = deps.waitFn ?? sleep;
  const requestId = crypto.randomUUID();

  if (!apiKey) {
    const err = new Error('GROQ_API_KEY is not configured on the backend.');
    err.statusCode = 503;
    err.requestId = requestId;
    throw err;
  }

  const cleanContent = sanitizeText(content).slice(0, 18000);
  if (cleanContent.length < 20) {
    const err = new Error('Learning content must contain at least 20 characters.');
    err.statusCode = 400;
    err.requestId = requestId;
    throw err;
  }

  const collected = [];
  const validationErrors = [];
  let totalAttempts = 0;

  // Allow up to 2 recovery rounds if Groq returns partial or duplicate questions.
  const maxRounds = 3;
  for (let round = 0; round < maxRounds && collected.length < questionCount; round++) {
    const remaining = questionCount - collected.length;
    const alreadyAsked = [
      ...excludeQuestions,
      ...collected.map((q) => q.question),
    ];

    const userPrompt = [
      `Generate exactly ${remaining} UNIQUE single-correct MCQ(s) based strictly on this content:`,
      '"""',
      cleanContent,
      '"""',
      alreadyAsked.length > 0
        ? `Do NOT repeat or paraphrase these existing questions:\n- ${alreadyAsked.slice(-15).join('\n- ')}`
        : '',
    ]
      .filter(Boolean)
      .join('\n\n');

    let responseText = null;
    let lastError = null;

    for (let attempt = 0; attempt <= maxRetries; attempt++) {
      totalAttempts++;
      try {
        const res = await httpPost(
          apiUrl,
          {
            model,
            temperature: round === 0 ? 0.3 : 0.45,
            response_format: { type: 'json_object' },
            messages: [
              {
                role: 'system',
                content: buildSystemPrompt({ course, topic, difficulty, optionCount, language }),
              },
              { role: 'user', content: userPrompt },
            ],
          },
          {
            timeout: timeoutMs,
            headers: {
              Authorization: `Bearer ${apiKey}`,
              'Content-Type': 'application/json',
            },
          }
        );

        responseText = res?.data?.choices?.[0]?.message?.content || '';
        lastError = null;
        break;
      } catch (err) {
        const status = err?.response?.status;
        const isTimeout = err?.code === 'ECONNABORTED' || /timeout/i.test(String(err?.message || ''));
        lastError = err;

        if ((isRetryableStatus(status) || isTimeout || !status) && attempt < maxRetries) {
          const backoffMs = Math.min(4000, 400 * 2 ** attempt);
          await waitFn(backoffMs);
          continue;
        }
        break;
      }
    }

    if (lastError) {
      const status = lastError?.response?.status;
      if (collected.length > 0) {
        validationErrors.push(`Recovery attempt failed (HTTP ${status || 'network/timeout'}).`);
        break;
      }
      const wrapped = new Error(
        status === 429
          ? 'Groq API rate limit reached. Please retry shortly.'
          : status === 401 || status === 403
            ? 'Groq API authentication failed. Verify backend GROQ_API_KEY.'
            : lastError?.code === 'ECONNABORTED'
              ? 'Groq API request timed out.'
              : `Groq API request failed (${status || 'network error'}).`
      );
      wrapped.statusCode = status === 429 ? 429 : 502;
      wrapped.requestId = requestId;
      throw wrapped;
    }

    let parsed;
    try {
      parsed = parseJsonFromLlm(responseText);
    } catch (parseErr) {
      validationErrors.push(`Round ${round + 1}: ${parseErr.message}`);
      continue;
    }

    const checked = validateAiQuizPayload(parsed, { expectedOptionCount: optionCount });
    if (checked.errors.length > 0) {
      validationErrors.push(...checked.errors);
    }

    for (const candidate of checked.validQuestions) {
      if (collected.length >= questionCount) break;
      const inBatchDupes = detectDuplicates(candidate.question, collected, 0.85);
      if (inBatchDupes.length > 0) {
        validationErrors.push(`Skipped duplicate in same generation: "${candidate.question}"`);
        continue;
      }

      const dbDupes = detectDuplicates(candidate.question, existingQuestions, 0.72);
      collected.push({
        ...candidate,
        duplicateFlags: dbDupes,
      });
    }
  }

  if (collected.length === 0) {
    const err = new Error(
      `AI could not produce valid MCQs after ${totalAttempts} attempt(s). ${validationErrors.slice(0, 3).join(' | ')}`
    );
    err.statusCode = 422;
    err.requestId = requestId;
    throw err;
  }

  return {
    requestId,
    course,
    model,
    requestedCount: questionCount,
    totalQuestions: collected.length,
    partial: collected.length < questionCount,
    attempts: totalAttempts,
    warnings: validationErrors,
    questions: collected,
  };
}
