<?php

namespace App\Traits;

use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;
use Throwable;

trait HandlesExcelImport
{
    /**
     * Eksekusi import Excel/CSV dari Livewire TemporaryUploadedFile secara aman
     * (menangani batas waktu, resolusi path sementara, ekstensi ZipArchive, dan error logging).
     */
    protected function executeExcelImport(
        object $importInstance,
        string $defaultSuccessMessage,
        string $logContext = 'Excel import'
    ): void {
        $this->validate([
            'importFile' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ]);

        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        try {
            try {
                Log::info("Starting {$logContext}", ['user_id' => auth()->id()]);
            } catch (Throwable) {}

            $file = $this->importFile;
            $ext = method_exists($file, 'getClientOriginalExtension')
                ? strtolower((string) $file->getClientOriginalExtension())
                : '';

            if ($ext === 'xlsx' && !class_exists(\ZipArchive::class)) {
                throw new \RuntimeException(
                    'Ekstensi PHP zip (ZipArchive) belum aktif di server untuk membaca file .xlsx. Aktifkan php-zip atau unggah format .csv.'
                );
            }

            $readerType = match ($ext) {
                'xlsx' => ExcelFormat::XLSX,
                'xls' => ExcelFormat::XLS,
                'csv', 'txt' => ExcelFormat::CSV,
                default => null,
            };

            $source = $file;
            if (method_exists($file, 'getRealPath')) {
                $realPath = $file->getRealPath();
                if (is_string($realPath) && $realPath !== '' && is_file($realPath)) {
                    $source = $realPath;
                }
            }

            if ($readerType !== null) {
                Excel::import($importInstance, $source, null, $readerType);
            } else {
                Excel::import($importInstance, $source);
            }

            try {
                Log::info("Completed {$logContext}", ['user_id' => auth()->id()]);
            } catch (Throwable) {}

            if (session()->has('import_result')) {
                session()->flash('success', session('import_result'));
            } else {
                session()->flash('success', $defaultSuccessMessage);
            }
        } catch (ExcelValidationException $e) {
            $errors = [];
            foreach ($e->failures() as $failure) {
                $errors[] = "Baris {$failure->row()}: " . implode(', ', $failure->errors());
            }
            session()->flash('error', 'Gagal mengimpor: ' . implode('; ', $errors));
        } catch (Throwable $e) {
            try {
                Log::error("{$logContext} failed", [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            } catch (Throwable) {}

            session()->flash('error', 'Gagal mengimpor: ' . $e->getMessage());
        } finally {
            if (method_exists($this, 'closeImportModal')) {
                $this->closeImportModal();
            }
        }
    }
}
