<?php

use App\Domain\Access\Role;
use App\Models\User;
use Database\Seeders\DemoSeeder;

it('shows the admin login page', function () {
    $this->get(adminUrl('login'))->assertOk()->assertSee('Sign in to admin');
});

it('redirects guests from the admin panel to the login page', function () {
    $this->get(adminUrl())->assertRedirect(route('login'));
});

it('signs in an active staff member and records the login', function () {
    $user = staff(Role::Admin, ['email' => 'owner@example.com']);

    $this->post(adminUrl('login'), ['email' => 'OWNER@example.com', 'password' => 'password'])
        ->assertRedirect(adminUrl());

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('rejects a wrong password', function () {
    staff(Role::Admin, ['email' => 'owner@example.com']);

    $this->post(adminUrl('login'), ['email' => 'owner@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('rejects deactivated accounts', function () {
    $user = User::factory()->inactive()->create(['email' => 'gone@example.com']);
    $user->assignRole(Role::Admin->value);

    $this->post(adminUrl('login'), ['email' => 'gone@example.com', 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('signs out a staff member who is deactivated while logged in', function () {
    $user = staff(Role::Admin);
    $this->actingAs($user)->get(adminUrl())->assertOk();

    $user->forceFill(['is_active' => false])->save();

    $this->actingAs($user->fresh())->get(adminUrl())->assertRedirect(route('login'));
    $this->assertGuest();
});

it('throttles repeated failed logins', function () {
    staff(Role::Admin, ['email' => 'owner@example.com']);

    foreach (range(1, 5) as $i) {
        $this->post(adminUrl('login'), ['email' => 'owner@example.com', 'password' => 'wrong']);
    }

    $this->post(adminUrl('login'), ['email' => 'owner@example.com', 'password' => 'password'])
        ->assertStatus(429);
    $this->assertGuest();
});

it('blocks demo staff accounts in production mode', function () {
    config(['hellosquare.mode' => 'production']);
    $demo = staff(Role::SuperAdmin, ['email' => 'super-admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);

    $this->post(adminUrl('login'), ['email' => $demo->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('has no public registration route', function () {
    $this->get('/register')->assertNotFound();
    $this->get(adminUrl('register'))->assertNotFound();
});
