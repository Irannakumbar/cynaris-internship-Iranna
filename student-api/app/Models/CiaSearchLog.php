<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores auditable CIA AI recommendation and analysis logs per candidate.
 */
class CiaSearchLog extends Model
{
    use HasFactory;

    protected $table = 'cia_search_logs';

    protected $fillable = [
        'user_id',
        'search_type',
        'input_snapshot',
        'response_payload',
        'provider',
        'model',
        'status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'input_snapshot' => 'array',
            'response_payload' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
