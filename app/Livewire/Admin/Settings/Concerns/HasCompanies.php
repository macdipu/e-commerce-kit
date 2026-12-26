<?php

namespace App\Livewire\Admin\Settings\Concerns;

use App\Domain\Messaging\SendingCompanies;

/** "Which company?" on Settings → SMS and Settings → Email: fills in the form and shows the steps. Used with HasAccountList. */
trait HasCompanies
{
    /** Key in SendingCompanies, "custom", or empty while nothing is chosen for a new account. */
    public string $company = '';

    /** @return array<string, array<string, mixed>> */
    abstract private function companies(): array;

    /** Empties the technical boxes and typed secrets. */
    abstract private function clearAccount(): void;

    /** Nothing is saved here, and limits stay as they are. A typed key is cleared, so it cannot end up at another company. */
    public function updatedCompany(): void
    {
        $this->authorize($this->listPermission()->value);
        $company = $this->companies()[$this->company] ?? null;
        $this->resetValidation();
        if ($company === null) {
            $this->company = $this->company === '' ? '' : SendingCompanies::CUSTOM;
            if ($this->accounts()->find($this->editing) === null) {
                $this->clearAccount();
            }

            return;
        }
        $this->clearAccount();
        foreach ($company['fill'] as $box => $value) {
            $this->{$box} = $value;
        }
    }

    private function companyOfForm(): string
    {
        return SendingCompanies::byHost($this->companies(), $this->accountHost());
    }

    /** Website name of the account on the page, as typed. */
    abstract private function accountHost(): string;
}
