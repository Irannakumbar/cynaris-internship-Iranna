import { Router } from 'express';
import { z } from 'zod';
import { QuestionBank } from '../models/QuestionBank.js';
import { ActivityLog } from '../models/ActivityLog.js';
import { requireAuth, requireRole } from '../middleware/auth.js';
import { normalizeQuestionText, validateMcqItem } from '../services/validationService.js';
import { detectDuplicates } from '../services/duplicateService.js';

const router = Router();

const bulkIdsSchema = z.object({
  ids: z.array(z.string().min(1)).min(1),
});

router.get('/', requireAuth, async (req, res, next) => {
  try {
    const page = Math.max(1, Number(req.query.page || 1));
    const limit = Math.min(100, Math.max(1, Number(req.query.limit || 20)));
    const filter = {};

    if (req.user.role === 'instructor') {
      filter.createdBy = req.user.id;
    } else {
      // Students can only view approved questions, without correctAnswer or explanation.
      filter.approvalStatus = 'approved';
    }

    if (req.query.courseId) filter.courseId = req.query.courseId;
    if (req.query.difficulty) filter.difficulty = req.query.difficulty;
    if (req.query.topic) filter.topic = new RegExp(String(req.query.topic), 'i');
    if (req.user.role === 'instructor' && req.query.approvalStatus) {
      filter.approvalStatus = req.query.approvalStatus;
    }
    if (req.query.search) {
      const rx = new RegExp(String(req.query.search).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i');
      filter.$or = [{ question: rx }, { topic: rx }, { explanation: rx }];
    }

    const projection = req.user.role === 'student' ? '-correctAnswer -explanation' : '';
    const [items, total] = await Promise.all([
      QuestionBank.find(filter)
        .select(projection)
        .sort({ createdAt: -1 })
        .skip((page - 1) * limit)
        .limit(limit)
        .lean(),
      QuestionBank.countDocuments(filter),
    ]);

    return res.json({
      success: true,
      questions: items,
      pagination: { page, limit, total, pages: Math.ceil(total / limit) || 1 },
    });
  } catch (err) {
    return next(err);
  }
});

router.get('/:id', requireAuth, async (req, res, next) => {
  try {
    const filter = { _id: req.params.id };
    if (req.user.role === 'instructor') {
      filter.createdBy = req.user.id;
    } else {
      filter.approvalStatus = 'approved';
    }
    const projection = req.user.role === 'student' ? '-correctAnswer -explanation' : '';
    const question = await QuestionBank.findOne(filter).select(projection).lean();
    if (!question) {
      return res.status(404).json({ success: false, message: 'Question not found.' });
    }
    return res.json({ success: true, question });
  } catch (err) {
    return next(err);
  }
});

router.put('/:id', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const existing = await QuestionBank.findOne({ _id: req.params.id, createdBy: req.user.id });
    if (!existing) {
      return res.status(404).json({ success: false, message: 'Question not found.' });
    }

    const checked = validateMcqItem(
      {
        question: req.body.question ?? existing.question,
        options: req.body.options ?? existing.options,
        correctAnswer: req.body.correctAnswer ?? existing.correctAnswer,
        explanation: req.body.explanation ?? existing.explanation,
        difficulty: req.body.difficulty ?? existing.difficulty,
        topic: req.body.topic ?? existing.topic,
        learningObjective: req.body.learningObjective ?? existing.learningObjective,
      },
      null
    );
    if (!checked.valid) {
      return res.status(400).json({ success: false, message: checked.error });
    }

    const otherQuestions = await QuestionBank.find({
      courseId: existing.courseId,
      _id: { $ne: existing._id },
    })
      .select('question normalizedQuestion')
      .lean();

    existing.question = checked.question.question;
    existing.normalizedQuestion = normalizeQuestionText(checked.question.question);
    existing.options = checked.question.options;
    existing.correctAnswer = checked.question.correctAnswer;
    existing.explanation = checked.question.explanation;
    existing.difficulty = checked.question.difficulty;
    existing.topic = checked.question.topic;
    existing.learningObjective = checked.question.learningObjective;
    existing.duplicateFlags = detectDuplicates(checked.question.question, otherQuestions);
    existing.version += 1;
    if (['pending', 'approved', 'rejected'].includes(req.body.approvalStatus)) {
      existing.approvalStatus = req.body.approvalStatus;
    }

    await existing.save();
    return res.json({ success: true, question: existing });
  } catch (err) {
    return next(err);
  }
});

router.post('/approve', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const id = String(req.body?.id || '');
    const status = req.body?.status === 'rejected' ? 'rejected' : 'approved';
    const question = await QuestionBank.findOneAndUpdate(
      { _id: id, createdBy: req.user.id },
      { approvalStatus: status },
      { new: true }
    );
    if (!question) {
      return res.status(404).json({ success: false, message: 'Question not found.' });
    }
    await ActivityLog.create({
      userId: req.user.id,
      action: `question.${status}`,
      entityType: 'QuestionBank',
      entityId: String(question._id),
    });
    return res.json({ success: true, question });
  } catch (err) {
    return next(err);
  }
});

router.post('/bulk-approve', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const parsed = bulkIdsSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Provide at least one question ID.' });
    }
    const result = await QuestionBank.updateMany(
      { _id: { $in: parsed.data.ids }, createdBy: req.user.id },
      { $set: { approvalStatus: 'approved' } }
    );
    return res.json({ success: true, updatedCount: result.modifiedCount });
  } catch (err) {
    return next(err);
  }
});

router.post('/bulk-delete', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const parsed = bulkIdsSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Provide at least one question ID.' });
    }
    const result = await QuestionBank.deleteMany({ _id: { $in: parsed.data.ids }, createdBy: req.user.id });
    return res.json({ success: true, deletedCount: result.deletedCount });
  } catch (err) {
    return next(err);
  }
});

router.delete('/:id', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const deleted = await QuestionBank.findOneAndDelete({ _id: req.params.id, createdBy: req.user.id });
    if (!deleted) {
      return res.status(404).json({ success: false, message: 'Question not found.' });
    }
    return res.json({ success: true, message: 'Question deleted.' });
  } catch (err) {
    return next(err);
  }
});

export default router;
