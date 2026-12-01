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

    public function test_facility_and_server_management_work_without_plan_entitlements(): void
    {
        [$user, $organization] = $this->setupOrganization([]);
        $facility = Facility::factory()->for($organization)->create();
        $this->actingAsMfa($user);

        $this->getJson("/api/v1/organizations/{$organization->id}")
            ->assertOk()
            ->assertJsonPath('data.can_view_facilities', true);
        $this->getJson("/api/v1/organizations/{$organization->id}/facilities")->assertOk();
        $this->getJson("/api/v1/organizations/{$organization->id}/facilities/{$facility->id}")->assertOk();
        $created = $this->postJson("/api/v1/organizations/{$organization->id}/facilities", ['name' => 'Created without entitlement'])
            ->assertCreated();
        $this->patchJson("/api/v1/organizations/{$organization->id}/facilities/{$facility->id}", ['name' => 'Updated facility'])
            ->assertOk();
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $created->json('data.id'),
            'name' => 'Registered without entitlement',
        ])->assertCreated();
    }

    public function test_plan_facility_and_server_limits_do_not_block_administrator_management(): void
    {
        [$user, $organization] = $this->setupOrganization([
            ['key' => 'max_facilities', 'enabled' => true, 'limit' => '1'],
            ['key' => 'max_servers', 'enabled' => true, 'limit' => '1'],
        ]);
        $existing = Facility::factory()->for($organization)->create(['name' => 'Existing facility']);
        $this->actingAsMfa($user);

        $created = $this->postJson("/api/v1/organizations/{$organization->id}/facilities", ['name' => 'Second facility'])
            ->assertCreated();
        $this->postJson("/api/v1/organizations/{$organization->id}/facilities", ['name' => 'Over limit'])
            ->assertCreated();
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $created->json('data.id'),
            'name' => 'First Server',
        ])->assertCreated();
        $this->postJson("/api/v1/organizations/{$organization->id}/installations", [
            'facility_id' => $existing->id,
            'name' => 'Second Server',
        ])->assertCreated();
    }
}
