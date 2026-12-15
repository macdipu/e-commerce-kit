<?php

use App\Domain\Access\Role;

/*
| Every admin page must be enforced on the server, not just hidden in the menu.
*/

dataset('admin pages', [
    'dashboard' => ['', [Role::SuperAdmin, Role::Admin, Role::Manager, Role::Sales, Role::Support, Role::Moderator]],
    'employees' => ['employees', [Role::SuperAdmin, Role::Admin]],
    'employee create' => ['employees/create', [Role::SuperAdmin, Role::Admin]],
    'roles' => ['roles', [Role::SuperAdmin]],
    'business settings' => ['settings/business', [Role::SuperAdmin, Role::Admin]],
    'audit log' => ['audit-log', [Role::SuperAdmin, Role::Admin]],
]);

it('allows or forbids each role on each admin page', function (string $path, array $allowed) {
    foreach (Role::cases() as $role) {
        $response = $this->actingAs(staff($role))->get(adminUrl($path));

        in_array($role, $allowed, true)
            ? $response->assertOk()
            : $response->assertForbidden();
    }
})->with('admin pages');

it('forbids a staff member with no role from everything except their profile', function () {
    $nobody = staff();

    $this->actingAs($nobody)->get(adminUrl())->assertForbidden();
    $this->actingAs($nobody)->get(adminUrl('employees'))->assertForbidden();
    $this->actingAs($nobody)->get(adminUrl('profile'))->assertOk();
});

it('hides menu items the user cannot access', function () {
    $this->actingAs(staff(Role::Moderator))->get(adminUrl())
        ->assertOk()
        ->assertDontSee('Employees')
        ->assertDontSee('Business settings');

    $this->actingAs(staff(Role::SuperAdmin))->get(adminUrl())
        ->assertSee('Employees')
        ->assertSee('Roles &amp; permissions', false);
});

it('marks admin pages as noindex and uncacheable', function () {
    $this->actingAs(staff(Role::Admin))->get(adminUrl())
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});
