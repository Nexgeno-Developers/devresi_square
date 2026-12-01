<?php

namespace App\Http\Middleware;

use App\Models\Property;
use App\Models\Tenancy;
use App\Services\Saas\PortalAccessService;
use App\Support\AccountMembership;
use App\Support\AccountType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictTenancyManagement
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $membership = current_account_membership($user);

        if (
            $user->hasAnyRole(['Tenant', 'Contractor'])
            || ($membership && AccountMembership::isTenant($membership->member_type))
            || ($membership && $membership->member_type === AccountMembership::CONTRACTOR)
        ) {
            abort(403, 'You cannot manage tenancies.');
        }

        // Portal users (co-owners, contacts, property managers) may only change tenancies on properties
        // they were given edit access to. A view-only invite must never alter rent, notices or the let.
        if (! $request->isMethodSafe() && $this->isPortalUser($user)) {
            $property = $this->targetProperty($request);

            abort_unless(
                $property && app(PortalAccessService::class)->canAccessProperty($user, $property, 'edit'),
                403,
                'You have view-only access to this property.'
            );
        }

        if (is_landlord_plan_user($user) || $this->landlordWorkspaceMember($membership)) {
            return $next($request);
        }

        $staffRoles = [
            'Owner',
            'Property Manager',
            'Estate Agent',
            'Agent',
            'Staff',
            'Test',
        ];

        if ($user->hasAnyRole($staffRoles)) {
            return $next($request);
        }

        abort(403, 'You cannot manage tenancies.');
    }

    private function isPortalUser($user): bool
    {
        $accountId = current_account_id();

        return $accountId && app(PortalAccessService::class)->isPortalUser($user, $accountId);
    }

    /** The property a tenancy change applies to: from the tenancy in the URL, or the form's property_id. */
    private function targetProperty(Request $request): ?Property
    {
        $tenancy = $request->route('tenancy') ?? $request->route('id');
        if ($tenancy !== null) {
            $tenancy = $tenancy instanceof Tenancy ? $tenancy : Tenancy::query()->find((int) $tenancy);

            return $tenancy?->property;
        }

        return $request->filled('property_id') ? Property::query()->find((int) $request->input('property_id')) : null;
    }

    private function landlordWorkspaceMember($membership): bool
    {
        $account = function_exists('current_account') ? current_account() : null;

        if (! $account || ! $membership || ! AccountType::isLandlord($account->account_type)) {
            return false;
        }

        return in_array($membership->member_type, [
            AccountMembership::STAFF,
            AccountMembership::PROPERTY_MANAGER,
            AccountMembership::LANDLORD_CONTACT,
            AccountMembership::CONTACT,
            AccountMembership::OWNER_CONTACT,
        ], true);
    }
}
