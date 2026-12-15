<?php

namespace App\Services;

use App\Models\Skill;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Support\Collection;

class SkillMatchingService
{
    /**
     * Pencocokan skill deterministik non-AI berbasis kesamaan skill_id (FR-MATCH-01..04).
     *
     * @param  Collection<int, Skill>|array<int, int>  $studentSkillIds
     * @return array<string, mixed>
     */
    public function calculate(Vacancy $vacancy, Collection|array $studentSkillIds): array
    {
        $requiredSkills = $vacancy->relationLoaded('skills')
            ? $vacancy->skills
            : $vacancy->skills()->orderBy('skills.name')->get();

        $totalRequired = $requiredSkills->count();

        if ($totalRequired === 0) {
            return [
                'is_calculable' => false,
                'match_percentage' => null,
                'message' => 'Kecocokan belum dapat dihitung karena lowongan belum memiliki syarat skill.',
                'total_required_skills' => 0,
                'matched_count' => 0,
                'matched_skills' => [],
                'missing_skills' => [],
            ];
        }

        $ownedIds = $studentSkillIds instanceof Collection
            ? $studentSkillIds->map(fn ($item) => $item instanceof Skill ? $item->id : (int) $item)->all()
            : array_map('intval', $studentSkillIds);

        $ownedLookup = array_flip($ownedIds);

        $matched = [];
        $missing = [];

        foreach ($requiredSkills as $skill) {
            $payload = [
                'id' => $skill->id,
                'name' => $skill->name,
                'category' => $skill->category,
            ];

            if (isset($ownedLookup[$skill->id])) {
                $matched[] = $payload;
            } else {
                $missing[] = $payload;
            }
        }

        $matchedCount = count($matched);
        $percentage = (int) round(($matchedCount / $totalRequired) * 100);

        return [
            'is_calculable' => true,
            'match_percentage' => $percentage,
            'message' => null,
            'total_required_skills' => $totalRequired,
            'matched_count' => $matchedCount,
            'matched_skills' => $matched,
            'missing_skills' => $missing,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function calculateForStudent(Vacancy $vacancy, User $student): array
    {
        $studentSkillIds = $student->relationLoaded('skills')
            ? $student->skills->pluck('id')
            : $student->skills()->pluck('skills.id');

        return $this->calculate($vacancy, $studentSkillIds);
    }
}
