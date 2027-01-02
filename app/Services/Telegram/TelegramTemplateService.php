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
            'ONU_STATUS' => [
                'name' => 'Status ONU Pelanggan',
                'variables' => ['icon', 'customer_name', 'customer_code', 'odp', 'olt_name', 'pon_port', 'serial_number', 'rx_power', 'status', 'source', 'time'],
                'content' => "{{icon}} <b>STATUS ONU PELANGGAN</b>\n\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "🆔 <b>ID Pelanggan:</b> <code>{{customer_code}}</code>\n"
                    . "📦 <b>ODP:</b> {{odp}}\n"
                    . "📡 <b>OLT / Port:</b> {{olt_name}} / <code>{{pon_port}}</code>\n"
                    . "🔌 <b>Serial Number:</b> <code>{{serial_number}}</code>\n"
                    . "📶 <b>RX Power:</b> {{rx_power}}\n"
                    . "📊 <b>Status:</b> <b>{{status}}</b>\n"
                    . "🔎 <b>Sumber:</b> {{source}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}",
            ],
            'HOTSPOT_TR069' => [
                'name' => 'IP TR-069 Hotspot Pelanggan',
                'variables' => ['icon', 'customer_name', 'username', 'tr069_ip', 'device_serial', 'router_name', 'status', 'details', 'time'],
                'content' => "{{icon}} <b>STATUS IP TR-069 PELANGGAN HOTSPOT</b>\n\n"
                    . "🏷️ <b>Pelanggan:</b> {{customer_name}}\n"
                    . "👤 <b>Akun Hotspot:</b> <code>{{username}}</code>\n"
                    . "🌐 <b>IP TR-069:</b> <code>{{tr069_ip}}</code>\n"
                    . "📠 <b>Modem / SN:</b> <code>{{device_serial}}</code>\n"
                    . "📡 <b>Router:</b> {{router_name}}\n"
                    . "📊 <b>Status:</b> <b>{{status}}</b>\n"
                    . "📝 <b>Detail:</b> {{details}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}",
            ],
            'PPPOE_SESSION' => [
                'name' => 'Sesi PPPoE Pelanggan',
                'variables' => ['icon', 'username', 'customer_name', 'ip_address', 'router_name', 'caller_id', 'status', 'time'],
                'content' => "{{icon}} <b>STATUS IP PPPoE CLIENT</b>\n\n"
                    . "👤 <b>Username PPPoE:</b> <code>{{username}}</code>\n"
                    . "🏷️ <b>Pelanggan:</b> {{customer_name}}\n"
                    . "🌐 <b>IP PPPoE:</b> <code>{{ip_address}}</code>\n"
                    . "📡 <b>Router:</b> {{router_name}}\n"
                    . "🔌 <b>MAC / Caller ID:</b> <code>{{caller_id}}</code>\n"
                    . "📊 <b>Status:</b> <b>{{status}}</b>\n"
                    . "⏰ <b>Waktu:</b> {{time}}",
            ],
            'INSTALLATION' => [
                'name' => 'Work Order Instalasi Baru',
                'variables' => ['wo_number', 'customer_name', 'customer_phone', 'customer_address', 'maps_url', 'schedule_date', 'schedule_time', 'priority', 'priority_icon', 'technician_name', 'notes'],
                'content' => "📦 <b>WORK ORDER INSTALASI BARU</b>\n\n"
                    . "📋 <b>No. WO:</b> #{{wo_number}}\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "📱 <b>No. HP:</b> {{customer_phone}}\n"
                    . "🏠 <b>Alamat:</b> {{customer_address}}\n"
                    . "🗺️ <b>Lokasi:</b> {{maps_url}}\n"
                    . "🗓️ <b>Jadwal:</b> {{schedule_date}} pk {{schedule_time}}\n"
                    . "⚡ <b>Prioritas:</b> {{priority_icon}} <b>{{priority}}</b>\n"
                    . "👨‍🔧 <b>Teknisi:</b> <b>{{technician_name}}</b>\n"
                    . "📝 <b>Catatan:</b> {{notes}}",
            ],
            'FS_TICKET' => [
                'name' => 'Tiket Support (Field Service)',
                'variables' => ['ticket_id', 'customer_name', 'ticket_title', 'priority', 'branch', 'time'],
                'content' => "🎫 <b>TIKET SUPPORT BARU #{{ticket_id}}</b>\n\n"
                    . "👤 <b>Pelapor:</b> {{customer_name}}\n"
                    . "📌 <b>Judul:</b> {{ticket_title}}\n"
                    . "⚡ <b>Prioritas:</b> {{priority}}\n"
                    . "🏢 <b>Cabang:</b> {{branch}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}",
            ],
            'FS_WORKORDER' => [
                'name' => 'SPK Selesai Menunggu Verifikasi',
                'variables' => ['wo_number', 'customer_name', 'technician_name', 'rx_power', 'time'],
                'content' => "✅ <b>SPK SELESAI — MENUNGGU VERIFIKASI</b>\n\n"
                    . "📋 <b>SPK:</b> #{{wo_number}}\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "🛠️ <b>Teknisi:</b> {{technician_name}}\n"
                    . "📶 <b>Redaman:</b> {{rx_power}}\n"
                    . "⏰ <b>Waktu Selesai:</b> {{time}}",
            ],
            'FS_ACTIVATION_FAILED' => [
                'name' => 'Aktivasi PSB Gagal',
                'variables' => ['installation_id', 'customer_name', 'error_message', 'time'],
                'content' => "🚨 <b>PERINGATAN: AKTIVASI PSB GAGAL</b>\n\n"
                    . "📋 <b>Instalasi:</b> #{{installation_id}}\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "❌ <b>Penyebab Kegagalan:</b> {{error_message}}\n"
                    . "⏰ <b>Waktu:</b> {{time}}",
            ],
            'FS_SLA_WARNING' => [
                'name' => 'Peringatan SLA Operasional (80%)',
                'variables' => ['job_code', 'customer_name', 'title', 'priority', 'branch', 'technician_name', 'remaining_time', 'percent', 'sla_target'],
                'content' => "⚠️ <b>PERINGATAN SLA OPERASIONAL (80%)</b>\n\n"
                    . "📋 <b>No Pekerjaan:</b> {{job_code}}\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "📌 <b>Perihal:</b> {{title}}\n"
                    . "⚡ <b>Prioritas:</b> {{priority}}\n"
                    . "🏢 <b>Cabang:</b> {{branch}}\n"
                    . "👷 <b>Teknisi:</b> {{technician_name}}\n"
                    . "⏳ <b>Sisa Waktu:</b> {{remaining_time}} ({{percent}}% terpakai)\n"
                    . "⏰ <b>Target SLA:</b> {{sla_target}}",
            ],
            'FS_SLA_BREACHED' => [
                'name' => 'Eskalasi SLA Operasional (Breached)',
                'variables' => ['job_code', 'customer_name', 'title', 'priority', 'branch', 'technician_name', 'overdue_status', 'sla_target', 'detail_url'],
                'content' => "🚨 <b>ESKALASI SLA OPERASIONAL (BREACHED)</b>\n\n"
                    . "📋 <b>No Pekerjaan:</b> {{job_code}}\n"
                    . "👤 <b>Pelanggan:</b> {{customer_name}}\n"
                    . "📌 <b>Perihal:</b> {{title}}\n"
                    . "⚡ <b>Prioritas:</b> {{priority}}\n"
                    . "🏢 <b>Cabang:</b> {{branch}}\n"
                    . "👷 <b>Teknisi:</b> {{technician_name}}\n"
                    . "⚠️ <b>Status:</b> <b>{{overdue_status}}</b>\n"
                    . "⏰ <b>Target SLA:</b> {{sla_target}}\n\n"
                    . "🔗 <a href=\"{{detail_url}}\">Lihat Detail Pekerjaan</a>",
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
