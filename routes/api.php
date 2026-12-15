<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SkillController;
use App\Http\Controllers\Api\VacancyController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'app' => 'ApplyTrack REST API',
    'version' => '1.1',
]));

// Public Authentication (SRS 3.1: UC-S01, UC-G01, UC-G02)
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/refresh', [AuthController::class, 'refresh']);

// Protected Routes (JWT Access Token required)
Route::middleware(['auth:api', 'jwt.access'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);

    // Shared authenticated endpoints
    Route::get('/me', [ProfileController::class, 'show']);
    Route::get('/skills', [SkillController::class, 'catalog']);

    // CRUDS #2 Read/Search Vacancies (role-scoped inside controller)
    Route::get('/vacancies', [VacancyController::class, 'index']);
    Route::get('/vacancies/{vacancy}', [VacancyController::class, 'show']);

    // Private PDF Download (Student owner or authorized Recruiter)
    Route::get('/documents/{document}/download', [DocumentController::class, 'download']);

    // Student-only endpoints (Role-based authorization)
    Route::middleware('role:STUDENT')->group(function (): void {
        Route::put('/me', [ProfileController::class, 'update']);

        // CRUDS #1: Student Skills
        Route::get('/me/skills', [SkillController::class, 'mySkills']);
        Route::post('/me/skills', [SkillController::class, 'store']);
        Route::put('/me/skills/{skillId}', [SkillController::class, 'update']);
        Route::delete('/me/skills/{skillId}', [SkillController::class, 'destroy']);

        // CRUDS #3: Student PDF Documents (Private Storage + Immutable Snapshot)
        Route::get('/documents', [DocumentController::class, 'index']);
        Route::post('/documents', [DocumentController::class, 'store']);
        Route::put('/documents/{document}', [DocumentController::class, 'update']);
        Route::post('/documents/{document}', [DocumentController::class, 'update']); // Multipart replace helper
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy']);
    });

    // Recruiter-only endpoints (Role-based authorization)
    Route::middleware('role:RECRUITER')->group(function (): void {
        Route::get('/companies', [CompanyController::class, 'show']);
        Route::put('/companies', [CompanyController::class, 'update']);
        Route::put('/companies/{company}', [CompanyController::class, 'update']);

        // CRUDS #2: Recruiter Vacancy Management
        Route::post('/vacancies', [VacancyController::class, 'store']);
        Route::put('/vacancies/{vacancy}', [VacancyController::class, 'update']);
        Route::delete('/vacancies/{vacancy}', [VacancyController::class, 'destroy']);
    });
});
