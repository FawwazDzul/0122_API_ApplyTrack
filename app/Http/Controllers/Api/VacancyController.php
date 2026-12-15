<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\SkillMatchingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VacancyController extends Controller
{
    public function __construct(
        private readonly SkillMatchingService $skillMatching
    ) {}

    /**
     * Read & Search daftar lowongan sesuai peran (Student: OPEN & aktif; Recruiter: milik company sendiri).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Vacancy::query()
            ->with(['company', 'skills' => fn ($q) => $q->orderBy('skills.name')])
            ->orderByDesc('created_at');

        if ($user->isRecruiter()) {
            $company = $user->company;
            if (! $company) {
                return response()->json(['data' => []]);
            }

            $query->where('company_id', $company->id)
                ->withCount([
                    'applications as submitted_applications_count' => fn ($q) => $q->where('status', '!=', Application::STATUS_DRAFT),
                ]);

            if ($status = strtoupper(trim((string) $request->query('status', '')))) {
                if (in_array($status, [Vacancy::STATUS_DRAFT, Vacancy::STATUS_OPEN, Vacancy::STATUS_CLOSED], true)) {
                    $query->where('status', $status);
                }
            }
        } else {
            // Student hanya melihat lowongan OPEN sebelum deadline (FR-VAC-04)
            $query->where('status', Vacancy::STATUS_OPEN)
                ->where('deadline', '>=', now());
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($sub) use ($search): void {
                $sub->where('title', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('company', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($location = trim((string) $request->query('location', ''))) {
            $query->where('location', 'like', "%{$location}%");
        }

        if ($workMode = strtoupper(trim((string) $request->query('work_mode', '')))) {
            if (in_array($workMode, [Vacancy::WORK_MODE_ONSITE, Vacancy::WORK_MODE_HYBRID, Vacancy::WORK_MODE_REMOTE], true)) {
                $query->where('work_mode', $workMode);
            }
        }

        $vacancies = $query->get();

        $studentSkillIds = $user->isStudent()
            ? $user->skills()->pluck('skills.id')->all()
            : [];

        $existingAppsByVacancy = $user->isStudent()
            ? Application::where('student_id', $user->id)
                ->whereIn('vacancy_id', $vacancies->pluck('id'))
                ->get()
                ->keyBy('vacancy_id')
            : collect();

        $items = $vacancies->map(function (Vacancy $vacancy) use ($user, $studentSkillIds, $existingAppsByVacancy) {
            return $this->formatVacancy(
                vacancy: $vacancy,
                user: $user,
                studentSkillIds: $studentSkillIds,
                studentApplication: $existingAppsByVacancy->get($vacancy->id)
            );
        })->values();

        return response()->json(['data' => $items]);
    }

    /**
     * Detail lowongan + profil perusahaan + Non-AI Skill Matching (untuk Student).
     */
    public function show(Request $request, Vacancy $vacancy): JsonResponse
    {
        $user = $request->user();
        $vacancy->load(['company', 'skills' => fn ($q) => $q->orderBy('skills.name')]);

        if ($user->isRecruiter()) {
            if ($vacancy->company_id !== $user->company?->id) {
                return response()->json([
                    'message' => 'Anda tidak berwenang mengakses lowongan milik perusahaan lain.',
                ], Response::HTTP_FORBIDDEN);
            }

            $vacancy->loadCount([
                'applications as submitted_applications_count' => fn ($q) => $q->where('status', '!=', Application::STATUS_DRAFT),
            ]);

            return response()->json([
                'data' => $this->formatVacancy($vacancy, $user),
            ]);
        }

        // Student tidak boleh melihat lowongan DRAFT milik Recruiter
        $studentApp = Application::where('student_id', $user->id)
            ->where('vacancy_id', $vacancy->id)
            ->first();

        if ($vacancy->status === Vacancy::STATUS_DRAFT && ! $studentApp) {
            return response()->json([
                'message' => 'Lowongan tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        $studentSkillIds = $user->skills()->pluck('skills.id')->all();

        return response()->json([
            'data' => $this->formatVacancy($vacancy, $user, $studentSkillIds, $studentApp),
        ]);
    }

    /**
     * Create lowongan baru milik perusahaan Recruiter (CRUDS #2).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = $user->company;

        if (! $company) {
            return response()->json([
                'message' => 'Profil perusahaan belum tersedia untuk akun Recruiter ini.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string'],
            'requirements' => ['required', 'string'],
            'location' => ['required', 'string', 'max:150'],
            'work_mode' => ['required', 'string', 'in:ONSITE,HYBRID,REMOTE'],
            'deadline' => ['required', 'date'],
            'status' => ['nullable', 'string', 'in:DRAFT,OPEN,CLOSED'],
            'skill_ids' => ['nullable', 'array'],
            'skill_ids.*' => ['integer', 'exists:skills,id'],
        ]);

        $status = $validated['status'] ?? Vacancy::STATUS_DRAFT;
        $deadline = Carbon::parse($validated['deadline']);

        if ($status === Vacancy::STATUS_OPEN && $deadline->isPast()) {
            return response()->json([
                'message' => 'Deadline tidak boleh di masa lalu untuk lowongan berstatus OPEN.',
                'errors' => ['deadline' => ['Deadline harus berada di waktu mendatang untuk lowongan OPEN.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $vacancy = Vacancy::create([
            'company_id' => $company->id,
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'requirements' => trim($validated['requirements']),
            'location' => trim($validated['location']),
            'work_mode' => $validated['work_mode'],
            'deadline' => $deadline,
            'status' => $status,
        ]);

        if (array_key_exists('skill_ids', $validated)) {
            $vacancy->skills()->sync(array_values(array_unique($validated['skill_ids'] ?? [])));
        }

        $vacancy->load(['company', 'skills' => fn ($q) => $q->orderBy('skills.name')]);

        return response()->json([
            'message' => 'Lowongan berhasil dibuat.',
            'data' => $this->formatVacancy($vacancy, $user),
        ], Response::HTTP_CREATED);
    }

    /**
     * Update lowongan dan syarat skill (hanya milik Recruiter sendiri).
     */
    public function update(Request $request, Vacancy $vacancy): JsonResponse
    {
        $user = $request->user();
        if ($vacancy->company_id !== $user->company?->id) {
            return response()->json([
                'message' => 'Anda tidak berwenang mengubah lowongan milik perusahaan lain.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string'],
            'requirements' => ['required', 'string'],
            'location' => ['required', 'string', 'max:150'],
            'work_mode' => ['required', 'string', 'in:ONSITE,HYBRID,REMOTE'],
            'deadline' => ['required', 'date'],
            'status' => ['required', 'string', 'in:DRAFT,OPEN,CLOSED'],
            'skill_ids' => ['nullable', 'array'],
            'skill_ids.*' => ['integer', 'exists:skills,id'],
        ]);

        $deadline = Carbon::parse($validated['deadline']);
        if ($validated['status'] === Vacancy::STATUS_OPEN && $deadline->isPast()) {
            return response()->json([
                'message' => 'Deadline tidak boleh di masa lalu untuk lowongan berstatus OPEN.',
                'errors' => ['deadline' => ['Deadline harus berada di waktu mendatang untuk lowongan OPEN.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $vacancy->update([
            'title' => trim($validated['title']),
            'description' => trim($validated['description']),
            'requirements' => trim($validated['requirements']),
            'location' => trim($validated['location']),
            'work_mode' => $validated['work_mode'],
            'deadline' => $deadline,
            'status' => $validated['status'],
        ]);

        if (array_key_exists('skill_ids', $validated)) {
            $vacancy->skills()->sync(array_values(array_unique($validated['skill_ids'] ?? [])));
        }

        $vacancy->load(['company', 'skills' => fn ($q) => $q->orderBy('skills.name')]);

        return response()->json([
            'message' => 'Lowongan berhasil diperbarui.',
            'data' => $this->formatVacancy($vacancy, $user),
        ]);
    }

    /**
     * Delete/Archive lowongan: jika sudah memiliki histori lamaran, tutup ke CLOSED (FR-VAC-02 & BR-15).
     */
    public function destroy(Request $request, Vacancy $vacancy): JsonResponse
    {
        $user = $request->user();
        if ($vacancy->company_id !== $user->company?->id) {
            return response()->json([
                'message' => 'Anda tidak berwenang menghapus lowongan milik perusahaan lain.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($vacancy->applications()->exists()) {
            $vacancy->update(['status' => Vacancy::STATUS_CLOSED]);
            $vacancy->load(['company', 'skills' => fn ($q) => $q->orderBy('skills.name')]);

            return response()->json([
                'action' => 'archived',
                'message' => 'Lowongan telah memiliki histori lamaran sehingga diarsipkan menjadi CLOSED.',
                'data' => $this->formatVacancy($vacancy, $user),
            ]);
        }

        $vacancy->delete();

        return response()->json([
            'action' => 'deleted',
            'message' => 'Lowongan berhasil dihapus.',
        ]);
    }

    /**
     * @param  array<int, int>  $studentSkillIds
     * @return array<string, mixed>
     */
    private function formatVacancy(
        Vacancy $vacancy,
        User $user,
        array $studentSkillIds = [],
        ?Application $studentApplication = null
    ): array {
        $payload = [
            'id' => $vacancy->id,
            'company_id' => $vacancy->company_id,
            'title' => $vacancy->title,
            'description' => $vacancy->description,
            'requirements' => $vacancy->requirements,
            'location' => $vacancy->location,
            'work_mode' => $vacancy->work_mode,
            'deadline' => $vacancy->deadline?->toISOString(),
            'status' => $vacancy->status,
            'is_accepting_applications' => $vacancy->status === Vacancy::STATUS_OPEN && $vacancy->deadline?->isFuture(),
            'company' => $vacancy->company ? [
                'id' => $vacancy->company->id,
                'name' => $vacancy->company->name,
                'industry' => $vacancy->company->industry,
                'description' => $vacancy->company->description,
                'address' => $vacancy->company->address,
                'website' => $vacancy->company->website,
            ] : null,
            'required_skills' => $vacancy->skills->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'category' => $s->category,
            ])->values()->all(),
            'created_at' => $vacancy->created_at?->toISOString(),
            'updated_at' => $vacancy->updated_at?->toISOString(),
        ];

        if ($user->isStudent()) {
            $payload['skill_matching'] = $this->skillMatching->calculate($vacancy, $studentSkillIds);
            $payload['existing_application'] = $studentApplication ? [
                'id' => $studentApplication->id,
                'status' => $studentApplication->status,
            ] : null;
        } else {
            $payload['submitted_applications_count'] = $vacancy->submitted_applications_count ?? 0;
        }

        return $payload;
    }
}
