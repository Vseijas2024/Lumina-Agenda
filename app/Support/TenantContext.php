<?php

namespace App\Support;

use App\Models\Tenant;

class TenantContext
{
    protected static ?Tenant $currentTenant = null;

    public static function set(?Tenant $tenant): void
    {
        static::$currentTenant = $tenant;
    }

    public static function get(): ?Tenant
    {
        return static::$currentTenant;
    }

    public static function id(): ?int
    {
        return static::$currentTenant?->id;
    }
}