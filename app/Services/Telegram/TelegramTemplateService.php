<?php

namespace App\Services\Telegram;

use App\Models\Setting;

/**
 * SSOT definisi & rendering Template Pesan Telegram.
 *
 * Template bersifat OPT-IN: sebuah notifikasi hanya memakai template bila admin
 * mengaktifkan template dengan kode terkait. Jika template tidak ada, nonaktif,
 * atau kosong, pemanggil memakai format baku (fallback) — sehingga perilaku
 * bawaan sistem tidak berubah sampai admin sadar mengaktifkannya.
 */
class TelegramTemplateService
{
    /**
     * Daftar kanonik template yang punya pengirim nyata di sistem.
     * Format: code => ['name', 'variables', 'content'].
     */
    public static function definitions(): array
    {
        return [
            'TICKET_OPENED' => [
                'name' => 'Tiket Support Dibuat',
                'variables' => ['ticket_code', 'ticket_id', 'ticket_title', 'customer_name', 'technician_name', 'ticket_priority', 'ticket_url'],
                'content' => "🎫 <b>TIKET BARU #{{ticket_code}}</b>\n\n"
                    . "📝 <b>Subjek:</b> {{ticket_title}}\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "👷 <b>Teknisi:</b> {{technician_name}}\n"
                    . "⚡ <b>Prioritas:</b> {{ticket_priority}}\n\n"
                    . "🔗 <b>Detail:</b> {{ticket_url}}",
            ],
            'OUTAGE_ALERT' => [
                'name' => 'Gangguan Perangkat Jaringan',
                'variables' => ['device_name', 'device_type', 'ip_address', 'status', 'details', 'time'],
                'content' => "🔴 <b>GANGGUAN PERANGKAT JARINGAN</b>\n\n"
                    . "📡 <b>Perangkat:</b> {{device_name}}\n"
                    . "🏷️ <b>Tipe:</b> {{device_type}}\n"
                    . "🌐 <b>IP Address:</b> {{ip_address}}\n"
                    . "📊 <b>Status:</b> {{status}}\n"
                    . "📝 <b>Detail:</b> {{details}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}",
            ],
            'NOC_ALARM_CRITICAL' => [
                'name' => 'Alarm NOC / Perangkat',
                'variables' => ['device_name', 'status', 'alarm_message', 'alarm_time'],
                'content' => "⚠️ <b>ALARM NOC</b>\n\n"
                    . "📡 <b>Perangkat:</b> {{device_name}}\n"
                    . "📊 <b>Status:</b> {{status}}\n"
                    . "📝 <b>Pesan:</b> {{alarm_message}}\n"
                    . "⏰ <b>Waktu:</b> {{alarm_time}}",
            ],
            'ATTENDANCE_CHECKIN' => [
                'name' => 'Absensi Masuk (Check-In)',
                'variables' => ['employee_name', 'role', 'branch', 'date', 'time', 'status', 'notes', 'gps_url'],
                'content' => "📍 <b>ABSENSI MASUK</b>\n\n"
                    . "👤 <b>Nama:</b> {{employee_name}}\n"
                    . "💼 <b>Jabatan:</b> {{role}}\n"
                    . "🏢 <b>Cabang:</b> {{branch}}\n"
                    . "🗓️ <b>Tanggal:</b> {{date}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}\n"
                    . "📊 <b>Status:</b> {{status}}\n"
                    . "💬 <b>Catatan:</b> {{notes}}\n"
                    . "📍 <b>Lokasi:</b> {{gps_url}}",
            ],
            'ATTENDANCE_CHECKOUT' => [
                'name' => 'Absensi Keluar (Check-Out)',
                'variables' => ['employee_name', 'role', 'branch', 'date', 'time', 'status', 'notes', 'gps_url'],
                'content' => "🚪 <b>ABSENSI KELUAR</b>\n\n"
                    . "👤 <b>Nama:</b> {{employee_name}}\n"
                    . "💼 <b>Jabatan:</b> {{role}}\n"
                    . "🏢 <b>Cabang:</b> {{branch}}\n"
                    . "🗓️ <b>Tanggal:</b> {{date}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}\n"
                    . "📊 <b>Status:</b> {{status}}\n"
                    . "💬 <b>Catatan:</b> {{notes}}\n"
                    . "📍 <b>Lokasi:</b> {{gps_url}}",
            ],
        ];
    }

    /**
     * Bangun state untuk editor: nilai tersimpan menimpa default, urut sesuai definisi.
     * Kode template yang tidak lagi dikenal (mis. fitur lama) otomatis dibuang.
     */
    public static function editorState(array $saved = []): array
    {
        $byCode = [];
        foreach ($saved as $template) {
            if (is_array($template) && !empty($template['code'])) {
                $byCode[$template['code']] = $template;
            }
        }

        $state = [];
        foreach (self::definitions() as $code => $definition) {
            $state[] = [
                'code' => $code,
                'name' => $definition['name'],
                'variables' => $definition['variables'],
                'content' => (string) ($byCode[$code]['content'] ?? $definition['content']),
                'enabled' => (bool) ($byCode[$code]['enabled'] ?? false),
            ];
        }

        return $state;
    }

    /**
     * Render template bila kode tersedia & aktif; selain itu kembalikan null
     * agar pemanggil memakai format baku.
     *
     * Nilai variabel diharapkan sudah di-escape oleh pemanggil (parse mode HTML).
     */
    public static function render(string $code, array $variables): ?string
    {
        foreach ((array) Setting::getValue('telegram.templates', []) as $template) {
            if (!is_array($template) || ($template['code'] ?? null) !== $code) {
                continue;
            }

            if (empty($template['enabled'])) {
                return null;
            }

            $content = (string) ($template['content'] ?? '');
            if (trim($content) === '') {
                return null;
            }

            return self::interpolate($content, $variables);
        }

        return null;
    }

    /**
     * Ganti token {{variabel}} dengan nilainya. Token tak dikenal menjadi string kosong.
     */
    private static function interpolate(string $content, array $variables): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/',
            fn (array $match): string => array_key_exists($match[1], $variables) ? (string) $variables[$match[1]] : '',
            $content
        );
    }
}
