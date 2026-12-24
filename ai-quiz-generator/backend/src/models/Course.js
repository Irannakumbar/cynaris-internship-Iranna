import mongoose from 'mongoose';

const courseSchema = new mongoose.Schema(
  {
    title: { type: String, required: true, trim: true, maxlength: 200 },
    code: { type: String, required: true, trim: true, uppercase: true, maxlength: 40 },
    description: { type: String, default: '', maxlength: 4000 },
    moodleCourseId: { type: Number, default: null, index: true },
    createdBy: { type: mongoose.Schema.Types.ObjectId, ref: 'User', required: true, index: true },
  },
  { timestamps: true }
);

courseSchema.index({ code: 1, createdBy: 1 }, { unique: true });

export const Course = mongoose.model('Course', courseSchema);
