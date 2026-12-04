<?php

namespace App\Traits;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;

/**
 * HasResellerScope â€” Global scope untuk memastikan Reseller HANYA melihat data MILIKNYA.
 *
 * PENGGUNAAN:
 *   Gunakan trait ini pada model yang punya kolom `reseller_id`
 *   (Customer, PPPoEUser, HotspotUser, Voucher, Invoice, Payment, ONU, dll).
 *
 * PRINSIP:
 *  - Administrator: akses SEMUA data (no scope)
 *  - Manager: akses SEMUA data (no scope â€” enforce via BranchScope jika multi-branch)
 *  - Reseller: HANYA data yang reseller_id === auth()->id()
 *  - Customer: HANYA data user_id === auth()->id() (jika model mendukung user_id)
 *
 * TIDAK BOLEH ada bypass scope pada frontend saja. Backend harus enforce.
 */
trait HasResellerScope
{
    public static function bootHasResellerScope()
    {
        // GLOBAL SCOPE: Selalu diterapkan pada query SELECT
        static::addGlobalScope('reseller_isolation', function (Builder $builder) {
            // Bypass hanya untuk proses non-HTTP (Artisan, Queue, Cron).
            if (app()->runningInConsole()) {
                return;
            }

            if (! auth()->check()) {
                // Konteks publik (tanpa sesi). Hanya lintasan publik yang memang
                // membutuhkan pembacaan lintas-tenant yang diizinkan; selain itu DEFAULT-DENY.
                if (request()->is('/')
                    || request()->is('buy-voucher*')
                    || request()->is('api/radius*')
                    || request()->is('api/v1/radius*')
                    || request()->is('api/webhooks*')
                    || request()->is('webhook*')
                    || request()->is('payment*')
                    || request()->is('bayar-tagihan*')
                    || request()->is('guest*')
                    || request()->is('api/v1/hotspot*')
                    || request()->is('api/hotspot*')
                    || request()->is('api/evoucher*')
                    || request()->is('api/checkusername*')
                    || request()->is('api/optimizeusername*')
                ) {
                    return;
                }

                $builder->whereRaw('1=0');
                return;
            }

            // Sesi terautentikasi: TIDAK ADA bypass berbasis URL.
            // Skop ditegakkan murni berdasarkan peran pengguna di bawah.
            $user = auth()->user();

            // Administrator, Manager, and ALL Backoffice Operational Staff: NO reseller isolation scope.
            // Branch scoping (jika ada) diterapkan secara terpisah via BranchScope / logika controller.
            // SSOT: daftar ini harus sinkron dengan UserRole::backofficeRoles() (minus Reseller).
            if ($user->hasRole(UserRole::Administrator->value)
                || $user->hasRole(UserRole::Manager->value)
                || (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole([
                    // Legacy / alias
                    'administrator', 'admin', 'super_admin', 'superadmin', 'manager', 'owner', 'root',
                    // Operational backoffice (UserRole enum)
                    'admin_gudang', 'kasir', 'customer_service', 'noc', 'teknisi', 'marketing',
                    // Legacy technician / field aliases
                    'technician', 'field_technician', 'helpdesk', 'operator',
                ]))) {
                return;
            }

            // Reseller: strictly scope ke reseller_id = user->id
            // SECURITY: Gunakan fully qualified column untuk menghindari ambiguity join
            if ($user->hasRole(UserRole::Reseller->value) || (method_exists($user, 'hasRole') && $user->hasRole('reseller'))) {
                $table = $builder->getQuery()->from;
                $effectiveId = method_exists($user, 'getEffectiveResellerId') ? $user->getEffectiveResellerId() : $user->id;

                if ($table === 'invoices') {
                    $builder->where(function($q) use ($effectiveId) {
                        $q->where('invoices.reseller_id', $effectiveId)
                          ->orWhereHas('customer', function($cq) use ($effectiveId) {
                              $cq->withoutGlobalScopes()->where(function($sub) use ($effectiveId) {
                                  $sub->where('customers.reseller_id', $effectiveId)
                                      ->orWhere('customers.created_by', $effectiveId);
                              });
                          });
                    });
                    return;
                }

                if ($table === 'payments') {
                    $builder->where(function($q) use ($effectiveId) {
                        $q->where('payments.reseller_id', $effectiveId)
                          ->orWhere('payments.created_by', $effectiveId)
                          ->orWhereHas('customer', function($cq) use ($effectiveId) {
                              $cq->withoutGlobalScopes()->where(function($sub) use ($effectiveId) {
                                  $sub->where('customers.reseller_id', $effectiveId)
                                      ->orWhere('customers.created_by', $effectiveId);
                              });
                          });
                    });
                    return;
                }

                if ($table === 'customers') {
                    $builder->where(function($q) use ($effectiveId) {
                        $q->where('customers.reseller_id', $effectiveId)
                          ->orWhere('customers.created_by', $effectiveId);
                    });
                    return;
                }

                if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'reseller_id')) {
                    $column = $table . '.reseller_id';
                    $builder->where($column, $effectiveId);
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($table, 'owner_id')) {
                    // Mendukung model seperti ServiceProfile yang memakai owner_id / visibility
                    $builder->where(function($q) use ($table, $effectiveId) {
                        $q->where($table . '.owner_id', $effectiveId)
                          ->orWhereIn($table . '.visibility', ['global', 'shared']);
                    });
                }
                return;
            }

            // Customer: akses data terkait layanannya sendiri
            if ($user->hasRole(UserRole::Customer->value)) {
                $table = $builder->getQuery()->from;
                if ($table === 'service_profiles') {
                    // Service profiles adalah paket internet publik
                    return;
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn($table, "user_id")) {
                    $builder->where($table . ".user_id", $user->id);
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($table, "customer_id")) {
                    $customerId = \App\Models\CRM\Customer::withoutGlobalScopes()->where("user_id", $user->id)->value("id");
                    if ($customerId) { $builder->where($table . ".customer_id", $customerId); } else { $builder->whereRaw("1=0"); }
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn($table, "customer_service_id")) {
                    $customerId = \App\Models\CRM\Customer::withoutGlobalScopes()->where("user_id", $user->id)->value("id");
                    if ($customerId) {
                        $builder->whereIn($table . ".customer_service_id", function($sub) use ($customerId) {
                            $sub->select('id')->from('customer_services')->where('customer_id', $customerId);
                        });
                    } else {
                        $builder->whereRaw("1=0");
                    }
                } else {
                    $builder->whereRaw("1=0");
                }
                return;
            }

            // Role tidak dikenal: DEFAULT DENY (1=0)
            $builder->whereRaw('1=0');
        });

        // CREATING HOOK: Otomatis inject reseller_id jika Reseller yang login
        static::creating(function ($model) {
            if (! auth()->check()) {
                return;
            }

            $user = auth()->user();

            // Reseller login: force reseller_id ke dirinya sendiri (JANGAN percaya input)
            if ($user->hasRole(UserRole::Reseller->value)) {
                if (in_array('reseller_id', $model->getFillable(), true)) {
                    $model->reseller_id = $user->getEffectiveResellerId();
                }
            }

            // Customer login: force user_id ke dirinya sendiri
            if ($user->hasRole(UserRole::Customer->value)) {
                if (in_array('user_id', $model->getFillable(), true) && empty($model->user_id)) {
                    $model->user_id = $user->id;
                }
            }
        });

        // UPDATING HOOK: Cegah Reseller mengubah record yang bukan miliknya
        static::updating(function ($model) {
            if (app()->runningInConsole() || ! auth()->check()) {
                return;
            }

            $user = auth()->user();

            // Reseller hanya boleh update record miliknya
            if ($user->hasRole(UserRole::Reseller->value)) {
                if (isset($model->reseller_id) && (int) $model->reseller_id !== (int) $user->getEffectiveResellerId()) {
                    \Illuminate\Support\Facades\Log::warning('Reseller mencoba update record bukan miliknya', [
                        'user_id' => $user->id,
                        'model' => $model::class,
                        'model_id' => $model->getKey(),
                        'record_reseller_id' => $model->reseller_id,
                    ]);
                    return false; // ABORT UPDATE
                }
                // SELALU inject reseller_id, mencegah Reseller memindahkan record ke reseller lain
                if (in_array('reseller_id', $model->getFillable(), true)) {
                    $model->reseller_id = $user->getEffectiveResellerId();
                }
            }
        });

        // DELETING HOOK: Cegah Reseller menghapus record yang bukan miliknya
        static::deleting(function ($model) {
            if (app()->runningInConsole() || ! auth()->check()) {
                return;
            }

            $user = auth()->user();

            if ($user->hasRole(UserRole::Reseller->value)) {
                if (isset($model->reseller_id) && (int) $model->reseller_id !== (int) $user->getEffectiveResellerId()) {
                    \Illuminate\Support\Facades\Log::warning('Reseller mencoba delete record bukan miliknya', [
                        'user_id' => $user->id,
                        'model' => $model::class,
                        'model_id' => $model->getKey(),
                        'record_reseller_id' => $model->reseller_id,
                    ]);
                    return false; // ABORT DELETE
                }
            }
        });
    }
}

