import mongoose from 'mongoose';

const optionSchema = new mongoose.Schema(
  {
    id: { type: String, required: true, trim: true, uppercase: true },
    text: { type: String, required: true, trim: true, maxlength: 1000 },
  },
  { _id: false }
);

const duplicateFlagSchema = new mongoose.Schema(
  {
    matchType: { type: String, enum: ['exact', 'normalized', 'similarity'], required: true },
    score: { type: Number, required: true, min: 0, max: 1 },
    matchedQuestionId: { type: mongoose.Schema.Types.ObjectId, ref: 'QuestionBank', default: null },
    matchedQuestionText: { type: String, default: '' },
  },
  { _id: false }
);

const questionBankSchema = new mongoose.Schema(
  {
    courseId: { type: mongoose.Schema.Types.ObjectId, ref: 'Course', required: true, index: true },
    lessonId: { type: mongoose.Schema.Types.ObjectId, ref: 'Lesson', default: null },
    jobId: { type: mongoose.Schema.Types.ObjectId, ref: 'GeneratedQuizJob', default: null },
    externalId: { type: String, required: true, unique: true, index: true },
    question: { type: String, required: true, trim: true, maxlength: 2000 },
    normalizedQuestion: { type: String, required: true, index: true },
    options: { type: [optionSchema], required: true },
    correctAnswer: { type: String, required: true, trim: true, uppercase: true },
    explanation: { type: String, required: true, trim: true, maxlength: 3000 },
    difficulty: { type: String, enum: ['Easy', 'Medium', 'Hard'], required: true, index: true },
    topic: { type: String, required: true, trim: true, maxlength: 200, index: true },
    learningObjective: { type: String, default: '', trim: true, maxlength: 500 },
    sourceReference: { type: String, default: '', maxlength: 300 },
    approvalStatus: {
      type: String,
      enum: ['pending', 'approved', 'rejected'],
      default: 'pending',
      index: true,
    },
    duplicateFlags: { type: [duplicateFlagSchema], default: [] },
    version: { type: Number, default: 1, min: 1 },
    moodleQuestionId: { type: Number, default: null },
    createdBy: { type: mongoose.Schema.Types.ObjectId, ref: 'User', required: true, index: true },
  },
  { timestamps: true }
);

questionBankSchema.index({ question: 'text', topic: 'text', explanation: 'text' });

export const QuestionBank = mongoose.model('QuestionBank', questionBankSchema);
