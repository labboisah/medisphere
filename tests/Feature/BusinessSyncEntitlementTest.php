<?php

namespace Tests\Feature;

use App\Models\BusinessDomain;
use App\Models\Facility;
use App\Models\KernelBridgeAccountLink;
use App\Models\OperationalSyncInstallation;
use App\Models\Organization;
use App\Models\ServerInstallation;
use App\Models\User;
use App\Support\BusinessSyncIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BusinessSyncEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private function setupInstallation(bool $synchronizationEnabled): array
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $facility = Facility::factory()->for($organization)->create();
        $installationUuid = (string) Str::uuid();
        $link = KernelBridgeAccountLink::create([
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
                'grants' => [
                    'medisphere.module.pharmacy' => ['type' => 'capability', 'enabled' => true],
                    'medisphere.module.synchronization' => ['type' => 'capability', 'enabled' => $synchronizationEnabled],
                ],
            ],
            'verified_at' => now(),
        ]);
        $domain = BusinessDomain::query()->firstOrCreate(
            ['slug' => 'pharmacy'],
            ['name' => 'Pharmacy'],
        );
        $organization->businessDomains()->attach($domain->id);
        ServerInstallation::query()->create([
            'organization_id' => $organization->id,
            'facility_id' => $facility->id,
            'installation_uuid' => $installationUuid,
            'name' => 'Pharmacy Server',
            'status' => 'active',
            'registered_by' => $user->id,
        ]);
        $syncInstallation = OperationalSyncInstallation::query()->create([
            'organization_id' => $organization->id,
            'installation_uuid' => $installationUuid,
            'link_uuid' => $link->link_uuid,
            'status' => 'active',
            'last_sequence' => 0,
            'business_last_sequence' => 0,
        ]);

        return [$organization, $syncInstallation];
    }

    private function event(): array
    {
        $occurredAt = now()->utc()->format('Y-m-d\TH:i:s\Z');
        $payloadJson = json_encode([
            'domain' => 'pharmacy',
            'entity' => 'financial_record',
            'source_id' => 'bill-1',
            'source_updated_at' => $occurredAt,
            'deleted' => false,
            'source_type' => 'bill',
            'record_type' => 'billed_revenue',
            'business_date' => now()->toDateString(),
            'currency' => 'NGN',
            'amount' => '100.00',
            'status' => 'completed',
            'category' => null,
            'department' => null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return [
            'event_id' => (string) Str::uuid(),
            'sequence' => 1,
            'occurred_at' => $occurredAt,
            'payload_json' => $payloadJson,
            'payload_sha256' => hash('sha256', $payloadJson),
        ];
    }

    public function test_business_events_are_rejected_without_the_subscription_sync_grant(): void
    {
        [, $installation] = $this->setupInstallation(false);

        try {
            app(BusinessSyncIngestor::class)->accept($installation, $this->event());
            $this->fail('The event should have been rejected because the plan lacks synchronization.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('entitlement', $exception->errors());
        }

        $this->assertDatabaseCount('business_sync_events', 0);
        $this->assertDatabaseCount('pharmacy_financial_records', 0);
    }

    public function test_business_events_are_accepted_when_pharmacy_and_sync_grants_are_enabled(): void
    {
        [$organization, $installation] = $this->setupInstallation(true);

        $result = app(BusinessSyncIngestor::class)->accept($installation, $this->event());

        $this->assertSame('accepted', $result['status']);
        $this->assertDatabaseHas('pharmacy_financial_records', [
            'organization_id' => $organization->id,
            'record_type' => 'billed_revenue',
            'amount' => '100.00',
        ]);
        $this->assertDatabaseHas('operational_sync_installations', [
            'id' => $installation->id,
            'business_last_sequence' => 1,
        ]);
    }

    public function test_business_events_are_rejected_for_archived_organizations(): void
    {
        [$organization, $installation] = $this->setupInstallation(true);
        $organization->update(['status' => 'archived']);

        try {
            app(BusinessSyncIngestor::class)->accept($installation, $this->event());
            $this->fail('Archived organizations must not accept business sync events.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('archived', $exception->errors()['event'][0]);
        }

        $this->assertDatabaseCount('business_sync_events', 0);
        $this->assertDatabaseCount('pharmacy_financial_records', 0);

        $organization->update(['status' => 'active']);
        $this->assertSame('accepted', app(BusinessSyncIngestor::class)->accept($installation, $this->event())['status']);
        $this->assertDatabaseCount('business_sync_events', 1);
    }
}
