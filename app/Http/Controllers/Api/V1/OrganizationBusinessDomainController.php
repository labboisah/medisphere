<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\BusinessDomain;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrganizationBusinessDomainController
{
    public function index(Request $request, Organization $organization): JsonResponse
    {
        OrganizationAccess::requireMember($request->user(), $organization);

        return response()->json(['data' => [
            'available' => BusinessDomain::query()->orderBy('name')->get(['id', 'slug', 'name']),
            'selected' => $organization->businessDomains()->orderBy('name')->get(['business_domains.id', 'slug', 'name']),
        ]])->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, Organization $organization): JsonResponse
    {
        OrganizationAccess::requirePermission($request->user(), $organization, 'business_domains.manage');
        $validated = $request->validate([
            'domain_ids' => ['required', 'array', 'max:6'],
            'domain_ids.*' => ['required', 'integer', 'distinct', 'exists:business_domains,id'],
        ]);

        DB::transaction(function () use ($organization, $validated): void {
            $organization->businessDomains()->sync($validated['domain_ids']);
        });

        return $this->index($request, $organization);
    }
}
