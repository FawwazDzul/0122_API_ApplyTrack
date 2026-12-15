<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Document;
use App\Models\Skill;
use App\Models\User;
use App\Models\Vacancy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class VacancyDocumentApiTest extends TestCase
{
    use RefreshDatabase;

    private function resetJwtState(): void
    {
        auth()->forgetGuards();
        JWTAuth::unsetToken();
        app('tymon.jwt')->unsetToken();
    }

    private function loginAndGetAccessToken(string $email, string $password = 'password123'): string
    {
        $this->resetJwtState();

        $response = $this->postJson('/api/login', [
            'email' => $email,
            'password' => $password,
        ])->assertOk();

        return (string) $response->json('access_token');
    }

    private function withJwt(string $token): static
    {
        $this->resetJwtState();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function fakePdf(string $name = 'cv_fawwaz.pdf', string $body = 'Sample CV content'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n{$body}\n%%EOF");
    }

    public function test_recruiter_vacancy_cruds_ownership_and_history_archive_rule(): void
    {
        $this->seed(DatabaseSeeder::class);
        $recruiter1Token = $this->loginAndGetAccessToken('recruiter@applytrack.test');
        $recruiter2Token = $this->loginAndGetAccessToken('recruiter2@applytrack.test');
        $student = User::where('email', 'student@applytrack.test')->firstOrFail();

        $kotlinId = Skill::where('name', 'Kotlin')->value('id');
        $mysqlId = Skill::where('name', 'MySQL')->value('id');

        // Reject past deadline when status is OPEN (FR-VAC-01)
        $this->withJwt($recruiter1Token)
            ->postJson('/api/vacancies', [
                'title' => 'Expired Vacancy',
                'description' => 'Desc',
                'requirements' => 'Req',
                'location' => 'Yogyakarta',
                'work_mode' => 'REMOTE',
                'deadline' => now()->subDay()->toISOString(),
                'status' => 'OPEN',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['deadline']);

        // Create valid vacancy (C)
        $created = $this->withJwt($recruiter1Token)
            ->postJson('/api/vacancies', [
                'title' => 'Kotlin Compose Engineer Intern',
                'description' => 'Build ApplyTrack mobile features',
                'requirements' => 'Kotlin & MySQL',
                'location' => 'Yogyakarta',
                'work_mode' => 'HYBRID',
                'deadline' => now()->addDays(15)->toISOString(),
                'status' => 'OPEN',
                'skill_ids' => [$kotlinId, $mysqlId],
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Kotlin Compose Engineer Intern')
            ->assertJsonCount(2, 'data.required_skills');

        $vacancyId = (int) $created->json('data.id');

        // Read & Search own vacancies (R + S)
        $this->withJwt($recruiter1Token)
            ->getJson('/api/vacancies?q=Compose+Engineer')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Cross-recruiter access & edit must return 403 Forbidden
        $this->withJwt($recruiter2Token)
            ->getJson("/api/vacancies/{$vacancyId}")
            ->assertForbidden();

        $this->withJwt($recruiter2Token)
            ->deleteJson("/api/vacancies/{$vacancyId}")
            ->assertForbidden();

        // Update vacancy (U)
        $this->withJwt($recruiter1Token)
            ->putJson("/api/vacancies/{$vacancyId}", [
                'title' => 'Kotlin Compose Engineer Intern Updated',
                'description' => 'Updated desc',
                'requirements' => 'Updated req',
                'location' => 'Sleman',
                'work_mode' => 'REMOTE',
                'deadline' => now()->addDays(20)->toISOString(),
                'status' => 'OPEN',
                'skill_ids' => [$kotlinId],
            ])
            ->assertOk()
            ->assertJsonPath('data.location', 'Sleman')
            ->assertJsonCount(1, 'data.required_skills');

        // Vacancy with NO applications is physically deleted (D)
        $this->withJwt($recruiter1Token)
            ->deleteJson("/api/vacancies/{$vacancyId}")
            ->assertOk()
            ->assertJsonPath('action', 'deleted');
        $this->assertDatabaseMissing('vacancies', ['id' => $vacancyId]);

        // Vacancy WITH application history must be archived to CLOSED (BR-15)
        $androidVacancy = Vacancy::where('title', 'Android Developer Intern (Jetpack Compose)')->firstOrFail();
        Application::create([
            'student_id' => $student->id,
            'vacancy_id' => $androidVacancy->id,
            'status' => Application::STATUS_DRAFT,
        ]);

        $this->withJwt($recruiter1Token)
            ->deleteJson("/api/vacancies/{$androidVacancy->id}")
            ->assertOk()
            ->assertJsonPath('action', 'archived')
            ->assertJsonPath('data.status', Vacancy::STATUS_CLOSED);
        $this->assertDatabaseHas('vacancies', ['id' => $androidVacancy->id, 'status' => Vacancy::STATUS_CLOSED]);
    }

    public function test_student_vacancy_exploration_and_non_ai_skill_matching_including_fallback(): void
    {
        $this->seed(DatabaseSeeder::class);
        $studentToken = $this->loginAndGetAccessToken('student@applytrack.test');

        // Student 1 has: Kotlin, Jetpack Compose, MVVM, REST API, Git (5/5 = 100% for Android Intern)
        $androidVacancy = Vacancy::where('title', 'Android Developer Intern (Jetpack Compose)')->firstOrFail();
        $this->withJwt($studentToken)
            ->getJson("/api/vacancies/{$androidVacancy->id}")
            ->assertOk()
            ->assertJsonPath('data.skill_matching.is_calculable', true)
            ->assertJsonPath('data.skill_matching.match_percentage', 100)
            ->assertJsonCount(5, 'data.skill_matching.matched_skills')
            ->assertJsonCount(0, 'data.skill_matching.missing_skills');

        // Student 1 has REST API + Git out of 5 required (2/5 = 40% for Backend Laravel Intern)
        $backendVacancy = Vacancy::where('title', 'Backend Laravel Developer Intern')->firstOrFail();
        $this->withJwt($studentToken)
            ->getJson("/api/vacancies/{$backendVacancy->id}")
            ->assertOk()
            ->assertJsonPath('data.skill_matching.is_calculable', true)
            ->assertJsonPath('data.skill_matching.match_percentage', 40)
            ->assertJsonCount(2, 'data.skill_matching.matched_skills')
            ->assertJsonCount(3, 'data.skill_matching.missing_skills');

        // Vacancy with 0 required skills must return fallback (NOT 0% or 100% — FR-MATCH-03)
        $generalVacancy = Vacancy::where('title', 'Mobile QA & Release Intern (General)')->firstOrFail();
        $this->withJwt($studentToken)
            ->getJson("/api/vacancies/{$generalVacancy->id}")
            ->assertOk()
            ->assertJsonPath('data.skill_matching.is_calculable', false)
            ->assertJsonPath('data.skill_matching.match_percentage', null);
    }

    public function test_private_pdf_documents_cruds_validation_snapshot_and_403_isolation(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);

        $student1Token = $this->loginAndGetAccessToken('student@applytrack.test');
        $student2Token = $this->loginAndGetAccessToken('student2@applytrack.test');
        $recruiter1Token = $this->loginAndGetAccessToken('recruiter@applytrack.test');
        $recruiter2Token = $this->loginAndGetAccessToken('recruiter2@applytrack.test');

        // Reject non-PDF file (FR-DOC-01)
        $this->withJwt($student1Token)
            ->post('/api/documents', [
                'document_type' => 'CV',
                'file' => UploadedFile::fake()->create('malware.txt', 10, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        // Reject spoofed .pdf without %PDF- signature
        $this->withJwt($student1Token)
            ->post('/api/documents', [
                'document_type' => 'CV',
                'file' => UploadedFile::fake()->createWithContent('fake.pdf', 'NOT A REAL PDF'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable();

        // Upload valid CV PDF (C)
        $upload = $this->withJwt($student1Token)
            ->post('/api/documents', [
                'document_type' => 'CV',
                'file' => $this->fakePdf('CV_Fawwaz_2026.pdf', 'Original V1 PDF'),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.document_type', 'CV')
            ->assertJsonPath('data.original_file_name', 'CV_Fawwaz_2026.pdf')
            ->assertJsonMissingPath('data.server_storage_path');

        $docId = (int) $upload->json('data.id');
        $docModel = Document::findOrFail($docId);
        Storage::disk('local')->assertExists($docModel->server_storage_path);

        // Read & Search (R + S)
        $this->withJwt($student1Token)
            ->getJson('/api/documents?q=Fawwaz&document_type=CV')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Student 1 can download own PDF; Student 2 gets 403 Forbidden
        $this->withJwt($student1Token)
            ->get("/api/documents/{$docId}/download")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->withJwt($student2Token)
            ->getJson("/api/documents/{$docId}/download")
            ->assertForbidden();

        // Bind document to a SUBMITTED application on Company 1's vacancy
        $student1 = User::where('email', 'student@applytrack.test')->firstOrFail();
        $company1Vacancy = Vacancy::where('title', 'Android Developer Intern (Jetpack Compose)')->firstOrFail();
        Application::create([
            'student_id' => $student1->id,
            'vacancy_id' => $company1Vacancy->id,
            'cv_document_id' => $docId,
            'status' => Application::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        // Recruiter 1 (owner of vacancy) CAN download PDF; Recruiter 2 gets 403 Forbidden (AT-07)
        $this->withJwt($recruiter1Token)
            ->get("/api/documents/{$docId}/download")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->withJwt($recruiter2Token)
            ->getJson("/api/documents/{$docId}/download")
            ->assertForbidden();

        // Immutable snapshot: updating bound PDF archives old doc and creates new doc (FR-DOC-04)
        $replaced = $this->withJwt($student1Token)
            ->post("/api/documents/{$docId}", [
                'original_file_name' => 'CV_Fawwaz_V2.pdf',
                'file' => $this->fakePdf('CV_Fawwaz_V2.pdf', 'Updated V2 PDF'),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('action', 'snapshot_preserved')
            ->assertJsonPath('archived_document_id', $docId);

        $newDocId = (int) $replaced->json('data.id');
        $this->assertNotSame($docId, $newDocId);
        $this->assertTrue(Document::findOrFail($docId)->is_archived);
        Storage::disk('local')->assertExists($docModel->server_storage_path);

        // Deleting a bound document archives instead of deleting (D)
        $this->withJwt($student1Token)
            ->deleteJson("/api/documents/{$docId}")
            ->assertOk()
            ->assertJsonPath('action', 'archived');

        // Deleting an unbound document removes both DB row and private file (D)
        $newDocPath = Document::findOrFail($newDocId)->server_storage_path;
        $this->withJwt($student1Token)
            ->deleteJson("/api/documents/{$newDocId}")
            ->assertOk()
            ->assertJsonPath('action', 'deleted');
        $this->assertDatabaseMissing('documents', ['id' => $newDocId]);
        Storage::disk('local')->assertMissing($newDocPath);
    }
}
