<?php

namespace App\Services;

use App\Models\User;
use App\Support\RoleHelpers;

final class WorkspaceAccess
{
    public const TYPES = WorkspaceDashboardData::TYPES;

    public function __construct(private SettingsService $settings) {}

    public function locked(): array
    {
        $configured = $this->settings->get('portal_access', 'locked_workspaces', []);

        return array_values(array_intersect(self::TYPES, (array) $configured));
    }

    public function restricted(?User $user): array
    {
        return RoleHelpers::userIsSuperAdmin($user) ? [] : $this->locked();
    }

    public function visible(?User $user): array
    {
        return array_values(array_diff(self::TYPES, $this->restricted($user)));
    }

    public function ensure(?User $user, string $workspace): void
    {
        abort_if(
            in_array($workspace, $this->restricted($user), true),
            403,
            'This workspace is locked. Only superadmins can access it.'
        );
    }
}
