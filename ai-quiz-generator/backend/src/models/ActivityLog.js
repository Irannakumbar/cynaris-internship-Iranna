import mongoose from 'mongoose';

const activityLogSchema = new mongoose.Schema(
  {
    userId: { type: mongoose.Schema.Types.ObjectId, ref: 'User', default: null, index: true },
    action: { type: String, required: true, trim: true, index: true },
    entityType: { type: String, default: '' },
    entityId: { type: String, default: '' },
    status: { type: String, enum: ['success', 'warning', 'error'], default: 'success' },
    requestId: { type: String, default: '' },
    details: { type: String, default: '', maxlength: 1000 },
  },
  { timestamps: true }
);

export const ActivityLog = mongoose.model('ActivityLog', activityLogSchema);
