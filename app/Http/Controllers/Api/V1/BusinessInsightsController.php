<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Organization;
use App\Support\OrganizationBusinessEntitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class BusinessInsightsController
{
    public function __invoke(
        Request $request,
        Organization $organization,
        OrganizationBusinessEntitlements $businessEntitlements,
    ): JsonResponse {
        OrganizationAccess::requirePermission($request->user(), $organization, 'business_data.view');
        abort_unless($organization->businessDomains()->where('slug', 'pharmacy')->exists(), 404);

        $features = $businessEntitlements->features($organization);
        abort_unless($features['enabled'], 403, 'Pharmacy business synchronization is not included in this account subscription.');
        $facilityScope = OrganizationAccess::businessFacilityScope($request->user(), $organization);

        $validated = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $to = $validated['to'] ?? now()->toDateString();
        $from = $validated['from'] ?? now()->subDays(29)->toDateString();
        abort_if($from > $to, 422, 'The start date must be on or before the end date.');

        $financial = DB::table('pharmacy_financial_records')
            ->where('organization_id', $organization->id)
            ->when($facilityScope !== null, fn ($query) => $query->where('facility_id', $facilityScope))
            ->whereBetween('business_date', [$from, $to])
            ->whereNull('deleted_at')
            ->select('facility_id', 'currency')
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'billed_revenue' AND COALESCE(status, '') NOT IN ('cancelled', 'voided') THEN amount ELSE 0 END), 0) as billed_revenue")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'other_revenue' THEN amount ELSE 0 END), 0) as other_revenue")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'collection' AND status = 'completed' THEN amount ELSE 0 END), 0) as collections")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'expense_recorded' THEN amount ELSE 0 END), 0) as expenses_recorded")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'expense_paid' AND status = 'completed' THEN amount ELSE 0 END), 0) as expenses_paid")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'stock_purchase' THEN amount ELSE 0 END), 0) as stock_purchases")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'stock_purchase_paid' AND status = 'completed' THEN amount ELSE 0 END), 0) as stock_purchase_payments")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'cost_of_goods_sold' THEN amount ELSE 0 END), 0) as cost_of_goods_sold")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type IN ('billed_revenue', 'other_revenue') AND COALESCE(status, '') NOT IN ('cancelled', 'voided') THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN record_type = 'cost_of_goods_sold' THEN amount ELSE 0 END), 0) as gross_profit")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type IN ('billed_revenue', 'other_revenue') AND COALESCE(status, '') NOT IN ('cancelled', 'voided') THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN record_type = 'cost_of_goods_sold' THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN record_type = 'expense_recorded' THEN amount ELSE 0 END), 0) as operating_profit")
            ->selectRaw("COALESCE(SUM(CASE WHEN record_type = 'collection' AND status = 'completed' THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN record_type = 'expense_paid' AND status = 'completed' THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN record_type = 'stock_purchase_paid' AND status = 'completed' THEN amount ELSE 0 END), 0) as cash_flow")
            ->groupBy('facility_id', 'currency')
            ->get()
            ->keyBy(fn (object $row): string => $row->facility_id.':'.$row->currency);

        $lastBusinessSync = DB::table('business_sync_events as event')
            ->join('operational_sync_installations as sync', 'sync.id', '=', 'event.sync_installation_id')
            ->join('server_installations as server', function ($join): void {
                $join->on('server.installation_uuid', '=', 'sync.installation_uuid')
                    ->on('server.organization_id', '=', 'sync.organization_id');
            })
            ->where('sync.organization_id', $organization->id)
            ->where('sync.link_uuid', $organization->kernelBridgeAccountLink?->link_uuid)
            ->where('sync.status', 'active')
            ->where('server.status', '!=', 'revoked')
            ->when($facilityScope !== null, fn ($query) => $query->where('server.facility_id', $facilityScope))
            ->groupBy('server.facility_id')
            ->select('server.facility_id')
            ->selectRaw('MAX(event.accepted_at) as last_received_at')
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                $row->facility_id => Carbon::parse($row->last_received_at, 'UTC')->toISOString(),
            ]);

        $facilities = $organization->facilities()
            ->when($facilityScope !== null, fn ($query) => $query->whereKey($facilityScope))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->flatMap(function ($facility) use ($financial, $features, $lastBusinessSync): array {
            $currencies = $financial->filter(fn (object $row): bool => $row->facility_id === $facility->id);
            if ($currencies->isEmpty()) {
                return [[
                    'facility_id' => $facility->id, 'facility_name' => $facility->name,
                    'currency' => null,
                    'billed_revenue' => $features['billing'] ? '0.00' : null,
                    'other_revenue' => $features['finance'] ? '0.00' : null,
                    'collections' => $features['billing'] ? '0.00' : null,
                    'expenses_recorded' => $features['finance'] ? '0.00' : null,
                    'expenses_paid' => $features['finance'] ? '0.00' : null,
                    'stock_purchases' => $features['pharmacy'] ? '0.00' : null,
                    'stock_purchase_payments' => $features['finance'] ? '0.00' : null,
                    'cost_of_goods_sold' => $features['pharmacy'] ? '0.00' : null,
                    'gross_profit' => $features['gross_profit'] ? '0.00' : null,
                    'operating_profit' => $features['gross_profit'] ? '0.00' : null,
                    'cash_flow' => $features['cash_flow'] ? '0.00' : null,
                    'currency_unavailable' => true,
                    'last_business_sync_at' => $lastBusinessSync->get($facility->id),
                ]];
            }

            return $currencies->map(function (object $row) use ($facility, $features, $lastBusinessSync): array {
                return [
                    'facility_id' => $facility->id,
                    'facility_name' => $facility->name,
                    'currency' => $row->currency,
                    'billed_revenue' => $features['billing'] ? (string) $row->billed_revenue : null,
                    'other_revenue' => $features['finance'] ? (string) $row->other_revenue : null,
                    'collections' => $features['billing'] ? (string) $row->collections : null,
                    'expenses_recorded' => $features['finance'] ? (string) $row->expenses_recorded : null,
                    'expenses_paid' => $features['finance'] ? (string) $row->expenses_paid : null,
                    'stock_purchases' => $features['pharmacy'] ? (string) $row->stock_purchases : null,
                    'stock_purchase_payments' => $features['finance'] ? (string) $row->stock_purchase_payments : null,
                    'cost_of_goods_sold' => $features['pharmacy'] ? (string) $row->cost_of_goods_sold : null,
                    'gross_profit' => $features['gross_profit'] ? (string) $row->gross_profit : null,
                    'operating_profit' => $features['gross_profit'] ? (string) $row->operating_profit : null,
                    'cash_flow' => $features['cash_flow'] ? (string) $row->cash_flow : null,
                    'currency_unavailable' => false,
                    'last_business_sync_at' => $lastBusinessSync->get($facility->id),
                ];
            })->all();
        })->values();

        $expiry = $features['pharmacy'] ? DB::table('pharmacy_expiry_alerts')
            ->where('organization_id', $organization->id)
            ->when($facilityScope !== null, fn ($query) => $query->where('facility_id', $facilityScope))
            ->where('active', true)
            ->select('facility_id')
            ->selectRaw('SUM(CASE WHEN expiry_date < ? THEN 1 ELSE 0 END) as expired', [now()->toDateString()])
            ->selectRaw('SUM(CASE WHEN expiry_date >= ? AND expiry_date <= ? THEN 1 ELSE 0 END) as expiring_30_days', [now()->toDateString(), now()->addDays(30)->toDateString()])
            ->selectRaw('SUM(CASE WHEN expiry_date > ? AND expiry_date <= ? THEN 1 ELSE 0 END) as expiring_31_to_60_days', [now()->addDays(30)->toDateString(), now()->addDays(60)->toDateString()])
            ->groupBy('facility_id')
            ->get()
            ->keyBy('facility_id') : collect();

        $alerts = $features['pharmacy'] ? DB::table('pharmacy_expiry_alerts')
            ->where('pharmacy_expiry_alerts.organization_id', $organization->id)
            ->when($facilityScope !== null, fn ($query) => $query->where('pharmacy_expiry_alerts.facility_id', $facilityScope))
            ->where('active', true)
            ->whereDate('expiry_date', '<=', now()->addDays(90)->toDateString())
            ->join('facilities', 'facilities.id', '=', 'pharmacy_expiry_alerts.facility_id')
            ->orderBy('expiry_date')
            ->get([
                'facilities.name as facility_name', 'medicine_name', 'batch_number',
                'quantity_remaining', 'expiry_date',
            ]) : collect();

        $expenses = $features['finance'] ? DB::table('pharmacy_financial_records')
            ->where('pharmacy_financial_records.organization_id', $organization->id)
            ->when($facilityScope !== null, fn ($query) => $query->where('pharmacy_financial_records.facility_id', $facilityScope))
            ->where('record_type', 'expense_recorded')
            ->whereNull('deleted_at')
            ->whereBetween('business_date', [$from, $to])
            ->join('facilities', 'facilities.id', '=', 'pharmacy_financial_records.facility_id')
            ->orderByDesc('business_date')
            ->limit(500)
            ->get([
                'facilities.name as facility_name', 'business_date', 'currency', 'amount',
                'category', 'department', 'status',
            ]) : collect();

        return response()->json(['data' => [
            'from' => $from,
            'to' => $to,
            'features' => $features,
            'facilities' => $facilities,
            'expiry_counts' => $expiry,
            'expiry_alerts' => $alerts,
            'expenses' => $expenses,
            'expenses_truncated' => $expenses->count() === 500,
        ]])->header('Cache-Control', 'no-store, private');
    }
}
