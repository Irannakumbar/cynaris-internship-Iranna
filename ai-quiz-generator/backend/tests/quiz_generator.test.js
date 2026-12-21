import test from 'node:test';
import assert from 'node:assert/strict';
import { validateAiQuizPayload, validateMcqItem, parseJsonFromLlm } from '../src/services/validationService.js';
import { detectDuplicates, computeTokenSimilarity } from '../src/services/duplicateService.js';
import { generateMcqQuiz } from '../src/services/groqQuizService.js';
import { callMoodleFunction, importQuestionsToMoodle, createMoodleQuiz } from '../src/services/moodleService.js';

const sampleQuestion = (overrides = {}) => ({
  question: 'What is the purpose of the return statement in Python?',
  options: [
    { id: 'A', text: 'To send a value back from a function' },
    { id: 'B', text: 'To stop the entire Python application' },
    { id: 'C', text: 'To create a global class' },
    { id: 'D', text: 'To import an external package' },
  ],
  correctAnswer: 'A',
  explanation: 'The return statement sends the computed result back to the caller.',
  difficulty: 'Easy',
  topic: 'Functions',
  learningObjective: 'Explain function return values',
  ...overrides,
});

test('validation accepts valid MCQ and rejects invalid correctAnswer or duplicate option IDs', () => {
  const ok = validateMcqItem(sampleQuestion(), 4);
  assert.equal(ok.valid, true);

  const badAnswer = validateMcqItem(sampleQuestion({ correctAnswer: 'Z' }), 4);
  assert.equal(badAnswer.valid, false);
  assert.match(badAnswer.error, /correctAnswer/);

  const dupeOptId = validateMcqItem(
    sampleQuestion({
      options: [
        { id: 'A', text: 'Option one' },
        { id: 'A', text: 'Option two' },
        { id: 'C', text: 'Option three' },
        { id: 'D', text: 'Option four' },
      ],
    }),
    4
  );
  assert.equal(dupeOptId.valid, false);
  assert.match(dupeOptId.error, /Duplicate option ID/);
});

test('parseJsonFromLlm handles markdown fences and rejects malformed JSON', () => {
  const parsed = parseJsonFromLlm('```json\n{"course":"JS","questions":[]}\n```');
  assert.equal(parsed.course, 'JS');
  assert.throws(() => parseJsonFromLlm('not valid json at all'));
});

test('duplicate detection flags exact, normalized, and similar questions', () => {
  const existing = [
    { _id: '1', question: 'What is the purpose of the return statement in Python?' },
  ];
  assert.equal(detectDuplicates('What is the purpose of the return statement in Python?', existing)[0].matchType, 'exact');
  assert.equal(detectDuplicates('what is the purpose of the return statement in python', existing)[0].matchType, 'normalized');
  assert.ok(computeTokenSimilarity('Explain Python return statement inside functions', 'What is the purpose of the return statement in Python?') >= 0.4);
});

test('generateMcqQuiz recovers missing questions across rounds without repeating', async () => {
  let calls = 0;
  const httpPost = async () => {
    calls++;
    if (calls === 1) {
      return {
        data: {
          choices: [
            {
              message: {
                content: JSON.stringify({
                  course: 'Python Programming',
                  totalQuestions: 2,
                  questions: [
                    sampleQuestion({ question: 'Question one about Python return statements?' }),
                    sampleQuestion({ question: 'Question two about Python def keyword usage?' }),
                  ],
                }),
              },
            },
          ],
        },
      };
    }
    return {
      data: {
        choices: [
          {
            message: {
              content: JSON.stringify({
                course: 'Python Programming',
                totalQuestions: 1,
                questions: [
                  sampleQuestion({ question: 'Question three about Python default arguments?' }),
                ],
              }),
            },
          },
        ],
      },
    };
  };

  const result = await generateMcqQuiz(
    {
      course: 'Python Programming',
      content: 'Python functions use def to declare functions, return values, and accept default parameters.',
      topic: 'Functions',
      questionCount: 3,
      difficulty: 'Mixed',
      optionCount: 4,
    },
    { apiKey: 'test-key', httpPost, waitFn: async () => {} }
  );

  assert.equal(result.totalQuestions, 3);
  assert.equal(result.partial, false);
  assert.equal(calls, 2);
});

test('generateMcqQuiz retries on 429 rate limit and surfaces missing API key cleanly', async () => {
  await assert.rejects(
    () =>
      generateMcqQuiz(
        { course: 'JS', content: 'JavaScript is used for interactive web pages.', questionCount: 2 },
        { apiKey: '' }
      ),
    /GROQ_API_KEY/
  );

  let attempts = 0;
  const httpPost = async () => {
    attempts++;
    if (attempts === 1) {
      const err = new Error('Too Many Requests');
      err.response = { status: 429 };
      throw err;
    }
    return {
      data: {
        choices: [
          {
            message: {
              content: JSON.stringify({
                course: 'JS',
                totalQuestions: 1,
                questions: [sampleQuestion({ question: 'Which language runs in web browsers natively?' })],
              }),
            },
          },
        ],
      },
    };
  };

  const result = await generateMcqQuiz(
    { course: 'JS', content: 'JavaScript runs natively in web browsers for interactivity.', questionCount: 1 },
    { apiKey: 'test-key', httpPost, waitFn: async () => {}, maxRetries: 2 }
  );

  assert.equal(result.totalQuestions, 1);
  assert.equal(attempts, 2);
});

test('generateMcqQuiz handles timeout cleanly', async () => {
  const httpPost = async () => {
    const err = new Error('timeout of 5000ms exceeded');
    err.code = 'ECONNABORTED';
    throw err;
  };
  await assert.rejects(
    () =>
      generateMcqQuiz(
        { course: 'JS', content: 'JavaScript supports functions, objects, and arrays.', questionCount: 1 },
        { apiKey: 'test-key', httpPost, waitFn: async () => {}, maxRetries: 1 }
      ),
    /timed out/
  );
});

test('moodleService calls REST endpoints and redacts token on auth error', async () => {
  const calls = [];
  const httpPost = async (url, body) => {
    calls.push({ url, body });
    if (body.includes('import_questions')) {
      return { data: { courseId: 2, categoryId: 9, importedCount: 1, skippedCount: 0, questions: [{ externalId: 'q1', questionId: 55, status: 'imported' }] } };
    }
    if (body.includes('create_quiz')) {
      return { data: { quizId: 7, cmid: 14, courseId: 2, title: 'Quiz 1', questionCount: 1, quizUrl: 'http://localhost:8000/mod/quiz/view.php?id=14' } };
    }
    return { data: { exception: 'moodle_exception', errorcode: 'invalidtoken', message: 'Bad token super-secret-token' } };
  };

  const imported = await importQuestionsToMoodle(
    { courseid: 2, categoryname: 'AI', questions: [{ externalId: 'q1', question: 'Q?', correctAnswer: 'A', options: [{ id: 'A', text: 'Yes' }, { id: 'B', text: 'No' }] }] },
    { baseUrl: 'http://localhost:8000', token: 'super-secret-token' },
    { httpPost }
  );
  assert.equal(imported.importedCount, 1);

  const created = await createMoodleQuiz(
    { courseid: 2, title: 'Quiz 1', questionids: [55] },
    { baseUrl: 'http://localhost:8000', token: 'super-secret-token' },
    { httpPost }
  );
  assert.equal(created.quizId, 7);

  await assert.rejects(
    () => callMoodleFunction('local_cynaris_quizbridge_get_courses', {}, { baseUrl: 'http://localhost:8000', token: 'super-secret-token' }, { httpPost }),
    (err) => {
      assert.ok(!err.message.includes('super-secret-token'));
      assert.match(err.message, /REDACTED/);
      return true;
    }
  );
});

test('validateAiQuizPayload rejects missing questions array', () => {
  const checked = validateAiQuizPayload({ course: 'Empty' });
  assert.equal(checked.valid, false);
  assert.equal(checked.validQuestions.length, 0);
});
