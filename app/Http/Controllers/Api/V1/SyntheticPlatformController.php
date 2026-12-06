<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\KernelBridgeAccountLink;
use App\Models\KernelBridgeEntitlementCatalog;
use App\Models\Organization;
use App\Support\KernelBridgeLicensingClient;
use App\Support\SyntheticInvitationSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SyntheticPlatformController
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);

        return response()->json(Organization::query()->orderBy('name')->orderBy('id')->paginate(25, ['id', 'name', 'status']));
    }

    public function store(Request $request, SyntheticInvitationSender $sender): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);
        $organization = DB::transaction(function () use ($data, $sender, $request): Organization {
            $organization = Organization::create(['name' => $data['name'], 'status' => 'inactive']);
            $sender->send($organization, $request->user(), $data['email']);

            return $organization;
        });

        return response()->json(['data' => $organization->only(['id', 'name', 'status'])], 201);
    }

    public function update(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'id' => ['missing'],
            'status' => ['missing'],
            'legal_identity_reference' => ['missing'],
        ]);

        $organization = DB::transaction(function () use ($data, $organization): Organization {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $locked->name = $data['name'];
            $locked->save();

            return $locked;
        });

        return response()->json(['data' => $organization->only(['id', 'name', 'status'])]);
    }

    public function archive(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);

        $organization = DB::transaction(function () use ($organization): Organization {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'archived') {
                $locked->forceFill([
                    'status_before_archive' => $locked->status,
                    'status' => 'archived',
                ])->save();
            }

            return $locked;
        });

        return response()->json(['data' => $organization->only(['id', 'name', 'status'])]);
    }

    public function restore(Request $request, Organization $organization): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);

        $organization = DB::transaction(function () use ($organization): Organization {
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'archived') {
                $locked->forceFill([
                    'status' => $locked->status_before_archive ?: 'inactive',
                    'status_before_archive' => null,
                ])->save();
            }

            return $locked;
        });

        return response()->json(['data' => $organization->only(['id', 'name', 'status'])]);
    }

    public function entitlements(Request $request): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);
        $productCode = strtoupper((string) config('kernelbridge.product_code'));

        return response()->json([
            'data' => [
                'product_code' => $productCode,
                'catalogs' => KernelBridgeEntitlementCatalog::query()
                    ->where('product_code', $productCode)
                    ->orderByDesc('catalog_revision')
                    ->get(['product_code', 'catalog_revision', 'catalog_digest', 'catalog', 'published_at'])
                    ->map(fn (KernelBridgeEntitlementCatalog $catalog): array => [
                        'product_code' => $catalog->product_code,
                        'catalog_revision' => $catalog->catalog_revision,
                        'catalog_digest' => $catalog->catalog_digest,
                        'catalog' => $catalog->catalog,
                        'published_at' => $catalog->published_at?->toISOString(),
                    ])->values(),
                'organizations' => KernelBridgeAccountLink::query()
                    ->with('organization:id,name')
                    ->where('product_code', $productCode)
                    ->orderBy('organization_id')
                    ->get()
                    ->map(fn (KernelBridgeAccountLink $link): array => [
                        'organization_id' => $link->organization_id,
                        'organization_name' => $link->organization?->name,
                        'status' => $link->status,
                        'plan_name' => $link->plan_name,
                        'subscription_status' => $link->subscription_status,
                        'entitlement_framework' => $link->entitlement_framework,
                        'verified_at' => $link->verified_at?->toISOString(),
                    ])->values(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function syncEntitlementCatalog(Request $request, KernelBridgeLicensingClient $client): JsonResponse
    {
        abort_unless($request->user()->synthetic_platform_admin, 403);
        $data = $client->entitlementCatalog();
        $catalog = KernelBridgeEntitlementCatalog::query()
            ->firstOrCreate(
                [
                    'product_code' => $data['product_code'],
                    'catalog_revision' => $data['catalog_revision'],
                ],
                [
                    'catalog_digest' => $data['catalog_digest'],
                    'published_at' => $data['published_at'],
                    'catalog' => $data['catalog'],
                ],
            );

        if (! hash_equals($catalog->catalog_digest, $data['catalog_digest'])) {
            abort(409, 'KernelBridge returned different content for an already stored catalog revision.');
        }

        return response()->json([
            'data' => [
                'product_code' => $catalog->product_code,
                'catalog_revision' => $catalog->catalog_revision,
                'catalog_digest' => $catalog->catalog_digest,
                'published_at' => $catalog->published_at?->toISOString(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }
}
