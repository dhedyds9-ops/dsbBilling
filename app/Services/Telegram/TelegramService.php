<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;

class TelegramService
{
    /** Jumlah evaluasi gagal berturut-turut sebelum status OFFLINE ONU dipublikasikan (debounce). */
    private const ONU_OFFLINE_FAILURE_THRESHOLD = 2;

    /** Durasi minimum (detik) ONU harus DOWN sebelum pemulihan ONLINE dipublikasikan (hold-down). */
    private const ONU_ONLINE_HOLD_SECONDS = 60;

    /** Ambang jumlah pesan terkirim langsung dalam jendela waktu sebelum beralih ke queue (anti-burst). */
    private const BURST_THRESHOLD = 20;

    /** Jendela waktu (detik) penghitungan burst. */
    private const BURST_WINDOW_SECONDS = 60;

    protected ?string $botToken = null;
    protected array $chatIds = [];

    public function __construct()
    {
        $this->reloadConfig();
    }

    public function reloadConfig(): void
    {
        $botConfig = Setting::getValue('telegram.bot', []);
        $this->botToken = !empty($botConfig['bot_token']) ? $botConfig['bot_token'] : null;

        // SSOT: hanya membaca kunci yang dikelola halaman Pengaturan Telegram.
        // Tidak ada fallback tersembunyi (mis. grup default) yang tidak terlihat di UI.
        $savedChats = Setting::getValue('telegram.chatIds', []);
        $this->chatIds = is_array($savedChats) ? $savedChats : [];
    }

    public function isEnabled(): bool
    {
        return !empty($this->botToken);
    }

    public function sendMessage(string $message, ?string $chatId = null, string $parseMode = 'HTML'): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        if (!$chatId) {
            Log::warning('Telegram send failed: chatId is required');
            return false;
        }

        return $this->sendDirectOrQueue($message, $chatId, $parseMode);
    }

    public function sendDirectOrQueue(string $message, string $chatId, string $parseMode = 'HTML'): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        // Anti-burst: saat volume notifikasi melonjak (mis. mass outage / banyak ONU DOWN),
        // jangan blokir proses polling dengan pengiriman sinkron — langsung alihkan ke queue
        // agar diproses worker secara terpisah (dengan retry & backoff).
        if ($this->isBursting()) {
            return $this->queueMessage($message, $chatId, $parseMode);
        }

        try {
            $ok = $this->sendDirectMessage($message, $chatId, $parseMode);
            if ($ok) {
                $this->recordDirectSend();
                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('[TelegramService] Direct send failed, fallback queue: ' . $e->getMessage());
        }

        return $this->queueMessage($message, $chatId, $parseMode);
    }

    /**
     * Apakah volume notifikasi sedang melonjak melebihi ambang dalam jendela waktu singkat?
     */
    private function isBursting(): bool
    {
        try {
            return (int) \Illuminate\Support\Facades\Cache::get('telegram:burst-count', 0) >= self::BURST_THRESHOLD;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Catat satu pengiriman langsung untuk penghitungan ambang burst.
     */
    private function recordDirectSend(): void
    {
        try {
            $key = 'telegram:burst-count';
            $count = (int) \Illuminate\Support\Facades\Cache::get($key, 0) + 1;
            \Illuminate\Support\Facades\Cache::put($key, $count, now()->addSeconds(self::BURST_WINDOW_SECONDS));
        } catch (\Throwable) {
            // Cache tidak tersedia → abaikan, tidak mengganggu pengiriman.
        }
    }

    /**
     * Dispatch notifikasi ke queue worker.
     */
    private function queueMessage(string $message, string $chatId, string $parseMode): bool
    {
        try {
            \App\Jobs\Notifications\TelegramNotificationJob::dispatch($message, $chatId, $parseMode, $this->botToken);
            return true;
        } catch (\Throwable $qe) {
            Log::error('[TelegramService] Queue dispatch failed: ' . $qe->getMessage());
            return false;
        }
    }

    /**
     * Executes the actual HTTP POST to Telegram API directly.
     */
    public function sendDirectMessage(string $message, string $chatId, string $parseMode = 'HTML', ?string $botTokenOverride = null): bool
    {
        $token = $botTokenOverride ?: $this->botToken;
        if (empty($token)) return false;

        try {
            $url = "https://api.telegram.org/bot{$token}/sendMessage";
            $response = Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->post($url, [
                'chat_id' => $chatId,
                'text' => $message,
                'parse_mode' => $parseMode,
            ]);

            if ($response->status() === 429) {
                $retryAfter = (int) $response->header('Retry-After', 60);
                $retryAfter = max(10, min($retryAfter, 3600)); 
                throw new \App\Exceptions\RateLimitException("Telegram API Rate Limited", $retryAfter);
            }

            if (!$response->successful()) {
                Log::warning('Telegram send failed', ['response' => $response->body()]);
                return false;
            }

            return true;
        } catch (\App\Exceptions\RateLimitException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Telegram error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Broadcast message to all enabled chats matching the event type
     */
    public function broadcastEvent(string $eventType, string $message, string $parseMode = 'HTML'): void
    {
        $this->reloadConfig();
        if (!$this->isEnabled()) return;

        $eventLower = strtolower(trim($eventType));

        // Sinonim keyword yang dianggap setara dengan event internal — hanya sejenis,
        // tidak menyeberang ke jenis lain (mis. 'outage' TIDAK menarik 'alarm').
        $accepted = match ($eventLower) {
            'attendance' => ['attendance', 'absen', 'workforce'],
            default      => [$eventLower],
        };

        foreach ($this->chatIds as $chat) {
            if (empty($chat['enabled']) || empty($chat['id'])) continue;

            $events = strtolower((string)($chat['events'] ?? ''));
            // Tokenkan daftar event (pisah koma / pipa) dan cocokkan persis per kata,
            // bukan substring — agar tiap chat hanya menerima jenis yang benar-benar dipilih.
            $eventTokens = array_values(array_filter(array_map('trim', preg_split('/[,|]+/', $events))));

            // Events kosong = menerima semua; token 'all' = menerima semua; selain itu
            // harus ada token yang persis sama dengan jenis event yang dikirim.
            $matches = $events === ''
                || in_array('all', $eventTokens, true)
                || (bool) array_intersect($accepted, $eventTokens);

            if ($matches) {
                $this->sendDirectOrQueue($message, (string)$chat['id'], $parseMode);
            }
        }
    }

    /**
     * Notifikasi Tiket Support ke Bot Telegram
     */
    public function sendTicketNotification(array $data, string $action = 'created'): void
    {
        $id    = htmlspecialchars((string)($data['ticket_id'] ?? ($data['id'] ?? '-')));
        $code  = htmlspecialchars((string)($data['ticket_code'] ?? ($id ? "TKT-{$id}" : 'TKT-BARU')));
        $title = htmlspecialchars((string)($data['title'] ?? '-'));
        $cust  = htmlspecialchars((string)($data['customer_name'] ?? 'Pelanggan'));
        $catRaw = strtolower((string)($data['category'] ?? 'internet'));
        $tipe  = match($catRaw) {
            'internet' => 'PERBAIKAN',
            'installation' => 'PEMASANGAN',
            'billing' => 'BILLING',
            default => strtoupper((string)($data['category'] ?? 'PERBAIKAN'))
        };
        $prioRaw = strtolower((string)($data['priority'] ?? 'medium'));
        $prio = match($prioRaw) {
            'low' => '🟢 RENDAH',
            'medium' => '🟡 SEDANG',
            'high' => '🟠 TINGGI',
            'critical' => '🔴 KRITIS',
            default => '🟢 ' . strtoupper($prioRaw),
        };
        $tech  = htmlspecialchars((string)($data['technician_name'] ?? 'Belum Ditugaskan'));
        $addr  = htmlspecialchars((string)($data['customer_address'] ?? ($data['address'] ?? '-')));
        if (trim($addr) === '') $addr = '-';

        $lat = is_numeric($data['latitude'] ?? null) ? (float)$data['latitude'] : null;
        $lng = is_numeric($data['longitude'] ?? null) ? (float)$data['longitude'] : null;
        $mapsUrl = !empty($data['maps_url']) ? $data['maps_url'] : (($lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0)) ? "https://www.google.com/maps/search/?api=1&query={$lat},{$lng}" : null);
        $mapsLine = $mapsUrl ? "\n🗺️ <b>Peta Lokasi:</b> <a href=\"{$mapsUrl}\">Buka Google Maps" . ($lat !== null ? " ({$lat}, {$lng})" : "") . "</a>" : "";

        $note  = !empty($data['note']) ? htmlspecialchars((string)$data['note']) : '';
        $url   = $this->ticketUrl($id);

        $isNetwork = !empty($data['is_network_object']);
        $targetLines = [];
        if ($isNetwork) {
            $objName = htmlspecialchars((string)($data['object_name'] ?? ($data['customer_name'] !== 'Pelanggan' ? $data['customer_name'] : ($data['title'] ?? 'Infrastruktur Jaringan'))));
            $targetLines[] = "🌐 <b>Objek Jaringan:</b> <b>{$objName}</b>";
            if (!empty($data['contact_phone']) && $data['contact_phone'] !== '-') {
                $targetLines[] = "📞 <b>PIC / Kontak:</b> " . htmlspecialchars((string)$data['contact_phone']);
            }
        } elseif (!empty($data['is_psb'])) {
            $custName = htmlspecialchars((string)($data['customer_name'] ?? 'Calon Pelanggan'));
            $targetLines[] = "👤 <b>Calon Pelanggan:</b> <b>{$custName}</b>";
            if (!empty($data['contact_phone']) && $data['contact_phone'] !== '-') {
                $targetLines[] = "📞 <b>No. HP:</b> " . htmlspecialchars((string)$data['contact_phone']);
            }
        } else {
            $custName = htmlspecialchars((string)($data['customer_name'] ?? 'Pelanggan'));
            $custCode = !empty($data['customer_code']) ? " (" . htmlspecialchars((string)$data['customer_code']) . ")" : "";
            $targetLines[] = "👤 <b>Pelanggan:</b> <b>{$custName}{$custCode}</b>";
            if (!empty($data['contact_phone']) && $data['contact_phone'] !== '-') {
                $targetLines[] = "📞 <b>No. HP:</b> " . htmlspecialchars((string)$data['contact_phone']);
            }
        }
        if (!empty($data['network_details'])) {
            $net = preg_replace('/^(ODP:\s*)+/i', '', trim((string)$data['network_details']));
            $targetLines[] = "📦 <b>Objek / ODP:</b> " . htmlspecialchars($net);
        }
        if (!empty($data['device_details'])) {
            $targetLines[] = "📡 <b>Perangkat:</b> " . htmlspecialchars((string)$data['device_details']);
        }
        $targetBlock = implode("\n", $targetLines);

        $desc = !empty($data['description']) ? trim((string)$data['description']) : '';
        $descLine = ($desc !== '' && $desc !== '-' && $desc !== $title) ? "\n💬 <b>Keluhan:</b> " . htmlspecialchars($desc) : "";

        if ($action === 'created') {
            $msg = "🎫 <b>TIKET BARU: {$code}</b>\n\n"
                . "<b>Yang ditugaskan :</b>\n"
                . "👷 <b>Teknisi:</b> {$tech}\n"
                . "📌 <b>Tipe:</b> {$tipe}\n"
                . $targetBlock . "\n"
                . "📝 <b>Subjek:</b> {$title}"
                . $descLine . "\n"
                . "⚡ <b>Prioritas:</b> {$prio}\n"
                . "📍 <b>Alamat:</b> {$addr}"
                . $mapsLine . "\n\n"
                . "🔗 <b>Detail:</b> {$url}\n\n"
                . "🚀 <i>Sistem</i>";

            // Override teks dari Template Pesan bila admin mengaktifkannya.
            $rendered = TelegramTemplateService::render('TICKET_OPENED', [
                'ticket_code'     => $code,
                'ticket_id'       => $id,
                'ticket_title'    => $title,
                'customer_name'   => $cust,
                'technician_name' => $tech,
                'ticket_priority' => $prio,
                'ticket_url'      => $url,
            ]);
            if ($rendered !== null) $msg = $rendered;
        } elseif ($action === 'updated') {
            $status = strtoupper(htmlspecialchars((string)($data['status'] ?? '-')));
            $msg = "✏️ <b>TIKET DIPERBARUI: {$code}</b>\n\n"
                . "<b>Yang ditugaskan :</b>\n"
                . "👷 <b>Teknisi:</b> {$tech}\n"
                . "📌 <b>Tipe:</b> {$tipe}\n"
                . "📊 <b>Status:</b> <b>{$status}</b>\n"
                . $targetBlock . "\n"
                . "📝 <b>Subjek:</b> {$title}\n"
                . "⚡ <b>Prioritas:</b> {$prio}\n"
                . "📍 <b>Alamat:</b> {$addr}"
                . $mapsLine . "\n"
                . ($note ? "💬 <b>Catatan:</b> {$note}\n\n" : "\n")
                . "🔗 <b>Detail:</b> {$url}\n\n"
                . "🚀 <i>Sistem</i>";
        } elseif ($action === 'resolved') {
            $msg = "✅ <b>TIKET SELESAI: {$code}</b>\n\n"
                . "<b>Yang ditugaskan :</b>\n"
                . "👷 <b>Teknisi:</b> {$tech}\n"
                . $targetBlock . "\n"
                . "📝 <b>Subjek:</b> {$title}\n"
                . ($note ? "💬 <b>Penyelesaian:</b> {$note}\n\n" : "\n")
                . "🔗 <b>Detail:</b> {$url}\n\n"
                . "🚀 <i>Sistem</i>";
        } else {
            $msg = "📋 <b>UPDATE TIKET #{$id}</b>\n\n<b>Judul:</b> {$title}\n{$targetBlock}";
        }

        $this->broadcastEvent('ticket', $msg, 'HTML');
    }

    /**
     * Notifikasi Work Order Instalasi ke Bot Telegram
     */
    public function sendInstallationNotification(array $data, string $action = 'created'): void
    {
        $no    = htmlspecialchars((string)($data['wo_id'] ?? ($data['id'] ?? '-')));
        $cust  = htmlspecialchars((string)($data['customer_name'] ?? 'Pelanggan'));
        $phone = htmlspecialchars((string)($data['customer_phone'] ?? '-'));
        $addr  = htmlspecialchars((string)($data['customer_address'] ?? ($data['address'] ?? '-')));
        if (trim($addr) === '') $addr = '-';

        $lat = is_numeric($data['latitude'] ?? null) ? (float)$data['latitude'] : null;
        $lng = is_numeric($data['longitude'] ?? null) ? (float)$data['longitude'] : null;
        $mapsUrl = !empty($data['maps_url']) ? $data['maps_url'] : (($lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0)) ? "https://www.google.com/maps/search/?api=1&query={$lat},{$lng}" : null);
        $mapsLine = $mapsUrl ? "\n<b>Titik GPS :</b> <a href=\"{$mapsUrl}\">Buka Google Maps" . ($lat !== null ? " ({$lat}, {$lng})" : "") . "</a>" : "";

        $date  = htmlspecialchars((string)($data['scheduled_date'] ?? '-'));
        $time  = htmlspecialchars((string)($data['scheduled_time'] ?? '09:00'));
        $tech  = htmlspecialchars((string)($data['technician_name'] ?? 'Belum Ditugaskan'));
        $notes = !empty($data['notes']) ? htmlspecialchars((string)$data['notes']) : '';
        $prio  = strtoupper(htmlspecialchars((string)($data['priority'] ?? 'medium')));

        $prioEmoji = match(strtolower((string)($data['priority'] ?? 'medium'))) {
            'critical' => '🔴', 'high' => '🟠', 'medium' => '🟡', default => '🟢'
        };

        $msg = "📦 <b>WORK ORDER INSTALASI BARU</b>\n\n"
            . "<b>No. WO    :</b> #{$no}\n"
            . "<b>Pelanggan :</b> {$cust}\n"
            . "<b>No. HP    :</b> {$phone}\n"
            . "<b>Alamat    :</b> {$addr}"
            . $mapsLine . "\n"
            . "<b>Jadwal    :</b> 🗓️ {$date} pk {$time}\n"
            . "<b>Prioritas :</b> {$prioEmoji} <b>{$prio}</b>\n"
            . "<b>Teknisi   :</b> 👨‍🔧 <b>{$tech}</b>\n"
            . ($notes ? "\n<b>Catatan:</b>\n{$notes}\n" : "\n")
            . "<i>Mohon tim teknisi mempersiapkan perangkat & material.</i>";

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render('INSTALLATION', [
            'wo_number'        => $no,
            'customer_name'    => $cust,
            'customer_phone'   => $phone,
            'customer_address' => $addr,
            'maps_url'         => $mapsUrl ? '<a href="' . htmlspecialchars($mapsUrl, ENT_QUOTES, 'UTF-8') . '">Buka Google Maps</a>' : '-',
            'schedule_date'    => $date,
            'schedule_time'    => $time,
            'priority'         => $prio,
            'priority_icon'    => $prioEmoji,
            'technician_name'  => $tech,
            'notes'            => $notes !== '' ? $notes : '-',
        ]);
        if ($rendered !== null) $msg = $rendered;

        $this->broadcastEvent('installation', $msg, 'HTML');
    }

    /**
     * Notifikasi Absensi Staf / Teknisi ke Bot Telegram
     */
    public function sendAttendanceNotification(\App\Models\Workforce\Attendance $attendance, string $action = 'check_in'): void
    {
        $attendance->loadMissing(['technician.employee', 'technician.branch']);
        $user = $attendance->technician;
        if (!$user) return;

        $name = htmlspecialchars((string)$user->name);
        $role = htmlspecialchars(ucfirst((string)($user->job_title ?: ($user->job_function ?: ($user->roles->first()?->name ?? 'Staff')))));
        $branchName = htmlspecialchars((string)($user->branch?->name ?? 'Kantor Utama / Pusat'));

        $rawStatus = is_object($attendance->status) 
            ? ($attendance->status->value ?? (string) $attendance->status) 
            : (string) $attendance->status;

        $statusLabel = match (strtolower(trim($rawStatus))) {
            'late' => '🟡 TERLAMBAT (Late)',
            'checked_out' => '🏁 CHECK-OUT (Selesai Shift)',
            'permission' => '📋 IZIN (Permit)',
            'sick' => '🏥 SAKIT (Sick)',
            'absent' => '❌ ALPHA (Absent)',
            default => '🟢 TEPAT WAKTU (Hadir)',
        };

        $dateFormatted = $attendance->date ? \Carbon\Carbon::parse($attendance->date)->translatedFormat('d F Y') : now()->translatedFormat('d F Y');
        $notes = !empty($attendance->notes) ? htmlspecialchars((string)$attendance->notes) : '';

        if ($action === 'check_out') {
            $timeOut = $attendance->checked_out_at ? \Carbon\Carbon::parse($attendance->checked_out_at)->format('H:i:s') . ' WIB' : now()->format('H:i:s') . ' WIB';
            $timeIn = $attendance->checked_in_at ? \Carbon\Carbon::parse($attendance->checked_in_at)->format('H:i:s') . ' WIB' : '-';
            
            $gpsLink = '';
            if ($attendance->check_out_latitude && $attendance->check_out_longitude) {
                $gpsLink = "📍 <a href=\"https://www.google.com/maps?q={$attendance->check_out_latitude},{$attendance->check_out_longitude}\">Lihat Lokasi GPS Pulang</a>\n";
            }

            $msg = "🚪 <b>ABSENSI KELUAR (CHECK-OUT)</b>\n\n"
                . "👤 <b>Nama:</b> {$name}\n"
                . "💼 <b>Jabatan:</b> {$role}\n"
                . "🏢 <b>Cabang:</b> {$branchName}\n"
                . "🗓️ <b>Tanggal:</b> {$dateFormatted}\n"
                . "⏰ <b>Jam Masuk:</b> {$timeIn}\n"
                . "⏰ <b>Jam Pulang:</b> {$timeOut}\n"
                . "📊 <b>Status:</b> 🏁 CHECKED-OUT\n"
                . ($notes ? "💬 <b>Catatan:</b> {$notes}\n" : "")
                . ($gpsLink ? "\n{$gpsLink}" : "\n")
                . "🚀 <i>dsBilling Workforce Bot</i>";

            $templateCode = 'ATTENDANCE_CHECKOUT';
            $templateVars = [
                'employee_name' => $name,
                'role'          => $role,
                'branch'        => $branchName,
                'date'          => $dateFormatted,
                'time'          => $timeOut,
                'status'        => 'CHECKED-OUT',
                'notes'         => $notes,
                'gps_url'       => ($attendance->check_out_latitude && $attendance->check_out_longitude)
                    ? "https://www.google.com/maps?q={$attendance->check_out_latitude},{$attendance->check_out_longitude}"
                    : '-',
            ];
        } else {
            $timeIn = $attendance->checked_in_at ? \Carbon\Carbon::parse($attendance->checked_in_at)->format('H:i:s') . ' WIB' : now()->format('H:i:s') . ' WIB';

            $gpsLink = '';
            if ($attendance->check_in_latitude && $attendance->check_in_longitude) {
                $gpsLink = "📍 <a href=\"https://www.google.com/maps?q={$attendance->check_in_latitude},{$attendance->check_in_longitude}\">Lihat Lokasi GPS Masuk</a>\n";
            }

            $msg = "📍 <b>ABSENSI MASUK (CHECK-IN)</b>\n\n"
                . "👤 <b>Nama:</b> {$name}\n"
                . "💼 <b>Jabatan:</b> {$role}\n"
                . "🏢 <b>Cabang:</b> {$branchName}\n"
                . "🗓️ <b>Tanggal:</b> {$dateFormatted}\n"
                . "⏰ <b>Waktu Absen:</b> {$timeIn}\n"
                . "📊 <b>Status:</b> {$statusLabel}\n"
                . ($notes ? "💬 <b>Catatan:</b> {$notes}\n" : "")
                . ($gpsLink ? "\n{$gpsLink}" : "\n")
                . "🚀 <i>dsBilling Workforce Bot</i>";

            $templateCode = 'ATTENDANCE_CHECKIN';
            $templateVars = [
                'employee_name' => $name,
                'role'          => $role,
                'branch'        => $branchName,
                'date'          => $dateFormatted,
                'time'          => $timeIn,
                'status'        => $statusLabel,
                'notes'         => $notes,
                'gps_url'       => ($attendance->check_in_latitude && $attendance->check_in_longitude)
                    ? "https://www.google.com/maps?q={$attendance->check_in_latitude},{$attendance->check_in_longitude}"
                    : '-',
            ];
        }

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render($templateCode, $templateVars);
        if ($rendered !== null) $msg = $rendered;

        $this->broadcastEvent('attendance', $msg, 'HTML');
    }

    public function sendAlarmNotification(string $deviceSN, string $status, string $details): void
    {
        $icon = $status === 'OFFLINE' ? '🔴' : ($status === 'WARNING' ? '⚠️' : 'ℹ️');
        $esc = fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        // Gunakan HTML agar konsisten dengan seluruh notifikasi lain pada event 'alarm'.
        // Semua nilai dinamis di-escape untuk mencegah parse error pada HTML mode Telegram.
        $message = "{$icon} <b>ACS ALARM</b> {$icon}\n\n";
        $message .= "SN: <code>{$esc($deviceSN)}</code>\n";
        $message .= "Status: <b>{$esc($status)}</b>\n";
        $message .= "Detail: {$esc($details)}\n";
        $message .= "Waktu: " . now()->format('Y-m-d H:i:s');

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render('NOC_ALARM_CRITICAL', [
            'device_name'   => $esc($deviceSN),
            'status'        => $esc($status),
            'alarm_message' => $esc($details),
            'alarm_time'    => now()->format('Y-m-d H:i:s'),
        ]);
        if ($rendered !== null) $message = $rendered;

        $this->broadcastEvent('alarm', $message, 'HTML');
    }

    /**
     * Notifikasi Status Perangkat Jaringan (Router MikroTik / Server / OLT) ke Bot Telegram
     */
    public function sendNetworkDeviceAlert(
        string $deviceName,
        string $ipAddress,
        string $status, // 'OFFLINE' | 'ONLINE' | 'WARNING'
        string $details = '',
        string $deviceType = 'Router MikroTik'
    ): void {
        $statusUpper = strtoupper(trim($status));
        $isOnline = in_array($statusUpper, ['ONLINE', 'UP', 'RECOVERED', 'NORMAL']);
        $icon = $isOnline ? '🟢' : ($statusUpper === 'WARNING' ? '⚠️' : '🔴');
        $statusBadge = $isOnline ? 'PULIH (ONLINE / UP)' : ($statusUpper === 'WARNING' ? 'PERINGATAN (WARNING)' : 'GANGGUAN (OFFLINE / DOWN)');

        $now = now()->format('d M Y - H:i:s') . ' WIB';

        $safeDeviceName = htmlspecialchars($deviceName, ENT_QUOTES, 'UTF-8');
        $safeDeviceType = htmlspecialchars($deviceType, ENT_QUOTES, 'UTF-8');
        $safeIpAddress = htmlspecialchars($ipAddress, ENT_QUOTES, 'UTF-8');

        $msg = "{$icon} <b>STATUS PERANGKAT JARINGAN</b>\n\n"
            . "📡 <b>Perangkat:</b> {$safeDeviceName}\n"
            . "🏷️ <b>Tipe:</b> {$safeDeviceType}\n"
            . "🌐 <b>IP Address:</b> <code>{$safeIpAddress}</code>\n"
            . "📊 <b>Status:</b> <b>{$statusBadge}</b>\n"
            . "⏰ <b>Waktu:</b> {$now}\n";

        if (!empty($details)) {
            $msg .= "📝 <b>Detail:</b> " . htmlspecialchars($details, ENT_QUOTES, 'UTF-8') . "\n";
        }

        $msg .= "\n🚀 <i>dsBilling NOC System</i>";

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render('OUTAGE_ALERT', [
            'device_name' => $safeDeviceName,
            'device_type' => $safeDeviceType,
            'ip_address'  => $safeIpAddress,
            'status'      => $statusBadge,
            'details'     => htmlspecialchars($details, ENT_QUOTES, 'UTF-8'),
            'time'        => $now,
        ]);
        if ($rendered !== null) $msg = $rendered;

        // Event dipisah per jenis perangkat agar OLT dan Router dapat dirutekan
        // ke grup berbeda. 'outage' hanya dipakai sebagai cadangan jenis tak dikenal.
        $deviceTypeLower = strtolower($deviceType);
        $event = match (true) {
            str_contains($deviceTypeLower, 'olt')            => 'olt',
            str_contains($deviceTypeLower, 'router'),
            str_contains($deviceTypeLower, 'mikrotik')       => 'router',
            default                                          => 'outage',
        };

        $this->broadcastEvent($event, $msg, 'HTML');
    }

    /**
     * Notifikasi PPPoE Session / IP Client (UP / DOWN / IP CHANGE) ke Bot Telegram
     */
    public function sendPppoeSessionAlert(
        string $username,
        string $ipAddress,
        string $status, // 'UP' | 'DOWN'
        string $routerName = '-',
        ?string $customerName = null,
        ?string $callerId = null
    ): void {
        if (!(bool) Setting::getValue('telegram.notify_pppoe_sessions', true)) {
            return;
        }

        $statusUpper = strtoupper(trim($status));
        $isUp = in_array($statusUpper, ['UP', 'ONLINE', 'RECOVERED', 'CONNECTED'], true);
        $icon = $isUp ? '🟢' : '🔴';
        $statusBadge = $isUp ? 'UP (TERHUBUNG)' : 'DOWN (TERPUTUS)';
        $now = now()->format('d M Y - H:i:s') . ' WIB';

        $safeUsername = htmlspecialchars($username !== '' ? $username : '-', ENT_QUOTES, 'UTF-8');
        $safeIp = htmlspecialchars($ipAddress !== '' ? $ipAddress : '-', ENT_QUOTES, 'UTF-8');
        $safeRouter = htmlspecialchars($routerName !== '' ? $routerName : '-', ENT_QUOTES, 'UTF-8');

        $msg = "{$icon} <b>STATUS IP PPPoE CLIENT</b>\n\n"
            . "👤 <b>Username PPPoE:</b> <code>{$safeUsername}</code>\n";

        if (!empty($customerName)) {
            $safeCustomer = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
            $msg .= "🏷️ <b>Pelanggan:</b> {$safeCustomer}\n";
        }

        $msg .= "🌐 <b>IP PPPoE:</b> <code>{$safeIp}</code>\n"
            . "📡 <b>Router:</b> {$safeRouter}\n";

        if (!empty($callerId)) {
            $safeCaller = htmlspecialchars($callerId, ENT_QUOTES, 'UTF-8');
            $msg .= "🔌 <b>MAC / Caller ID:</b> <code>{$safeCaller}</code>\n";
        }

        $msg .= "📊 <b>Status:</b> <b>{$statusBadge}</b>\n"
            . "⏰ <b>Waktu:</b> {$now}\n\n"
            . "🚀 <i>dsBilling NOC System</i>";

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render('PPPOE_SESSION', [
            'icon'          => $icon,
            'username'      => $safeUsername,
            'customer_name' => !empty($customerName) ? htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') : '-',
            'ip_address'    => $safeIp,
            'router_name'   => $safeRouter,
            'caller_id'     => !empty($callerId) ? htmlspecialchars($callerId, ENT_QUOTES, 'UTF-8') : '-',
            'status'        => $statusBadge,
            'time'          => $now,
        ]);
        if ($rendered !== null) $msg = $rendered;

        $this->broadcastEvent('pppoe', $msg, 'HTML');
    }

    /**
     * Notifikasi Pelanggan Hotspot berbasis IP TR-069 (UP / DOWN) ke Bot Telegram
     */
    public function sendHotspotTr069Alert(
        string $username,
        string $tr069Ip,
        string $status, // 'UP' | 'DOWN'
        string $deviceSerial = '-',
        ?string $customerName = null,
        ?string $routerName = null,
        ?string $details = null
    ): void {
        if (!(bool) Setting::getValue('telegram.notify_hotspot_tr069', true)) {
            return;
        }

        $statusUpper = strtoupper(trim($status));
        $isUp = in_array($statusUpper, ['UP', 'ONLINE', 'RECOVERED', 'CONNECTED', 'ACTIVE'], true);
        $icon = $isUp ? '🟢' : '🔴';
        $statusBadge = $isUp ? 'UP (TERHUBUNG)' : 'DOWN (TERPUTUS)';
        $now = now()->format('d M Y - H:i:s') . ' WIB';

        $safeUsername = htmlspecialchars($username !== '' ? $username : '-', ENT_QUOTES, 'UTF-8');
        $safeIp = htmlspecialchars($tr069Ip !== '' ? $tr069Ip : '-', ENT_QUOTES, 'UTF-8');
        $safeSn = htmlspecialchars($deviceSerial !== '' ? $deviceSerial : '-', ENT_QUOTES, 'UTF-8');

        $msg = "{$icon} <b>STATUS IP TR-069 PELANGGAN HOTSPOT</b>\n\n";

        if (!empty($customerName)) {
            $safeCustomer = htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8');
            $msg .= "🏷️ <b>Pelanggan:</b> {$safeCustomer}\n";
        }

        $msg .= "👤 <b>Akun Hotspot:</b> <code>{$safeUsername}</code>\n"
            . "🌐 <b>IP TR-069:</b> <code>{$safeIp}</code>\n"
            . "📠 <b>Modem / SN:</b> <code>{$safeSn}</code>\n";

        if (!empty($routerName)) {
            $safeRouter = htmlspecialchars($routerName, ENT_QUOTES, 'UTF-8');
            $msg .= "📡 <b>Router:</b> {$safeRouter}\n";
        }

        $msg .= "📊 <b>Status:</b> <b>{$statusBadge}</b>\n"
            . "⏰ <b>Waktu:</b> {$now}\n";

        if (!empty($details)) {
            $msg .= "📝 <b>Detail:</b> " . htmlspecialchars($details, ENT_QUOTES, 'UTF-8') . "\n";
        }

        $msg .= "\n🚀 <i>dsBilling NOC System</i>";

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render('HOTSPOT_TR069', [
            'icon'          => $icon,
            'customer_name' => !empty($customerName) ? htmlspecialchars($customerName, ENT_QUOTES, 'UTF-8') : '-',
            'username'      => $safeUsername,
            'tr069_ip'      => $safeIp,
            'device_serial' => $safeSn,
            'router_name'   => !empty($routerName) ? htmlspecialchars($routerName, ENT_QUOTES, 'UTF-8') : '-',
            'status'        => $statusBadge,
            'details'       => !empty($details) ? htmlspecialchars($details, ENT_QUOTES, 'UTF-8') : '-',
            'time'          => $now,
        ]);
        if ($rendered !== null) $msg = $rendered;

        $this->broadcastEvent('hotspot', $msg, 'HTML');
    }

    /**
     * Notifikasi status ONU pelanggan (Online / Offline / LOS) ke Grup Telegram.
     *
     * Ini adalah SSOT notifikasi status ONU — dipanggil baik oleh jalur SNMP/OLT
     * (via UnifiedStateUpdater) maupun jalur ACS/TR-069 (via AcsMonitorAlarms),
     * sehingga tidak ada format/pemicu ganda yang berbeda.
     *
     * Ketat tidaknya notifikasi diatur di sini:
     *  - Debounce OFFLINE : butuh beberapa evaluasi gagal berturut-turut sebelum dipublikasikan.
     *  - Hold-down ONLINE : pemulihan hanya dipublikasikan bila durasi DOWN sudah melewati ambang.
     *  - Dedup per-tenant : key cache menyertakan tenant agar tidak bocor lintas-DB.
     *  - Suppression      : redam OFFLINE individual hanya bila insiden aktif ada di ruas yang SAMA.
     */
    public function sendOnuStatusAlert(
        \App\Models\ISP\Onu $onu,
        string $status, // 'ONLINE' | 'OFFLINE' | 'LOS'
        ?float $rxPower = null,
        string $source = 'OLT'
    ): void {
        if (!(bool) Setting::getValue('telegram.notify_onu', true)) {
            return;
        }

        $statusUpper = strtoupper(trim($status));
        $isOnline = in_array($statusUpper, ['ONLINE', 'UP', 'ACTIVE', 'RECOVERED'], true);
        $publishedStatus = $isOnline ? 'ONLINE' : 'OFFLINE';

        // Key state terisolasi per-tenant: perpindahan koneksi DB (runAcrossTenants) tidak
        // mengalihkan Cache store, sehingga tanpa prefix tenant ONU ber-id sama di tenant
        // berbeda akan saling menelan notifikasi.
        $tenant = (string) ($_SERVER['TENANT_NAME'] ?? $_SERVER['TENANT_MODE'] ?? 'central');
        $ref = (string) $onu->getKey();
        $dedupKey     = "telegram:onu:last-status:{$tenant}:{$ref}";
        $failKey      = "telegram:onu:fail-count:{$tenant}:{$ref}";
        $downSinceKey = "telegram:onu:down-since:{$tenant}:{$ref}";

        $lastPublished = \Illuminate\Support\Facades\Cache::get($dedupKey);

        // Status sama dengan notifikasi terakhir → jangan kirim ulang.
        if ($lastPublished === $publishedStatus) {
            if ($isOnline) {
                \Illuminate\Support\Facades\Cache::forget($failKey);
                \Illuminate\Support\Facades\Cache::forget($downSinceKey);
            }
            return;
        }

        if (!$isOnline) {
            // Debounce: butuh beberapa evaluasi gagal berturut-turut sebelum mempublikasikan OFFLINE.
            $failCount = (int) \Illuminate\Support\Facades\Cache::get($failKey, 0) + 1;
            \Illuminate\Support\Facades\Cache::put($failKey, $failCount, now()->addHours(6));

            if ($failCount < self::ONU_OFFLINE_FAILURE_THRESHOLD) {
                Log::info("[TelegramService] ONU {$ref} OFFLINE ditahan (debounce {$failCount}/" . self::ONU_OFFLINE_FAILURE_THRESHOLD . ')');
                return;
            }
        } else {
            // Hold-down: jangan publikasikan pemulihan bila durasi DOWN masih di bawah ambang
            // (mencegah spam flapping dari gangguan sesaat).
            $downSince = \Illuminate\Support\Facades\Cache::get($downSinceKey);
            if ($lastPublished === 'OFFLINE' && $downSince !== null
                && (now()->timestamp - (int) $downSince) < self::ONU_ONLINE_HOLD_SECONDS) {
                Log::info("[TelegramService] ONU {$ref} ONLINE ditahan (hold-down < " . self::ONU_ONLINE_HOLD_SECONDS . 's)');
                return;
            }
        }

        // Proteksi mass-outage per-ruas: sedam notifikasi OFFLINE individual HANYA bila ada
        // insiden aktif pada ruas ONU ini (PON/ODP/OLT), bukan insiden global mana pun.
        if (!$isOnline && $this->hasActiveIncidentForOnu($onu)) {
            return;
        }

        $onu->loadMissing(['customerService.customer', 'odp', 'olt', 'ponPort']);

        $customer = $onu->customerService?->customer;
        $icon = $isOnline ? '🟢' : '🔴';
        $statusBadge = $isOnline
            ? 'ONLINE (AKTIF)'
            : ($statusUpper === 'LOS' ? 'OFFLINE (LOS / FIBER PUTUS)' : 'OFFLINE (TERPUTUS)');
        $now = now()->format('d M Y - H:i:s') . ' WIB';

        $esc = fn ($value): string => htmlspecialchars(
            ($value !== null && $value !== '') ? (string) $value : '-',
            ENT_QUOTES,
            'UTF-8'
        );

        $msg = "{$icon} <b>STATUS ONU PELANGGAN</b>\n\n"
            . "👤 <b>Pelanggan:</b> {$esc($customer?->name)}\n"
            . "🆔 <b>ID Pelanggan:</b> <code>{$esc($customer?->code)}</code>\n"
            . "📦 <b>ODP:</b> {$esc($onu->odp?->name)}\n"
            . "📡 <b>OLT / Port:</b> {$esc($onu->olt?->name)} / <code>{$esc($onu->formatted_pon_port)}</code>\n"
            . "🔌 <b>Serial Number:</b> <code>{$esc($onu->serial_number)}</code>\n";

        if ($rxPower !== null) {
            $msg .= "📶 <b>RX Power:</b> " . htmlspecialchars((string) round($rxPower, 2), ENT_QUOTES, 'UTF-8') . " dBm\n";
        }

        $msg .= "📊 <b>Status:</b> <b>{$statusBadge}</b>\n"
            . "🔎 <b>Sumber:</b> {$esc($source)}\n"
            . "⏰ <b>Waktu:</b> {$now}\n\n"
            . "🚀 <i>dsBilling NOC System</i>";

        // Override teks dari Template Pesan bila admin mengaktifkannya.
        $rendered = TelegramTemplateService::render('ONU_STATUS', [
            'icon'          => $icon,
            'customer_name' => $esc($customer?->name),
            'customer_code' => $esc($customer?->code),
            'odp'           => $esc($onu->odp?->name),
            'olt_name'      => $esc($onu->olt?->name),
            'pon_port'      => $esc($onu->formatted_pon_port),
            'serial_number' => $esc($onu->serial_number),
            'rx_power'      => $rxPower !== null ? htmlspecialchars((string) round($rxPower, 2), ENT_QUOTES, 'UTF-8') . ' dBm' : '-',
            'status'        => $statusBadge,
            'source'        => $esc($source),
            'time'          => $now,
        ]);
        if ($rendered !== null) $msg = $rendered;

        // Event ONU terpisah dari 'alarm' (ACS) agar status ONU pelanggan dapat
        // dirutekan ke grup berbeda dari alarm perangkat ACS.
        $this->broadcastEvent('onu', $msg, 'HTML');

        // Simpan penanda state.
        if (!$isOnline) {
            if (\Illuminate\Support\Facades\Cache::get($downSinceKey) === null) {
                \Illuminate\Support\Facades\Cache::put($downSinceKey, now()->timestamp, now()->addDay());
            }
        } else {
            \Illuminate\Support\Facades\Cache::forget($downSinceKey);
        }
        \Illuminate\Support\Facades\Cache::put($dedupKey, $publishedStatus, now()->addDay());
        \Illuminate\Support\Facades\Cache::forget($failKey);
    }

    /**
     * Apakah ada insiden jaringan aktif pada ruas ONU ini (PON / ODP / OLT)?
     * Digunakan untuk meredam notifikasi OFFLINE individual saat terjadi mass-outage.
     */
    private function hasActiveIncidentForOnu(\App\Models\ISP\Onu $onu): bool
    {
        $refs = [];
        if (!empty($onu->olt_id) && $onu->pon_port !== null) {
            $refs[] = "OLT-{$onu->olt_id}-PON-{$onu->pon_port}";
        }
        if (!empty($onu->odp_id)) {
            $refs[] = "ODP-{$onu->odp_id}";
        }
        if (!empty($onu->olt_id)) {
            $refs[] = "OLT-{$onu->olt_id}";
        }

        if (empty($refs)) {
            return false;
        }

        return \App\Models\ISP\NetworkIncident::query()
            ->where('status', 'active')
            ->whereIn('reference_id', $refs)
            ->exists();
    }

    private function ticketUrl(mixed $id): string
    {
        $base = 'https://mstore.mstore.id';
        try {
            if (request()) {
                $host = request()->getHost();
                if (!empty($host) && !in_array($host, ['localhost', '127.0.0.1'])) {
                    $scheme = request()->getScheme();
                    $base = "{$scheme}://{$host}";
                }
            }
        } catch (\Throwable) {}

        return $id ? "{$base}/tickets/{$id}" : "{$base}/support/ticket";
    }
}
