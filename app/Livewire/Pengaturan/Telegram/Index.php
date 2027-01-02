<?php

namespace App\Livewire\Pengaturan\Telegram;

use App\Livewire\AdminComponent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Throwable;

class Index extends AdminComponent
{
    public string $activeModule = 'pengaturan';
    public string $activePage = 'telegram';

    public array $bot = [
        'bot_token' => '',
        'bot_username' => '',
        'webhook_url' => '',
        'webhook_secret' => '',
        'parse_mode' => 'HTML',
    ];

    // Daftar Chat ID tujuan. Default KOSONG — admin mengisi ID asli (mis. -100xxxxxxxxxx).
    // Tidak ada ID dummy yang ikut tersimpan agar notifikasi tidak salah kirim.
    public array $chatIds = [];

    public array $templates = [
        [
            'code' => 'INVOICE_UNPAID',
            'name' => 'Reminder Tagihan Belum Lunas',
            'content' => "Halo {{member_name}}, tagihan Anda periode {{invoice_period}} senilai Rp {{invoice_total}} (Jatuh Tempo: {{due_date}}) belum dibayar. Silakan lakukan pembayaran agar layanan tidak terisolir. Terima kasih.",
            'enabled' => true,
        ],
        [
            'code' => 'PAYMENT_RECEIVED',
            'name' => 'Pembayaran Berhasil',
            'content' => "Halo {{member_name}}, kami terima pembayaran tagihan #{{invoice_number}} senilai Rp {{amount}} pada {{payment_time}}. Terima kasih atas kepercayaannya bersama {{company_name}}.",
            'enabled' => true,
        ],
        [
            'code' => 'OUTAGE_ALERT',
            'name' => 'Notifikasi Gangguan Jaringan',
            'content' => "Peringatan Gangguan: {{router_name}} status DOWN sejak {{down_time}}. Impact: {{customer_affected}} pelanggan. Cek segera NOC.",
            'enabled' => true,
        ],
        [
            'code' => 'NOC_ALARM_CRITICAL',
            'name' => 'Alarm NOC Critical',
            'content' => "ALARM CRITICAL - {{alarm_time}}: {{alarm_message}}. Device: {{device_name}} ({{device_ip}}). {{additional_info}}",
            'enabled' => true,
        ],
        [
            'code' => 'TICKET_OPENED',
            'name' => 'Tiket Support Dibuat',
            'content' => "Tiket baru #{{ticket_id}} ({{ticket_priority}}): {{ticket_title}} untuk {{customer_name}}. Segera ditindaklanjuti.",
            'enabled' => true,
        ],
        [
            'code' => 'DAILY_FINANCE',
            'name' => 'Laporan Keuangan Harian',
            'content' => "Rekap Harian {{date}}: Income Rp {{daily_income}}, Expense Rp {{daily_expense}}, Net Rp {{daily_net}}. Tickets Open: {{tickets_open}}. User Online: {{online_users}}.",
            'enabled' => true,
        ],
        [
            'code' => 'ATTENDANCE_CHECKIN',
            'name' => 'Notifikasi Absensi Masuk (Check-In)',
            'content' => "📍 <b>ABSENSI MASUK</b>\n👤 <b>Nama:</b> {{employee_name}}\n💼 <b>Jabatan:</b> {{role}}\n⏰ <b>Waktu:</b> {{time}}\n📊 <b>Status:</b> {{status}}\n💬 <b>Catatan:</b> {{notes}}",
            'enabled' => true,
        ],
        [
            'code' => 'ATTENDANCE_CHECKOUT',
            'name' => 'Notifikasi Absensi Keluar (Check-Out)',
            'content' => "🚪 <b>ABSENSI KELUAR</b>\n👤 <b>Nama:</b> {{employee_name}}\n💼 <b>Jabatan:</b> {{role}}\n⏰ <b>Waktu:</b> {{time}}\n📊 <b>Status:</b> {{status}}\n💬 <b>Catatan:</b> {{notes}}",
            'enabled' => true,
        ],
    ];

    public array $notifications = [
        'notify_olt' => true,
        'notify_onu' => true,
        'notify_hotspot_tr069' => true,
        'notify_acs_alarms' => true,
        'notify_acs_online' => false,
        'notify_pppoe_sessions' => true,
    ];

    public string $testChatId = '';
    public string $testMessage = 'Ini adalah test message dari dsBilling Enterprise via Telegram Bot API.';
    public ?string $testResult = null;
    public ?string $botInfo = null;
    public ?string $webhookInfo = null;
    public string $savedStatus = '';

    public function mount(): void
    {
        parent::mount();
        $this->activeModule = 'pengaturan';
        $this->activePage = 'telegram';

        $savedBot = \App\Models\Setting::getValue('telegram.bot', []);
        if (!empty($savedBot)) {
            $this->bot = array_merge($this->bot, $savedBot);
        }

        // Buang kunci konfigurasi lama yang sudah tidak dipakai (mode webhook adalah satu-satunya
        // mode yang didukung), agar tidak tersimpan kembali saat Save.
        unset($this->bot['use_webhook'], $this->bot['polling_interval']);

        if (empty($this->bot['webhook_url'])) {
            $this->bot['webhook_url'] = url('/api/telegram/webhook');
        }

        $savedChatIds = \App\Models\Setting::getValue('telegram.chatIds', []);
        if (!empty($savedChatIds)) {
            $this->chatIds = $savedChatIds;
        }

        $savedTemplates = \App\Models\Setting::getValue('telegram.templates', []);
        if (!empty($savedTemplates)) {
            $this->templates = $savedTemplates;
        }

        foreach (array_keys($this->notifications) as $notifyKey) {
            $this->notifications[$notifyKey] = (bool) \App\Models\Setting::getValue(
                'telegram.' . $notifyKey,
                $this->notifications[$notifyKey]
            );
        }
    }

    public function authorizeAccess(): void
    {
        if (!Auth::check()) abort(403);
    }

    public function boot(): void
    {
        $this->authorizeAccess();
    }

    public function rules(): array
    {
        return [
            'bot.bot_token' => ['required', 'string', 'max:120'],
            'bot.bot_username' => ['nullable', 'string', 'max:60'],
            'bot.webhook_url' => ['nullable', 'url', 'max:255'],
            'chatIds' => ['array'],
            'chatIds.*.id' => ['nullable', 'string', 'max:64', 'regex:/^(?:-?\d{5,20}|@[A-Za-z0-9_]{4,64})$/'],
            'chatIds.*.events' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'chatIds.*.id.regex' => 'Chat ID harus berupa angka (contoh: -1001234567890 atau 123456789) atau @username.',
        ];
    }

    public function save(): void
    {
        try {
            $valid = $this->validate();

            // Buang baris Chat ID yang kosong sebelum disimpan agar tidak ada entri invalid.
            $chatIds = array_values(array_filter(
                $this->chatIds,
                fn ($c) => trim((string) ($c['id'] ?? '')) !== ''
            ));

            \App\Models\Setting::setValue('telegram.bot', $this->bot);
            \App\Models\Setting::setValue('telegram.chatIds', $chatIds);
            \App\Models\Setting::setValue('telegram.templates', $this->templates);

            foreach ($this->notifications as $notifyKey => $enabled) {
                \App\Models\Setting::setValue('telegram.' . $notifyKey, (bool) $enabled);
            }

            $this->savedStatus = 'success';
            session()->flash('success', 'Konfigurasi Telegram Bot disimpan.');
        } catch (Throwable $e) {
            $this->savedStatus = 'error';
            $this->addError('bot', 'Gagal simpan: ' . $e->getMessage());
        }
    }

    public function getBotInfo(): void
    {
        try {
            if (empty($this->bot['bot_token'])) {
                $this->botInfo = 'Isi dulu Bot Token (dari @BotFather).';
                return;
            }
            $resp = Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->get('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/getMe');
            if ($resp->successful() && ($resp->json('ok') ?? false)) {
                $u = $resp->json('result') ?? [];
                $this->botInfo = "Bot Aktif: @" . ($u['username'] ?? '?') . " (ID: " . ($u['id'] ?? '?') . ") - " . ($u['first_name'] ?? '');
                if (empty($this->bot['bot_username'])) $this->bot['bot_username'] = (string)($u['username'] ?? '');
            } else {
                $this->botInfo = 'Gagal ambil info bot: ' . substr($resp->body(), 0, 200);
            }
        } catch (Throwable $e) {
            $this->botInfo = 'ERROR: ' . $e->getMessage();
        }
    }

    public function getWebhookInfo(): void
    {
        try {
            if (empty($this->bot['bot_token'])) {
                $this->webhookInfo = 'Isi dulu Bot Token.';
                return;
            }
            $resp = Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->get('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/getWebhookInfo');
            if ($resp->successful()) {
                $this->webhookInfo = 'Webhook Info: ' . substr($resp->body(), 0, 500);
            } else {
                $this->webhookInfo = 'Gagal get webhook info: ' . substr($resp->body(), 0, 200);
            }
        } catch (Throwable $e) {
            $this->webhookInfo = 'ERROR: ' . $e->getMessage();
        }
    }

    public function setWebhook(): void
    {
        try {
            if (empty($this->bot['bot_token']) || empty($this->bot['webhook_url'])) {
                $this->webhookInfo = 'Bot Token & Webhook URL wajib diisi.';
                return;
            }
            $url = 'https://api.telegram.org/bot' . $this->bot['bot_token'] . '/setWebhook';
            $data = ['url' => $this->bot['webhook_url']];
            if (!empty($this->bot['webhook_secret'])) $data['secret_token'] = $this->bot['webhook_secret'];
            $resp = Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->post($url, $data);
            if ($resp->successful()) {
                $this->webhookInfo = 'Webhook SET: ' . substr($resp->body(), 0, 200);
            } else {
                $this->webhookInfo = 'Gagal set webhook: ' . substr($resp->body(), 0, 200);
            }
        } catch (Throwable $e) {
            $this->webhookInfo = 'ERROR: ' . $e->getMessage();
        }
    }

    public function deleteWebhook(): void
    {
        try {
            if (empty($this->bot['bot_token'])) return;
            $resp = Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->get('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/deleteWebhook');
            $this->webhookInfo = 'Webhook DELETE: ' . ($resp->body() ?? '');
        } catch (Throwable $e) {
            $this->webhookInfo = 'ERROR: ' . $e->getMessage();
        }
    }

    public function sendTest(): void
    {
        try {
            if (empty($this->bot['bot_token']) || empty($this->testChatId)) {
                $this->testResult = 'Isi Bot Token dan Chat ID terlebih dahulu.';
                return;
            }
            $resp = Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->post('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/sendMessage', [
                'chat_id' => $this->testChatId,
                'text' => $this->testMessage,
                'parse_mode' => $this->bot['parse_mode'] ?: 'HTML',
            ]);
            if ($resp->successful() && ($resp->json('ok') ?? false)) {
                $r = $resp->json('result') ?? [];
                $this->testResult = 'OK: Message #' . ($r['message_id'] ?? '?') . ' terkirim ke ' . $this->testChatId . '.';
            } else {
                $this->testResult = 'Gagal kirim: ' . substr($resp->body(), 0, 250);
            }
        } catch (Throwable $e) {
            $this->testResult = 'ERROR: ' . $e->getMessage();
        }
    }

    
    public function sendTestRedaman(): void
    {
        try {
            if (empty($this->bot['bot_token']) || empty($this->testChatId)) {
                $this->testResult = 'Isi Bot Token dan Chat ID terlebih dahulu untuk test Redaman.';
                return;
            }

            // Data simulasi untuk test
            $data = [
                'customer_id' => '121635119534',
                'clid' => 'GPON00-D2-MLP-3BNG',
                'port' => '1/1/01/9/25/1:2045',
                'serial_number' => 'FHTTC1E921C6',
                'olt_rx' => '-29.668',
                'onu_rx' => '-25.69',
                'onu_type' => 'HG6245N',
                'ip_address' => '36.70.37.219',
                'distance' => '5065',
                'package' => 'HSIE300M',
                'profile_up' => 'UP-337920KB0',
                'profile_down' => 'DOWN-337920KB0',
                'start_time' => '2026-07-03 04:52:38',
                'end_time' => '',
                'upload' => '66.59 GB',
                'download' => '841.25 GB',
                'connection_status' => 'Online',
            ];

            // Panggil format dari TelegramService
            // Kita gunakan logic manual di sini khusus untuk direct return feedback test result
            $message = "dsbilling Resume: Redaman TINGGI ?\n";
            $message .= "---------------------------\n";
            $message .= "Nomor ID: " . ($data['customer_id'] ?? '-') . "\n";
            $message .= "ONU Status: ONLINE ?\n";
            $message .= "CLID: " . ($data['clid'] ?? '-') . "\n";
            $message .= "Port: " . ($data['port'] ?? '-') . "\n";
            $message .= "ONT S/N: " . ($data['serial_number'] ?? '-') . "\n";
            $message .= "OLT Rx dBm: " . ($data['olt_rx'] ?? '-') . "\n";
            $message .= "ONU Rx dBm: " . ($data['onu_rx'] ?? '-') . " ?\n";
            $message .= "ONU Type: " . ($data['onu_type'] ?? '-') . "\n";
            $message .= "IP Global: " . ($data['ip_address'] ?? '-') . "\n";
            $message .= "Jarak: " . ($data['distance'] ?? '-') . "\n";
            $message .= "----------------------\n";
            $message .= "Paket: " . ($data['package'] ?? '-') . " ??\n";
            $message .= "Profile: " . ($data['profile_up'] ?? '-') . "\n";
            $message .= "Profile: " . ($data['profile_down'] ?? '-') . "\n";
            $message .= "----------------------\n";
            $message .= "Mulai: " . ($data['start_time'] ?? '-') . "\n";
            $message .= "Selesai: " . ($data['end_time'] ?? '') . "\n";
            $message .= "Upload: " . ($data['upload'] ?? '-') . "\n";
            $message .= "Download: " . ($data['download'] ?? '-') . "\n";
            $message .= "Status Koneksi: " . ($data['connection_status'] ?? 'Online') . "\n";

            $resp = \Illuminate\Support\Facades\Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->post('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/sendMessage', [
                'chat_id' => $this->testChatId,
                'text' => $message,
                'parse_mode' => 'HTML',
            ]);

            if ($resp->successful() && ($resp->json('ok') ?? false)) {
                $r = $resp->json('result') ?? [];
                $this->testResult = 'OK: Peringatan Redaman (Msg #' . ($r['message_id'] ?? '?') . ') terkirim ke ' . $this->testChatId . '.';
            } else {
                $this->testResult = 'Gagal kirim format Redaman: ' . substr($resp->body(), 0, 250);
            }
        } catch (\Throwable $e) {
            $this->testResult = 'ERROR: ' . $e->getMessage();
        }
    }

    public function sendTestAttendance(): void
    {
        try {
            if (empty($this->bot['bot_token']) || empty($this->testChatId)) {
                $this->testResult = 'Isi Bot Token dan Chat ID terlebih dahulu untuk test Absensi.';
                return;
            }

            $user = Auth::user();
            $name = htmlspecialchars($user ? $user->name : 'Teknisi Lapangan Test');
            $role = 'Teknisi Lapangan';
            $branch = 'Cabang Utama';
            $time = now()->format('H:i:s') . ' WIB';
            $date = now()->translatedFormat('d F Y');

            $message = "📍 <b>[TEST] ABSENSI MASUK (CHECK-IN)</b>\n\n"
                . "👤 <b>Nama:</b> {$name}\n"
                . "💼 <b>Jabatan:</b> {$role}\n"
                . "🏢 <b>Cabang:</b> {$branch}\n"
                . "🗓️ <b>Tanggal:</b> {$date}\n"
                . "⏰ <b>Waktu Absen:</b> {$time}\n"
                . "📊 <b>Status:</b> 🟢 TEPAT WAKTU (Test Uji Coba)\n"
                . "💬 <b>Catatan:</b> Uji coba notifikasi bot Telegram dsBilling\n"
                . "📍 <a href=\"https://www.google.com/maps?q=-6.200000,106.816666\">Lihat Lokasi GPS (Google Maps)</a>\n\n"
                . "🚀 <i>dsBilling Workforce Bot</i>";

            $resp = \Illuminate\Support\Facades\Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->post('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/sendMessage', [
                'chat_id' => $this->testChatId,
                'text' => $message,
                'parse_mode' => 'HTML',
            ]);

            if ($resp->successful() && ($resp->json('ok') ?? false)) {
                $r = $resp->json('result') ?? [];
                $this->testResult = 'OK: Notifikasi Absensi (Msg #' . ($r['message_id'] ?? '?') . ') berhasil terkirim ke ' . $this->testChatId . '.';
            } else {
                $this->testResult = 'Gagal kirim test Absensi: ' . substr($resp->body(), 0, 250);
            }
        } catch (\Throwable $e) {
            $this->testResult = 'ERROR: ' . $e->getMessage();
        }
    }

    public function sendTestNetworkAlert(): void
    {
        try {
            if (empty($this->bot['bot_token']) || empty($this->testChatId)) {
                $this->testResult = 'Isi Bot Token dan Chat ID terlebih dahulu untuk test Notifikasi Jaringan.';
                return;
            }

            $now = now()->format('d M Y - H:i:s') . ' WIB';
            $message = "🔴 <b>[TEST] STATUS PERANGKAT JARINGAN</b>\n\n"
                . "📡 <b>Perangkat:</b> Core-MikroTik-CCR1036 (Simulasi Uji Coba)\n"
                . "🏷️ <b>Tipe:</b> Router MikroTik\n"
                . "🌐 <b>IP Address:</b> <code>192.168.88.1</code>\n"
                . "📊 <b>Status:</b> <b>GANGGUAN (OFFLINE / DOWN)</b>\n"
                . "⏰ <b>Waktu:</b> {$now}\n"
                . "📝 <b>Detail:</b> Uji coba deteksi offline: Router tidak merespons ping / API connection timeout.\n\n"
                . "🚀 <i>dsBilling NOC System</i>";

            $resp = \Illuminate\Support\Facades\Http::timeout(10)->withOptions(['force_ip_resolve' => 'v4'])->post('https://api.telegram.org/bot' . $this->bot['bot_token'] . '/sendMessage', [
                'chat_id' => $this->testChatId,
                'text' => $message,
                'parse_mode' => 'HTML',
            ]);

            if ($resp->successful() && ($resp->json('ok') ?? false)) {
                $r = $resp->json('result') ?? [];
                $this->testResult = 'OK: Notifikasi Jaringan/MikroTik (Msg #' . ($r['message_id'] ?? '?') . ') berhasil terkirim ke ' . $this->testChatId . '.';
            } else {
                $this->testResult = 'Gagal kirim test Notifikasi Jaringan: ' . substr($resp->body(), 0, 250);
            }
        } catch (\Throwable $e) {
            $this->testResult = 'ERROR: ' . $e->getMessage();
        }
    }

    public function addChatId(): void
    {
        $this->chatIds[] = ['id' => '', 'name' => 'Baru', 'type' => 'private', 'enabled' => true, 'events' => ''];
    }

    public function removeChatId(int $i): void
    {
        if (isset($this->chatIds[$i])) unset($this->chatIds[$i]);
        $this->chatIds = array_values($this->chatIds);
    }

    public function render()
    {
        return view('livewire.pengaturan.telegram.index');
    }
}

