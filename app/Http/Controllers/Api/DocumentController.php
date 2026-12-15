<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /**
     * Read & Search dokumen PDF milik Student (CRUDS #3).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Document::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at');

        if (! $request->boolean('include_archived')) {
            $query->where('is_archived', false);
        }

        if ($type = strtoupper(trim((string) $request->query('document_type', '')))) {
            if (in_array($type, [Document::TYPE_CV, Document::TYPE_PORTFOLIO], true)) {
                $query->where('document_type', $type);
            }
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where('original_file_name', 'like', "%{$search}%");
        }

        $docs = $query->get()->map(fn (Document $doc) => $this->formatDocument($doc))->values();

        return response()->json(['data' => $docs]);
    }

    /**
     * Create: unggah dokumen PDF (maks. 10 MB) ke private storage Laravel (FR-DOC-01, FR-DOC-05).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string', 'in:CV,PORTFOLIO'],
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
            'original_file_name' => ['nullable', 'string', 'max:255'],
        ], [
            'file.mimes' => 'Hanya berkas berformat PDF (application/pdf) yang diizinkan.',
            'file.mimetypes' => 'Hanya berkas berformat PDF (application/pdf) yang diizinkan.',
            'file.max' => 'Ukuran berkas PDF tidak boleh melebihi 10 MB.',
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        if ($file->getSize() > Document::MAX_SIZE_BYTES) {
            return response()->json([
                'message' => 'Ukuran berkas PDF melebihi batas maksimal 10 MB.',
                'errors' => ['file' => ['Ukuran berkas PDF maksimal 10 MB (10.485.760 bytes).']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! $this->hasPdfSignature($file)) {
            return response()->json([
                'message' => 'Berkas bukan dokumen PDF yang valid.',
                'errors' => ['file' => ['Isi berkas harus merupakan dokumen PDF yang valid.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = $request->user();
        $storedPath = $this->storePrivatePdf($file, $user->id);
        $displayName = trim((string) ($validated['original_file_name'] ?? '')) ?: $file->getClientOriginalName();

        $document = Document::create([
            'user_id' => $user->id,
            'document_type' => $validated['document_type'],
            'original_file_name' => $displayName,
            'mime_type' => 'application/pdf',
            'size_bytes' => (int) $file->getSize(),
            'server_storage_path' => $storedPath,
            'is_archived' => false,
        ]);

        return response()->json([
            'message' => 'Dokumen PDF berhasil diunggah ke penyimpanan privat.',
            'data' => $this->formatDocument($document),
        ], Response::HTTP_CREATED);
    }

    /**
     * Update metadata atau ganti file PDF dengan perlindungan immutable snapshot (FR-DOC-04, BR-14).
     */
    public function update(Request $request, Document $document): JsonResponse
    {
        $user = $request->user();
        if ($document->user_id !== $user->id) {
            return response()->json([
                'message' => 'Anda tidak berwenang mengubah dokumen milik pengguna lain.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'document_type' => ['sometimes', 'string', 'in:CV,PORTFOLIO'],
            'original_file_name' => ['sometimes', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
        ], [
            'file.mimes' => 'Hanya berkas berformat PDF (application/pdf) yang diizinkan.',
            'file.mimetypes' => 'Hanya berkas berformat PDF (application/pdf) yang diizinkan.',
            'file.max' => 'Ukuran berkas PDF tidak boleh melebihi 10 MB.',
        ]);

        /** @var UploadedFile|null $newFile */
        $newFile = $request->file('file');
        if ($newFile !== null) {
            if ($newFile->getSize() > Document::MAX_SIZE_BYTES || ! $this->hasPdfSignature($newFile)) {
                return response()->json([
                    'message' => 'Berkas PDF pengganti tidak valid atau melebihi 10 MB.',
                    'errors' => ['file' => ['Pastikan berkas adalah PDF valid maksimal 10 MB.']],
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Jika dokumen sudah terikat lamaran terkirim, lindungi arsip historis (immutable snapshot)
        if ($document->isBoundToSubmittedApplication()) {
            $document->update(['is_archived' => true]);

            $newStoragePath = $newFile
                ? $this->storePrivatePdf($newFile, $user->id)
                : $this->clonePrivatePdf($document->server_storage_path, $user->id);

            $replacement = Document::create([
                'user_id' => $user->id,
                'document_type' => $validated['document_type'] ?? $document->document_type,
                'original_file_name' => isset($validated['original_file_name'])
                    ? trim($validated['original_file_name'])
                    : ($newFile ? $newFile->getClientOriginalName() : $document->original_file_name),
                'mime_type' => 'application/pdf',
                'size_bytes' => $newFile ? (int) $newFile->getSize() : $document->size_bytes,
                'server_storage_path' => $newStoragePath,
                'is_archived' => false,
            ]);

            return response()->json([
                'action' => 'snapshot_preserved',
                'message' => 'Dokumen lama diarsipkan sebagai snapshot lamaran terkirim; versi baru berhasil disimpan.',
                'data' => $this->formatDocument($replacement),
                'archived_document_id' => $document->id,
            ]);
        }

        // Dokumen belum terikat lamaran terkirim → boleh perbarui di tempat
        $updates = [];
        if (isset($validated['document_type'])) {
            $updates['document_type'] = $validated['document_type'];
        }
        if (isset($validated['original_file_name'])) {
            $updates['original_file_name'] = trim($validated['original_file_name']);
        }

        if ($newFile !== null) {
            $oldPath = $document->server_storage_path;
            $updates['server_storage_path'] = $this->storePrivatePdf($newFile, $user->id);
            $updates['size_bytes'] = (int) $newFile->getSize();
            $updates['mime_type'] = 'application/pdf';
            if (! isset($updates['original_file_name'])) {
                $updates['original_file_name'] = $newFile->getClientOriginalName();
            }
            if ($oldPath && Storage::disk('local')->exists($oldPath)) {
                Storage::disk('local')->delete($oldPath);
            }
        }

        $document->update($updates);

        return response()->json([
            'action' => 'updated',
            'message' => 'Dokumen berhasil diperbarui.',
            'data' => $this->formatDocument($document->fresh()),
        ]);
    }

    /**
     * Delete/Archive dokumen: jika terikat lamaran, wajib arsipkan (is_archived = true) tanpa hapus file fisik.
     */
    public function destroy(Request $request, Document $document): JsonResponse
    {
        $user = $request->user();
        if ($document->user_id !== $user->id) {
            return response()->json([
                'message' => 'Anda tidak berwenang menghapus dokumen milik pengguna lain.',
            ], Response::HTTP_FORBIDDEN);
        }

        $isReferenced = $document->cvApplications()->exists() || $document->portfolioApplications()->exists();

        if ($isReferenced) {
            $document->update(['is_archived' => true]);

            return response()->json([
                'action' => 'archived',
                'message' => 'Dokumen terikat pada lamaran sehingga diarsipkan sebagai snapshot dan berkas historis tetap dijaga.',
                'data' => $this->formatDocument($document->fresh()),
            ]);
        }

        if ($document->server_storage_path && Storage::disk('local')->exists($document->server_storage_path)) {
            Storage::disk('local')->delete($document->server_storage_path);
        }

        $document->delete();

        return response()->json([
            'action' => 'deleted',
            'message' => 'Dokumen berhasil dihapus.',
        ]);
    }

    /**
     * Unduh/streaming berkas PDF privat secara terotorisasi (Student pemilik atau Recruiter pemilik lowongan).
     */
    public function download(Request $request, Document $document): StreamedResponse|JsonResponse
    {
        $user = $request->user();

        if (! $this->canAccessDocument($user, $document)) {
            return response()->json([
                'message' => 'Anda tidak memiliki otorisasi untuk mengunduh dokumen ini.',
            ], Response::HTTP_FORBIDDEN);
        }

        if (! Storage::disk('local')->exists($document->server_storage_path)) {
            return response()->json([
                'message' => 'Berkas PDF tidak ditemukan di penyimpanan server.',
            ], Response::HTTP_NOT_FOUND);
        }

        return Storage::disk('local')->response(
            $document->server_storage_path,
            $document->original_file_name,
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    private function canAccessDocument(User $user, Document $document): bool
    {
        if ($user->isStudent()) {
            return $document->user_id === $user->id;
        }

        if ($user->isRecruiter()) {
            $companyId = $user->company?->id;
            if (! $companyId) {
                return false;
            }

            return Application::query()
                ->where('status', '!=', Application::STATUS_DRAFT)
                ->whereHas('vacancy', fn ($q) => $q->where('company_id', $companyId))
                ->where(function ($sub) use ($document): void {
                    $sub->where('cv_document_id', $document->id)
                        ->orWhere('portfolio_document_id', $document->id);
                })
                ->exists();
        }

        return false;
    }

    private function hasPdfSignature(UploadedFile $file): bool
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_readable($realPath)) {
            return false;
        }

        $handle = fopen($realPath, 'rb');
        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return $header === '%PDF-';
    }

    private function storePrivatePdf(UploadedFile $file, int $userId): string
    {
        $filename = Str::uuid()->toString().'.pdf';

        return $file->storeAs("documents/user_{$userId}", $filename, 'local');
    }

    private function clonePrivatePdf(string $existingPath, int $userId): string
    {
        $newPath = "documents/user_{$userId}/".Str::uuid()->toString().'.pdf';
        if (Storage::disk('local')->exists($existingPath)) {
            Storage::disk('local')->copy($existingPath, $newPath);
        }

        return $newPath;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDocument(Document $document): array
    {
        return [
            'id' => $document->id,
            'user_id' => $document->user_id,
            'document_type' => $document->document_type,
            'original_file_name' => $document->original_file_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
            'is_archived' => $document->is_archived,
            'is_snapshot_locked' => $document->isBoundToSubmittedApplication(),
            'download_url' => url("/api/documents/{$document->id}/download"),
            'created_at' => $document->created_at?->toISOString(),
            'updated_at' => $document->updated_at?->toISOString(),
        ];
    }
}
