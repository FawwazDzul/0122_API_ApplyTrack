<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SkillController;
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

    // Student-only endpoints (Role-based authorization)
    Route::middleware('role:STUDENT')->group(function (): void {
        Route::put('/me', [ProfileController::class, 'update']);

        // CRUDS #1: Student Skills
        Route::get('/me/skills', [SkillController::class, 'mySkills']);
        Route::post('/me/skills', [SkillController::class, 'store']);
        Route::put('/me/skills/{skillId}', [SkillController::class, 'update']);
        Route::delete('/me/skills/{skillId}', [SkillController::class, 'destroy']);
    });

    // Recruiter-only endpoints (Role-based authorization)
    Route::middleware('role:RECRUITER')->group(function (): void {
        Route::get('/companies', [CompanyController::class, 'show']);
        Route::put('/companies', [CompanyController::class, 'update']);
        Route::put('/companies/{company}', [CompanyController::class, 'update']);
    });
});
