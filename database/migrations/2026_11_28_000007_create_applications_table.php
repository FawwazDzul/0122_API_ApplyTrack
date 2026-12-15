<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vacancy_id')->constrained('vacancies')->restrictOnDelete();
            $table->foreignId('cv_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->foreignId('portfolio_document_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->enum('status', [
                'DRAFT',
                'SUBMITTED',
                'UNDER_REVIEW',
                'INTERVIEW',
                'ACCEPTED',
                'REJECTED',
                'WITHDRAWN',
            ])->default('DRAFT');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'vacancy_id']);
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
