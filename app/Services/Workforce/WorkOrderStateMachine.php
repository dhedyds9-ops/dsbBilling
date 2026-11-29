<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\User;
use App\Models\Workforce\WorkOrder;
use Illuminate\Validation\ValidationException;

/**
 * SSOT: Standard Operating Procedure (SOP) State Machine for dsBilling Unified Field Service (SPK).
 *
 * Standar Siklus Hidup Pekerjaan Lapangan:
 * DRAFT -> OPEN -> VERIFIED -> ASSIGNED -> ACCEPTED -> ON_THE_WAY -> CHECKED_IN -> IN_PROGRESS -> SUBMITTED -> QC_REVIEW / AUTO_CLOSED -> CLOSED
 */
class WorkOrderStateMachine
{
    // Status Standar
    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_ASSIGNED = 'assigned';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_ON_THE_WAY = 'on_the_way';
    public const STATUS_CHECKED_IN = 'checked_in';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_QC_REVIEW = 'qc_review';
    public const STATUS_REVISION = 'revision';
    public const STATUS_AUTO_CLOSED = 'auto_closed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Peta normalisasi dari status warisan (legacy) ke status standar.
     */
    public static function normalizeStatus(?string $status): string
    {
        $raw = strtolower(trim((string) $status));

        return match ($raw) {
            'pending' => self::STATUS_OPEN,
            'assigned' => self::STATUS_ASSIGNED,
            'accepted' => self::STATUS_ACCEPTED,
            'on_the_way', 'otw' => self::STATUS_ON_THE_WAY,
            'checked_in', 'checkin' => self::STATUS_CHECKED_IN,
            'in_progress', 'progress' => self::STATUS_IN_PROGRESS,
            'pending_approval' => self::STATUS_QC_REVIEW,
            'submitted' => self::STATUS_SUBMITTED,
            'qc_review', 'under_review' => self::STATUS_QC_REVIEW,
            'revision', 'rejected' => self::STATUS_REVISION,
            'auto_closed', 'autoclosed' => self::STATUS_AUTO_CLOSED,
            'completed' => self::STATUS_COMPLETED,
            'closed' => self::STATUS_CLOSED,
            'cancelled', 'canceled' => self::STATUS_CANCELLED,
            'verified' => self::STATUS_VERIFIED,
            'draft' => self::STATUS_DRAFT,
            default => $raw !== '' ? $raw : self::STATUS_OPEN,
        };
    }

    /**
     * Definisi transisi status yang valid.
     */
    public static function getAllowedTransitions(string $currentStatus): array
    {
        $status = self::normalizeStatus($currentStatus);

        return match ($status) {
            self::STATUS_DRAFT => [
                self::STATUS_OPEN,
                self::STATUS_VERIFIED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_OPEN => [
                self::STATUS_ASSIGNED,
                self::STATUS_ACCEPTED,
                self::STATUS_IN_PROGRESS, // Backward compatibility: direct start from assigned open/pending
                self::STATUS_CANCELLED,
            ],
            self::STATUS_VERIFIED => [
                self::STATUS_ASSIGNED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_ASSIGNED => [
                self::STATUS_ACCEPTED,
                self::STATUS_ON_THE_WAY,
                self::STATUS_CHECKED_IN,
                self::STATUS_IN_PROGRESS, // Backward compatibility untuk direct start dari mobile
                self::STATUS_ASSIGNED,    // Reassignment
                self::STATUS_CANCELLED,
            ],
            self::STATUS_ACCEPTED => [
                self::STATUS_ON_THE_WAY,
                self::STATUS_CHECKED_IN,
                self::STATUS_IN_PROGRESS,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_ON_THE_WAY => [
                self::STATUS_CHECKED_IN,
                self::STATUS_IN_PROGRESS,
                self::STATUS_PENDING,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_CHECKED_IN => [
                self::STATUS_IN_PROGRESS,
                self::STATUS_PENDING,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_IN_PROGRESS => [
                self::STATUS_SUBMITTED,
                self::STATUS_QC_REVIEW,  // Legacy pending_approval
                self::STATUS_PENDING,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_PENDING => [
                self::STATUS_IN_PROGRESS,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_SUBMITTED => [
                self::STATUS_QC_REVIEW,
                self::STATUS_AUTO_CLOSED,
                self::STATUS_COMPLETED,
                self::STATUS_REVISION,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_QC_REVIEW => [
                self::STATUS_COMPLETED,
                self::STATUS_REVISION,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_REVISION => [
                self::STATUS_IN_PROGRESS,
                self::STATUS_SUBMITTED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_AUTO_CLOSED => [
                self::STATUS_CLOSED,
                self::STATUS_REVISION, // Jika hasil audit pasca auto-close menemukan anomali
            ],
            self::STATUS_COMPLETED => [
                self::STATUS_CLOSED,
            ],
            self::STATUS_CLOSED, self::STATUS_CANCELLED => [], // Terminal states
            default => [],
        };
    }

    /**
     * Periksa apakah transisi status diizinkan secara semantik dan otorisasi peran.
     */
    public static function canTransition(string $fromStatus, string $toStatus, User $user, WorkOrder $workOrder): bool
    {
        $normalizedFrom = self::normalizeStatus($fromStatus);
        $normalizedTo = self::normalizeStatus($toStatus);

        // Jika status sama, izinkan (idempotent no-op)
        if ($normalizedFrom === $normalizedTo) {
            return true;
        }

        // 1. Cek apakah transisi terdaftar dalam graf state machine
        $allowed = self::getAllowedTransitions($normalizedFrom);
        if (!in_array($normalizedTo, $allowed, true)) {
            return false;
        }

        $isSupervisor = $user->hasRole(['administrator', 'superadmin', 'admin', 'noc', 'manager', 'owner', 'root'])
            || in_array(strtoupper((string) $user->job_function), ['NOC', 'MANAGER', 'ADMINISTRATOR', 'ADMIN', 'ROOT'], true);

        // 2. Proteksi Peran: Teknisi
        if (!$isSupervisor) {
            // Teknisi TIDAK boleh membatalkan SPK secara sepihak
            if ($normalizedTo === self::STATUS_CANCELLED) {
                return false;
            }

            // Teknisi TIDAK boleh langsung menyelesaikan sendiri (COMPLETED atau CLOSED)
            if (in_array($normalizedTo, [self::STATUS_COMPLETED, self::STATUS_CLOSED, self::STATUS_AUTO_CLOSED], true)) {
                return false;
            }

            // Teknisi hanya boleh mengubah pekerjaan yang ditugaskan kepada dirinya atau regunya
            $isAssignedLead = $workOrder->assigned_to && (int) $workOrder->assigned_to === (int) $user->id;
            $isInSquad = is_array($workOrder->technician_ids) && in_array($user->id, $workOrder->technician_ids, true);
            if (!$isAssignedLead && !$isInSquad && $workOrder->assigned_to !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validasi transisi status, lempar ValidationException dengan pesan deskriptif jika ilegal.
     *
     * @throws ValidationException
     */
    public static function validateTransition(string $fromStatus, string $toStatus, User $user, WorkOrder $workOrder): void
    {
        $normalizedFrom = self::normalizeStatus($fromStatus);
        $normalizedTo = self::normalizeStatus($toStatus);

        if ($normalizedFrom === $normalizedTo) {
            return;
        }

        $allowed = self::getAllowedTransitions($normalizedFrom);
        if (!in_array($normalizedTo, $allowed, true)) {
            $allowedStr = !empty($allowed) ? implode(', ', $allowed) : 'tidak ada transisi lanjutan (status terminal)';
            throw ValidationException::withMessages([
                'status' => "Transisi status dari '{$normalizedFrom}' ke '{$normalizedTo}' tidak valid. Status berikutnya yang diizinkan: [{$allowedStr}].",
            ]);
        }

        $isSupervisor = $user->hasRole(['administrator', 'superadmin', 'admin', 'noc', 'manager', 'owner', 'root'])
            || in_array(strtoupper((string) $user->job_function), ['NOC', 'MANAGER', 'ADMINISTRATOR', 'ADMIN', 'ROOT'], true);

        if (!$isSupervisor) {
            if ($normalizedTo === self::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => 'Teknisi tidak memiliki kewenangan membatalkan SPK. Silakan koordinasi dengan Admin/NOC.',
                ]);
            }

            if (in_array($normalizedTo, [self::STATUS_COMPLETED, self::STATUS_CLOSED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Status SUBMITTED pekerjaan lapangan tidak dapat langsung ditandai CLOSED oleh teknisi. Pekerjaan harus melalui evaluasi Auto-Close atau QC Approval supervisor.',
                ]);
            }

            $isAssignedLead = $workOrder->assigned_to && (int) $workOrder->assigned_to === (int) $user->id;
            $isInSquad = is_array($workOrder->technician_ids) && in_array($user->id, $workOrder->technician_ids, true);
            if (!$isAssignedLead && !$isInSquad && $workOrder->assigned_to !== null) {
                throw ValidationException::withMessages([
                    'status' => 'Anda tidak memiliki hak untuk mengubah status SPK ini karena ditugaskan ke teknisi lain.',
                ]);
            }
        }
    }
}
