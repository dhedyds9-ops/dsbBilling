# PHASE 8 — AUTOMATED TEST & VERIFICATION REPORT

> **Execution Date:** 2026-12-01  
> **Environments:** Laravel 12 / PHP 8.2.28 / PHPUnit 11.5.55 (`D:\dsBilling`) & Android Gradle (`D:\dsbilling-mobile`)  

---

## 1. Backend PHPUnit Verification Results

Executed combined regression suite covering `/isp/routers`, GenieACS security & authorization, mobile proxy operations, inventory standardization, work order state machine, auto-close, installation SOP, and maintenance SOP:

```powershell
php vendor/bin/phpunit `
  tests/Feature/RouterModuleTest.php `
  tests/Feature/MobileAcsProxySecurityTest.php `
  tests/Feature/MobileAcsWanAndHardwareTest.php `
  tests/Feature/GenieAcsRoleAccessOptionATest.php `
  tests/Feature/Api/Mobile/MobileAcsAuthorizationAndProxyTest.php `
  tests/Feature/Inventory/FieldServiceInventoryStandardizationTest.php `
  tests/Feature/Workforce/WorkOrderStateMachineStandardizationTest.php `
  tests/Feature/Workforce/AutoCloseEngineStandardizationTest.php `
  tests/Feature/Crm/InstallationSopStandardizationTest.php `
  tests/Feature/Support/MaintenanceSopStandardizationTest.php
```

- **Result:** `OK (90 tests, 488 assertions)` — 0 failures, 0 skipped assertions.

### Key Verified Scenarios in New & Updated Suites
1. `MobileAcsAuthorizationAndProxyTest` (5 tests, 23 assertions):
   - Control Center endpoint safely returns off-shift technicians with `checked_in_at: null`.
   - `GET /api/mobile/acs/devices` succeeds for both Reseller and Technician with live GenieACS mock data, preserving Reseller exclusion of other resellers' CPEs without `onu_serial` or `onus.reseller_id` SQL errors.
   - Technician configures Wi-Fi SSID & WAN PPPoE on unregistered live GenieACS FiberHome CPE (`AcsVerificationEngine` auto-registration prevents `acs_device_id` `NOT NULL` failure).
   - Reseller with `acs.manage` permission configures Wi-Fi on own CPE addressed in HEX SN (`4648545411112222` -> `FHTT11112222`) and on unassigned PSB CPE, while strictly receiving `HTTP 403` on another Reseller's CPE.
   - Cross-branch Technician receives `HTTP 403` without assignment and `HTTP 200` when assigned via `technician_ids` on an active Phase 6 `CHECKED_IN` Work Order.
2. `MobileAcsProxySecurityTest` (17 tests, 36 assertions):
   - Enforces strict `HTTP 403` for Reseller lacking WAN permission (`test_reseller_a_without_wan_permission_is_rejected`), spoofed/partial device IDs (`test_device_id_manipulation_cannot_bypass_ownership`), warehouse/customer roles, and cross-reseller access.
3. `RouterModuleTest` (3 tests):
   - Verified `/isp/routers` renders `HTTP 200` with an active `Router` row and KPI summary cards without querying non-existent `is_online` column.

---

## 2. Android Gradle Unit Tests & Debug APK Build

Executed in `D:\dsbilling-mobile`:

```powershell
.\gradlew.bat testDebugUnitTest assembleDebug
```

- **Result:** `BUILD SUCCESSFUL in 23s` (46 actionable tasks: 5 executed, 41 up-to-date).
- Verified Kotlin compilation across `ControlCenterBottomSheet.kt`, `DeviceDetailActivity.kt`, `AddWanBottomSheet.kt`, `MainActivity.kt`, `GenieAcsNbiService.kt`, `DsBillingApiService.kt`, `SpeedtestActivity.kt`, `SecuritySettingsBottomSheet.kt`, and `DsBillingModels.kt`.
