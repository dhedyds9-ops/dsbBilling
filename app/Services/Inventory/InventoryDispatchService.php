<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Inventory\InventoryDispatch;
use Illuminate\Support\Facades\DB;

/**
 * SSOT: Pembuatan dokumen pengeluaran barang (Dispatch).
 *
 * Dipakai oleh dua titik masuk agar alurnya identik dan tidak terduplikasi:
 *   1. Modul Barang Keluar (form manual, termasuk pemilihan Serial Number).
 *   2. Aksi "Setujui & Keluarkan" pada modul Permintaan Material.
 *
 * Satu operasi = dokumen Dispatch + mutasi stok keluar + custody tracking,
 * seluruhnya dalam satu transaksi atomik (fail-closed).
 */
final class InventoryDispatchService
{
    public function __construct(
        private readonly StockMutationService $mutations,
    ) {}

    /**
     * Buat dokumen pengeluaran barang sekaligus catat mutasi stok keluar dan
     * custody tracking dalam satu transaksi atomik.
     *
     * @param  array<string, mixed>  $header  Kolom header InventoryDispatch
     *                                         (tanpa status / dispatched_by; dispatched_at opsional — default now()).
     * @param  array<int, array{item_id:int, quantity:float, serials:array<int,string>, notes?:string|null}>  $itemsPayload
     */
    public function createDispatch(array $header, array $itemsPayload, ?int $actorId = null): InventoryDispatch
    {
        $actorId ??= auth()->id();

        return DB::transaction(function () use ($header, $itemsPayload, $actorId) {
            $dispatch = InventoryDispatch::create(array_merge($header, [
                'status' => 'dispatched',
                'dispatched_by' => $actorId,
                'dispatched_at' => $header['dispatched_at'] ?? now(),
            ]));

            $this->mutations->recordDispatch($dispatch, $itemsPayload, $actorId);

            return $dispatch;
        });
    }
}
