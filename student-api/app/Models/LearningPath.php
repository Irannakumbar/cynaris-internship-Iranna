<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningPath extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'career_goal',
        'experience_level',
        'daily_hours',
        'duration_weeks',
        'provider',
        'model',
        'assessment',
        'skill_gaps',
        'weeks',
        'mermaid_timeline',
        'completed_days',
        'final_outcome',
    ];

    protected function casts(): array
    {
        return [
            'daily_hours' => 'float',
            'duration_weeks' => 'integer',
            'assessment' => 'array',
            'skill_gaps' => 'array',
            'weeks' => 'array',
            'completed_days' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function progressSummary(): array
    {
        $totalDays = 0;
        foreach ($this->weeks ?? [] as $week) {
            $totalDays += is_array($week['days'] ?? null) ? count($week['days']) : 0;
        }

        $completed = array_values(array_unique($this->completed_days ?? []));
        $completedCount = count($completed);
        $percentage = $totalDays > 0 ? round(($completedCount / $totalDays) * 100, 1) : 0.0;

        return [
            'learning_path_id' => $this->id,
            'total_days' => $totalDays,
            'completed_count' => $completedCount,
            'completion_percentage' => $percentage,
            'completed_days' => $completed,
        ];
    }
}
