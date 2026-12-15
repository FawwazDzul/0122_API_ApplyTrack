<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Skill extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'category',
    ];

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'student_skills', 'skill_id', 'student_id')
            ->withPivot('proficiency_level');
    }

    public function vacancies(): BelongsToMany
    {
        return $this->belongsToMany(Vacancy::class, 'vacancy_skills', 'skill_id', 'vacancy_id');
    }
}
