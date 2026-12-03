<?php

namespace App\Support;

use App\Models\Organization;

final class OrganizationBusinessEntitlements
{
    private const MODULES = ['pharmacy', 'billing', 'finance', 'synchronization'];

    /**
     * @return array{enabled: bool, pharmacy: bool, billing: bool, finance: bool, synchronization: bool, gross_profit: bool, cash_flow: bool}
     */
    public function features(Organization $organization): array
    {
        $modules = [];
        foreach (self::MODULES as $module) {
            $modules[$module] = $this->moduleEnabled($organization, $module);
        }

        return [
            ...$modules,
            'enabled' => $modules['pharmacy'] && $modules['synchronization'],
            'gross_profit' => $modules['pharmacy'] && $modules['billing'] && $modules['finance'],
            'cash_flow' => $modules['billing'] && $modules['finance'],
        ];
    }

    public function moduleEnabled(Organization $organization, string $module): bool
    {
        if (! in_array($module, self::MODULES, true)) {
            return false;
        }

        $link = $organization->kernelBridgeAccountLink;
        if ($link === null
            || $link->status !== 'approved'
            || strtoupper((string) $link->product_code) !== strtoupper((string) config('kernelbridge.product_code', 'MEDISPHERE'))) {
            return false;
        }

        $key = 'medisphere.module.'.$module;
        $framework = $link->entitlement_framework;
        if (is_array($framework)) {
            $grant = $framework['grants'][$key] ?? null;

            return is_array($grant)
                && ($grant['type'] ?? null) === 'capability'
                && ($grant['enabled'] ?? null) === true;
        }

        $entitlements = $link->entitlements;
        if (! is_array($entitlements)) {
            return false;
        }

        foreach (['medisphere.module.'.$module, 'mediflow.module.'.$module, $module] as $legacyKey) {
            foreach ($entitlements as $entitlement) {
                if (is_array($entitlement)
                    && ($entitlement['key'] ?? null) === $legacyKey
                    && ($entitlement['enabled'] ?? null) === true) {
                    return true;
                }
            }
        }

        return false;
    }
}
