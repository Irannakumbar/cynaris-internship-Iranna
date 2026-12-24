import mongoose from 'mongoose';

const moodleIntegrationSchema = new mongoose.Schema(
  {
    ownerId: { type: mongoose.Schema.Types.ObjectId, ref: 'User', required: true, unique: true },
    baseUrl: { type: String, required: true, trim: true },
    // Stored server-side only; never returned by API serializers.
    tokenEncrypted: { type: String, required: true, select: false },
    connected: { type: Boolean, default: false },
    lastCheckedAt: { type: Date, default: null },
    lastError: { type: String, default: '' },
  },
  { timestamps: true }
);

export const MoodleIntegration = mongoose.model('MoodleIntegration', moodleIntegrationSchema);
