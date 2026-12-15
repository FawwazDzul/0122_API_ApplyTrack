<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    public const TYPE_CV = 'CV';

    public const TYPE_PORTFOLIO = 'PORTFOLIO';

    public const MAX_SIZE_BYTES = 10_485_760; // 10 MB

    protected $fillable = [
        'user_id',
        'document_type',
        'original_file_name',
        'mime_type',
        'size_bytes',
        'server_storage_path',
        'is_archived',
    ];

    protected $hidden = [
        'server_storage_path',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'is_archived' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cvApplications(): HasMany
    {
        return $this->hasMany(Application::class, 'cv_document_id');
    }

    public function portfolioApplications(): HasMany
    {
        return $this->hasMany(Application::class, 'portfolio_document_id');
    }

    public function isBoundToSubmittedApplication(): bool
    {
        return $this->cvApplications()->where('status', '!=', Application::STATUS_DRAFT)->exists()
            || $this->portfolioApplications()->where('status', '!=', Application::STATUS_DRAFT)->exists();
    }
}
