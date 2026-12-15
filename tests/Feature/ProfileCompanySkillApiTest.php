<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Skill;
use App\Models\User;
use App\Models\Vacancy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class ProfileCompanySkillApiTest extends TestCase
{
    use RefreshDatabase;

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

    private function resetJwtState(): void
    {
        auth()->forgetGuards();
        JWTAuth::unsetToken();
        app('tymon.jwt')->unsetToken();
    }

    public function test_all_11_srs_tables_exist_and_seeder_populates_demo_baseline(): void
    {
        $expectedTables = [
            'users',
            'companies',
            'skills',
            'student_skills',
            'vacancies',
            'vacancy_skills',
            'documents',
            'applications',
            'interviews',
            'application_reviews',
            'application_status_histories',
        ];

        foreach ($expectedTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing SRS table: {$table}");
        }

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, User::where('role', User::ROLE_STUDENT)->count());
        $this->assertSame(2, User::where('role', User::ROLE_RECRUITER)->count());
        $this->assertSame(2, Company::count());
        $this->assertSame(15, Skill::count());
        $this->assertSame(5, Vacancy::count());
        $this->assertTrue(Vacancy::doesntHave('skills')->exists());
    }

    public function test_student_can_read_and_update_profile_while_recruiter_is_blocked_from_student_put(): void
    {
        $this->seed(DatabaseSeeder::class);
        $studentToken = $this->loginAndGetAccessToken('student@applytrack.test');
        $recruiterToken = $this->loginAndGetAccessToken('recruiter@applytrack.test');

        $this->withJwt($studentToken)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'student@applytrack.test')
            ->assertJsonPath('data.role', User::ROLE_STUDENT);

        $this->withJwt($studentToken)
            ->putJson('/api/me', [
                'name' => 'Fawwaz Updated',
                'phone' => '081299990000',
                'bio' => 'Fokus Android Jetpack Compose & Laravel.',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Fawwaz Updated')
            ->assertJsonPath('data.phone', '081299990000');

        $this->withJwt($recruiterToken)
            ->putJson('/api/me', [
                'name' => 'Recruiter Try',
            ])
            ->assertForbidden();
    }

    public function test_recruiter_manages_only_own_company_and_cross_recruiter_gets_403(): void
    {
        $this->seed(DatabaseSeeder::class);
        $recruiter1Token = $this->loginAndGetAccessToken('recruiter@applytrack.test');
        $studentToken = $this->loginAndGetAccessToken('student@applytrack.test');

        $recruiter2 = User::where('email', 'recruiter2@applytrack.test')->firstOrFail();
        $company2 = Company::where('recruiter_id', $recruiter2->id)->firstOrFail();

        // Student cannot access /api/companies
        $this->withJwt($studentToken)
            ->getJson('/api/companies')
            ->assertForbidden();

        // Recruiter 1 reads & updates own company
        $this->withJwt($recruiter1Token)
            ->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('data.name', 'PT Nusantara Digital Karya');

        $this->withJwt($recruiter1Token)
            ->putJson('/api/companies', [
                'name' => 'PT Nusantara Digital Karya Tbk',
                'industry' => 'Teknologi & Cloud',
                'description' => 'Profil perusahaan yang diperbarui.',
                'address' => 'Sleman, DI Yogyakarta',
                'website' => 'https://nusantaradigital.example.id',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'PT Nusantara Digital Karya Tbk');

        // Cross-recruiter edit must return 403 Forbidden (AT-02)
        $this->withJwt($recruiter1Token)
            ->putJson("/api/companies/{$company2->id}", [
                'name' => 'Hijacked Company',
                'industry' => 'Test',
                'description' => 'Test',
                'address' => 'Test',
            ])
            ->assertForbidden();
    }

    public function test_student_skills_full_cruds_and_authorization(): void
    {
        $this->seed(DatabaseSeeder::class);
        $studentToken = $this->loginAndGetAccessToken('student@applytrack.test');
        $recruiterToken = $this->loginAndGetAccessToken('recruiter@applytrack.test');

        // Recruiter cannot access student skills CRUDS
        $this->withJwt($recruiterToken)
            ->getJson('/api/me/skills')
            ->assertForbidden();

        // Search catalog (S)
        $catalog = $this->withJwt($studentToken)
            ->getJson('/api/skills?q=Figma')
            ->assertOk();
        $figmaId = (int) $catalog->json('data.0.id');
        $this->assertGreaterThan(0, $figmaId);

        // Create (C)
        $this->withJwt($studentToken)
            ->postJson('/api/me/skills', [
                'skill_id' => $figmaId,
                'proficiency_level' => 'BEGINNER',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Figma')
            ->assertJsonPath('data.proficiency_level', 'BEGINNER');

        // Reject duplicate skill_id (FR-SKILL-02)
        $this->withJwt($studentToken)
            ->postJson('/api/me/skills', [
                'skill_id' => $figmaId,
                'proficiency_level' => 'INTERMEDIATE',
            ])
            ->assertUnprocessable();

        // Reject unknown skill_id outside catalog (FR-SKILL-01)
        $this->withJwt($studentToken)
            ->postJson('/api/me/skills', [
                'skill_id' => 99999,
                'proficiency_level' => 'BEGINNER',
            ])
            ->assertUnprocessable();

        // Read & Search own skills (R + S)
        $this->withJwt($studentToken)
            ->getJson('/api/me/skills?q=Figma')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.skill_id', $figmaId);

        // Update proficiency_level (U)
        $this->withJwt($studentToken)
            ->putJson("/api/me/skills/{$figmaId}", [
                'proficiency_level' => 'ADVANCED',
            ])
            ->assertOk()
            ->assertJsonPath('data.proficiency_level', 'ADVANCED');

        // Delete relation without deleting master catalog (D)
        $this->withJwt($studentToken)
            ->deleteJson("/api/me/skills/{$figmaId}")
            ->assertOk();

        $this->assertDatabaseHas('skills', ['id' => $figmaId, 'name' => 'Figma']);
        $this->withJwt($studentToken)
            ->getJson('/api/me/skills?q=Figma')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
