<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    public const STATUS_SCHEDULED = 'SCHEDULED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_COMPLETED = 'COMPLETED';

    protected $fillable = [
        'application_id',
        'interview_at',
        'location_or_link',
        'notes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'interview_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
