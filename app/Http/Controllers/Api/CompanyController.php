<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CompanyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $company = $request->user()->company;

        if (! $company) {
            return response()->json([
                'message' => 'Profil perusahaan belum tersedia untuk akun Recruiter ini.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'data' => $this->formatCompany($company),
        ]);
    }

    public function update(Request $request, ?Company $company = null): JsonResponse
    {
        $user = $request->user();
        $target = $company ?? $user->company;

        if (! $target) {
            return response()->json([
                'message' => 'Profil perusahaan tidak ditemukan.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($target->recruiter_id !== $user->id) {
            return response()->json([
                'message' => 'Anda tidak berwenang mengubah profil perusahaan milik Recruiter lain.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'industry' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string'],
            'address' => ['required', 'string'],
            'website' => ['nullable', 'url', 'max:255'],
        ]);

        $target->update([
            'name' => trim($validated['name']),
            'industry' => trim($validated['industry']),
            'description' => trim($validated['description']),
            'address' => trim($validated['address']),
            'website' => isset($validated['website']) ? trim($validated['website']) : null,
        ]);

        return response()->json([
            'message' => 'Profil perusahaan berhasil diperbarui.',
            'data' => $this->formatCompany($target->fresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCompany(Company $company): array
    {
        return [
            'id' => $company->id,
            'recruiter_id' => $company->recruiter_id,
            'name' => $company->name,
            'industry' => $company->industry,
            'description' => $company->description,
            'address' => $company->address,
            'website' => $company->website,
            'is_active' => $company->is_active,
            'created_at' => $company->created_at?->toISOString(),
            'updated_at' => $company->updated_at?->toISOString(),
        ];
    }
}
