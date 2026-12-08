<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('profile', '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::profile');
$routes->post('profile', '\\AreskiPeniche\\InterShield\\Controllers\\ShieldAdmin::saveProfile', ['filter' => 'csrf']);

$routes->group('admin/shield', ['namespace' => 'AreskiPeniche\\InterShield\\Controllers'], static function (RouteCollection $routes): void {
    $routes->get('/', 'ShieldAdmin::index');
    $routes->get('users', 'ShieldAdmin::users');
    $routes->get('users/new', 'ShieldAdmin::editUser');
    $routes->get('users/(:num)', 'ShieldAdmin::editUser/$1');
    $routes->post('users/save', 'ShieldAdmin::saveUser', ['filter' => 'csrf']);
    $routes->post('users/delete/(:num)', 'ShieldAdmin::deleteUser/$1', ['filter' => 'csrf']);
    $routes->post('users/toggle/(:num)', 'ShieldAdmin::toggleUser/$1', ['filter' => 'csrf']);
    $routes->get('access', 'ShieldAdmin::access');
    $routes->post('access/groups', 'ShieldAdmin::saveGroups', ['filter' => 'csrf']);
});
