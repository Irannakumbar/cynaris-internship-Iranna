import { Router } from 'express';
import { z } from 'zod';
import { MoodleIntegration } from '../models/MoodleIntegration.js';
import { QuestionBank } from '../models/QuestionBank.js';
import { QuizRecord } from '../models/QuizRecord.js';
import { Course } from '../models/Course.js';
import { ActivityLog } from '../models/ActivityLog.js';
import { requireAuth, requireRole } from '../middleware/auth.js';
import { env } from '../config/env.js';
import {
  createMoodleQuiz,
  getMoodleCourses,
  getMoodleQuiz,
  importQuestionsToMoodle,
} from '../services/moodleService.js';

const router = Router();

const connectSchema = z.object({
  baseUrl: z.string().url(),
  token: z.string().min(8).optional(),
});

const importSchema = z.object({
  moodleCourseId: z.coerce.number().int().positive(),
  categoryName: z.string().max(150).optional().default('Cynaris AI Generated'),
  questionIds: z.array(z.string().min(1)).min(1),
});

const createQuizSchema = z.object({
  courseId: z.string().min(1),
  moodleCourseId: z.coerce.number().int().positive(),
  title: z.string().min(3).max(200),
  description: z.string().max(2000).optional().default(''),
  timeLimitMinutes: z.coerce.number().int().min(1).max(240).default(10),
  maxAttempts: z.coerce.number().int().min(0).max(20).default(1),
  passingGrade: z.coerce.number().min(0).max(1000).default(0),
  totalMarks: z.coerce.number().min(1).max(1000).default(10),
  shuffleAnswers: z.boolean().optional().default(true),
  shuffleQuestions: z.boolean().optional().default(true),
  categoryName: z.string().max(150).optional().default('Cynaris AI Generated'),
  questionIds: z.array(z.string().min(1)).min(1),
});

async function getInstructorMoodleConfig(userId) {
  const saved = await MoodleIntegration.findOne({ ownerId: userId }).select('+tokenEncrypted').lean();
  return {
    baseUrl: saved?.baseUrl || env.moodleBaseUrl,
    token: saved?.tokenEncrypted || env.moodleWsToken,
  };
}

router.post('/connect', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const parsed = connectSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Provide a valid Moodle base URL.' });
    }
    const token = parsed.data.token || env.moodleWsToken;
    const courses = await getMoodleCourses({ baseUrl: parsed.data.baseUrl, token });

    await MoodleIntegration.findOneAndUpdate(
      { ownerId: req.user.id },
      {
        baseUrl: parsed.data.baseUrl.replace(/\/+$/, ''),
        tokenEncrypted: token,
        connected: true,
        lastCheckedAt: new Date(),
        lastError: '',
      },
      { upsert: true, new: true }
    );

    return res.json({ success: true, connected: true, courseCount: Array.isArray(courses) ? courses.length : 0, courses });
  } catch (err) {
    return next(err);
  }
});

router.get('/courses', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const cfg = await getInstructorMoodleConfig(req.user.id);
    const courses = await getMoodleCourses(cfg);
    return res.json({ success: true, courses });
  } catch (err) {
    return next(err);
  }
});

router.post('/questions/import', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const parsed = importSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Invalid import payload.', issues: parsed.error.issues });
    }

    const approved = await QuestionBank.find({
      _id: { $in: parsed.data.questionIds },
      createdBy: req.user.id,
      approvalStatus: 'approved',
    });

    if (approved.length === 0) {
      return res.status(400).json({ success: false, message: 'Only approved questions can be imported to Moodle.' });
    }

    const cfg = await getInstructorMoodleConfig(req.user.id);
    const importResult = await importQuestionsToMoodle(
      {
        courseid: parsed.data.moodleCourseId,
        categoryname: parsed.data.categoryName,
        questions: approved.map((q) => ({
          externalId: q.externalId,
          question: q.question,
          correctAnswer: q.correctAnswer,
          explanation: q.explanation,
          marks: 1,
          options: q.options.map((o) => ({ id: o.id, text: o.text })),
        })),
      },
      cfg
    );

    // Persist returned Moodle question IDs back to MongoDB.
    for (const item of importResult.questions || []) {
      await QuestionBank.updateOne(
        { externalId: item.externalId, createdBy: req.user.id },
        { $set: { moodleQuestionId: item.questionId } }
      );
    }

    return res.json({ success: true, result: importResult });
  } catch (err) {
    return next(err);
  }
});

router.post('/quizzes/create', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const parsed = createQuizSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Invalid quiz settings.', issues: parsed.error.issues });
    }

    const course = await Course.findOne({ _id: parsed.data.courseId, createdBy: req.user.id });
    if (!course) {
      return res.status(404).json({ success: false, message: 'Local course not found.' });
    }

    const approved = await QuestionBank.find({
      _id: { $in: parsed.data.questionIds },
      createdBy: req.user.id,
      approvalStatus: 'approved',
    });

    if (approved.length === 0) {
      return res.status(400).json({ success: false, message: 'Select at least one approved question.' });
    }

    const cfg = await getInstructorMoodleConfig(req.user.id);

    // Step 1: Idempotently import questions to Moodle category.
    const importResult = await importQuestionsToMoodle(
      {
        courseid: parsed.data.moodleCourseId,
        categoryname: parsed.data.categoryName,
        questions: approved.map((q) => ({
          externalId: q.externalId,
          question: q.question,
          correctAnswer: q.correctAnswer,
          explanation: q.explanation,
          marks: 1,
          options: q.options.map((o) => ({ id: o.id, text: o.text })),
        })),
      },
      cfg
    );

    const moodleQuestionIds = (importResult.questions || []).map((q) => q.questionId);

    // Step 2: Create the real Moodle quiz and attach those question IDs.
    const quizResult = await createMoodleQuiz(
      {
        courseid: parsed.data.moodleCourseId,
        title: parsed.data.title,
        description: parsed.data.description,
        timelimit: parsed.data.timeLimitMinutes * 60,
        attempts: parsed.data.maxAttempts,
        grade: parsed.data.totalMarks,
        gradepass: parsed.data.passingGrade,
        shuffleanswers: parsed.data.shuffleAnswers,
        questionids: moodleQuestionIds,
      },
      cfg
    );

    const record = await QuizRecord.create({
      courseId: course._id,
      moodleCourseId: parsed.data.moodleCourseId,
      moodleQuizId: quizResult.quizId,
      moodleCmid: quizResult.cmid,
      moodleQuizUrl: quizResult.quizUrl,
      title: quizResult.title,
      description: parsed.data.description,
      timeLimitSeconds: parsed.data.timeLimitMinutes * 60,
      maxAttempts: parsed.data.maxAttempts,
      passingGrade: parsed.data.passingGrade,
      totalMarks: parsed.data.totalMarks,
      shuffleQuestions: parsed.data.shuffleQuestions,
      shuffleAnswers: parsed.data.shuffleAnswers,
      questionIds: approved.map((q) => q._id),
      moodleQuestionIds,
      createdBy: req.user.id,
    });

    await ActivityLog.create({
      userId: req.user.id,
      action: 'moodle.quiz.create',
      entityType: 'QuizRecord',
      entityId: String(record._id),
      details: `Created Moodle quiz #${quizResult.quizId} with ${moodleQuestionIds.length} questions`,
    });

    return res.status(201).json({ success: true, quiz: record, moodle: quizResult, importResult });
  } catch (err) {
    return next(err);
  }
});

router.get('/quizzes/:id', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const record = await QuizRecord.findOne({ _id: req.params.id, createdBy: req.user.id }).lean();
    if (!record) {
      return res.status(404).json({ success: false, message: 'Quiz record not found.' });
    }
    const cfg = await getInstructorMoodleConfig(req.user.id);
    const liveQuiz = await getMoodleQuiz(record.moodleQuizId, cfg);
    return res.json({ success: true, quiz: record, moodle: liveQuiz });
  } catch (err) {
    return next(err);
  }
});

router.get('/quizzes', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const quizzes = await QuizRecord.find({ createdBy: req.user.id }).sort({ createdAt: -1 }).lean();
    return res.json({ success: true, quizzes });
  } catch (err) {
    return next(err);
  }
});

export default router;
