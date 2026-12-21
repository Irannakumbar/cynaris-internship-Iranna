import mongoose from 'mongoose';

const lessonSchema = new mongoose.Schema(
  {
    courseId: { type: mongoose.Schema.Types.ObjectId, ref: 'Course', required: true, index: true },
    title: { type: String, required: true, trim: true, maxlength: 200 },
    content: { type: String, required: true, maxlength: 40000 },
    sourceType: { type: String, enum: ['text', 'pdf', 'description'], default: 'text' },
    sourceFilename: { type: String, default: '' },
    createdBy: { type: mongoose.Schema.Types.ObjectId, ref: 'User', required: true },
  },
  { timestamps: true }
);

export const Lesson = mongoose.model('Lesson', lessonSchema);
