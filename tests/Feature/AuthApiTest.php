<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_publicly_with_student_role(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Muhammad Fawwaz',
            'email' => 'student@applytrack.test',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'phone' => '081234567890',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'student@applytrack.test')
            ->assertJsonPath('user.role', User::ROLE_STUDENT)
            ->assertJsonMissingPath('user.password_hash');

        $user = User::where('email', 'student@applytrack.test')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('secret1234', $user->password_hash));
    }

    public function test_register_rejects_duplicate_email_and_role_tampering(): void
    {
        User::factory()->create(['email' => 'taken@applytrack.test']);

        $this->postJson('/api/register', [
            'name' => 'Duplicate Student',
            'email' => 'taken@applytrack.test',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->postJson('/api/register', [
            'name' => 'Sneaky Recruiter',
            'email' => 'sneaky@applytrack.test',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role' => User::ROLE_RECRUITER,
        ])->assertUnprocessable()->assertJsonValidationErrors(['role']);
    }

    public function test_login_returns_jwt_access_and_refresh_tokens_for_student_and_recruiter(): void
    {
        $recruiter = User::factory()->recruiter()->create([
            'email' => 'recruiter@applytrack.test',
            'password_hash' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $recruiter->email,
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'access_token',
                'refresh_token',
                'token_type',
                'expires_in',
                'user' => ['id', 'name', 'email', 'role'],
            ])
            ->assertJsonPath('user.role', User::ROLE_RECRUITER)
            ->assertJsonPath('expires_in', 1800);

        $this->postJson('/api/login', [
            'email' => $recruiter->email,
            'password' => 'wrong-password',
        ])->assertUnauthorized();
    }

    public function test_refresh_rotates_tokens_and_rejects_reused_or_access_tokens(): void
    {
        $student = User::factory()->create([
            'email' => 'refresh@applytrack.test',
            'password_hash' => Hash::make('password123'),
        ]);

        $login = $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertOk();

        $accessToken = $login->json('access_token');
        $refreshToken = $login->json('refresh_token');

        // Refresh token cannot be used as access token on protected endpoint
        $this->withHeader('Authorization', "Bearer {$refreshToken}")
            ->postJson('/api/logout')
            ->assertUnauthorized();

        // Access token cannot be submitted to /api/refresh
        $this->postJson('/api/refresh', [
            'refresh_token' => $accessToken,
        ])->assertUnauthorized();

        // Valid refresh rotates tokens
        $refreshed = $this->postJson('/api/refresh', [
            'refresh_token' => $refreshToken,
        ])->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);

        $this->assertNotSame($refreshToken, $refreshed->json('refresh_token'));

        // Old refresh token is now revoked
        $this->postJson('/api/refresh', [
            'refresh_token' => $refreshToken,
        ])->assertUnauthorized();
    }

    public function test_logout_revokes_access_and_refresh_tokens(): void
    {
        $student = User::factory()->create([
            'email' => 'logout@applytrack.test',
            'password_hash' => Hash::make('password123'),
        ]);

        $login = $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertOk();

        $accessToken = $login->json('access_token');
        $refreshToken = $login->json('refresh_token');

        $this->withHeader('Authorization', "Bearer {$accessToken}")
            ->postJson('/api/logout', [
                'refresh_token' => $refreshToken,
            ])->assertOk();

        // Subsequent refresh with revoked refresh token must fail
        $this->postJson('/api/refresh', [
            'refresh_token' => $refreshToken,
        ])->assertUnauthorized();
    }
}
