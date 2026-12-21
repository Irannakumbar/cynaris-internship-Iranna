import mongoose from 'mongoose';
import { env } from './config/env.js';
import { createApp } from './app.js';

async function start() {
  if (!env.jwtSecret) {
    throw new Error('JWT_SECRET must be set in production.');
  }
  await mongoose.connect(env.mongodbUri);
  console.log(`Connected to MongoDB: ${env.mongodbUri.replace(/\/\/.*@/, '//***@')}`);

  const app = createApp();
  app.listen(env.port, () => {
    console.log(`Cynaris AI Quiz Backend listening on http://localhost:${env.port}`);
  });
}

start().catch((err) => {
  console.error('Failed to start backend:', err.message);
  process.exit(1);
});
