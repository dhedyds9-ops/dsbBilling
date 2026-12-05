<?php

use App\Enums\UserRole;

return [
    /*
    |--------------------------------------------------------------------------
    | System Default Roles (Single Source of Truth)
    |--------------------------------------------------------------------------
    |
    | Role dasar sistem yang TIDAK BOLEH dihapus. Selalu diambil dari
    | App\Enums\UserRole agar tidak terjadi duplikasi definisi (SSOT).
    |
    */
    'system_roles' => UserRole::allValues(),

    /*
    |--------------------------------------------------------------------------
    | Hidden Roles in UI
    |--------------------------------------------------------------------------
    |
    | Role ini tidak boleh dimunculkan atau di-assign sembarangan lewat UI
    | manajemen pengguna.
    */
    'hidden_roles' => [
        'customer'
    ]
];
