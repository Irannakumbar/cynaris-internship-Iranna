import { Router } from 'express';
import { z } from 'zod';
import { Course } from '../models/Course.js';
import { QuestionBank } from '../models/QuestionBank.js';
import { QuizRecord } from '../models/QuizRecord.js';
import { requireAuth, requireRole } from '../middleware/auth.js';

const router = Router();

const courseSchema = z.object({
  title: z.string().min(2).max(200),
  code: z.string().min(2).max(40),
  description: z.string().max(4000).optional().default(''),
  moodleCourseId: z.number().int().positive().nullable().optional(),
});

router.get('/stats/overview', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const [totalCourses, totalQuestions, approvedQuestions, pendingQuestions, createdQuizzes] = await Promise.all([
      Course.countDocuments({ createdBy: req.user.id }),
      QuestionBank.countDocuments({ createdBy: req.user.id }),
      QuestionBank.countDocuments({ createdBy: req.user.id, approvalStatus: 'approved' }),
      QuestionBank.countDocuments({ createdBy: req.user.id, approvalStatus: 'pending' }),
      QuizRecord.countDocuments({ createdBy: req.user.id }),
    ]);

    return res.json({
      success: true,
      stats: { totalCourses, totalQuestions, approvedQuestions, pendingQuestions, createdQuizzes },
    });
  } catch (err) {
    return next(err);
  }
});

router.get('/', requireAuth, async (req, res, next) => {
  try {
    const filter = req.user.role === 'instructor' ? { createdBy: req.user.id } : {};
    const courses = await Course.find(filter).sort({ createdAt: -1 }).lean();
    return res.json({ success: true, courses });
  } catch (err) {
    return next(err);
  }
});

router.post('/', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const parsed = courseSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Invalid course details.', issues: parsed.error.issues });
    }
    const course = await Course.create({
      ...parsed.data,
      code: parsed.data.code.toUpperCase(),
      createdBy: req.user.id,
    });
    return res.status(201).json({ success: true, course });
  } catch (err) {
    if (err?.code === 11000) {
      return res.status(409).json({ success: false, message: 'A course with that code already exists.' });
    }
    return next(err);
  }
});

export default router;
