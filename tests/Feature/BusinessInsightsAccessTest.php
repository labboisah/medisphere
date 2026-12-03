<?php

namespace Tests\Feature;

use App\Models\BusinessDomain;
use App\Models\Facility;
use App\Models\KernelBridgeAccountLink;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BusinessInsightsAccessTest extends TestCase
{
    use RefreshDatabase;
    use WithoutOnboardingGate;

    private function link(Organization $organization, array $grants): KernelBridgeAccountLink
    {
        return KernelBridgeAccountLink::create([
            'organization_id' => $organization->id,
            'link_uuid' => (string) Str::uuid(),
            'license_uuid' => (string) Str::uuid(),
            'product_code' => 'MEDISPHERE',
            'status' => 'approved',
            'license_status' => 'active',
            'subscription_uuid' => (string) Str::uuid(),
            'subscription_status' => 'active',
            'entitlements' => [],
            'entitlement_framework' => [
                'schema_version' => 1,
                'source' => 'product_platform',
                'catalog_revision' => 1,
                'source_revision' => 1,
                'grants' => collect($grants)->mapWithKeys(fn (bool $enabled, string $module): array => [
                    'medisphere.module.'.$module => ['type' => 'capability', 'enabled' => $enabled],
                ])->all(),
            ],
            'verified_at' => now(),
        ]);
    }

    private function member(Organization $organization, string $role, ?string $facilityId = null): User
    {
        $user = User::factory()->create();
        Membership::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => $role,
            'facility_id' => $facilityId,
            'status' => 'active',
        ]);

        return $user;
    }

    private function enablePharmacyDomain(Organization $organization): void
    {
        $domain = BusinessDomain::query()->firstOrCreate(
            ['slug' => 'pharmacy'],
            ['name' => 'Pharmacy'],
        );
        $organization->businessDomains()->syncWithoutDetaching([$domain->id]);
    }

    public function test_pharmacy_insights_require_pharmacy_and_sync_grants(): void
    {
        $organization = Organization::factory()->create();
        $user = $this->member($organization, 'organization_admin');
        $this->enablePharmacyDomain($organization);
        $this->link($organization, ['pharmacy' => true, 'synchronization' => false]);
        $this->actingAsMfa($user);

        $this->getJson("/api/v1/organizations/{$organization->id}/business-insights")
            ->assertForbidden();

        $organization->kernelBridgeAccountLink->forceFill([
            'entitlement_framework' => [
                'schema_version' => 1,
                'source' => 'product_platform',
                'catalog_revision' => 1,
                'source_revision' => 2,
                'grants' => [
                    'medisphere.module.pharmacy' => ['type' => 'capability', 'enabled' => true],
                    'medisphere.module.synchronization' => ['type' => 'capability', 'enabled' => true],
                ],
            ],
        ])->save();

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.business_insights.enabled', true)
            ->assertJsonPath('data.business_insights.billing', false)
            ->assertJsonPath('data.business_insights.finance', false);
        $this->getJson("/api/v1/organizations/{$organization->id}/business-insights")
            ->assertOk()
            ->assertJsonPath('data.features.enabled', true)
            ->assertJsonPath('data.features.billing', false)
            ->assertJsonPath('data.facilities.0.billed_revenue', null)
            ->assertJsonPath('data.facilities.0.expenses_recorded', null);
    }

    public function test_facility_admin_can_only_view_the_assigned_facility(): void
    {
        $organization = Organization::factory()->create();
        $this->enablePharmacyDomain($organization);
        $this->link($organization, ['pharmacy' => true, 'synchronization' => true]);
        $first = Facility::factory()->for($organization)->create(['name' => 'North Facility']);
        Facility::factory()->for($organization)->create(['name' => 'South Facility']);
        $facilityAdmin = $this->member($organization, 'facility_admin', $first->id);
        $this->actingAsMfa($facilityAdmin);

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.permissions.0', 'business_data.view');
        $this->getJson("/api/v1/organizations/{$organization->id}/business-insights")
            ->assertOk()
            ->assertJsonCount(1, 'data.facilities')
            ->assertJsonPath('data.facilities.0.facility_id', $first->id)
            ->assertJsonPath('data.facilities.0.facility_name', 'North Facility');
    }
}
