<?php

namespace App\Support;

use App\Models\Organization;

final class OrganizationFacilityEntitlements
{
    public function isEnabled(Organization $organization): bool
    {
        $link = $organization->kernelBridgeAccountLink;
        if ($link === null || $link->status !== 'approved') {
            return false;
        }

        if ($this->hasFrameworkSnapshot($organization)) {
            $grant = $this->frameworkGrant($organization, 'medisphere.module.branch_management');

            return ($grant['type'] ?? null) === 'capability'
                && ($grant['enabled'] ?? false) === true;
        }

        $grant = $this->grant($organization, 'facility_management');
        if ($grant !== null) {
            return ($grant['enabled'] ?? false) === true;
        }

        return ($this->grant($organization, 'max_facilities')['enabled'] ?? false) === true;
    }

    public function facilityLimit(Organization $organization): ?int
    {
        if ($this->hasFrameworkSnapshot($organization)) {
            return $this->typedLimit($this->frameworkGrant($organization, 'medisphere.limit.max_facilities'));
        }

        return $this->limit($this->grant($organization, 'max_facilities'));
    }

    public function serverLimit(Organization $organization): ?int
    {
        if ($this->hasFrameworkSnapshot($organization)) {
            return $this->typedLimit($this->frameworkGrant($organization, 'medisphere.limit.max_server_installations'));
        }

        return $this->limit(
            $this->grant($organization, 'max_servers')
                ?? $this->grant($organization, 'max_server_installations'),
        );
    }

    public function requireServerCapacity(Organization $organization): void
    {
        $limit = $this->serverLimit($organization);
        if ($limit !== null && $organization->serverInstallations()->where('status', '!=', 'revoked')->count() >= $limit) {
            abort(409, 'The licensed maximum number of servers has been reached.');
        }
    }

    /**
     * @param  array<string, mixed>|null  $grant
     */
    private function limit(?array $grant): ?int
    {
        if ($grant === null) {
            return null;
        }
        if (($grant['enabled'] ?? false) !== true) {
            return 0;
        }

        $limit = $grant['limit'] ?? null;
        if ($limit === null || (is_string($limit) && strtolower(trim($limit)) === 'unlimited')) {
            return null;
        }
        if (is_int($limit) && $limit >= 0) {
            return $limit;
        }
        if (is_string($limit) && ctype_digit(trim($limit))) {
            return (int) trim($limit);
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>|null  $grant
     */
    private function typedLimit(?array $grant): ?int
    {
        if ($grant === null || ($grant['type'] ?? null) !== 'limit') {
            return 0;
        }
        if (($grant['state'] ?? null) === 'unlimited') {
            return null;
        }
        if (($grant['state'] ?? null) !== 'finite') {
            return 0;
        }

        $value = $grant['value'] ?? null;
        if ((is_int($value) && $value >= 0)
            || (is_float($value) && is_finite($value) && $value >= 0)) {
            return (int) floor($value);
        }

        return 0;
    }

    public function requireEnabled(Organization $organization): void
    {
        abort_unless(
            $this->isEnabled($organization),
            403,
            'Facility management is not included in this account entitlement.',
        );
    }

    public function requireCapacity(Organization $organization): void
    {
        $limit = $this->facilityLimit($organization);
        if ($limit !== null && $organization->facilities()->count() >= $limit) {
            abort(409, 'The licensed maximum number of facilities has been reached.');
        }
    }

    /** @return array<string, mixed>|null */
    private function grant(Organization $organization, string $key): ?array
    {
        $entitlements = $organization->kernelBridgeAccountLink?->entitlements;
        if (! is_array($entitlements)) {
            return null;
        }

        foreach ($entitlements as $entitlement) {
            if (is_array($entitlement) && ($entitlement['key'] ?? null) === $key) {
                return $entitlement;
            }
        }

        return null;
    }

    private function hasFrameworkSnapshot(Organization $organization): bool
    {
        return is_array($organization->kernelBridgeAccountLink?->entitlement_framework);
    }

    /** @return array<string, mixed>|null */
    private function frameworkGrant(Organization $organization, string $key): ?array
    {
        $framework = $organization->kernelBridgeAccountLink?->entitlement_framework;
        $grants = is_array($framework) ? ($framework['grants'] ?? null) : null;
        $grant = is_array($grants) ? ($grants[$key] ?? null) : null;

        return is_array($grant) ? $grant : null;
    }
}
