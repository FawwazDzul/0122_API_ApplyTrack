<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('document_type', ['CV', 'PORTFOLIO']);
            $table->string('original_file_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->string('server_storage_path', 255);
            $table->boolean('is_archived')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'document_type', 'is_archived']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
