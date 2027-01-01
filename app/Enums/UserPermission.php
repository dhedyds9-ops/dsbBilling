<?php

namespace App\Enums;

/**
 * UserPermission — Daftar permission standar dsBilling ISP.
 *
 * PRINSIP:
 *  - Permission menentukan APA yang boleh dilakukan
 *  - Role menentukan SIAPA yang login
 *  - Jangan membuat role baru hanya karena butuh permission tertentu
 *
 * Format penamaan: {resource}.{action}
 */
enum UserPermission: string
{
    // =============================================
    // CUSTOMER MANAGEMENT
    // =============================================
    case CustomerView     = 'customer.view';
    case CustomerCreate   = 'customer.create';
    case CustomerUpdate   = 'customer.update';
    case CustomerDelete   = 'customer.delete';
    case CustomerExport   = 'customer.export';

    // =============================================
    // RESELLER MANAGEMENT
    // =============================================
    case ResellerView   = 'reseller.view';
    case ResellerCreate = 'reseller.create';
    case ResellerUpdate = 'reseller.update';
    case ResellerDelete = 'reseller.delete';
    case ResellerManage = 'reseller.manage';

    // =============================================
    // BRANCH MANAGEMENT
    // =============================================
    case BranchView   = 'branch.view';
    case BranchCreate = 'branch.create';
    case BranchUpdate = 'branch.update';
    case BranchDelete = 'branch.delete';
    case BranchManage = 'branch.manage';

    // =============================================
    // BILLING / INVOICE
    // =============================================
    case InvoiceView    = 'invoice.view';
    case InvoiceCreate  = 'invoice.create';
    case InvoiceUpdate  = 'invoice.update';
    case InvoiceDelete  = 'invoice.delete';
    case InvoicePayment = 'invoice.payment';
    case InvoiceExport  = 'invoice.export';

    // =============================================
    // PAYMENT
    // =============================================
    case PaymentView   = 'payment.view';
    case PaymentCreate = 'payment.create';
    case PaymentUpdate = 'payment.update';
    case PaymentDelete = 'payment.delete';

    // =============================================
    // FINANCE / KEUANGAN
    // =============================================
    case FinanceView       = 'finance.view';
    case FinanceReport     = 'finance.report';
    case FinanceSettlement = 'finance.settlement';
    case FinanceExport     = 'finance.export';

    // =============================================
    // PPPoE USER
    // =============================================
    case PppoeUserView   = 'pppoe-user.view';
    case PppoeUserCreate = 'pppoe-user.create';
    case PppoeUserUpdate = 'pppoe-user.update';
    case PppoeUserDelete = 'pppoe-user.delete';

    // =============================================
    // HOTSPOT USER
    // =============================================
    case HotspotUserView   = 'hotspot-user.view';
    case HotspotUserCreate = 'hotspot-user.create';
    case HotspotUserUpdate = 'hotspot-user.update';
    case HotspotUserDelete = 'hotspot-user.delete';

    // =============================================
    // VOUCHER
    // =============================================
    case VoucherView   = 'voucher.view';
    case VoucherCreate = 'voucher.create';
    case VoucherUpdate = 'voucher.update';
    case VoucherDelete = 'voucher.delete';
    case VoucherPrint  = 'voucher.print';

    // =============================================
    // SERVICE PROFILE / PACKAGE
    // =============================================
    case ServiceProfileView   = 'service-profile.view';
    case ServiceProfileCreate = 'service-profile.create';
    case ServiceProfileUpdate = 'service-profile.update';
    case ServiceProfileDelete = 'service-profile.delete';
    case ServiceProfileRestore = 'service-profile.restore';
    case ServiceProfileImport  = 'service-profile.import';
    case ServiceProfileExport  = 'service-profile.export';

    // =============================================
    // NETWORK PROFILE
    // =============================================
    case NetworkProfileView   = 'network-profile.view';
    case NetworkProfileCreate = 'network-profile.create';
    case NetworkProfileUpdate = 'network-profile.update';
    case NetworkProfileDelete = 'network-profile.delete';
    case NetworkProfileImport  = 'network-profile.import';
    case NetworkProfileExport  = 'network-profile.export';

    // =============================================
    // IP POOL
    // =============================================
    case IpPoolView   = 'ip-pool.view';
    case IpPoolCreate = 'ip-pool.create';
    case IpPoolUpdate = 'ip-pool.update';
    case IpPoolDelete = 'ip-pool.delete';
    case IpPoolImport  = 'ip-pool.import';
    case IpPoolExport  = 'ip-pool.export';

    // =============================================
    // VOUCHER TEMPLATE
    // =============================================
    case VoucherTemplateView   = 'voucher-template.view';
    case VoucherTemplateCreate = 'voucher-template.create';
    case VoucherTemplateUpdate = 'voucher-template.update';
    case VoucherTemplateDelete = 'voucher-template.delete';
    case VoucherTemplateImport  = 'voucher-template.import';
    case VoucherTemplateExport  = 'voucher-template.export';
    case VoucherTemplatePrint   = 'voucher-template.print';

    // =============================================
    // NETWORK MANAGEMENT (umbrella, backward compat)
    // =============================================
    case NetworkView   = 'network.view';
    case NetworkManage = 'network.manage';

    case RouterView   = 'router.view';
    case RouterCreate = 'router.create';
    case RouterUpdate = 'router.update';
    case RouterDelete = 'router.delete';
    case RouterManage = 'router.manage';

    case NasDeviceView   = 'nas-device.view';
    case NasDeviceCreate = 'nas-device.create';
    case NasDeviceUpdate = 'nas-device.update';
    case NasDeviceDelete = 'nas-device.delete';

    // =============================================
    // RADIUS
    // =============================================
    case RadiusView   = 'radius.view';
    case RadiusManage = 'radius.manage';

    // =============================================
    // REPORT / LAPORAN
    // =============================================
    case ReportView   = 'report.view';
    case ReportExport = 'report.export';

    // =============================================
    // SUPPORT / TICKET
    // =============================================
    case TicketView   = 'ticket.view';
    case TicketCreate = 'ticket.create';
    case TicketUpdate = 'ticket.update';
    case TicketDelete = 'ticket.delete';
    case TicketAssign = 'ticket.assign';

    // =============================================
    // PENGATURAN / SETTINGS
    // =============================================
    case SettingsView   = 'settings.view';
    case SettingsUpdate = 'settings.update';
    case CompanyUpdate  = 'pengaturan.perusahaan';

    // =============================================
    // MONITORING
    // =============================================
    case MonitoringView   = 'monitoring.view';
    case MonitoringManage = 'monitoring.manage';

    // =============================================
    // NOC MONITORING (granular permissions)
    // =============================================
    /** Main gate: akses menu NOC Monitoring dan Overview Dashboard */
    case NocView = 'noc.view';

    /** Akses tab OLT Monitor (status, PON, metric) */
    case NocOltView = 'noc.olt.view';

    /** Akses tab ONU Monitor (list, status, LOS, RX/TX Power) */
    case NocOnuView = 'noc.onu.view';
    /** Aksi ONU: reboot, re-provision, set WiFi (via GenieACS API) — TIDAK akses GenieACS UI */
    case NocOnuManage = 'noc.onu.manage';

    /** Akses tab Router Monitor (health, CPU, memory, uptime) */
    case NocRouterView = 'noc.router.view';

    /** Akses tab PPPoE Sessions (active, kick user) */
    case NocPppoeView = 'noc.pppoe.view';

    /** Akses tab Alarms/Event (list open/closed) */
    case NocAlarmsView = 'noc.alarms.view';
    /** Aksi alarm: acknowledge, resolve, assign */
    case NocAlarmsManage = 'noc.alarms.manage';

    /** Akses Provisioning Pipeline Monitor (sub-gate sensitif) */
    case NocProvisioningView = 'noc.provisioning.view';

    /** Akses Topology & Impact Analysis (sub-gate sensitif) */
    case NocTopologyView = 'noc.topology.view';

    /** Portal access flag (bukan view permission): ditandai jika user punya akses NOC operator console */
    case NocPortal = 'noc.portal';

    // =============================================
    // GIS
    // =============================================
    case GisView   = 'gis.view';
    case GisManage = 'gis.manage';

    // =============================================
    // USER MANAGEMENT
    // =============================================
    case UserView   = 'user.view';
    case UserCreate = 'user.create';
    case UserUpdate = 'user.update';
    case UserDelete = 'user.delete';

    // =============================================
    // ROLE & PERMISSION MANAGEMENT (untuk audit trail)
    // =============================================
    /** Lihat daftar role dan permission assignment */
    case RoleView = 'role.view';
    /** Ubah role user dan sync permission role/user */
    case RoleManage = 'role.manage';

    // =============================================
    // PORTAL ACCESS (NEW)
    // =============================================
    case TechnicianPortal = 'technician.portal';
    // =============================================
    // WORKFORCE & TECHNICIAN (Phase P1)
    // =============================================
    case WorkforceJobsView = 'workforce.jobs.view';
    case WorkforceJobsExecute = 'workforce.jobs.execute';
    case WorkforceQcView = 'workforce.qc.view';
    case WorkforceQcExecute = 'workforce.qc.execute';
    case WorkforceMaterialView = 'workforce.material.view';
    case WorkforceMaterialExecute = 'workforce.material.execute';
    case WorkforceAttendanceExecute = 'workforce.attendance.execute';

    // ===== KASBON / EMPLOYEE ADVANCE =====
    case WorkforceAdvanceView     = 'workforce.advance.view';
    case WorkforceAdvanceCreate   = 'workforce.advance.create';
    case WorkforceAdvanceApprove  = 'workforce.advance.approve';
    case WorkforceAdvanceDisburse = 'workforce.advance.disburse';
    case WorkforceAdvanceManage   = 'workforce.advance.manage';

    // =============================================
    // ONU REMEDIATION & CONFIGURATION (Phase 7.5.4)
    // =============================================
    case OnuView = 'onu.view';
    case OnuDiagnose = 'onu.diagnose';
    case OnuReboot = 'onu.reboot';
    case OnuConfigureWifi = 'onu.configure.wifi';
    case OnuConfigureWan = 'onu.configure.wan';
    case OnuConfigureAdmin = 'onu.configure.admin';
    case OnuTaskView = 'onu.task.view';
    case OnuTaskRetry = 'onu.task.retry';
    case OnuTaskDelete = 'onu.task.delete';
    case OnuFirmwareUpdate = 'onu.firmware.update';
    case OnuFirmwareDowngrade = 'onu.firmware.downgrade';
    case OnuFactoryReset = 'onu.factory_reset';
    case OnuRemediationView = 'onu.remediation.view';
    case OnuRemediationExecute = 'onu.remediation.execute';
    case OnuRemediationApprove = 'onu.remediation.approve';
    case OnuRemediationReconcile = 'onu.remediation.reconcile';
    case OnuUnlockExecute = 'onu.unlock.execute';
    case OnuUnlockApprove = 'onu.unlock.approve';

    // =============================================
    // GENIEACS PARAMETER CONFIG (TR-069 Mapping)
    // =============================================
    case AcsParameterConfigView = 'acs.parameter_config.view';
    case AcsParameterConfigManage = 'acs.parameter_config.manage';

    // ===== Inventory & Warehouse Permissions (Enterprise Module) =====
    case InventoryView        = 'inventory.view';
    case InventoryManage      = 'inventory.manage';
    case WarehouseView        = 'warehouse.view';
    case WarehouseManage      = 'warehouse.manage';
    case InventoryInbound     = 'inventory.inbound';
    case InventoryStockCard   = 'inventory.stock-card';
    case InventoryRequisition = 'inventory.requisition';
    case InventoryDispatch    = 'inventory.dispatch';
    case InventoryCustody     = 'inventory.custody';
    case InventoryUsage       = 'inventory.usage';
    case InventoryReturn      = 'inventory.return';
    case InventoryOpname      = 'inventory.opname';
    case InventoryReport      = 'inventory.report';

    /**
     * Semua nilai permission sebagai array string.
     */
    public static function allValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Permission set default untuk role Manager.
     * Manager mendapatkan akses ini secara default (dapat dikurangi/ditambah).
     */
    public static function defaultManagerPermissions(): array
    {
        return [
            self::CustomerView->value,
            self::CustomerCreate->value,
            self::CustomerUpdate->value,
            self::InvoiceView->value,
            self::InvoiceCreate->value,
            self::InvoicePayment->value,
            self::PaymentView->value,
            self::PaymentCreate->value,
            self::PppoeUserView->value,
            self::PppoeUserCreate->value,
            self::PppoeUserUpdate->value,
            self::HotspotUserView->value,
            self::HotspotUserCreate->value,
            self::HotspotUserUpdate->value,
            self::VoucherView->value,

            // ===== Paket & Layanan — Granular Permissions (Manager) =====
            // ServiceProfile: Manager = View/Create/Update/Export. Delete/Restore/Import = Admin only
            self::ServiceProfileView->value,
            self::ServiceProfileCreate->value,
            self::ServiceProfileUpdate->value,
            self::ServiceProfileExport->value,
            // NetworkProfile: Manager = View/Create/Update/Export. Delete/Import = Admin only
            self::NetworkProfileView->value,
            self::NetworkProfileCreate->value,
            self::NetworkProfileUpdate->value,
            self::NetworkProfileExport->value,
            // IpPool: Manager = View/Create/Update/Export. Delete/Import = Admin only
            self::IpPoolView->value,
            self::IpPoolCreate->value,
            self::IpPoolUpdate->value,
            self::IpPoolExport->value,
            // VoucherTemplate: Manager = View/Create/Update/Export/Print. Delete/Import = Admin only
            self::VoucherTemplateView->value,
            self::VoucherTemplateCreate->value,
            self::VoucherTemplateUpdate->value,
            self::VoucherTemplateExport->value,
            self::VoucherTemplatePrint->value,

            // Network Umbrella (backward compat)
            self::NetworkView->value,
            self::NetworkManage->value,
            self::RouterView->value,
            self::ReportView->value,
            self::TicketView->value,
            self::TicketCreate->value,
            self::TicketUpdate->value,
            self::MonitoringView->value,
            self::GisView->value,
            self::InventoryView->value,
            self::WarehouseView->value,
            self::InventoryStockCard->value,
            self::InventoryRequisition->value,
            self::InventoryDispatch->value,
            self::InventoryCustody->value,
            self::InventoryUsage->value,
            self::InventoryReturn->value,
            self::InventoryOpname->value,
            self::InventoryReport->value,

            // NOC Monitoring (view level — Manager = NOC read-only operator)
            self::NocView->value,
            self::NocOltView->value,
            self::NocOnuView->value,
            self::NocRouterView->value,
            self::NocPppoeView->value,
            self::NocAlarmsView->value,
            self::NocProvisioningView->value,
            self::NocTopologyView->value,
            self::NocPortal->value,

            // Role & Permission (view only, Manage only Administrator)
            self::RoleView->value,

            // GenieACS Parameter Config
            self::AcsParameterConfigView->value,
            self::AcsParameterConfigManage->value,

            // ===== Kasbon / Employee Advance =====
            self::WorkforceAdvanceView->value,
            self::WorkforceAdvanceCreate->value,
            self::WorkforceAdvanceApprove->value,
            self::WorkforceAdvanceDisburse->value,
            self::WorkforceAdvanceManage->value,
        ];
    }

    /**
     * Permission set default untuk role Admin Gudang & Logistik.
     * Khusus modul pergudangan dan inventaris.
     */
    public static function defaultAdminGudangPermissions(): array
    {
        return [
            self::InventoryView->value,
            self::InventoryManage->value,
            self::WarehouseView->value,
            self::WarehouseManage->value,
            self::InventoryInbound->value,
            self::InventoryStockCard->value,
            self::InventoryRequisition->value,
            self::InventoryDispatch->value,
            self::InventoryCustody->value,
            self::InventoryUsage->value,
            self::InventoryReturn->value,
            self::InventoryOpname->value,
            self::InventoryReport->value,
            self::WorkforceAttendanceExecute->value,
        ];
    }

    /**
     * Permission set default untuk role Kasir & Billing.
     * Khusus tagihan, pembayaran, cetak kuitansi, dan data pelanggan.
     */
    public static function defaultKasirPermissions(): array
    {
        return [
            self::CustomerView->value,
            self::InvoiceView->value,
            self::InvoiceCreate->value,
            self::InvoicePayment->value,
            self::PaymentView->value,
            self::PaymentCreate->value,
            self::ReportView->value,
            self::WorkforceAttendanceExecute->value,
        ];
    }

    /**
     * Permission set default untuk role Customer Service (CS).
     * Khusus pelanggan, tiket bantuan, dan penanganan gangguan dasar ONU.
     */
    public static function defaultCustomerServicePermissions(): array
    {
        return [
            self::CustomerView->value,
            self::CustomerCreate->value,
            self::CustomerUpdate->value,
            self::TicketView->value,
            self::TicketCreate->value,
            self::TicketUpdate->value,
            self::OnuView->value,
            self::OnuDiagnose->value,
            self::OnuReboot->value,
            self::WorkforceAttendanceExecute->value,
        ];
    }

    /**
     * Permission set default untuk role NOC & Monitoring Jaringan.
     * Khusus monitoring router core, OLT, GenieACS, alarm, dan topologi GIS.
     */
    public static function defaultNocPermissions(): array
    {
        return [
            self::NocView->value,
            self::NocPortal->value,
            self::NocOltView->value,
            self::NocOnuView->value,
            self::NocRouterView->value,
            self::NocPppoeView->value,
            self::NocAlarmsView->value,
            self::NocProvisioningView->value,
            self::NocTopologyView->value,
            self::MonitoringView->value,
            'router.view',
            'olt.view',
            self::OnuView->value,
            self::OnuDiagnose->value,
            self::OnuReboot->value,
            self::GisView->value,
            self::WorkforceAttendanceExecute->value,
        ];
    }

    /**
     * Permission set default untuk role Teknisi Lapangan.
     * Khusus portal teknisi lapangan, pekerjaan WO (PSB/Maintenance), absensi, dan material custody.
     */
    public static function defaultTeknisiPermissions(): array
    {
        return [
            self::TechnicianPortal->value,
            self::WorkforceJobsView->value,
            self::WorkforceJobsExecute->value,
            self::WorkforceQcView->value,
            self::WorkforceQcExecute->value,
            self::WorkforceMaterialView->value,
            self::WorkforceMaterialExecute->value,
            self::WorkforceAttendanceExecute->value,
            self::OnuView->value,
            self::OnuDiagnose->value,
            self::OnuConfigureWifi->value,
            self::OnuConfigureWan->value,
            self::OnuReboot->value,
            self::InventoryCustody->value,
            self::InventoryUsage->value,
            self::InventoryReturn->value,
            self::InventoryRequisition->value,
            // Jaringan & GIS (selaras dengan matriks izin role Teknisi)
            'olt.view',
            'odc.view',
            'odp.view',
            self::GisView->value,
        ];
    }

    /**
     * Permission set default untuk role Marketing & Sales.
     * Khusus prospek pelanggan, voucher, dan laporan penjualan.
     */
    public static function defaultMarketingPermissions(): array
    {
        return [
            self::CustomerView->value,
            self::CustomerCreate->value,
            self::VoucherView->value,
            self::VoucherCreate->value,
            self::VoucherPrint->value,
            self::ReportView->value,
            self::WorkforceAttendanceExecute->value,
        ];
    }

    /**
     * Permission set default untuk role Reseller.
     *
     * RESIKOLASI DATA:
     *  - Reseller TIDAK boleh melihat NOC monitoring global
     *  - Reseller hanya data pelanggan, layanan, tagihan, dan jaringan MILIKNYA
     */
    public static function defaultResellerPermissions(): array
    {
        return [
            self::CustomerView->value,
            self::CustomerCreate->value,
            self::CustomerUpdate->value,
            self::InvoiceView->value,
            self::InvoicePayment->value,
            self::PaymentView->value,
            self::PppoeUserView->value,
            self::PppoeUserCreate->value,
            self::PppoeUserUpdate->value,
            self::HotspotUserView->value,
            self::HotspotUserCreate->value,
            self::HotspotUserUpdate->value,
            self::VoucherView->value,
            self::VoucherCreate->value,
            self::VoucherPrint->value,
            self::ServiceProfileView->value,
            self::FinanceView->value,
            self::FinanceReport->value,
            self::FinanceSettlement->value,
            self::ReportView->value,
            self::TicketView->value,
            self::TicketCreate->value,
            self::TicketUpdate->value,
            self::GisView->value,
            self::InventoryView->value,
            self::WarehouseView->value,
            self::InventoryStockCard->value,
            self::InventoryRequisition->value,
            self::InventoryDispatch->value,
            self::InventoryCustody->value,
            self::InventoryUsage->value,
            self::InventoryReturn->value,
            self::InventoryOpname->value,
            self::InventoryReport->value,
            self::OnuView->value,
            self::OnuDiagnose->value,
            self::OnuReboot->value,
            self::OnuConfigureWifi->value,
            self::OnuConfigureWan->value,
            'olt.view',
            'odc.view',
            'odp.view',
            // ===== Kasbon / Employee Advance (tanpa approve — approval internal NOC/Admin) =====
            self::WorkforceAdvanceView->value,
            self::WorkforceAdvanceCreate->value,
            self::WorkforceAdvanceDisburse->value,
            self::WorkforceAdvanceManage->value,
            // ROLE.manage dan NOC.* DILARANG untuk reseller
            // High-risk (factory_reset, firmware, superadmin credential, parameter_config.manage) tetap admin/manager
        ];
    }
}

