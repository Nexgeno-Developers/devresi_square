<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\RepairIssue;
use App\Services\Saas\PortalAccessService;
use App\Models\User;
use App\Support\AccountMembership;
use App\Support\WorkspaceAccess;

class RepairIssuePolicy
{
    public function viewAny(User $user): bool
    {
        return WorkspaceAccess::canManageCurrentWorkspace($user)
            || AccountMembership::isTenant(current_account_membership($user)?->member_type);
    }

    public function view(User $user, RepairIssue $repairIssue): bool
    {
        if (! WorkspaceAccess::belongsToCurrentAccount($repairIssue)) {
            return false;
        }

        if (WorkspaceAccess::canManageCurrentWorkspace($user)) {
            return true;
        }

        return (int) $repairIssue->tenant_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Changing a repair also covers sending it to contractors, awarding quotes, approving extra work,
     * signing jobs off and paying contractor invoices. Portal users (co-owners, contacts, property
     * managers) count as workspace managers on a landlord account, so they also need edit access
     * to the repair's property: a view-only invite must never commit the landlord to contractor work.
     */
    public function update(User $user, RepairIssue $repairIssue): bool
    {
        if (! WorkspaceAccess::canManageCurrentWorkspace($user) || ! WorkspaceAccess::belongsToCurrentAccount($repairIssue)) {
            return false;
        }

        if ($user->isSuperAdmin() || ! WorkspaceAccess::isPortalUser($user)) {
            return true;
        }

        $property = Property::query()->find($repairIssue->property_id);

        return $property !== null && app(PortalAccessService::class)->canAccessProperty($user, $property, 'edit');
    }

    public function delete(User $user, RepairIssue $repairIssue): bool
    {
        return $this->update($user, $repairIssue);
    }
}
