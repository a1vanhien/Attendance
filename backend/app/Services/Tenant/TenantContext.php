<?php

namespace App\Services\Tenant;

use App\Models\Organization;

/**
 * Holder của tổ chức hiện tại trong phạm vi một request / job.
 *
 * Được thiết lập bởi EnsureTenantContext middleware và bởi các service
 * nền tảng khi cần thao tác trên một tổ chức cụ thể.
 */
class TenantContext
{
    protected ?Organization $organization = null;

    protected bool $resolved = false;

    public function set(Organization $organization): void
    {
        $this->organization = $organization;
        $this->resolved = true;
    }

    public function forget(): void
    {
        $this->organization = null;
        $this->resolved = false;
    }

    public function organization(): ?Organization
    {
        return $this->organization;
    }

    public function id(): ?int
    {
        return $this->organization?->getKey();
    }

    public function slug(): ?string
    {
        return $this->organization?->slug;
    }

    public function isResolved(): bool
    {
        return $this->resolved;
    }

    public function isActive(): bool
    {
        return $this->organization?->status === 'active';
    }
}
