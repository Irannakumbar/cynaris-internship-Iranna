<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResumeAnalysis extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'original_filename',
        'storage_path',
        'file_size_bytes',
        'extractor',
        'extracted_data',
        'job_title',
        'job_description',
        'keyword_match_score',
        'formatting_score',
        'experience_score',
        'skills_match_score',
        'overall_score',
        'analysis_result',
        'status',
        'error_message',
    ];

    protected $hidden = [
        'storage_path',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'extracted_data' => 'array',
            'analysis_result' => 'array',
            'keyword_match_score' => 'integer',
            'formatting_score' => 'integer',
            'experience_score' => 'integer',
            'skills_match_score' => 'integer',
            'overall_score' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
