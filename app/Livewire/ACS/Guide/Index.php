<?php

namespace App\Livewire\ACS\Guide;

use App\Livewire\ACS\BaseACSComponent;
use Livewire\Attributes\Url;

class Index extends BaseACSComponent
{
    #[Url]
    public string $activeTab = 'umum'; // umum, device, wan, paramconfig, faq

    public function mount()
    {
        parent::mount();

        $this->activeModule = 'acs';
        $this->activePage = 'guide';
        $this->breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'ACS', 'url' => route($this->isNocLayout ? 'noc.acs.dashboard' : 'acs.dashboard')],
            ['label' => 'Panduan Penggunaan'],
        ];
    }

    public function setTab(string $tab): void
    {
        $allowed = ['umum', 'device', 'wan', 'paramconfig', 'faq'];
        $this->activeTab = in_array($tab, $allowed, true) ? $tab : 'umum';
    }

    public function render()
    {
        return view('livewire.acs.guide.index', [
            'activeTab' => $this->activeTab,
        ]);
    }
}
