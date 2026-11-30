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
    // Status Standar (15 Siklus Hidup Operasional)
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
     * Daftar status terminal (status akhir permanen yang tidak dapat ditransisikan lagi).
     */
    public const TERMINAL_STATUSES = [
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    /**
     * Dapatkan daftar 15 status operasional standar.
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_OPEN,
            self::STATUS_VERIFIED,
            self::STATUS_ASSIGNED,
            self::STATUS_ACCEPTED,
            self::STATUS_ON_THE_WAY,
            self::STATUS_CHECKED_IN,
            self::STATUS_IN_PROGRESS,
            self::STATUS_PENDING,
            self::STATUS_SUBMITTED,
            self::STATUS_QC_REVIEW,
            self::STATUS_REVISION,
            self::STATUS_COMPLETED,
            self::STATUS_CLOSED,
            self::STATUS_CANCELLED,
        ];
    }

    /**
     * Periksa apakah suatu status merupakan terminal state.
     */
    public static function isTerminal(string $status): bool
    {
        $normalized = self::normalizeStatus($status);
        return in_array($normalized, self::TERMINAL_STATUSES, true);
    }

    /**
     * Dapatkan label representatif bahasa Indonesia untuk setiap status.
     */
    public static function getStatusLabel(string $status): string
    {
        $normalized = self::normalizeStatus($status);

        return match ($normalized) {
            self::STATUS_DRAFT => 'Draft / Konsep',
            self::STATUS_OPEN => 'Terbuka / Menunggu Penugasan',
            self::STATUS_VERIFIED => 'Terverifikasi',
            self::STATUS_ASSIGNED => 'Ditugaskan',
            self::STATUS_ACCEPTED => 'Diterima Teknisi',
            self::STATUS_ON_THE_WAY => 'Dalam Perjalanan (OTW)',
            self::STATUS_CHECKED_IN => 'Tiba di Lokasi (Check-In)',
            self::STATUS_IN_PROGRESS => 'Sedang Dikerjakan',
            self::STATUS_PENDING => 'Tertunda (Pending)',
            self::STATUS_SUBMITTED => 'Laporan Diserahkan (Submitted)',
            self::STATUS_QC_REVIEW => 'Menunggu QC Review',
            self::STATUS_REVISION => 'Perlu Revisi',
            self::STATUS_AUTO_CLOSED => 'Selesai Otomatis (Auto-Closed)',
            self::STATUS_COMPLETED => 'Selesai (Completed)',
            self::STATUS_CLOSED => 'Ditutup Permanen (Closed)',
            self::STATUS_CANCELLED => 'Dibatalkan (Cancelled)',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    /**
     * Dapatkan warna badge representatif untuk UI Web & Mobile.
     */
    public static function getBadgeColor(string $status): string
    {
        $normalized = self::normalizeStatus($status);

        return match ($normalized) {
            self::STATUS_DRAFT => 'gray',
            self::STATUS_OPEN => 'blue',
            self::STATUS_VERIFIED => 'indigo',
            self::STATUS_ASSIGNED => 'amber',
            self::STATUS_ACCEPTED => 'teal',
            self::STATUS_ON_THE_WAY => 'sky',
            self::STATUS_CHECKED_IN => 'cyan',
            self::STATUS_IN_PROGRESS => 'yellow',
            self::STATUS_PENDING => 'orange',
            self::STATUS_SUBMITTED => 'purple',
            self::STATUS_QC_REVIEW => 'violet',
            self::STATUS_REVISION => 'rose',
            self::STATUS_AUTO_CLOSED => 'emerald',
            self::STATUS_COMPLETED => 'emerald',
            self::STATUS_CLOSED => 'slate',
            self::STATUS_CANCELLED => 'red',
            default => 'zinc',
        };
    }

    /**
     * Peta normalisasi dari status warisan (legacy) ke status standar.
     */
    public static function normalizeStatus(?string $status): string
    {
        $raw = strtolower(trim((string) $status));

        return match ($raw) {
            'pending' => self::STATUS_PENDING,
            'unassigned', 'new' => self::STATUS_OPEN,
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
                self::STATUS_VERIFIED,
                self::STATUS_ASSIGNED,
                self::STATUS_ACCEPTED,
                self::STATUS_IN_PROGRESS, // Backward compatibility: direct start from assigned open/pending
                self::STATUS_CANCELLED,
            ],
            self::STATUS_VERIFIED => [
                self::STATUS_OPEN,
                self::STATUS_ASSIGNED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_ASSIGNED => [
                self::STATUS_ACCEPTED,
                self::STATUS_ON_THE_WAY,
                self::STATUS_CHECKED_IN,
                self::STATUS_IN_PROGRESS, // Backward compatibility untuk direct start dari mobile
                self::STATUS_PENDING,
                self::STATUS_ASSIGNED,    // Reassignment
                self::STATUS_OPEN,        // Unassign back to pool
                self::STATUS_CANCELLED,
            ],
            self::STATUS_ACCEPTED => [
                self::STATUS_ON_THE_WAY,
                self::STATUS_CHECKED_IN,
                self::STATUS_IN_PROGRESS,
                self::STATUS_PENDING,
                self::STATUS_ASSIGNED,    // Reassignment / reject assignment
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
                self::STATUS_CHECKED_IN,
                self::STATUS_ON_THE_WAY,
                self::STATUS_ASSIGNED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_SUBMITTED => [
                self::STATUS_QC_REVIEW,
                self::STATUS_AUTO_CLOSED,
                self::STATUS_COMPLETED,
                self::STATUS_CLOSED,
                self::STATUS_REVISION,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_QC_REVIEW => [
                self::STATUS_AUTO_CLOSED,
                self::STATUS_COMPLETED,
                self::STATUS_CLOSED,
                self::STATUS_REVISION,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_REVISION => [
                self::STATUS_ON_THE_WAY,
                self::STATUS_CHECKED_IN,
                self::STATUS_IN_PROGRESS,
                self::STATUS_SUBMITTED,
                self::STATUS_CANCELLED,
            ],
            self::STATUS_AUTO_CLOSED => [
                self::STATUS_COMPLETED,
                self::STATUS_CLOSED,
                self::STATUS_REVISION, // Jika hasil audit pasca auto-close menemukan anomali
            ],
            self::STATUS_COMPLETED => [
                self::STATUS_CLOSED,
                self::STATUS_REVISION, // Jika ada komplain pelanggan pasca-selesai dalam masa garansi
            ],
            self::STATUS_CLOSED, self::STATUS_CANCELLED => [], // Terminal states
            default => [],
        };
    }

    /**
     * Periksa apakah transisi status diizinkan secara semantik, otorisasi peran, dan alasan wajib.
     */
    public static function canTransition(
        string $fromStatus,
        string $toStatus,
        User $user,
        WorkOrder $workOrder,
        array $context = []
    ): bool {
        $normalizedFrom = self::normalizeStatus($fromStatus);
        $normalizedTo = self::normalizeStatus($toStatus);

        // Jika status sama, izinkan (idempotent no-op)
        if ($normalizedFrom === $normalizedTo) {
            return true;
        }

        // Status terminal tidak dapat ditransisikan ke status lain
        if (self::isTerminal($normalizedFrom)) {
            return false;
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

        // 3. Validasi Alasan Wajib (hanya diperiksa jika context disediakan)
        if (!empty($context)) {
            if ($normalizedTo === self::STATUS_PENDING && (array_key_exists('notes', $context) || array_key_exists('pending_reason', $context))) {
                $reason = trim((string) ($context['notes'] ?? $context['pending_reason'] ?? ''));
                if ($reason === '') {
                    return false;
                }
            }

            if ($normalizedTo === self::STATUS_REVISION && (array_key_exists('rejection_reason', $context) || array_key_exists('notes', $context))) {
                $reason = trim((string) ($context['rejection_reason'] ?? $context['notes'] ?? ''));
                if ($reason === '') {
                    return false;
                }
            }

            if ($normalizedTo === self::STATUS_CANCELLED && (array_key_exists('rejection_reason', $context) || array_key_exists('cancellation_reason', $context) || array_key_exists('notes', $context))) {
                $reason = trim((string) ($context['rejection_reason'] ?? $context['cancellation_reason'] ?? $context['notes'] ?? ''));
                if ($reason === '') {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Validasi transisi status, lempar ValidationException dengan pesan deskriptif jika ilegal.
     *
     * @throws ValidationException
     */
    public static function validateTransition(
        string $fromStatus,
        string $toStatus,
        User $user,
        WorkOrder $workOrder,
        array $context = []
    ): void {
        $normalizedFrom = self::normalizeStatus($fromStatus);
        $normalizedTo = self::normalizeStatus($toStatus);

        if ($normalizedFrom === $normalizedTo) {
            return;
        }

        // Proteksi Status Terminal
        if (self::isTerminal($normalizedFrom)) {
            throw ValidationException::withMessages([
                'status' => "Status '{$normalizedFrom}' merupakan status terminal (akhir). Pekerjaan tidak dapat diubah ke status lain.",
            ]);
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

            if (in_array($normalizedTo, [self::STATUS_COMPLETED, self::STATUS_CLOSED, self::STATUS_AUTO_CLOSED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Status SUBMITTED pekerjaan lapangan tidak dapat langsung ditandai CLOSED/COMPLETED oleh teknisi. Pekerjaan harus melalui evaluasi Auto-Close atau QC Approval supervisor.',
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

        // Validasi Alasan Wajib (Mandatory Reasons)
        if ($normalizedTo === self::STATUS_PENDING) {
            $reason = trim((string) ($context['notes'] ?? $context['pending_reason'] ?? $workOrder->notes ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'notes' => 'Penundaan SPK (Pending) wajib menyertakan alasan penundaan pada catatan (notes).',
                ]);
            }
        }

        if ($normalizedTo === self::STATUS_REVISION) {
            $reason = trim((string) ($context['rejection_reason'] ?? $context['notes'] ?? $workOrder->rejection_reason ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'rejection_reason' => 'Pengembalian revisi SPK (Revision) wajib menyertakan catatan revisi / alasan penolakan.',
                ]);
            }
        }

        if ($normalizedTo === self::STATUS_CANCELLED) {
            $reason = trim((string) ($context['rejection_reason'] ?? $context['cancellation_reason'] ?? $context['notes'] ?? ''));
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'cancellation_reason' => 'Pembatalan SPK (Cancelled) wajib menyertakan alasan pembatalan.',
                ]);
            }
        }
    }
}
