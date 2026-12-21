import mongoose from 'mongoose';

const quizRecordSchema = new mongoose.Schema(
  {
    courseId: { type: mongoose.Schema.Types.ObjectId, ref: 'Course', required: true, index: true },
    moodleCourseId: { type: Number, required: true },
    moodleQuizId: { type: Number, required: true, index: true },
    moodleCmid: { type: Number, required: true },
    moodleQuizUrl: { type: String, required: true },
    title: { type: String, required: true, trim: true },
    description: { type: String, default: '' },
    timeLimitSeconds: { type: Number, default: 600 },
    maxAttempts: { type: Number, default: 1 },
    passingGrade: { type: Number, default: 0 },
    totalMarks: { type: Number, default: 10 },
    shuffleQuestions: { type: Boolean, default: true },
    shuffleAnswers: { type: Boolean, default: true },
    questionIds: [{ type: mongoose.Schema.Types.ObjectId, ref: 'QuestionBank' }],
    moodleQuestionIds: [{ type: Number }],
    createdBy: { type: mongoose.Schema.Types.ObjectId, ref: 'User', required: true, index: true },
  },
  { timestamps: true }
);

export const QuizRecord = mongoose.model('QuizRecord', quizRecordSchema);
