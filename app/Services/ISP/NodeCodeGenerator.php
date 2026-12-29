<?php

namespace App\Services\ISP;

use Illuminate\Support\Facades\DB;

/**
 * Generator kode node jaringan (ODC/ODP, dsb) sebagai satu-satunya sumber (SSOT).
 *
 * Menggantikan pola `count() + 1` yang rawan bentrok setelah penghapusan (kode lama
 * bisa terpakai ulang) serta menyatukan format kode antar jalur input
 * (form admin, peta GIS, portal reseller).
 */
class NodeCodeGenerator
{
    /**
     * Kode berurutan unik dengan format "{PREFIX}-{NNN}", mis. ODC-001 / ODP-042.
     * Loop inkremen hingga menemukan kode kosong agar aman setelah penghapusan.
     */
    public function next(string $prefix, string $table): string
    {
        $n = (int) DB::table($table)->where('code', 'like', $prefix . '-%')->count() + 1;

        do {
            $code = $prefix . '-' . sprintf('%03d', $n);
            $n++;
        } while (DB::table($table)->where('code', $code)->exists());

        return $code;
    }

    /**
     * Pastikan kode dasar unik pada tabel; tambahkan sufiks "-N" bila sudah dipakai.
     * $ignoreId dipakai saat update agar record sendiri tidak dianggap bentrok.
     */
    public function unique(string $table, string $baseCode, ?int $ignoreId = null): string
    {
        $baseCode = trim((string) $baseCode);
        if ($baseCode === '') {
            return $this->next('NODE', $table);
        }

        $code = $baseCode;
        $counter = 1;
        while ($this->codeExists($table, $code, $ignoreId)) {
            $code = $baseCode . '-' . $counter;
            $counter++;
        }

        return $code;
    }

    protected function codeExists(string $table, string $code, ?int $ignoreId = null): bool
    {
        $query = DB::table($table)->where('code', $code);
        if ($ignoreId) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }
}
