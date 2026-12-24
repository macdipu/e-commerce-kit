<?php

namespace App\Livewire\Admin\Settings\Concerns;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Messaging\AccountList;

/**
 * The list on Settings → SMS and Settings → Email: add, move, switch and delete accounts. These buttons work at once; the
 * fields of the chosen account are saved by the page's own save(). Shown by <x-admin.account-list>.
 */
trait HasAccountList
{
    /** Id of the account whose fields are shown; empty = a new one. From the browser: an unknown id is a new account too. */
    public string $editing = '';

    /** When one fails, use the next. */
    public bool $fallback = true;

    abstract private function accounts(): AccountList;

    abstract private function listPermission(): P;

    /** @param array<string, mixed> $row empty for a new account */
    abstract private function showAccount(array $row): void;

    private function listChanged(): void {}

    public function edit(string $id = ''): void
    {
        $this->authorize($this->listPermission()->value);
        $row = $this->accounts()->find($id) ?? [];
        $this->editing = (string) ($row['id'] ?? '');
        $this->showAccount($row);
        $this->resetValidation();
    }

    public function move(string $id, int $by): void
    {
        $this->changeList('moved', $id, fn (AccountList $list) => $list->move($id, $by));
    }

    public function toggle(string $id): void
    {
        $this->changeList('switched', $id, fn (AccountList $list) => $list->toggle($id));
    }

    public function remove(string $id): void
    {
        $this->changeList('deleted', $id, fn (AccountList $list) => $list->remove($id));
        if ($this->editing === $id) {
            $this->edit((string) ($this->accounts()->all()[0]['id'] ?? ''));
        }
    }

    /** @param \Closure(AccountList): void $change */
    private function changeList(string $what, string $id, \Closure $change): void
    {
        $this->authorize($this->listPermission()->value);
        $row = $this->accounts()->find($id);
        if (! $row) {
            return;
        }
        $change($this->accounts());
        $this->listChanged();
        app(AuditLogger::class)->log('settings.sending_account_'.$what, null, [], [
            'account' => $row['name'] ?? $row['host'] ?? $id,
            'order' => array_map(fn (array $r) => ($r['name'] ?? $r['host'] ?? $r['id']).($r['on'] ? '' : ' (off)'), $this->accounts()->all()),
        ]);
    }
}
