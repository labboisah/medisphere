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

        $grant = $this->grant($organization, 'facility_management');
        if ($grant !== null) {
            return ($grant['enabled'] ?? false) === true;
        }

        return ($this->grant($organization, 'max_facilities')['enabled'] ?? false) === true;
    }

    public function facilityLimit(Organization $organization): ?int
    {
        return $this->limit($this->grant($organization, 'max_facilities'));
    }

    public function serverLimit(Organization $organization): ?int
    {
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
}
