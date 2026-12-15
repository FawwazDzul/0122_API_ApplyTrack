<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vacancy extends Model
{
    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_OPEN = 'OPEN';

    public const STATUS_CLOSED = 'CLOSED';

    public const WORK_MODE_ONSITE = 'ONSITE';

    public const WORK_MODE_HYBRID = 'HYBRID';

    public const WORK_MODE_REMOTE = 'REMOTE';

    protected $fillable = [
        'company_id',
        'title',
        'description',
        'requirements',
        'location',
        'work_mode',
        'deadline',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'vacancy_skills', 'vacancy_id', 'skill_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
