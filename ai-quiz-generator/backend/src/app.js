import express from 'express';
import cors from 'cors';
import helmet from 'helmet';
import rateLimit from 'express-rate-limit';
import { env } from './config/env.js';
import authRoutes from './routes/authRoutes.js';
import courseRoutes from './routes/courseRoutes.js';
import aiQuizRoutes from './routes/aiQuizRoutes.js';
import questionRoutes from './routes/questionRoutes.js';
import moodleRoutes from './routes/moodleRoutes.js';
import { errorHandler } from './middleware/errorHandler.js';

export function createApp() {
  const app = express();

  app.use(helmet());
  app.use(cors({ origin: env.frontendOrigin, credentials: true }));
  app.use(express.json({ limit: '2mb' }));

  const limiter = rateLimit({
    windowMs: 60 * 1000,
    max: 120,
    standardHeaders: true,
    legacyHeaders: false,
  });
  app.use('/api/', limiter);

  app.get('/api/health', (_req, res) => {
    res.json({
      success: true,
      service: 'cynaris-ai-quiz-backend',
      groqConfigured: Boolean(env.groqApiKey),
      moodleConfigured: Boolean(env.moodleBaseUrl && env.moodleWsToken),
    });
  });

  app.use('/api/auth', authRoutes);
  app.use('/api/courses', courseRoutes);
  app.use('/api/ai-quiz', aiQuizRoutes);
  app.use('/api/questions', questionRoutes);
  app.use('/api/moodle', moodleRoutes);

  app.use((_req, res) => {
    res.status(404).json({ success: false, message: 'API endpoint not found.' });
  });

  app.use(errorHandler);
  return app;
}
