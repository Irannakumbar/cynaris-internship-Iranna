<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Job listing model for the CIA Career Intelligence Platform.
 */
class JobListing extends Model
{
    use HasFactory;

    protected $fillable = [
        'employer_id',
        'title',
        'company',
        'location',
        'required_skills',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'required_skills' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function employer()
    {
        return $this->belongsTo(User::class, 'employer_id');
    }

    public function matches()
    {
        return $this->hasMany(JobMatch::class);
    }
}
