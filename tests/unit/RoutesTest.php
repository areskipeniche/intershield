<?php

declare(strict_types=1);

namespace Tests\Unit;

use CodeIgniter\Router\RouteCollection;
use CodeIgniter\Test\CIUnitTestCase;

final class RoutesTest extends CIUnitTestCase
{
    public function testPackageRegistersItsProfileAndShieldAdminRoutes(): void
    {
        $routes = new RouteCollection(service('locator'), config('Modules'), config('Routing'));
        require ROOTPATH . 'src/Config/Routes.php';

        $handlers = [
            ...array_values($routes->getRoutes('GET')),
            ...array_values($routes->getRoutes('POST')),
        ];

        foreach ([
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::profile',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::saveProfile',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::index',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::users',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::editUser',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::editUser/$1',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::userActivity/$1',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::sendAccessLink/$1',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::exportUsers',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::importUsers',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::bulkUsers',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::saveUser',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::deleteUser/$1',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::toggleUser/$1',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::access',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::saveGroup',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::deleteGroup/$1',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::savePermission',
            '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::deletePermission/$1',
        ] as $handler) {
            self::assertContains($handler, $handlers);
        }

        $postOptions = $routes->getRoutesOptions(null, 'POST');
        foreach ([
            'profile',
            'admin/shield/users/save',
            'admin/shield/users/delete/([0-9]+)',
            'admin/shield/users/toggle/([0-9]+)',
            'admin/shield/users/([0-9]+)/access-link',
            'admin/shield/users/import',
            'admin/shield/users/bulk',
            'admin/shield/access/groups/save',
            'admin/shield/access/groups/delete/([^/]+)',
            'admin/shield/access/permissions/save',
            'admin/shield/access/permissions/delete/([^/]+)',
        ] as $path) {
            self::assertContains('csrf', (array) ($postOptions[$path]['filter'] ?? []), $path . ' must require CSRF protection.');
        }
    }

    public function testRegistrarEnablesInterShieldAuditActions(): void
    {
        $actions = config('AuditLog')->enabledActions;
        foreach ([
            'intershield.group_saved',
            'intershield.group_deleted',
            'intershield.permission_saved',
            'intershield.permission_deleted',
        ] as $action) {
            self::assertContains($action, $actions);
        }
    }
}
