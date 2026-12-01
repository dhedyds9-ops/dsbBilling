# PHASE 8 — ANDROID NATIVE IMPLEMENTATION & GENIEACS PROXY PARITY

> **Status:** Verified & Completed  
> **Scope:** `D:\dsBilling` (Laravel 12 Proxy & Web) and `D:\dsbilling-mobile` (Android Native Kotlin, M3 SDK 35)  

---

## 1. Security & Architecture Audit

- **Zero Direct Hardware Access from Mobile:** Verified across `D:\dsbilling-mobile\app\src\main\java\**\*.kt` that zero direct TR-069 port `7557` or MongoDB connections exist. All GenieACS, OLT, and network actions communicate exclusively through `App\Http\Controllers\Api\Mobile\MobileAcsProxyController` (`auth:sanctum` + `workforce.checked_in`).
- **Tenant & Reseller Isolation Preserved:** Resellers remain strictly blocked (`HTTP 403`) from viewing, modifying, or purging CPEs belonging to other resellers, while technicians remain constrained to their branch/territory or assigned active Work Orders across branches.

---

## 2. Resolved Critical Defects & Phase 8 Parity Upgrades

### 2.1 Android `ControlCenterBottomSheet` & Gson `JsonNull` Crash Hardening
- **Root Cause:** Gson returns `JsonNull.INSTANCE` rather than Kotlin `null` when nullable JSON fields (such as `"checked_in_at": null` for off-shift technicians) are serialized by Laravel. Calling `?.asString`, `?.asInt`, `?.asDouble`, or `?.asBoolean` threw `UnsupportedOperationException: JsonNull`.
- **Fixes Applied:**
  - Added `JsonObject.safeString()`, `safeInt()`, `safeDouble()`, and `safeBoolean()` guards in `D:\dsbilling-mobile\app\src\main\java\com\genieacs\client\ui\dialog\ControlCenterBottomSheet.kt` across `renderSummary()`, `renderUrgentJobs()`, and `renderTechnicians()`.
  - Hardened remaining primitive reads in `GenieAcsNbiService.kt` (`executeProxyPost`, `authenticate`, `getDeviceTasks`, `parseDeviceDetail`), `DsBillingApiService.kt` (`parseErrorMessage`, `parseException`), `SpeedtestActivity.kt`, and `SecuritySettingsBottomSheet.kt`.

### 2.2 `DeviceDetailActivity` & `AddWanBottomSheet` Error Notification Visibility
- **Root Cause:** `DeviceDetailActivity.onCreate()` dynamically expands `bottomNavigation` height to `(64 * density) + navBars.bottom`, while `snackbarAnchor` retained a static `68dp` bottom margin and six `Snackbar.make(...)` calls omitted `setAnchorView(...)` altogether, trapping red error bars behind `bottomNavigation`.
- **Fixes Applied:**
  - Updated `WindowInsets` listener in `DeviceDetailActivity.kt` to update `binding.snackbarAnchor` `bottomMargin = (68 * density).toInt() + navBars.bottom`.
  - Added `showFeedbackSnackbar()` anchored to `binding.bottomNavigation` with `translationZ = 24f` and `maxLines = 4` on `com.google.android.material.R.id.snackbar_text`, routing all device detail Snackbars through it.
  - Added explicit `AlertDialog` error reporting inside `AddWanBottomSheet.kt` on WAN configuration failure and added `is_new_instance`, `wan_slot`, and `manufacturer` fields to `GenieAcsNbiService.configureWan()`.

### 2.3 GenieACS Device Discovery & `customer_services.onu_serial` / `onus.reseller_id` Fixes
- **Root Cause:** `MobileAcsProxyController::listDevices()` and `purgeOffline()` queried non-existent columns (`customer_services.onu_serial` and `onus.reseller_id`), throwing `HTTP 500` in MySQL and triggering empty/mis-filtered GenieACS device lists; meanwhile `MainActivity.kt` swallowed `acsRes` failures whenever `oltRes` succeeded.
- **Fixes Applied:**
  - Replaced all `onu_serial` references in `MobileAcsProxyController.php` with relational `onu:id,serial_number` / `whereHas('onu', ...)` queries using `CanonicalOnuDataService::normalizeSnCandidates()`.
  - Replaced `Onu::whereNotNull('reseller_id')` queries with `whereHas('customer', ...)` using qualified `customers.reseller_id`.
  - Expanded `authorizeAcsAccess()` to honor `hasPermission()` (`onu.*`, `acs.*`, `network.*`, `technician.portal`) and `$user->isReseller()`, and aligned `ACSDevice::scopeForReseller()`, `Onu::scopeForReseller()`, and `ResellerScopeHelper::resolveContext()` to recognize `$user->isReseller()`.
  - Updated `MainActivity.kt` so failures on the active `GenieACS` or `ONU OLT` tab display explicit failure details in `tvEmptyMessage` and Toast.

### 2.4 Technician & Reseller Wi-Fi SSID / WAN Configuration Authorization & Verification
- **Root Cause:**
  1. `validateDeviceAccess()` checked `['wifi.update', 'wan.update']` instead of `['wifi', 'wan']` for unregistered live GenieACS devices and omitted HEX/ASCII SN normalization (`CanonicalOnuDataService::normalizeSnCandidates()`).
  2. `validateDeviceAccess()` ignored valid permission aliases (`onu.update`, `network.manage`, `acs.manage`, `acs.wifi`, `acs.wan`), blocked resellers from `wifi`/`wan` PSB activation on unassigned modems, and checked cross-branch `WorkOrder` without `withoutGlobalScopes()`, omitting `technician_ids` and Phase 6 statuses (`CHECKED_IN`, `ACCEPTED`, `ON_THE_WAY`, `REVISION`).
  3. `AcsVerificationEngine::executeWithVerification()` inserted `null` into `acs_device_tasks.acs_device_id` (`NOT NULL` FK) whenever `ACSDevice` was absent or addressed via HEX/ASCII SN, triggering `HTTP 500` during `setWifi`/`setWan`.
- **Fixes Applied:**
  - Updated `MobileAcsProxyController::validateDeviceAccess()` with canonical HEX/ASCII SN matching, expanded permission aliases, GenieACS live existence validation for unassigned mutating operations (`wifi`, `wan`, `reboot`, `tags`), reseller unassigned PSB activation parity, global/territory branch support, and `WorkOrder::withoutGlobalScopes()` checking `assigned_to`/`technician_ids` across active Phase 6 statuses.
  - Updated `MobileAuthController::collectPermissions()` to include `acs.wan` and `onu.*` permissions for `TECHNICIAN`.
  - Updated `AcsVerificationEngine::executeWithVerification()` to resolve `ACSDevice` via `normalizeSnCandidates()`, auto-register lightweight `ACSDevice` records for live GenieACS CPEs, and guard nullable `$task` references.

### 2.5 Android WorkOrder Phase 6 Status Parity & `/isp/routers` 500 Hotfix
- Expanded `DsBillingWorkOrder` (`DsBillingModels.kt`) with `isAccepted`, `isOnTheWay`, `isCheckedIn`, `isRevision` flags and Indonesian `statusDisplay` labels for all Phase 6 statuses (`accepted`, `on_the_way`, `checked_in`, `revision`, `approved`, `rejected`, `escalated`, `open`, `scheduled`).
- Fixed `HTTP 500` on `/isp/routers` (`App\Livewire\Isp\Router\Index.php:434`) caused by selecting non-existent column `is_online` on `routers` (`RouterModel::select('id', 'status', 'last_seen_at')`) and aligned `ppp_sessions`/`hotspot_sessions` cache keys.
