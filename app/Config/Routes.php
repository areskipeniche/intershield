<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

service('auth')->routes($routes);

// Shield administration UI. The controller enforces admin.access on every action.
$routes->group('admin/shield', static function ($routes): void {
    $routes->get('/', 'ShieldAdmin::index');
    $routes->get('profile', 'ShieldAdmin::profile');
    $routes->post('profile', 'ShieldAdmin::saveProfile');
    $routes->get('users', 'ShieldAdmin::users');
    $routes->get('users/new', 'ShieldAdmin::editUser');
    $routes->get('users/(:num)', 'ShieldAdmin::editUser/$1');
    $routes->post('users/save', 'ShieldAdmin::saveUser');
    $routes->post('users/delete/(:num)', 'ShieldAdmin::deleteUser/$1');
    $routes->post('users/toggle/(:num)', 'ShieldAdmin::toggleUser/$1');
    $routes->get('access', 'ShieldAdmin::access');
    $routes->post('access/groups', 'ShieldAdmin::saveGroups');
});
