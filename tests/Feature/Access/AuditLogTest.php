<?php

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Livewire\Admin\AuditLogs\Index;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

function logEntry(array $attributes): AuditLog
{
    $log = AuditLog::query()->create(Arr::except($attributes, 'created_at') + ['action' => 'order.status_changed']);
    if (isset($attributes['created_at'])) {
        $log->forceFill(['created_at' => $attributes['created_at']])->save();
    }

    return $log;
}

it('shows the IP, target and a short detail', function () {
    $who = staff(Role::Sales, ['name' => 'Sumaiya Akter']);
    logEntry(['user_id' => $who->id, 'ip' => '103.12.4.9', 'auditable_type' => 'App\\Domain\\Orders\\Models\\Order', 'auditable_id' => 10482,
        'old_values' => ['status' => 'pending'], 'new_values' => ['status' => 'confirmed']]);

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)
        ->assertSee('Sumaiya Akter')
        ->assertSee('Changed order status')
        ->assertSee('Order #10482')
        ->assertSee('status: pending → confirmed')
        ->assertSee('103.12.4.9');
});

it('filters by user, action and date', function () {
    $a = staff(Role::Sales, ['name' => 'Alpha Person']);
    $b = staff(Role::Sales, ['name' => 'Beta Person']);
    logEntry(['user_id' => $a->id, 'action' => 'order.edited', 'ip' => '10.0.0.1']);
    logEntry(['user_id' => $b->id, 'action' => 'coupon.toggled', 'ip' => '10.0.0.2']);
    logEntry(['user_id' => $b->id, 'action' => 'order.edited', 'ip' => '10.0.0.3', 'created_at' => now()->subDays(20)]);

    $c = Livewire::actingAs(staff(Role::Admin))->test(Index::class);

    $c->set('user', (string) $a->id)->assertSee('10.0.0.1')->assertDontSee('10.0.0.2')->assertDontSee('10.0.0.3');
    $c->set('user', '')->set('action', 'coupon.toggled')->assertSee('10.0.0.2')->assertDontSee('10.0.0.1');
    $c->set('action', '')->set('range', '7')->assertSee('10.0.0.1')->assertDontSee('10.0.0.3');
    $c->set('range', 'custom')->set('from', now()->subDays(25)->toDateString())->set('to', now()->subDays(15)->toDateString())
        ->assertSee('10.0.0.3')->assertDontSee('10.0.0.1');
    $c->set('range', 'all')->set('search', 'Beta')->assertSee('10.0.0.2')->assertDontSee('10.0.0.1');
});

it('exports the log as CSV and records the export', function () {
    $admin = staff(Role::Admin);
    logEntry(['user_id' => $admin->id, 'ip' => '10.9.9.9', 'new_values' => ['note' => '=HYPERLINK("x")']]);

    $response = Livewire::actingAs($admin)->test(Index::class)->call('export');
    $response->assertFileDownloaded();

    $this->assertDatabaseHas('audit_logs', ['action' => 'audit_log.exported', 'user_id' => $admin->id]);
});

it('streams safe CSV cells', function () {
    $admin = staff(Role::Admin);
    logEntry(['user_id' => $admin->id, 'action' => '=cmd|calc', 'ip' => '10.9.9.9']);
    $this->actingAs($admin);

    $csv = (function () {
        ob_start();
        app(Index::class)->export(app(AuditLogger::class))->sendContent();

        return ob_get_clean();
    })();

    expect($csv)->toContain("'=cmd|calc")->toContain('10.9.9.9');
});

it('refuses the export without the export permission', function () {
    $role = RoleModel::create(['name' => 'auditor', 'guard_name' => 'web']);
    $role->givePermissionTo(P::ViewAuditLog->value);
    $auditor = tap(staff())->assignRole('auditor');

    Livewire::actingAs($auditor)->test(Index::class)
        ->assertDontSee('Export CSV')
        ->call('export')
        ->assertForbidden();

    $this->assertDatabaseMissing('audit_logs', ['action' => 'audit_log.exported']);
});

it('describes actions in plain words', function () {
    expect(AuditLog::describe('order.status_changed'))->toBe('Changed order status')
        ->and(AuditLog::describe('settings.sms_updated'))->toBe('Settings sms updated');
});
