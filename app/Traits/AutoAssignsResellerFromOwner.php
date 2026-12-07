<?php

namespace App\Traits;

use App\Models\User;

/**
 * AutoAssignsResellerFromOwner
 *
 * Mengisi kolom `reseller_id` secara otomatis dari pemilik record dokumen inventory
 * (mis. holder_id / requester_id / recipient_id / returner_id) bila pemilik tersebut
 * adalah reseller (atau sub-staff reseller).
 *
 * SSOT untuk denormalisasi reseller_id pada dokumen inventory, sehingga
 * HasBranchScope dapat menegakkan isolasi reseller secara otomatis — termasuk untuk
 * record yang dibuat oleh staf gudang atas nama reseller (mis. dispatch -> custody).
 *
 * Model pemakai wajib mendefinisikan properti salah satu:
 *   protected $resellerOwnerColumn = 'holder_id';
 *   protected array $resellerOwnerColumns = ['from_user_id', 'to_user_id'];
 */
trait AutoAssignsResellerFromOwner
{
    protected static function bootAutoAssignsResellerFromOwner(): void
    {
        static::creating(function ($model) {
            if (! empty($model->reseller_id)) {
                return;
            }

            // Dukung satu kolom (string) atau beberapa kolom kandidat (array).
            $columns = $model->resellerOwnerColumns ?? null;
            if (! $columns) {
                $single = $model->resellerOwnerColumn ?? null;
                $columns = $single ? [$single] : [];
            }
            if (empty($columns)) {
                return;
            }

            foreach ($columns as $ownerColumn) {
                $ownerId = $model->{$ownerColumn} ?? null;
                if (! $ownerId) {
                    continue;
                }

                // Cache per-request agar tidak query berulang untuk pemilik yang sama.
                static $resellerCache = [];
                if (! array_key_exists($ownerId, $resellerCache)) {
                    $owner = User::find($ownerId);
                    $resellerCache[$ownerId] = $owner ? $owner->getEffectiveResellerId() : null;
                }

                if ($resellerCache[$ownerId]) {
                    $model->reseller_id = $resellerCache[$ownerId];
                    return;
                }
            }
        });
    }
}
