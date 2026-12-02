<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BusinessInsightsController
{
    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        OrganizationAccess::requirePermission($request->user(), $organization, 'business_data.view');
        abort_unless($organization->businessDomains()->where('slug', 'pharmacy')->exists(), 404);

        $validated = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
        ]);
        $to = $validated['to'] ?? now()->toDateString();
        $from = $validated['from'] ?? now()->subDays(29)->toDateString();
        abort_if($from > $to, 422, 'The start date must be on or before the end date.');

        $financial = DB::table('pharmacy_financial_records')
            ->where('organization_id', $organization->id)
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

        $facilities = $organization->facilities()->orderBy('name')->get(['id', 'name'])->map(function ($facility) use ($financial): array {
            $currencies = $financial->filter(fn (object $row): bool => $row->facility_id === $facility->id);
            if ($currencies->isEmpty()) {
                return [
                    'facility_id' => $facility->id, 'facility_name' => $facility->name,
                    'currency' => null, 'billed_revenue' => '0.00', 'other_revenue' => '0.00', 'collections' => '0.00',
                    'expenses_recorded' => '0.00', 'expenses_paid' => '0.00', 'stock_purchases' => '0.00',
                    'stock_purchase_payments' => '0.00', 'cost_of_goods_sold' => '0.00',
                    'gross_profit' => '0.00', 'operating_profit' => '0.00', 'cash_flow' => '0.00',
                    'currency_unavailable' => true,
                ];
            }

            return $currencies->map(function (object $row) use ($facility): array {
                return [
                    'facility_id' => $facility->id,
                    'facility_name' => $facility->name,
                    'currency' => $row->currency,
                    'billed_revenue' => (string) $row->billed_revenue,
                    'other_revenue' => (string) $row->other_revenue,
                    'collections' => (string) $row->collections,
                    'expenses_recorded' => (string) $row->expenses_recorded,
                    'expenses_paid' => (string) $row->expenses_paid,
                    'stock_purchases' => (string) $row->stock_purchases,
                    'stock_purchase_payments' => (string) $row->stock_purchase_payments,
                    'cost_of_goods_sold' => (string) $row->cost_of_goods_sold,
                    'gross_profit' => (string) $row->gross_profit,
                    'operating_profit' => (string) $row->operating_profit,
                    'cash_flow' => (string) $row->cash_flow,
                    'currency_unavailable' => false,
                ];
            })->values()->all();
        })->flatten(1)->values();

        $expiry = DB::table('pharmacy_expiry_alerts')
            ->where('organization_id', $organization->id)
            ->where('active', true)
            ->select('facility_id')
            ->selectRaw('SUM(CASE WHEN expiry_date < ? THEN 1 ELSE 0 END) as expired', [now()->toDateString()])
            ->selectRaw('SUM(CASE WHEN expiry_date >= ? AND expiry_date <= ? THEN 1 ELSE 0 END) as expiring_30_days', [now()->toDateString(), now()->addDays(30)->toDateString()])
            ->selectRaw('SUM(CASE WHEN expiry_date > ? AND expiry_date <= ? THEN 1 ELSE 0 END) as expiring_31_to_60_days', [now()->addDays(30)->toDateString(), now()->addDays(60)->toDateString()])
            ->groupBy('facility_id')
            ->get()
            ->keyBy('facility_id');

        $alerts = DB::table('pharmacy_expiry_alerts')
            ->where('organization_id', $organization->id)
            ->where('active', true)
            ->whereDate('expiry_date', '<=', now()->addDays(90)->toDateString())
            ->join('facilities', 'facilities.id', '=', 'pharmacy_expiry_alerts.facility_id')
            ->orderBy('expiry_date')
            ->get([
                'facilities.name as facility_name', 'medicine_name', 'batch_number',
                'quantity_remaining', 'expiry_date',
            ]);

        $expenses = DB::table('pharmacy_financial_records')
            ->where('organization_id', $organization->id)
            ->where('record_type', 'expense_recorded')
            ->whereNull('deleted_at')
            ->whereBetween('business_date', [$from, $to])
            ->join('facilities', 'facilities.id', '=', 'pharmacy_financial_records.facility_id')
            ->orderByDesc('business_date')
            ->limit(500)
            ->get([
                'facilities.name as facility_name', 'business_date', 'currency', 'amount',
                'category', 'department', 'status',
            ]);

        return response()->json(['data' => [
            'from' => $from,
            'to' => $to,
            'facilities' => $facilities,
            'expiry_counts' => $expiry,
            'expiry_alerts' => $alerts,
            'expenses' => $expenses,
            'expenses_truncated' => $expenses->count() === 500,
        ]])->header('Cache-Control', 'no-store, private');
    }
}
