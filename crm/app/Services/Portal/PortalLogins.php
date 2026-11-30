<?php

namespace App\Services\Portal;

use App\Models\Customer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;

/**
 * How many portal logins a customer may have (Settings > Customer portal, default 5). Each person at the customer gets
 * their own login and all of them see the same records. Only active logins take a place, so deactivating one frees it.
 */
class PortalLogins
{
    public static function max(): int
    {
        return max(1, (int) Setting::get('portal.max_logins', 5));
    }

    public static function used(Customer $customer): int
    {
        return User::where('customer_id', $customer->id)->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('slug', Role::CUSTOMER))->count();
    }

    public static function hasRoom(Customer $customer): bool
    {
        return self::used($customer) < self::max();
    }

    /** The message shown when a customer has no place left. */
    public static function fullMessage(Customer $customer): string
    {
        return "{$customer->name} already has " . self::max() . ' active portal logins, the most allowed. Deactivate one first, or raise the limit in Settings > Customer portal.';
    }
}
