import mongoose from 'mongoose';

const generatedQuizJobSchema = new mongoose.Schema(
  {
    requestId: { type: String, required: true, unique: true, index: true },
    courseId: { type: mongoose.Schema.Types.ObjectId, ref: 'Course', required: true, index: true },
    lessonId: { type: mongoose.Schema.Types.ObjectId, ref: 'Lesson', default: null },
    requestedCount: { type: Number, required: true, min: 1, max: 30 },
    generatedCount: { type: Number, default: 0 },
    difficulty: { type: String, enum: ['Easy', 'Medium', 'Hard', 'Mixed'], required: true },
    optionCount: { type: Number, default: 4, min: 2, max: 6 },
    topic: { type: String, required: true, trim: true },
    language: { type: String, default: 'English' },
    model: { type: String, default: '' },
    status: { type: String, enum: ['processing', 'completed', 'partial', 'failed'], default: 'processing', index: true },
    errorMessage: { type: String, default: '' },
    attempts: { type: Number, default: 1 },
    createdBy: { type: mongoose.Schema.Types.ObjectId, ref: 'User', required: true, index: true },
  },
  { timestamps: true }
);

export const GeneratedQuizJob = mongoose.model('GeneratedQuizJob', generatedQuizJobSchema);
