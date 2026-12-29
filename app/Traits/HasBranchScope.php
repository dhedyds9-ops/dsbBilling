<?php

namespace App\Traits;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;

trait HasBranchScope
{
    public static function bootHasBranchScope()
    {
        static::addGlobalScope('branch_isolation', function (Builder $builder) {
            if (auth()->check() && !auth()->user()->isSuperAdmin()) {
                $table = $builder->getQuery()->from;

                static $columnsCache = [];
                if (!isset($columnsCache[$table])) {
                    $columnsCache[$table] = \Illuminate\Support\Facades\Schema::getColumnListing($table);
                }

                $hasBranchId = in_array('branch_id', $columnsCache[$table]);
                $hasResellerId = in_array('reseller_id', $columnsCache[$table]);

                // Branch scope logic for Manager (Technician/NOC)
                if (auth()->user()->branch_id && $hasBranchId && auth()->user()->hasRole(UserRole::Manager->value)) {
                    if (in_array($table, ['service_profiles', 'network_profiles', 'vendors', 'olts', 'routers', 'items', 'warehouses', 'odps', 'odcs', 'joint_closures'], true)) {
                        $builder->where(function ($q) use ($table) {
                            $q->where($table . '.branch_id', auth()->user()->branch_id)
                              ->orWhereNull($table . '.branch_id')
                              ->orWhere($table . '.branch_id', 1);
                        });
                    } else {
                        $builder->where($table . '.branch_id', auth()->user()->branch_id);
                    }
                }

                // Reseller scope logic
                if (auth()->user()->hasRole(UserRole::Reseller->value) && $hasResellerId) {
                    $effectiveResellerId = auth()->user()->getEffectiveResellerId();
                    if ($effectiveResellerId) {
                        if (in_array($table, ['odcs', 'odps', 'joint_closures'], true)) {
                            $builder->where(function ($q) use ($table, $effectiveResellerId) {
                                $q->where($table . '.reseller_id', $effectiveResellerId);
                                if (auth()->user()->branch_id) {
                                    $q->orWhere(function ($sub) use ($table) {
                                        $sub->whereNull($table . '.reseller_id')
                                            ->where($table . '.branch_id', auth()->user()->branch_id);
                                    });
                                } else {
                                    $q->orWhereNull($table . '.reseller_id');
                                }
                            });
                        } else {
                            $builder->where($table . '.reseller_id', $effectiveResellerId);
                        }
                    }
                }
            }
        });

        static::creating(function ($model) {
            if (auth()->check() && !auth()->user()->isSuperAdmin()) {
                $table = $model->getTable();
                static $createColumnsCache = [];
                if (!isset($createColumnsCache[$table])) {
                    $createColumnsCache[$table] = \Illuminate\Support\Facades\Schema::getColumnListing($table);
                }

                $hasBranchCol = in_array('branch_id', $createColumnsCache[$table], true);

                // Set branch_id for Manager only if the table physically contains branch_id
                if ($hasBranchCol && auth()->user()->hasRole(UserRole::Manager->value) && empty($model->branch_id) && auth()->user()->branch_id) {
                    $model->branch_id = auth()->user()->branch_id;
                }

                // Set reseller_id for Reseller role (including sub-staff)
                if (auth()->user()->hasRole(UserRole::Reseller->value) && in_array('reseller_id', $model->getFillable(), true)) {
                    $effectiveResellerId = auth()->user()->getEffectiveResellerId();
                    if ($effectiveResellerId) {
                        $model->reseller_id = $effectiveResellerId;
                    }
                }
            }
        });

        static::saving(function ($model) {
            // Safety guard: prevent inserting/updating branch_id if table doesn't have the column
            if (array_key_exists('branch_id', $model->getAttributes())) {
                $table = $model->getTable();
                static $savingColumnsCache = [];
                if (!isset($savingColumnsCache[$table])) {
                    $savingColumnsCache[$table] = \Illuminate\Support\Facades\Schema::getColumnListing($table);
                }
                if (!in_array('branch_id', $savingColumnsCache[$table], true)) {
                    unset($model->attributes['branch_id']);
                }
            }
        });

        static::updating(function ($model) {
            if (auth()->check() && !auth()->user()->isSuperAdmin()) {
                // Prevent Reseller from transferring ownership
                if (auth()->user()->hasRole(UserRole::Reseller->value) && in_array('reseller_id', $model->getFillable(), true)) {
                    $effectiveResellerId = auth()->user()->getEffectiveResellerId();
                    if ($effectiveResellerId) {
                        $model->reseller_id = $effectiveResellerId;
                    }
                }
            }
        });
    }

    /**
     * Batasi daftar opsi relasi (mis. daftar induk ODC/ODP) agar tidak lintas cabang.
     * Node dengan cabang sama, node global (branch_id NULL), dan node kantor pusat
     * (branch_id = 1) tetap diizinkan — selaras dengan aturan isolasi cabang di atas.
     */
    public function scopeWithinBranchOption($query, $branchId = null)
    {
        $branchId = $branchId ?: (auth()->user()?->branch_id ?? null);
        if (empty($branchId)) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        return $query->where(function ($w) use ($branchId, $table) {
            $w->where($table . '.branch_id', $branchId)
              ->orWhereNull($table . '.branch_id')
              ->orWhere($table . '.branch_id', 1);
        });
    }
}
