<?php

declare(strict_types=1);

namespace App\Services\Notifications\WhatsApp;

/**
 * SSOT: WhatsApp Template Engine.
 *
 * Semua template billing harus di-render dari sini TIDAK dari inline string di berbagai listener.
 * Prinsip: Single Source of Truth untuk teks WA pelanggan ISP Indonesia.
 *
 * Output = STRING (plain text WhatsApp, support emote dan new line).
 *
 * Placeholder convention: array key-value pas ke dalam each function.
 */
final class WaTemplateEngine
{
    private const BRAND = 'dsBilling Enterprise';
    private const SUPPORT_WA = '08xx-xxxx-xxxx (CS)';

    public function __construct(
        private readonly ?string $brandName = null,
        private readonly ?string $supportWa = null,
    ) {}

    /** 1. Notifikasi TAGIHAN BARU dibuat (hari H = tanggal generate) */
    public function invoiceCreated(array $d): string
    {
        $invNo = $this->e($d['invoice_number'] ?? '-');
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $periode = $this->e($d['period'] ?? date('F Y'));
        $total = $this->rp((float)($d['total_amount'] ?? 0));
        $due = $this->e($d['due_date'] ?? '-');
        $paket = $this->e($d['package_name'] ?? '');
        return "📩 *NOTIFIKASI TAGIHAN BARU*\n\n"
            . "Yth. *{$nama}*\n\n"
            . "Tagihan Internet Anda untuk periode *{$periode}* sudah tersedia.\n\n"
            . "📄 No. Invoice : *{$invNo}*\n"
            . ($paket ? "📦 Paket      : {$paket}\n" : "")
            . "💵 Tagihan    : *{$total}*\n"
            . "⏳ Jatuh Tempo: *{$due}*\n\n"
            . "⚠️ Segera lakukan pembayaran sebelum jatuh tempo untuk menghindari pembatasan akses.\n\n"
            . "Pembayaran:\n"
            . "  • Transfer Bank: " . ($this->e($d['bank_accounts_text'] ?? 'Lihat di portal') . "\n")
            . "  • Link Bayar   : " . ($this->e($d['payment_link'] ?? 'Lihat portal pelanggan') . "\n\n")
            . "Ketik *\"bayar\"* tanpa tanda kutip untuk link pembayaran cepat.\n\n"
            . "Terima kasih 🙏\n— " . $this->brand();
    }

    /** Notifikasi Pelanggan Baru Dibuat */
    public function customerCreated(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $paket = $this->e($d['package_name'] ?? ($d['paket'] ?? '-'));
        $due = $this->e($d['due_date'] ?? ($d['tanggal_jatuh_tempo'] ?? '-'));
        $serviceType = strtolower($d['service_type'] ?? ($d['layanan'] ?? 'pppoe'));
        
        $portalUrl = rtrim(config('app.url'), '/') . '/login/customer';
        $portalUser = $this->e($d['portal_username'] ?? ($d['username'] ?? '-'));
        $rawPortalPass = $d['portal_password'] ?? null;
        $hasPortalPass = $rawPortalPass !== null && trim((string) $rawPortalPass) !== '';
        $portalPassLine = $hasPortalPass
            ? "• Password    : *" . $this->e((string) $rawPortalPass) . "*\n"
            : "• Password    : _(Gunakan kata sandi Anda sebelumnya)_\n";

        $isPortalOnly = !empty($d['portal_only']);
        $introLine = $isPortalOnly
            ? "Terima kasih telah bergabung dengan layanan kami. Akun Portal Pelanggan Anda telah siap digunakan.\n\n"
            : "Terima kasih telah bergabung dengan layanan internet kami. Layanan Anda telah aktif.\n\n";

        $msg = "🎉 *SELAMAT DATANG!*\n\n"
            . "Halo *{$nama}*,\n"
            . $introLine
            . "📋 *INFORMASI LANGGANAN*\n"
            . "• Nama Pelanggan : *{$nama}*\n"
            . "• Paket          : *{$paket}*\n"
            . "• Jatuh Tempo    : *{$due}*\n\n";

        if ($serviceType === 'hotspot') {
            $hotspotUser = $this->e($d['hotspot_username'] ?? ($d['username'] ?? '-'));
            $hotspotPass = $this->e($d['hotspot_password'] ?? ($d['password'] ?? '-'));
            $msg .= "📶 *AKUN LOGIN HOTSPOT*\n"
                . "• Username Hotspot : *{$hotspotUser}*\n"
                . "• Password Hotspot : *{$hotspotPass}*\n\n";
        }

        $msg .= "📱 *LOGIN PORTAL CUSTOMER*\n"
            . "Akses info tagihan, profil, dan layanan Anda melalui portal:\n"
            . "• Link Portal : {$portalUrl}\n"
            . "• Username    : *{$portalUser}*\n"
            . $portalPassLine . "\n"
            . "Simpan pesan ini dan segera ganti kata sandi secara berkala demi keamanan.\n"
            . "Terima kasih 🙏\n— " . $this->brand();

        return $msg;
    }

    /** 2. Reminder tagihan H-3 / H-1 sebelum jatuh tempo */
    public function invoiceReminder(array $d, string $stage = 'h-1'): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $invNo = $this->e($d['invoice_number'] ?? '-');
        $total = $this->rp((float)($d['total_amount'] ?? 0));
        $due = $this->e($d['due_date'] ?? '-');
        $sisa = (int)($d['days_remaining'] ?? 0);
        $payLink = !empty($d['payment_link']) ? "👉 *Link Bayar Instan (1-Tap):*\n" . $this->e($d['payment_link']) . "\n\n" : "";

        if ($stage === 'h+1') {
            return "🔴 *PEMBERITAHUAN: TAGIHAN SUDAH LEWAT JATUH TEMPO*\n\n"
                . "Yth. *{$nama}*\n\n"
                . "Tagihan Anda (No. Invoice: *{$invNo}*) sudah memasuki *HARI KE-1 SETELAH JATUH TEMPO*.\n\n"
                . "💵 Tagihan  : *{$total}*\n"
                . "📅 Jatuh Tempo: {$due} (1 hari lalu)\n\n"
                . "⚠️ *AKSI DIBUTUHKAN:* Layanan Anda otomatis dibatasi (isolir) mulai pukul 00:00 WIB sejak jatuh tempo terlewat. Segera lunasi agar akses kembali *normal otomatis* (maks. 3 menit).\n\n"
                . $payLink
                . "Ketik *\"bayar\"* untuk info pembayaran.\n\n"
                . "Mohon maaf atas ketidaknyamanannya.\nTerima kasih.\n— " . $this->brand();
        }

        if ($stage === 'h-3') {
            return "🟡 *REMINDER TAGIHAN H-3 JATUH TEMPO*\n\n"
                . "Yth. *{$nama}*\n\n"
                . "Tagihan No. *{$invNo}* akan jatuh tempo dalam *{$sisa} hari* ({$due}).\n\n"
                . "💵 Total: *{$total}*\n\n"
                . $payLink
                . "Segera lakukan pembayaran untuk kenyamanan layanan Anda.\n"
                . "Terima kasih.\n— " . $this->brand();
        }

        // Default: H-1
        return "🔴 *REMINDER TAGIHAN H-1 JATUH TEMPO*\n\n"
            . "Yth. *{$nama}*\n\n"
            . "⏰ Tagihan No. *{$invNo}* akan jatuh tempo *BESOK ({$due})*.\n\n"
            . "💵 Total: *{$total}*\n\n"
            . "⚠️ Lewati batas waktu besok = akses Internet OTOMATIS dibatasi mulai jam 00:00 WIB.\n\n"
            . $payLink
            . "Terima kasih 🙏\n— " . $this->brand();
    }

    /** 3. Konfirmasi PEMBAYARAN SUKSES (sudah diimplementasi di InvoicePaidListener — jaga konsistensi) */
    public function paymentSuccess(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $invNo = $this->e($d['invoice_number'] ?? '-');
        $paidAmount = $this->rp((float)($d['paid_amount'] ?? 0));
        $tanggal = $this->e($d['paid_at'] ?? now()->format('d M Y H:i'));
        $resi = $this->e($d['payment_receipt'] ?? '-');
        return "✅ *PEMBAYARAN DITERIMA*\n\n"
            . "Yth. *{$nama}*\n\n"
            . "Terima kasih, pembayaran Anda sudah diverifikasi otomatis ✅\n\n"
            . "🧾 No. Resi  : *{$resi}*\n"
            . "📄 Invoice    : *{$invNo}*\n"
            . "💵 Dibayar    : *{$paidAmount}*\n"
            . "🕒 Waktu      : {$tanggal}\n\n"
            . "🚀 Layanan Anda sedang dalam proses *reaktivasi otomatis* (maks. 3 menit).\n"
            . "Jika masih belum bisa akses, silakan restart ONU/Modem Anda.\n\n"
            . "Simpan resi ini sebagai bukti pembayaran resmi.\n\n"
            . "Terima kasih atas kepercayaan Anda 🙏\n— " . $this->brand();
    }

    /** 4. Notifikasi ISOLIR karena UNPAID */
    public function serviceSuspended(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $invNo = $this->e($d['invoice_number'] ?? '-');
        $sisa = $this->rp((float)($d['outstanding_amount'] ?? 0));
        $payLink = !empty($d['payment_link']) ? "👉 *Link Bayar & Reaktivasi Instan (1-Tap):*\n" . $this->e($d['payment_link']) . "\n\n" : "";
        return "⛔ *LAYANAN DIBATASI (ISOLIR)*\n\n"
            . "Yth. *{$nama}*\n\n"
            . "Kami informasikan akses Internet Anda saat ini *DIBATASI (ISOLIR)* karena tagihan belum lunas.\n\n"
            . "📄 Invoice : *{$invNo}*\n"
            . "💵 Tunggakan: *{$sisa}*\n\n"
            . $payLink
            . "⏱️ Setelah pembayaran diverifikasi (maks. 3 menit), layanan kembali *NORMAL OTOMATIS* tanpa perlu restart modem.\n\n"
            . "Untuk bantuan hubungi CS: {$this->wa()}.\n\n"
            . "Mohon maaf atas ketidaknyamanannya.\n— " . $this->brand();
    }

    /** 5. Notifikasi AKTIVASI ULANG setelah bayar */
    public function serviceReactivated(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $package = $this->e($d['package_name'] ?? 'Layanan');
        $speed = $this->e($d['bandwidth_text'] ?? '');
        return "🎯 *LAYANAN BERHASIL DI-AKTIVASI KEMBALI*\n\n"
            . "Yth. *{$nama}*\n\n"
            . "Selamat! Layanan Anda *SUDAH KEMBALI NORMAL*.✅\n\n"
            . "📦 Paket    : {$package}\n"
            . ($speed ? "📶 Bandwidth: {$speed}\n" : "")
            . "🕒 Diverifikasi pada: " . now()->format('d M Y H:i') . "\n\n"
            . "Jika masih lambat, silakan restart ONU/Modem (cabut colokan listrik 10 detik, pasang kembali).\n\n"
            . "Happy browsing! 🚀\n— " . $this->brand();
    }

    /** 6. Broadcast Info GANGGUAN / MAINTENANCE */
    public function networkAnnouncement(array $d, string $type = 'maintenance'): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan Yth.');
        $lokasi = $this->e($d['affected_area'] ?? 'Area tertentu');
        $waktu = $this->e($d['schedule_text'] ?? '');
        $estimasi = $this->e($d['eta_text'] ?? '-');
        $deskripsi = $this->e($d['description'] ?? '-');
        if ($type === 'outage') {
            return "⚠️ *INFO GANGGUAN TERDETEKSI*\n\n"
                . "Yth. *{$nama}*\n\n"
                . "Sistem otomatis mendeteksi gangguan pada layanan Anda.\n\n"
                . "📍 Area terdampak: {$lokasi}\n"
                . "🕒 Waktu mulai   : {$waktu}\n"
                . "🛠️  Deskripsi     : {$deskripsi}\n"
                . "⏳ Estimasi selesai: *{$estimasi}*\n\n"
                . "Tim teknisi kami sudah sedang bekerja untuk pemulihan segera.\n\n"
                . "Lapor gangguan lain ketik *\"gangguan\"* (buat tiket otomatis).\n"
                . "Status koneksi Anda: ketik *\"status\"*.\n\n"
                . "Mohon doa dan kesabarannya.\n— " . $this->brand();
        }
        return "🔧 *JADWAL MAINTENANCE BERKALA*\n\n"
            . "Yth. *{$nama}*\n\n"
            . "Kami informasikan akan ada kegiatan maintenance / peningkatan jaringan:\n\n"
            . "📍 Area        : {$lokasi}\n"
            . "🕒 Waktu       : {$waktu}\n"
            . "📋 Tujuan      : {$deskripsi}\n"
            . "⏳ Durasi      : *{$estimasi}*\n\n"
            . "Selama maintenance, layanan Anda akan terputus / tidak stabil (flapping).\n"
            . "Kami upayakan selesai sesuai estimasi.\n\n"
            . "Mohon maaf atas ketidaknyamanannya.\n— " . $this->brand();
    }

    /** --- TEMPLATES BOT INTERAKTIF (Command Response) --- */

    public function botResponseTagihan(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $items = (array)($d['invoices'] ?? []);
        if (count($items) === 0) {
            return "🎉 *{$nama}*\n\nTIDAK ADA TAGIHAN AKTIF. Semua tagihan Anda dalam status LUNAS.\n\nUntuk paket aktif: ketik *\"status\"*.\n— " . $this->brand();
        }
        $total = 0;
        $rows = [];
        foreach ($items as $inv) {
            $amount = (float)($inv['total_amount'] ?? 0) - (float)($inv['paid_amount'] ?? 0);
            $total += $amount;
            $rows[] = "📄 No. *" . ($this->e($inv['invoice_number'] ?? '')) . "*\n"
                    . "   📅 Jth.Tempo: " . ($this->e($inv['due_date'] ?? '-')) . "\n"
                    . "   💵 Sisa: *" . $this->rp($amount) . "*";
        }
        return "📋 *DAFTAR TAGIHAN AKTIF* - {$nama}\n\n"
            . implode("\n\n", $rows)
            . "\n\n━━━━━━━━━━━━━━━━\n💵 *TOTAL TAGIHAN: {$this->rp($total)}*\n━━━━━━━━━━━━━━━━\n\n"
            . "Ketik *\"bayar\"* untuk langsung ke link pembayaran semua tagihan.\n"
            . "Ketik *\"status\"* untuk cek status koneksi Internet Anda.\n\n"
            . "Terima kasih 🙏\n— " . $this->brand();
    }

    public function botResponseStatus(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $status = $this->e($d['service_status'] ?? 'unknown');
        $statusBadge = match (strtolower($status)) {
            'active', 'online', 'connected' => '✅ *TERKONEKSI*',
            'suspended', 'isolir', 'suspend' => '⛔ *TERBATASI / ISOLIR*',
            'disconnected', 'offline' => '⚠️ *OFFLINE*',
            default => 'ℹ️ *' . strtoupper($status) . '*',
        };
        $paket = $this->e($d['package_name'] ?? '-');
        $bw = $this->e($d['bandwidth'] ?? '-');
        $ip = $this->e($d['ip_address'] ?? '-');
        $lastSeen = $this->e($d['last_online_at'] ?? '-');
        $pppoe = $this->e($d['pppoe_username'] ?? '-');

        return "🛜 *STATUS LAYANAN* - {$nama}\n\n"
            . "Status : {$statusBadge}\n\n"
            . "📦 Paket    : {$paket}\n"
            . "📶 Bandwidth: {$bw}\n"
            . "👤 PPPoE    : {$pppoe}\n"
            . "🌐 IP Publik: {$ip}\n"
            . "🕒 Terakhir online : {$lastSeen}\n\n"
            . "Jika status masih *OFFLINE* 10+ menit, ketik *\"gangguan\"* untuk lapor tiket otomatis.\n\n"
            . "— " . $this->brand();
    }

    public function botResponseBayar(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $total = $this->rp((float)($d['total_outstanding'] ?? 0));
        $link = $this->e($d['payment_link'] ?? '#');
        $bankText = $this->e($d['bank_accounts_text'] ?? 'Lihat di portal pelanggan');

        return "💳 *LINK PEMBAYARAN CEPAT* - {$nama}\n\n"
            . "Total yang harus dibayar: *{$total}*\n\n"
            . "━━━━━━━━━━━━━━━\n"
            . "👉 BAYAR SEKARANG:\n"
            . "   🔗 {$link}\n"
            . "━━━━━━━━━━━━━━━\n\n"
            . "Klik link di atas untuk bayar via:\n"
            . "   • QRIS (scan langsung dari HP)\n"
            . "   • Virtual Account semua Bank (BCA/BRI/BNI/Mandiri)\n"
            . "   • E-Wallet: GoPay/DANA/OVO/ShopeePay\n"
            . "   • Retail: Indomaret/Alfamart\n\n"
            . "💼 Transfer Manual:\n{$bankText}\n\n"
            . "Setelah transfer, verifikasi OTOMATIS maks. 1 menit.\n"
            . "Jika >10 menit belum terverifikasi, kirim bukti transfer ke CS: {$this->wa()}.\n\n"
            . "Terima kasih 🙏\n— " . $this->brand();
    }

    public function botResponseGangguan(array $d): string
    {
        $nama = $this->e($d['customer_name'] ?? 'Pelanggan');
        $tiket = $this->e($d['ticket_number'] ?? '-');
        $judul = $this->e($d['ticket_title'] ?? 'Gangguan Layanan');
        $kategori = $this->e($d['category'] ?? 'Gangguan Internet');
        $estimasi = $this->e($d['eta_response_text'] ?? 'Maks. 2 jam');

        return "🎫 *TIKET PENGADUAN DIBUAT*\n\n"
            . "Terima kasih *{$nama}*, laporan Anda sudah kami terima.\n\n"
            . "🧾 No. Tiket : *{$tiket}*\n"
            . "📋 Judul     : {$judul}\n"
            . "🏷️  Kategori  : {$kategori}\n"
            . "⏱️ Respon Maks: Teknisi akan menghubungi Anda dalam *{$estimasi}*\n\n"
            . "Untuk bantuan darurat, hubungi CS: {$this->wa()}.\n"
            . "Anda akan mendapat update status tiket via WhatsApp ini otomatis.\n\n"
            . "Mohon kesabarannya 🙏\n— " . $this->brand();
    }

    public function botHelp(): string
    {
        return "🤖 *BANTUAN BOT dsBilling*\n\n"
            . "Berikut perintah yang tersedia:\n\n"
            . "  🏷️  *tagihan*  → Daftar tagihan aktif\n"
            . "  🛜 *status*   → Status paket & koneksi\n"
            . "  💳 *bayar*    → Link pembayaran cepat\n"
            . "  🎫 *gangguan* → Buat tiket laporan gangguan\n"
            . "  🆘 *bantuan*  → Menu bantuan (menu ini)\n\n"
            . "Ketik perintah di atas tanpa tanda kutip (case-insensitive).\n\n"
            . "CS 24/7: {$this->wa()}\n— " . $this->brand();
    }

    public function botGreeting(?string $nama = null): string
    {
        $sapaan = $nama ? "Halo *{$this->e($nama)}*! 👋" : "Halo! 👋";
        return "{$sapaan}\nSelamat datang di *Bot Layanan " . $this->brand() . "*.\n\n"
            . "Saya bisa bantu Anda untuk:\n\n"
            . "  📋 Lihat daftar tagihan\n"
            . "  🛜 Cek status koneksi\n"
            . "  💳 Bayar via QRIS/VA/E-Wallet\n"
            . "  🎫 Lapor gangguan (buat tiket)\n\n"
            . "Ketik salah satu perintah: *tagihan* • *status* • *bayar* • *gangguan*\n\n"
            . "— " . $this->brand();
    }

    // ---------- helpers ----------
    // ================================================================
    //  TICKET NOTIFICATIONS (Support → Teknisi & Grup WA)
    // ================================================================

    /**
     * Format blok identitas target tiket (Objek Jaringan / Calon Pelanggan PSB / Pelanggan Terdaftar)
     * Lengkap dengan detail teknis infrastruktur (ODP, ODC, Port, ONU, PPPoE).
     */
    private function formatTicketTargetBlock(array $d): string
    {
        $isNetwork = !empty($d['is_network_object']);
        $lines = [];

        if ($isNetwork) {
            $objName = $this->e($d['object_name'] ?? ($d['customer_name'] !== 'Pelanggan' ? $d['customer_name'] : ($d['title'] ?? 'Infrastruktur Jaringan')));
            $lines[] = "🌐 Objek Jaringan: *{$objName}*";
            if (!empty($d['contact_phone']) && $d['contact_phone'] !== '-') {
                $lines[] = "📞 PIC / Kontak: " . $this->e($d['contact_phone']);
            }
        } elseif (!empty($d['is_psb'])) {
            $custName = $this->e($d['customer_name'] ?? 'Calon Pelanggan');
            $lines[] = "👤 Calon Pelanggan: *{$custName}*";
            if (!empty($d['contact_phone']) && $d['contact_phone'] !== '-') {
                $lines[] = "📞 No. HP: " . $this->e($d['contact_phone']);
            }
        } else {
            $custName = $this->e($d['customer_name'] ?? 'Pelanggan');
            $custCode = !empty($d['customer_code']) ? " (" . $this->e($d['customer_code']) . ")" : "";
            $lines[] = "👤 Pelanggan: *{$custName}{$custCode}*";
            if (!empty($d['contact_phone']) && $d['contact_phone'] !== '-') {
                $lines[] = "📞 No. HP: " . $this->e($d['contact_phone']);
            }
        }

        // Detail infrastruktur teknis (ODP / ODC / Port / OLT)
        if (!empty($d['network_details'])) {
            $net = preg_replace('/^(ODP:\s*)+/i', '', trim((string)$d['network_details']));
            $lines[] = "📦 Objek / ODP: " . $this->e($net);
        }
        // Detail Perangkat (ONU Modem / PPPoE / Hotspot)
        if (!empty($d['device_details'])) {
            $lines[] = "📡 Perangkat: " . $this->e($d['device_details']);
        }

        return implode("\n", $lines);
    }

    /** Notifikasi tiket BARU MASUK ke NOC / Grup WhatsApp */
    public function ticketCreated(array $d): string
    {
        $code  = $this->e($d['ticket_code'] ?? ($d['ticket_id'] ? ('TKT-' . $d['ticket_id']) : 'TKT-BARU'));
        $tech  = $this->e($d['technician_name'] ?? 'Belum Ditugaskan');
        $catRaw = strtolower((string)($d['category'] ?? 'internet'));
        $tipe  = match($catRaw) {
            'internet' => 'PERBAIKAN',
            'installation', 'psb' => 'PEMASANGAN (PSB)',
            'billing' => 'BILLING',
            default => strtoupper((string)($d['category'] ?? 'PERBAIKAN'))
        };
        $subj  = $this->e($d['title'] ?? '-');
        $prioRaw = strtolower((string)($d['priority'] ?? 'medium'));
        $prio  = match($prioRaw) {
            'low' => '🟢 RENDAH',
            'medium' => '🟡 SEDANG',
            'high' => '🟠 TINGGI',
            'critical' => '🔴 KRITIS',
            default => '🟢 ' . strtoupper($prioRaw),
        };
        $addr  = $this->e($d['customer_address'] ?? ($d['address'] ?? '-'));
        if (trim($addr) === '') $addr = '-';
        $mapsUrl = $this->resolveMapsUrl($d['latitude'] ?? null, $d['longitude'] ?? null, $d['maps_url'] ?? null);
        $locLine = $mapsUrl ? "\n🗺️ Peta GPS: {$mapsUrl}" : "";
        $id    = $d['ticket_id'] ?? ($d['id'] ?? '');
        $url   = $this->ticketUrl($id);

        $targetBlock = $this->formatTicketTargetBlock($d);

        $desc = !empty($d['description']) ? trim((string)$d['description']) : '';
        $descLine = ($desc !== '' && $desc !== '-' && $desc !== $subj) ? "\n💬 Keluhan: " . $this->e($desc) : "";

        $durasi = !empty($d['estimated_duration']) ? $this->e($d['estimated_duration']) : null;
        $slaDue = !empty($d['sla_due_at']) ? $this->e($d['sla_due_at']) : null;
        $slaBlock = "";
        if ($durasi) {
            $slaBlock .= "\n⏳ Estimasi Pengerjaan: *{$durasi}*";
        }
        if ($slaDue) {
            $slaBlock .= "\n🎯 Target Selesai (SLA): *{$slaDue} WIB*";
        }

        return "🎫 *TIKET BARU: {$code}*\n\n"
            . "Yang ditugaskan :\n"
            . "👷 Teknisi: *{$tech}*\n"
            . "📌 Tipe: {$tipe}\n"
            . $targetBlock . "\n"
            . "📝 Subjek: {$subj}"
            . $descLine . "\n"
            . "⚡ Prioritas: {$prio}"
            . $slaBlock . "\n"
            . "📍 Alamat: {$addr}"
            . $locLine . "\n\n"
            . "🔗 Detail: {$url}\n\n"
            . "🚀 Sistem";
    }

    /** Notifikasi tiket DIASSIGN ke teknisi / Grup */
    public function ticketAssigned(array $d): string
    {
        $code  = $this->e($d['ticket_code'] ?? ($d['ticket_id'] ? ('TKT-' . $d['ticket_id']) : 'TKT-ASSIGN'));
        $tech  = $this->e($d['technician_name'] ?? 'Teknisi');
        $catRaw = strtolower((string)($d['category'] ?? 'internet'));
        $tipe  = match($catRaw) {
            'internet' => 'PERBAIKAN',
            'installation', 'psb' => 'PEMASANGAN (PSB)',
            'billing' => 'BILLING',
            default => strtoupper((string)($d['category'] ?? 'PERBAIKAN'))
        };
        $subj  = $this->e($d['title'] ?? '-');
        $prioRaw = strtolower((string)($d['priority'] ?? 'medium'));
        $prio  = match($prioRaw) {
            'low' => '🟢 RENDAH',
            'medium' => '🟡 SEDANG',
            'high' => '🟠 TINGGI',
            'critical' => '🔴 KRITIS',
            default => '🟢 ' . strtoupper($prioRaw),
        };
        $addr  = $this->e($d['customer_address'] ?? ($d['address'] ?? '-'));
        if (trim($addr) === '') $addr = '-';
        $mapsUrl = $this->resolveMapsUrl($d['latitude'] ?? null, $d['longitude'] ?? null, $d['maps_url'] ?? null);
        $locLine = $mapsUrl ? "\n🗺️ Peta GPS: {$mapsUrl}" : "";
        $id    = $d['ticket_id'] ?? ($d['id'] ?? '');
        $url   = $this->ticketUrl($id);

        $targetBlock = $this->formatTicketTargetBlock($d);

        $desc = !empty($d['description']) ? trim((string)$d['description']) : '';
        $descLine = ($desc !== '' && $desc !== '-' && $desc !== $subj) ? "\n💬 Keluhan: " . $this->e($desc) : "";

        $durasi = !empty($d['estimated_duration']) ? $this->e($d['estimated_duration']) : null;
        $slaDue = !empty($d['sla_due_at']) ? $this->e($d['sla_due_at']) : null;
        $slaBlock = "";
        if ($durasi) {
            $slaBlock .= "\n⏳ Estimasi Pengerjaan: *{$durasi}*";
        }
        if ($slaDue) {
            $slaBlock .= "\n🎯 Target Selesai (SLA): *{$slaDue} WIB*";
        }

        return "🎫 *TIKET DITUGASKAN: {$code}*\n\n"
            . "Yang ditugaskan :\n"
            . "👷 Teknisi: *{$tech}*\n"
            . "📌 Tipe: {$tipe}\n"
            . $targetBlock . "\n"
            . "📝 Subjek: {$subj}"
            . $descLine . "\n"
            . "⚡ Prioritas: {$prio}"
            . $slaBlock . "\n"
            . "📍 Alamat: {$addr}"
            . $locLine . "\n\n"
            . "🔗 Detail: {$url}\n\n"
            . "🚀 Sistem";
    }

    /** Notifikasi tiket SELESAI (resolved) */
    public function ticketResolved(array $d): string
    {
        $code  = $this->e($d['ticket_code'] ?? ($d['ticket_id'] ? ('TKT-' . $d['ticket_id']) : 'TKT-RESOLVED'));
        $tech  = $this->e($d['technician_name'] ?? 'Tim Teknis');
        $subj  = $this->e($d['title'] ?? '-');
        $note  = !empty($d['note']) ? $this->e($d['note']) : '';
        $id    = $d['ticket_id'] ?? ($d['id'] ?? '');
        $url   = $this->ticketUrl($id);

        $targetBlock = $this->formatTicketTargetBlock($d);

        return "✅ *TIKET SELESAI: {$code}*\n\n"
            . "Yang ditugaskan :\n"
            . "👷 Teknisi: *{$tech}*\n"
            . $targetBlock . "\n"
            . "📝 Subjek: {$subj}\n"
            . ($note ? "💬 Penyelesaian: {$note}\n\n" : "\n")
            . "🔗 Detail: {$url}\n\n"
            . "🚀 Sistem";
    }

    /** Notifikasi tiket DIPERBARUI ke Grup WhatsApp */
    public function ticketUpdated(array $d): string
    {
        $code  = $this->e($d['ticket_code'] ?? ($d['ticket_id'] ? ('TKT-' . $d['ticket_id']) : 'TKT-UPDATE'));
        $tech  = $this->e($d['technician_name'] ?? 'Belum Ditugaskan');
        $catRaw = strtolower((string)($d['category'] ?? 'internet'));
        $tipe  = match($catRaw) {
            'internet' => 'PERBAIKAN',
            'installation', 'psb' => 'PEMASANGAN (PSB)',
            'billing' => 'BILLING',
            default => strtoupper((string)($d['category'] ?? 'PERBAIKAN'))
        };
        $subj  = $this->e($d['title'] ?? '-');
        $statusRaw = strtoupper((string)($d['status'] ?? 'IN_PROGRESS'));
        $prioRaw = strtolower((string)($d['priority'] ?? 'medium'));
        $prio  = match($prioRaw) {
            'low' => '🟢 RENDAH',
            'medium' => '🟡 SEDANG',
            'high' => '🟠 TINGGI',
            'critical' => '🔴 KRITIS',
            default => '🟢 ' . strtoupper($prioRaw),
        };
        $addr  = $this->e($d['customer_address'] ?? ($d['address'] ?? '-'));
        if (trim($addr) === '') $addr = '-';
        $mapsUrl = $this->resolveMapsUrl($d['latitude'] ?? null, $d['longitude'] ?? null, $d['maps_url'] ?? null);
        $locLine = $mapsUrl ? "\n🗺️ Peta GPS: {$mapsUrl}" : "";
        $note  = !empty($d['note']) ? $this->e($d['note']) : '';
        $id    = $d['ticket_id'] ?? ($d['id'] ?? '');
        $url   = $this->ticketUrl($id);

        $targetBlock = $this->formatTicketTargetBlock($d);

        $durasi = !empty($d['estimated_duration']) ? $this->e($d['estimated_duration']) : null;
        $slaDue = !empty($d['sla_due_at']) ? $this->e($d['sla_due_at']) : null;
        $slaBlock = "";
        if ($durasi) {
            $slaBlock .= "\n⏳ Estimasi Pengerjaan: *{$durasi}*";
        }
        if ($slaDue) {
            $slaBlock .= "\n🎯 Target Selesai (SLA): *{$slaDue} WIB*";
        }

        return "✏️ *TIKET DIPERBARUI: {$code}*\n\n"
            . "Yang ditugaskan :\n"
            . "👷 Teknisi: *{$tech}*\n"
            . "📌 Tipe: {$tipe}\n"
            . "📊 Status: *{$statusRaw}*\n"
            . $targetBlock . "\n"
            . "📝 Subjek: {$subj}\n"
            . "⚡ Prioritas: {$prio}"
            . $slaBlock . "\n"
            . "📍 Alamat: {$addr}"
            . $locLine . "\n"
            . ($note ? "💬 Catatan: {$note}\n\n" : "\n")
            . "🔗 Detail: {$url}\n\n"
            . "🚀 Sistem";
    }

    /** Notifikasi WORK ORDER INSTALASI BARU ke Grup WhatsApp & Teknisi */
    public function installationCreated(array $d): string
    {
        $no        = $this->e($d['wo_id'] ?? ($d['id'] ?? '-'));
        $cust      = $this->e($d['customer_name'] ?? 'Pelanggan');
        $phone     = $this->e($d['customer_phone'] ?? '-');
        $addr      = $this->e($d['customer_address'] ?? '-');
        if (trim($addr) === '') $addr = '-';
        $mapsUrl   = $this->resolveMapsUrl($d['latitude'] ?? null, $d['longitude'] ?? null, $d['maps_url'] ?? null);
        $locLine   = $mapsUrl ? "\nTitik GPS : {$mapsUrl}" : "";
        $date      = $this->e($d['scheduled_date'] ?? '-');
        $time      = $this->e($d['scheduled_time'] ?? '09:00');
        $tech      = $this->e($d['technician_name'] ?? 'Belum Ditugaskan');
        $notes     = $this->e($d['notes'] ?? '');
        $prio      = strtoupper($this->e($d['priority'] ?? 'medium'));
        $prioEmoji = match(strtolower($d['priority'] ?? 'medium')) {
            'critical' => '🔴', 'high' => '🟠', 'medium' => '🟡', default => '🟢'
        };

        $durasi = !empty($d['estimated_duration']) ? $this->e($d['estimated_duration']) : null;
        $slaDue = !empty($d['sla_due_at']) ? $this->e($d['sla_due_at']) : null;
        $slaBlock = "";
        if ($durasi) {
            $slaBlock .= "\n⏳ Estimasi Pengerjaan: *{$durasi}*";
        }
        if ($slaDue) {
            $slaBlock .= "\n🎯 Target Selesai (SLA): *{$slaDue} WIB*";
        }

        return "📦 *WORK ORDER INSTALASI BARU*\n\n"
            . "No. WO    : *#{$no}*\n"
            . "Pelanggan : *{$cust}*\n"
            . "No. HP    : {$phone}\n"
            . "Alamat    : {$addr}"
            . $locLine . "\n"
            . "Jadwal    : 🗓️ *{$date}* pk *{$time}*\n"
            . "Prioritas : {$prioEmoji} *{$prio}*"
            . $slaBlock . "\n"
            . "Teknisi   : 👨‍🔧 *{$tech}*\n"
            . ($notes ? "\n📝 *Catatan:*\n{$notes}\n" : "\n")
            . "\nMohon tim teknisi mempersiapkan perangkat & material instalasi.\n"
            . "— " . $this->brand();
    }

    /** Notifikasi Jadwal MAINTENANCE / PEMELIHARAAN ke Teknisi & Grup WA */
    public function maintenanceAssigned(array $d): string
    {
        $id = $d['maintenance_id'] ?? ($d['id'] ?? '-');
        $code = "MT-" . $id;
        $tech = $this->e($d['technician_name'] ?? 'Teknisi');
        $title = $this->e($d['title'] ?? 'Pemeliharaan Jaringan');
        $type = strtoupper($this->e($d['type'] ?? 'Preventive'));
        $prioRaw = strtolower((string)($d['priority'] ?? 'medium'));
        $prio = match($prioRaw) {
            'low' => '🟢 RENDAH',
            'medium' => '🟡 SEDANG',
            'high' => '🟠 TINGGI',
            'critical' => '🔴 KRITIS',
            default => '🟢 ' . strtoupper($prioRaw),
        };
        $device = $this->e($d['device_name'] ?? '-');
        $location = $this->e($d['location_name'] ?? '-');
        $schedDate = $this->e($d['scheduled_date'] ?? '-');
        $schedTime = $this->e($d['scheduled_time'] ?? '09:00');
        $durasi = !empty($d['estimated_duration']) ? $this->e($d['estimated_duration']) : null;
        $slaDue = !empty($d['sla_due_at']) ? $this->e($d['sla_due_at']) : null;
        $slaBlock = "";
        if ($durasi) {
            $slaBlock .= "\n⏳ Estimasi Pengerjaan: *{$durasi}*";
        }
        if ($slaDue) {
            $slaBlock .= "\n🎯 Target Selesai (SLA): *{$slaDue} WIB*";
        }
        $notes = !empty($d['notes']) ? $this->e($d['notes']) : '';
        $url = route('technician.my-jobs.maintenance');

        return "🔧 *JADWAL MAINTENANCE: #{$code}*\n\n"
            . "Yang ditugaskan :\n"
            . "👷 Teknisi: *{$tech}*\n"
            . "🏷️ Jenis: {$type}\n"
            . "📝 Pekerjaan: *{$title}*\n"
            . "📡 Perangkat: {$device}\n"
            . "📍 Lokasi: {$location}\n"
            . "🗓️ Jadwal: *{$schedDate}* pk *{$schedTime} WIB*\n"
            . "⚡ Prioritas: {$prio}"
            . $slaBlock . "\n"
            . ($notes ? "💬 Catatan: {$notes}\n\n" : "\n")
            . "🔗 Portal Teknisi: {$url}\n\n"
            . "🚀 Sistem";
    }

    private function resolveMapsUrl(mixed $lat, mixed $lng, ?string $customUrl = null): ?string
    {
        if (!empty($customUrl) && filter_var($customUrl, FILTER_VALIDATE_URL)) {
            return $customUrl;
        }

        $latNum = is_numeric($lat) ? (float) $lat : null;
        $lngNum = is_numeric($lng) ? (float) $lng : null;

        if ($latNum !== null && $lngNum !== null && ($latNum != 0.0 || $lngNum != 0.0)) {
            return "https://www.google.com/maps/search/?api=1&query={$latNum},{$lngNum}";
        }

        return null;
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

    private function rp(float $amount): string
    {
        return 'Rp ' . number_format((float)$amount, 0, ',', '.');
    }
    private function e(mixed $v): string { if ($v === null) return ''; return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8', false); }
    private function brand(): string { return $this->brandName ?? self::BRAND; }
    private function wa(): string { return $this->supportWa ?? self::SUPPORT_WA; }
}
