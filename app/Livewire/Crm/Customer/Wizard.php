<?php

namespace App\Livewire\Crm\Customer;

use App\Livewire\ResellerPortal\Customer\Wizard as BaseWizard;

/**
 * Wizard Pendaftaran Pelanggan (Portal Admin).
 *
 * SSOT logika & tampilan tetap di ResellerPortal\Customer\Wizard; kelas ini
 * hanya menyesuaikan konteks portal: route keluar, menu aktif, breadcrumb,
 * serta pemilihan kepemilikan (Reseller / Sales / Branch).
 */
class Wizard extends BaseWizard
{
    public string $exitRoute = 'crm.customers.index';
    public bool $showOwnershipFields = true;

    public function mount(): void
    {
        parent::mount();

        // Field kepemilikan (Reseller/Sales/Branch) hanya untuk peran pengelola.
        $user = auth()->user();
        $this->showOwnershipFields = (bool) $user
            && ($user->isSuperAdmin() || $user->hasRole(['administrator', 'manager']));

        $this->activeModule = 'crm';
        $this->activePage = 'customers';
        $this->breadcrumbs = [
            ['label' => 'Data Pelanggan', 'url' => route('crm.customers.index')],
            ['label' => 'Wizard Pelanggan Baru'],
        ];
    }
}
