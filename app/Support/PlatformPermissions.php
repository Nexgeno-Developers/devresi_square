<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;

/**
 * Permissions that act on the whole platform rather than one account: roles are shared by every account,
 * registrations and settings are Resisquare's, and the accounting module has no account scope yet.
 * Only a Super Admin may hand them out, through a designation or a staff member's own permissions.
 */
final class PlatformPermissions
{
    public const NAMES = [
        'add staff role',
        'edit staff role',
        'delete staff role',
        'view staff roles',
        'manage roles & permissions',
        'manage registrations',
        'manage_email_templates',
        'access settings',
        'transfer company owner',
        'close accounting periods',
        'manage gl accounts',
        'manage gl journals',
        'manage bank reconciliation',
        'manage fixed assets',
        'manage receipts',
        'view accounting reports',
    ];

    /**
     * Refuses (403) when someone other than a Super Admin tries to grant a platform permission.
     *
     * @param  array<int, int|string>  $permissionIds
     */
    public static function assertGrantable(array $permissionIds): void
    {
        $user = auth()->user();
        if (! $permissionIds || ($user && $user->isSuperAdmin())) {
            return;
        }

        $platform = Permission::query()
            ->whereIn('id', array_map('intval', $permissionIds))
            ->whereIn('name', self::NAMES)
            ->exists();

        abort_if($platform, 403, 'That permission can only be given by Resisquare.');
    }
}
