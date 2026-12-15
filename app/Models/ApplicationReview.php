<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationReview extends Model
{
    protected $fillable = [
        'application_id',
        'recruiter_id',
        'cv_rating',
        'skill_rating',
        'portfolio_rating',
        'comment',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'cv_rating' => 'integer',
            'skill_rating' => 'integer',
            'portfolio_rating' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recruiter_id');
    }
}
