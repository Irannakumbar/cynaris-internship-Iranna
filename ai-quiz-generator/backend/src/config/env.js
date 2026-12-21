import dotenv from 'dotenv';

dotenv.config();

export const env = {
  port: Number(process.env.PORT || 5000),
  nodeEnv: process.env.NODE_ENV || 'development',
  frontendOrigin: process.env.FRONTEND_ORIGIN || 'http://localhost:5173',
  mongodbUri: process.env.MONGODB_URI || 'mongodb://127.0.0.1:27017/cynaris_ai_quiz',
  jwtSecret: process.env.JWT_SECRET || (process.env.NODE_ENV === 'production' ? '' : 'dev-insecure-jwt-secret-change-me-32ch'),
  jwtExpiresIn: process.env.JWT_EXPIRES_IN || '7d',
  groqApiKey: (process.env.GROQ_API_KEY || '').trim(),
  groqModel: (process.env.GROQ_MODEL || 'llama-3.3-70b-versatile').trim(),
  groqApiUrl: (process.env.GROQ_API_URL || 'https://api.groq.com/openai/v1/chat/completions').trim(),
  aiRequestTimeoutMs: Math.max(5000, Number(process.env.AI_REQUEST_TIMEOUT_MS || 25000)),
  aiMaxRetries: Math.min(4, Math.max(0, Number(process.env.AI_MAX_RETRIES ?? 2))),
  moodleBaseUrl: (process.env.MOODLE_BASE_URL || 'http://localhost:8000').trim().replace(/\/+$/, ''),
  moodleWsToken: (process.env.MOODLE_WS_TOKEN || '').trim(),
  moodleRequestTimeoutMs: Math.max(5000, Number(process.env.MOODLE_REQUEST_TIMEOUT_MS || 20000)),
};
