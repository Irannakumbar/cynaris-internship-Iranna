import { Router } from 'express';
import crypto from 'crypto';
import multer from 'multer';
import pdfParse from 'pdf-parse';
import { z } from 'zod';
import { Course } from '../models/Course.js';
import { Lesson } from '../models/Lesson.js';
import { QuestionBank } from '../models/QuestionBank.js';
import { GeneratedQuizJob } from '../models/GeneratedQuizJob.js';
import { ActivityLog } from '../models/ActivityLog.js';
import { requireAuth, requireRole } from '../middleware/auth.js';
import { generateMcqQuiz } from '../services/groqQuizService.js';
import { normalizeQuestionText, sanitizeText, validateAiQuizPayload } from '../services/validationService.js';
import { detectDuplicates } from '../services/duplicateService.js';

const router = Router();

const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: 5 * 1024 * 1024 },
  fileFilter: (_req, file, cb) => {
    const allowed = ['application/pdf', 'text/plain'];
    if (allowed.includes(file.mimetype) || /\.(pdf|txt)$/i.test(file.originalname)) {
      cb(null, true);
    } else {
      cb(Object.assign(new Error('Only PDF and TXT files up to 5MB are allowed.'), { statusCode: 400 }));
    }
  },
});

const generateSchema = z.object({
  courseId: z.string().min(1),
  topic: z.string().min(1).max(200).optional().default('General'),
  content: z.string().optional().default(''),
  questionCount: z.coerce.number().int().min(1).max(20).default(5),
  difficulty: z.enum(['Easy', 'Medium', 'Hard', 'Mixed']).default('Mixed'),
  optionCount: z.coerce.number().int().min(2).max(6).default(4),
  language: z.string().min(2).max(40).default('English'),
  lessonTitle: z.string().max(200).optional().default(''),
});

router.post('/generate', requireAuth, requireRole('instructor'), upload.single('file'), async (req, res, next) => {
  try {
    const parsed = generateSchema.safeParse(req.body);
    if (!parsed.success) {
      return res.status(400).json({ success: false, message: 'Invalid quiz generation settings.', issues: parsed.error.issues });
    }

    const course = await Course.findOne({ _id: parsed.data.courseId, createdBy: req.user.id });
    if (!course) {
      return res.status(404).json({ success: false, message: 'Course not found.' });
    }

    let combinedContent = sanitizeText(parsed.data.content);
    let sourceType = 'text';
    let sourceFilename = '';

    if (req.file) {
      sourceFilename = req.file.originalname;
      if (req.file.mimetype === 'application/pdf' || /\.pdf$/i.test(req.file.originalname)) {
        const pdfData = await pdfParse(req.file.buffer);
        combinedContent = [combinedContent, sanitizeText(pdfData.text)].filter(Boolean).join('\n\n');
        sourceType = 'pdf';
      } else {
        combinedContent = [combinedContent, sanitizeText(req.file.buffer.toString('utf8'))].filter(Boolean).join('\n\n');
      }
    }

    if (combinedContent.length < 20) {
      return res.status(400).json({
        success: false,
        message: 'Provide at least 20 characters of learning content or upload a valid PDF/TXT file.',
      });
    }

    const lesson = await Lesson.create({
      courseId: course._id,
      title: parsed.data.lessonTitle || `${parsed.data.topic} (${sourceType.toUpperCase()})`,
      content: combinedContent.slice(0, 40000),
      sourceType,
      sourceFilename,
      createdBy: req.user.id,
    });

    const existingQuestions = await QuestionBank.find({ courseId: course._id })
      .select('question normalizedQuestion')
      .lean();

    const jobRequestId = crypto.randomUUID();
    const job = await GeneratedQuizJob.create({
      requestId: jobRequestId,
      courseId: course._id,
      lessonId: lesson._id,
      requestedCount: parsed.data.questionCount,
      difficulty: parsed.data.difficulty,
      optionCount: parsed.data.optionCount,
      topic: parsed.data.topic,
      language: parsed.data.language,
      status: 'processing',
      createdBy: req.user.id,
    });

    try {
      const result = await generateMcqQuiz({
        course: course.title,
        content: combinedContent,
        topic: parsed.data.topic,
        questionCount: parsed.data.questionCount,
        difficulty: parsed.data.difficulty,
        optionCount: parsed.data.optionCount,
        language: parsed.data.language,
        existingQuestions,
      });

      const savedQuestions = await QuestionBank.insertMany(
        result.questions.map((q) => ({
          courseId: course._id,
          lessonId: lesson._id,
          jobId: job._id,
          externalId: `q_${crypto.randomBytes(10).toString('hex')}`,
          question: q.question,
          normalizedQuestion: normalizeQuestionText(q.question),
          options: q.options,
          correctAnswer: q.correctAnswer,
          explanation: q.explanation,
          difficulty: q.difficulty,
          topic: q.topic || parsed.data.topic,
          learningObjective: q.learningObjective,
          sourceReference: sourceFilename || lesson.title,
          approvalStatus: 'pending',
          duplicateFlags: q.duplicateFlags || [],
          version: 1,
          createdBy: req.user.id,
        }))
      );

      job.generatedCount = savedQuestions.length;
      job.model = result.model;
      job.attempts = result.attempts;
      job.status = result.partial ? 'partial' : 'completed';
      await job.save();

      await ActivityLog.create({
        userId: req.user.id,
        action: 'ai_quiz.generate',
        entityType: 'GeneratedQuizJob',
        entityId: String(job._id),
        status: result.partial ? 'warning' : 'success',
        requestId: result.requestId,
        details: `Generated ${savedQuestions.length}/${parsed.data.questionCount} questions for ${course.title}`,
      });

      return res.status(201).json({
        success: true,
        job: {
          id: job._id,
          requestId: result.requestId,
          model: result.model,
          requestedCount: result.requestedCount,
          generatedCount: savedQuestions.length,
          partial: result.partial,
          warnings: result.warnings,
        },
        questions: savedQuestions,
      });
    } catch (genErr) {
      job.status = 'failed';
      job.errorMessage = genErr.message;
      await job.save();
      await ActivityLog.create({
        userId: req.user.id,
        action: 'ai_quiz.generate',
        entityType: 'GeneratedQuizJob',
        entityId: String(job._id),
        status: 'error',
        requestId: genErr.requestId || jobRequestId,
        details: genErr.message,
      });
      throw genErr;
    }
  } catch (err) {
    return next(err);
  }
});

router.post('/validate', requireAuth, requireRole('instructor'), async (req, res, next) => {
  try {
    const optionCount = Number(req.body?.optionCount || 4);
    const checked = validateAiQuizPayload(req.body, { expectedOptionCount: optionCount });
    let duplicateReport = [];
    if (req.body?.courseId && checked.validQuestions.length > 0) {
      const existing = await QuestionBank.find({ courseId: req.body.courseId }).select('question normalizedQuestion').lean();
      duplicateReport = checked.validQuestions.map((q) => ({
        question: q.question,
        duplicates: detectDuplicates(q.question, existing),
      }));
    }
    return res.json({
      success: checked.valid,
      validCount: checked.validQuestions.length,
      errors: checked.errors,
      questions: checked.validQuestions,
      duplicateReport,
    });
  } catch (err) {
    return next(err);
  }
});

export default router;
