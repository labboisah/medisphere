<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\KernelBridgeAccountLink;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FacilityEntitlementTest extends TestCase
{
    use RefreshDatabase;
    use WithoutOnboardingGate;

    /**
     * @return array{User, Organization}
     */
    private function setupOrganization(array $entitlements): array
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->create();
        Membership::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'organization_admin',
            'facility_id' => null,
            'status' => 'active',
        ]);
        KernelBridgeAccountLink::create([
            'organization_id' => $organization->id,
            'link_uuid' => (string) Str::uuid(),
            'license_uuid' => (string) Str::uuid(),
            'product_code' => 'MEDISPHERE',
            'status' => 'approved',
            'license_status' => 'active',
            'entitlements' => $entitlements,
            'verified_at' => now(),
        ]);

        return [$user, $organization];
    }

    public function test_facility_management_requires_enabled_account_entitlement(): void
    {
        [$user, $organization] = $this->setupOrganization([]);
        $facility = Facility::factory()->for($organization)->create();
        $this->actingAsMfa($user);

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.facility_management_enabled', false)
            ->assertJsonPath('data.can_view_facilities', false)
            ->assertJsonPath('data.facility_limit', null);
        $this->getJson("/api/v1/organizations/{$organization->id}/facilities")->assertForbidden();
        $this->getJson("/api/v1/organizations/{$organization->id}/facilities/{$facility->id}")->assertForbidden();
        $this->postJson("/api/v1/organizations/{$organization->id}/facilities", ['name' => 'Denied'])->assertForbidden();
        $this->patchJson("/api/v1/organizations/{$organization->id}/facilities/{$facility->id}", ['name' => 'Denied'])->assertForbidden();
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $facility->id,
            'name' => 'Denied Server',
        ])->assertForbidden();
    }

    public function test_max_facilities_entitlement_enables_facility_management(): void
    {
        [$user, $organization] = $this->setupOrganization([
            ['key' => 'max_facilities', 'enabled' => true, 'limit' => '3'],
        ]);
        $this->actingAsMfa($user);

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.facility_management_enabled', true)
            ->assertJsonPath('data.facility_limit', 3);
        $this->getJson("/api/v1/organizations/{$organization->id}/facilities")->assertOk();
    }

    public function test_enabled_entitlement_limits_new_facilities_but_allows_edits_and_server_registration(): void
    {
        [$user, $organization] = $this->setupOrganization([
            ['key' => 'facility_management', 'enabled' => true],
            ['key' => 'max_facilities', 'enabled' => true, 'limit' => '2'],
        ]);
        $existing = Facility::factory()->for($organization)->create(['name' => 'Existing facility']);
        $this->actingAsMfa($user);

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.facility_management_enabled', true)
            ->assertJsonPath('data.can_view_facilities', true)
            ->assertJsonPath('data.facility_limit', 2)
            ->assertJsonPath('data.server_limit', null);

        $created = $this->postJson("/api/v1/organizations/{$organization->id}/facilities", ['name' => 'Second facility'])
            ->assertCreated();
        $this->postJson("/api/v1/organizations/{$organization->id}/facilities", ['name' => 'Over limit'])
            ->assertStatus(409);
        $this->patchJson("/api/v1/organizations/{$organization->id}/facilities/{$existing->id}", ['name' => 'Updated facility'])
            ->assertOk();
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $created->json('data.id'),
            'name' => 'Registered Server',
        ])->assertCreated();
    }

    public function test_max_servers_limit_is_returned_and_enforced_when_registering_installations(): void
    {
        [$user, $organization] = $this->setupOrganization([
            ['key' => 'max_facilities', 'enabled' => true, 'limit' => '2'],
            ['key' => 'max_servers', 'enabled' => true, 'limit' => '1'],
        ]);
        $facilities = Facility::factory()->count(2)->for($organization)->create();
        $this->actingAsMfa($user);

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.server_limit', 1);
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $facilities[0]->id,
            'name' => 'First Server',
        ])->assertCreated();
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $facilities[1]->id,
            'name' => 'Second Server',
        ])->assertStatus(409);
    }
}
