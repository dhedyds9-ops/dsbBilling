<?php

namespace App\Navigation;

use App\Models\ACS\ACSAlarm;
use App\Models\Billing\Invoice;
use Illuminate\Support\Facades\Cache;

class MenuRegistry
{
    public static function getNavigation(): array
    {
        $navigation = Cache::remember('dsbilling_navigation.ssot_v1', 3600, function () {
            return self::buildNavigation();
        });

        return self::applyBadges($navigation);
    }

    private static function buildNavigation(): array
    {
        return [
            [
                'label' => 'Dashboard',
                'icon' => 'home',
                'route' => 'dashboard',
                'active' => 'dashboard',
                'groups' => null,
            ],
            [
                'label' => 'Profile Paket',
                'icon' => 'server',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Grup Profile',
                                'route' => 'profile-paket.grup',
                                'icon' => 'folder',
                                'active' => 'profile-paket.grup',
                                'tooltip' => 'Integrasi Profile PPPoE & Hotspot ke MikroTik (Export)',
                            ],
                            [
                                'label' => 'Bandwidth',
                                'route' => 'profile-paket.bandwidth',
                                'icon' => 'wifi',
                                'active' => 'profile-paket.bandwidth',
                                'tooltip' => 'Upload Max, Download Max, Auto Generate Burst Limit',
                            ],
                            [
                                'label' => 'Profile PPPoE',
                                'route' => 'isp.service-profiles.index',
                                'icon' => 'user-check',
                                'active' => 'isp.service-profiles.*',
                            ],
                            [
                                'label' => 'Profile Hotspot',
                                'route' => 'profile-paket.hotspot',
                                'icon' => 'user',
                                'active' => 'profile-paket.hotspot',
                                'tooltip' => 'Member Hotspot Bulanan & Voucher Sekali Pakai',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'List Pelanggan',
                'icon' => 'users',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'PPPoE',
                                'route' => 'isp.pppoe-users.index',
                                'icon' => 'user',
                                'active' => 'isp.pppoe-users.*',
                            ],
                            [
                                'label' => 'Hotspot',
                                'route' => 'isp.hotspot-users.index',
                                'icon' => 'wifi',
                                'active' => 'isp.hotspot-users.*',
                            ],
                            [
                                'label' => 'Voucher',
                                'route' => 'pelanggan.voucher',
                                'icon' => 'credit-card',
                                'active' => 'pelanggan.voucher',
                                'tooltip' => 'Tab: Voucher Biasa | E-Voucher',
                            ],
                            [
                                'label' => 'Online',
                                'route' => 'isp.user-online.index',
                                'icon' => 'user-check',
                                'active' => 'isp.user-online.*',
                                'badge_key' => 'user.online.total',
                                'tooltip' => 'Tab: PPPoE | Hotspot | Voucher + Kick',
                            ],
                            [
                                'label' => 'Isolir',
                                'route' => 'pelanggan.isolir',
                                'icon' => 'user-x',
                                'active' => 'pelanggan.isolir',
                                'badge_key' => 'pelanggan.isolir.total',
                            ],
                            [
                                'label' => 'Peta Pelanggan',
                                'route' => 'gis.customer-map',
                                'icon' => 'map-pin',
                                'active' => 'gis.customer-map',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Data Tagihan',
                'icon' => 'file-invoice',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Semua Tagihan',
                                'route' => 'billing.invoices.index',
                                'icon' => 'file-text',
                                'badge_key' => 'billing.invoices.pending',
                                'active' => 'billing.invoices.*',
                                'tooltip' => 'Create: dropdown Tipe Service (PPPoE / Hotspot Member)',
                            ],
                            [
                                'label' => 'Periode Tagihan',
                                'route' => 'tagihan.periode',
                                'icon' => 'calendar',
                                'active' => 'tagihan.periode',
                                'tooltip' => 'Filter: Dari Tgl | Sampai Tgl | Tipe Service | Owner (Admin/Reseller/Sales)',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Data Keuangan',
                'icon' => 'dollar-sign',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Topup Reseller',
                                'route' => 'keuangan.topup-reseller',
                                'icon' => 'plus-circle',
                                'active' => 'keuangan.topup-reseller',
                            ],
                            [
                                'label' => 'Income Harian',
                                'route' => 'keuangan.income-harian',
                                'icon' => 'trending-up',
                                'active' => 'keuangan.income-harian',
                                'tooltip' => 'Pendapatan PPPoE + Hotspot + Voucher per hari',
                            ],
                            [
                                'label' => 'Income Periode',
                                'route' => 'keuangan.income-periode',
                                'icon' => 'bar-chart',
                                'active' => 'keuangan.income-periode',
                                'tooltip' => 'Pendapatan bulanan/tahunan PPPoE + Hotspot + Voucher',
                            ],
                            [
                                'label' => 'Pengeluaran',
                                'route' => 'keuangan.pengeluaran',
                                'icon' => 'trending-down',
                                'active' => 'keuangan.pengeluaran',
                            ],
                            [
                                'label' => 'Laba Rugi',
                                'route' => 'keuangan.laba-rugi',
                                'icon' => 'pie-chart',
                                'active' => 'keuangan.laba-rugi',
                                'tooltip' => 'Income - Pengeluaran (Auto hitung)',
                            ],
                            [
                                'label' => 'BHP | USO',
                                'route' => 'keuangan.bhp-uso',
                                'icon' => 'percent',
                                'active' => 'keuangan.bhp-uso',
                                'tooltip' => 'Hitungan BHP & USO persentase dari revenue',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Jaringan',
                'icon' => 'server',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Router & NAS',
                                'route' => 'isp.routers.index',
                                'icon' => 'server',
                                'active' => 'isp.routers.*',
                            ],
                            [
                                'label' => 'Fiber & ONU',
                                'route' => 'jaringan.fiber',
                                'icon' => 'zap',
                                'active' => 'jaringan.fiber',
                                'tooltip' => 'POP | OLT | ONU | ODP | ODC | Fiber | Splitter',
                            ],
                            [
                                'label' => 'Monitoring',
                                'route' => 'jaringan.monitoring',
                                'icon' => 'activity',
                                'active' => 'jaringan.monitoring',
                                'badge_key' => 'acs.alarms.active',
                                'tooltip' => 'Ping Device | Status | Alarm',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Support',
                'icon' => 'headphones',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Tiket Support',
                                'route' => 'support.ticket',
                                'icon' => 'ticket',
                                'active' => 'support.ticket',
                                'badge_key' => 'support.ticket.open',
                                'tooltip' => 'Keluhan pelanggan: Open | Progress | Closed',
                            ],
                            [
                                'label' => 'Instalasi',
                                'route' => 'support.installation',
                                'icon' => 'wrench',
                                'active' => 'support.installation',
                                'tooltip' => 'Antrian instalasi pelanggan baru',
                            ],
                            [
                                'label' => 'Maintenance',
                                'route' => 'support.maintenance',
                                'icon' => 'tool',
                                'active' => 'support.maintenance',
                                'tooltip' => 'Jadwal maintenance preventif & korektif',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Laporan',
                'icon' => 'bar-chart',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Pendapatan',
                                'route' => 'laporan.pendapatan',
                                'icon' => 'dollar-sign',
                                'active' => 'laporan.pendapatan',
                            ],
                            [
                                'label' => 'Pelanggan',
                                'route' => 'laporan.pelanggan',
                                'icon' => 'users',
                                'active' => 'laporan.pelanggan',
                                'tooltip' => 'Growth pelanggan, Churn rate',
                            ],
                            [
                                'label' => 'Jaringan',
                                'route' => 'laporan.jaringan',
                                'icon' => 'server',
                                'active' => 'laporan.jaringan',
                                'tooltip' => 'Online user, Bandwidth usage',
                            ],
                            [
                                'label' => 'Audit Log',
                                'route' => 'admin.audit-trail.index',
                                'icon' => 'history',
                                'active' => 'admin.audit-trail.*',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'label' => 'Pengaturan',
                'icon' => 'settings',
                'groups' => [
                    [
                        'items' => [
                            [
                                'label' => 'Perusahaan',
                                'route' => 'pengaturan.perusahaan',
                                'icon' => 'building-2',
                                'active' => 'pengaturan.perusahaan',
                                'tooltip' => 'Nama, Alamat, Logo Perusahaan',
                            ],
                            [
                                'label' => 'Pengguna & Hak Akses',
                                'route' => 'admin.users.index',
                                'icon' => 'users',
                                'active' => 'admin.users.*',
                                'tooltip' => 'Users | Roles | Permissions (tabs)',
                            ],
                            [
                                'label' => 'Koneksi Perangkat',
                                'route' => 'pengaturan.koneksi',
                                'icon' => 'link',
                                'active' => 'pengaturan.koneksi',
                                'tooltip' => 'Router API | Radius | GenieACS (tabs integrasi)',
                            ],
                            [
                                'label' => 'Telegram Bot',
                                'route' => 'pengaturan.telegram',
                                'icon' => 'send',
                                'active' => 'pengaturan.telegram',
                                'tooltip' => 'Bot Token, Webhook, Chat ID Notification',
                            ],
                            [
                                'label' => 'WhatsApp Gateway',
                                'route' => 'pengaturan.whatsapp',
                                'icon' => 'message-circle',
                                'active' => 'pengaturan.whatsapp',
                                'tooltip' => 'API Key WhatsApp: Tagihan, Notifikasi Pelanggan',
                            ],
                            [
                                'label' => 'Payment Gateway',
                                'route' => 'pengaturan.payment-gateway',
                                'icon' => 'credit-card',
                                'active' => 'pengaturan.payment-gateway',
                                'tooltip' => 'Midtrans, Xendit, BCA VA, dll',
                            ],
                            [
                                'label' => 'Sistem',
                                'route' => 'admin.settings.index',
                                'icon' => 'settings',
                                'active' => 'admin.settings.*',
                                'tooltip' => 'Backup | API Key | SMS | SMTP | Config Umum',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private static function applyBadges(array $navigation): array
    {
        $resolvers = [
            'billing.invoices.pending' => function (): ?int {
                try {
                    return Invoice::query()
                        ->where('status', '!=', 'paid')
                        ->count();
                } catch (\Throwable $e) {
                    return null;
                }
            },
            'acs.alarms.active' => function (): ?int {
                try {
                    return ACSAlarm::query()
                        ->where('status', 'active')
                        ->count();
                } catch (\Throwable $e) {
                    return null;
                }
            },
            'user.online.total' => function (): ?int {
                try {
                    $pppoe = \App\Models\ISP\PppActiveSession::query()->count();
                    $hotspot = \App\Models\ISP\HotspotActiveSession::query()->count();
                    return $pppoe + $hotspot;
                } catch (\Throwable $e) {
                    return null;
                }
            },
            'pelanggan.isolir.total' => function (): ?int {
                try {
                    $pppoeIso = \App\Models\ISP\PPPoEUser::query()->where('status', 'isolated')->count();
                    $hotspotIso = \App\Models\ISP\HotspotUser::query()->where('status', 'isolated')->count();
                    return $pppoeIso + $hotspotIso;
                } catch (\Throwable $e) {
                    return null;
                }
            },
            'support.ticket.open' => function (): ?int {
                try {
                    return \App\Models\Support\Ticket::query()
                        ->whereIn('status', ['open', 'in_progress'])
                        ->count();
                } catch (\Throwable $e) {
                    return null;
                }
            },
        ];

        foreach ($navigation as $categoryIndex => $category) {
            foreach (($category['groups'] ?? []) as $groupIndex => $group) {
                foreach (($group['items'] ?? []) as $itemIndex => $item) {
                    $badgeKey = $item['badge_key'] ?? null;
                    if (! $badgeKey || ! isset($resolvers[$badgeKey])) {
                        continue;
                    }

                    $badgeValue = Cache::remember("dsbilling_badge.{$badgeKey}", 60, $resolvers[$badgeKey]);

                    $navigation[$categoryIndex]['groups'][$groupIndex]['items'][$itemIndex]['badge'] = is_numeric($badgeValue)
                        ? (int) $badgeValue
                        : null;
                }
            }
        }

        return $navigation;
    }
}
