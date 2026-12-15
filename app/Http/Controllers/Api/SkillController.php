<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SkillController extends Controller
{
    private const VALID_LEVELS = ['BEGINNER', 'INTERMEDIATE', 'ADVANCED'];

    /**
     * Search katalog master skills baku (dipakai Student & Recruiter).
     */
    public function catalog(Request $request): JsonResponse
    {
        $query = Skill::query()->orderBy('category')->orderBy('name');

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($search): void {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($category = trim((string) $request->query('category', ''))) {
            $query->where('category', $category);
        }

        return response()->json([
            'data' => $query->get(['id', 'name', 'category']),
        ]);
    }

    /**
     * Read & Search daftar skill milik Student saat ini (CRUDS #1).
     */
    public function mySkills(Request $request): JsonResponse
    {
        $query = $request->user()->skills()->orderBy('skills.name');

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($search): void {
                $sub->where('skills.name', 'like', "%{$search}%")
                    ->orWhere('skills.category', 'like', "%{$search}%");
            });
        }

        if ($category = trim((string) $request->query('category', ''))) {
            $query->where('skills.category', $category);
        }

        if ($level = strtoupper(trim((string) $request->query('proficiency_level', '')))) {
            if (in_array($level, self::VALID_LEVELS, true)) {
                $query->wherePivot('proficiency_level', $level);
            }
        }

        $items = $query->get()->map(fn (Skill $skill) => [
            'skill_id' => $skill->id,
            'name' => $skill->name,
            'category' => $skill->category,
            'proficiency_level' => $skill->pivot->proficiency_level,
        ])->values();

        return response()->json([
            'data' => $items,
        ]);
    }

    /**
     * Create: tambahkan skill dari katalog baku ke profil Student.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'skill_id' => ['required', 'integer', 'exists:skills,id'],
            'proficiency_level' => ['required', 'string', 'in:BEGINNER,INTERMEDIATE,ADVANCED'],
        ], [
            'skill_id.exists' => 'Skill harus dipilih dari katalog baku yang tersedia.',
        ]);

        $student = $request->user();
        $skillId = (int) $validated['skill_id'];

        if ($student->skills()->where('skills.id', $skillId)->exists()) {
            return response()->json([
                'message' => 'Skill ini sudah ada di profil kamu.',
                'errors' => ['skill_id' => ['Skill sudah ditambahkan sebelumnya.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $student->skills()->attach($skillId, [
            'proficiency_level' => $validated['proficiency_level'],
        ]);

        $skill = Skill::findOrFail($skillId);

        return response()->json([
            'message' => 'Skill berhasil ditambahkan.',
            'data' => [
                'skill_id' => $skill->id,
                'name' => $skill->name,
                'category' => $skill->category,
                'proficiency_level' => $validated['proficiency_level'],
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * Update: perbarui proficiency_level skill milik Student.
     */
    public function update(Request $request, int $skillId): JsonResponse
    {
        $validated = $request->validate([
            'proficiency_level' => ['required', 'string', 'in:BEGINNER,INTERMEDIATE,ADVANCED'],
        ]);

        $student = $request->user();
        if (! $student->skills()->where('skills.id', $skillId)->exists()) {
            return response()->json([
                'message' => 'Skill tidak ditemukan pada profil kamu.',
            ], Response::HTTP_NOT_FOUND);
        }

        $student->skills()->updateExistingPivot($skillId, [
            'proficiency_level' => $validated['proficiency_level'],
        ]);

        $skill = Skill::findOrFail($skillId);

        return response()->json([
            'message' => 'Tingkat penguasaan skill berhasil diperbarui.',
            'data' => [
                'skill_id' => $skill->id,
                'name' => $skill->name,
                'category' => $skill->category,
                'proficiency_level' => $validated['proficiency_level'],
            ],
        ]);
    }

    /**
     * Delete: hapus relasi skill dari student_skills tanpa menghapus master skills.
     */
    public function destroy(Request $request, int $skillId): JsonResponse
    {
        $student = $request->user();
        $detached = $student->skills()->detach($skillId);

        if ($detached === 0) {
            return response()->json([
                'message' => 'Skill tidak ditemukan pada profil kamu.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'message' => 'Skill berhasil dihapus dari profil.',
        ]);
    }
}
