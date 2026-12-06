<?php

namespace App\Support;

use App\Models\OperationalSyncInstallation;
use App\Models\Organization;
use App\Support\OrganizationBusinessEntitlements;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

final class BusinessSyncIngestor
{
    public function __construct(private readonly OrganizationBusinessEntitlements $businessEntitlements) {}

    /**
     * @param  array<string, mixed>  $event
     * @return array{event_id: string, status: string}
     */
    public function accept(OperationalSyncInstallation $installation, array $event): array
    {
        $allowed = ['event_id', 'sequence', 'occurred_at', 'payload_json', 'payload_sha256'];
        if (array_diff(array_keys($event), $allowed) !== [] || count($event) !== count($allowed)
            || ! is_string($event['event_id'] ?? null) || ! Str::isUuid($event['event_id'])
            || ! is_int($event['sequence'] ?? null) || $event['sequence'] < 1
            || ! is_string($event['occurred_at'] ?? null)
            || ! is_string($event['payload_json'] ?? null) || strlen($event['payload_json']) > 262144
            || ! is_string($event['payload_sha256'] ?? null)
            || ! preg_match('/\A[a-f0-9]{64}\z/', $event['payload_sha256'])
            || ! hash_equals(hash('sha256', $event['payload_json']), $event['payload_sha256'])) {
            $this->reject('Invalid business sync event envelope.');
        }

        try {
            $occurredAt = Carbon::createFromFormat('!Y-m-d\TH:i:s\Z', $event['occurred_at'], 'UTC');
            $payload = json_decode($event['payload_json'], true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException|\InvalidArgumentException) {
            $this->reject('Invalid business sync payload or timestamp.');
        }
        if (! $occurredAt || $occurredAt->format('Y-m-d\TH:i:s\Z') !== $event['occurred_at']
            || ! is_array($payload) || array_is_list($payload)
            || json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !== $event['payload_json']) {
            $this->reject('Business sync payload must use canonical JSON and UTC timestamps.');
        }

        $record = $this->validatePayload($payload);
        $envelopeHash = hash('sha256', json_encode([
            'event_id' => $event['event_id'],
            'sequence' => $event['sequence'],
            'occurred_at' => $event['occurred_at'],
            'payload_sha256' => $event['payload_sha256'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use ($installation, $event, $occurredAt, $envelopeHash, $record): array {
            $organization = Organization::query()->whereKey($installation->organization_id)
                ->lockForUpdate()->first();
            if (! $organization || $organization->status === 'archived') {
                $this->reject('The organization account is archived.');
            }
            $locked = OperationalSyncInstallation::query()->lockForUpdate()->findOrFail($installation->id);
            if ($locked->organization_id !== $organization->id || $locked->status !== 'active') {
                $this->reject('The business sync installation is not active.');
            }

            $organization->load('kernelBridgeAccountLink');
            $server = DB::table('server_installations')
                ->where('organization_id', $locked->organization_id)
                ->where('installation_uuid', $locked->installation_uuid)
                ->where('status', '!=', 'revoked')
                ->lockForUpdate()
                ->first();
            if (! $server || ! DB::table('organization_business_domains')
                ->join('business_domains', 'business_domains.id', '=', 'organization_business_domains.business_domain_id')
                ->where('organization_business_domains.organization_id', $locked->organization_id)
                ->where('business_domains.slug', 'pharmacy')->exists()) {
                $this->reject('The installation is not mapped to an active facility with the Pharmacy domain enabled.');
            }
            if (! $this->businessEntitlements->moduleEnabled($organization, 'pharmacy')
                || ! $this->businessEntitlements->moduleEnabled($organization, 'synchronization')) {
                throw ValidationException::withMessages([
                    'entitlement' => 'The active subscription does not include Pharmacy business synchronization.',
                ]);
            }

            $previous = DB::table('business_sync_events')->where('id', $event['event_id'])->first();
            if ($previous) {
                if ($previous->sync_installation_id !== $locked->id || ! hash_equals($previous->envelope_hash, $envelopeHash)) {
                    $this->reject('Business sync event identifier conflicts with an existing event.');
                }

                return ['event_id' => $event['event_id'], 'status' => 'duplicate'];
            }
            if ($event['sequence'] !== (int) $locked->business_last_sequence + 1) {
                $this->reject('Business sync event sequence is out of order.');
            }

            $scope = [
                'organization_id' => $locked->organization_id,
                'facility_id' => $server->facility_id,
                'server_installation_id' => $server->id,
                'sync_installation_id' => $locked->id,
            ];
            if ($record['entity'] === 'financial_record') {
                $existing = DB::table('pharmacy_financial_records')
                    ->where('sync_installation_id', $locked->id)
                    ->where('source_type', $record['source_type'])
                    ->where('source_id', $record['source_id'])
                    ->first();
                DB::table('pharmacy_financial_records')->updateOrInsert(
                    ['sync_installation_id' => $locked->id, 'source_type' => $record['source_type'], 'source_id' => $record['source_id']],
                    $scope + [
                        'id' => $existing->id ?? (string) Str::uuid(),
                        'source_type' => $record['source_type'],
                        'source_id' => $record['source_id'],
                        'record_type' => $record['record_type'],
                        'business_date' => $record['business_date'],
                        'currency' => $record['currency'],
                        'amount' => $record['amount'],
                        'status' => $record['status'],
                        'category' => $record['category'],
                        'department' => $record['department'],
                        'source_updated_at' => $record['source_updated_at'],
                        'deleted_at' => $record['deleted'] ? now() : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            } else {
                $existing = DB::table('pharmacy_expiry_alerts')
                    ->where('sync_installation_id', $locked->id)
                    ->where('source_batch_id', $record['source_id'])
                    ->first();
                DB::table('pharmacy_expiry_alerts')->updateOrInsert(
                    ['sync_installation_id' => $locked->id, 'source_batch_id' => $record['source_id']],
                    $scope + [
                        'id' => $existing->id ?? (string) Str::uuid(),
                        'source_batch_id' => $record['source_id'],
                        'medicine_name' => $record['medicine_name'],
                        'batch_number' => $record['batch_number'],
                        'quantity_remaining' => $record['quantity_remaining'],
                        'expiry_date' => $record['expiry_date'],
                        'active' => $record['active'],
                        'source_updated_at' => $record['source_updated_at'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }

            DB::table('business_sync_events')->insert([
                'id' => $event['event_id'],
                'sync_installation_id' => $locked->id,
                'sequence' => $event['sequence'],
                'envelope_hash' => $envelopeHash,
                'occurred_at' => $occurredAt,
                'accepted_at' => now(),
            ]);
            $locked->forceFill(['business_last_sequence' => $event['sequence']])->save();

            return ['event_id' => $event['event_id'], 'status' => 'accepted'];
        });
    }

    /** @param array<string, mixed> $payload
     *  @return array<string, mixed>
     */
    private function validatePayload(array $payload): array
    {
        $base = ['domain', 'entity', 'source_id', 'source_updated_at', 'deleted'];
        if (($payload['domain'] ?? null) !== 'pharmacy'
            || ! in_array($payload['entity'] ?? null, ['financial_record', 'expiry_alert'], true)
            || ! is_string($payload['source_id'] ?? null)
            || ! preg_match('/\A[A-Za-z0-9._:-]{1,100}\z/', $payload['source_id'])
            || ! is_string($payload['source_updated_at'] ?? null)
            || ! is_bool($payload['deleted'] ?? null)) {
            $this->reject('Invalid Pharmacy record envelope.');
        }
        try {
            $updatedAt = Carbon::createFromFormat('!Y-m-d\TH:i:s\Z', $payload['source_updated_at'], 'UTC');
        } catch (\InvalidArgumentException) {
            $this->reject('Invalid Pharmacy source timestamp.');
        }
        if (! $updatedAt || $updatedAt->format('Y-m-d\TH:i:s\Z') !== $payload['source_updated_at']) {
            $this->reject('Invalid Pharmacy source timestamp.');
        }

        if ($payload['entity'] === 'financial_record') {
            $allowed = [...$base, 'source_type', 'record_type', 'business_date', 'currency', 'amount', 'status', 'category', 'department'];
            if (array_diff(array_keys($payload), $allowed) !== [] || count(array_diff($allowed, array_keys($payload))) !== 0
                || ! is_string($payload['source_type'] ?? null) || ! in_array($payload['source_type'], ['bill', 'payment', 'expense', 'expense_payment', 'salary_recorded', 'salary_paid', 'revenue', 'stock_transaction', 'stock_purchase_payment', 'stock_item'], true)
                || ! is_string($payload['record_type'] ?? null) || ! in_array($payload['record_type'], ['billed_revenue', 'other_revenue', 'collection', 'expense_recorded', 'expense_paid', 'stock_purchase', 'stock_purchase_paid', 'cost_of_goods_sold'], true)
                || ! is_string($payload['business_date'] ?? null) || ! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $payload['business_date'])
                || ! is_string($payload['currency'] ?? null) || ! preg_match('/\A[A-Z]{3}\z/', $payload['currency'])
                || ! is_string($payload['amount'] ?? null) || ! preg_match('/\A(?:0|[1-9]\d{0,14})(?:\.\d{1,2})?\z/', $payload['amount'])
                || ! (is_string($payload['status'] ?? null) || $payload['status'] === null)
                || ! (is_string($payload['category'] ?? null) || $payload['category'] === null)
                || ! (is_string($payload['department'] ?? null) || $payload['department'] === null)
                || strlen((string) $payload['status']) > 30 || strlen((string) $payload['category']) > 120 || strlen((string) $payload['department']) > 120) {
                $this->reject('Invalid Pharmacy financial record.');
            }

            return $payload + ['source_updated_at' => $updatedAt->toDateTimeString()];
        }

        $allowed = [...$base, 'medicine_name', 'batch_number', 'quantity_remaining', 'expiry_date', 'active'];
        if (array_diff(array_keys($payload), $allowed) !== [] || count(array_diff($allowed, array_keys($payload))) !== 0
            || ! is_string($payload['medicine_name'] ?? null) || trim($payload['medicine_name']) === '' || strlen($payload['medicine_name']) > 180
            || ! is_string($payload['batch_number'] ?? null) || trim($payload['batch_number']) === '' || strlen($payload['batch_number']) > 100
            || ! is_int($payload['quantity_remaining'] ?? null) || $payload['quantity_remaining'] < 0
            || ! is_string($payload['expiry_date'] ?? null) || ! preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $payload['expiry_date'])
            || ! is_bool($payload['active'] ?? null)) {
            $this->reject('Invalid Pharmacy expiry alert.');
        }

        return $payload + ['source_updated_at' => $updatedAt->toDateTimeString()];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['event' => $message]);
    }
}
