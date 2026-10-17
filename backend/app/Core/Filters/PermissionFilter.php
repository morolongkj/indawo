<?php

namespace App\Core\Filters;

use App\Core\Exceptions\ForbiddenException;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Requires at least one of the listed permissions.
 *
 *   'filter' => 'permission:branch.create'
 *   'filter' => 'permission:user.view,role.view'   (any of)
 */
final class PermissionFilter extends ApiFilter
{
    protected function check(RequestInterface $request, ?array $arguments): void
    {
        $required = $arguments ?? [];
        if ($required === [] || ! service('permissionService')->hasAny($required)) {
            throw new ForbiddenException('You do not have permission to perform this action.', [
                'permission' => implode('|', $required),
            ], 'PERMISSION_DENIED');
        }
    }
}
