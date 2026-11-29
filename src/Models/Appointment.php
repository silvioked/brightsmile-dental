<?php
declare(strict_types=1);

namespace App\Models;

use App\Config\Database;
use DateTimeImmutable;
use Exception;
use PDO;
use RuntimeException;

/**
 * Multi-Branch Appointment Reservation & Conflict-Prevention Engine.
 * Each branch maintains its own separate services, doctors, patients, and appointments.
 */
final class Appointment
{
    private const SLOT_STEP_MINUTES = 30;
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Fetch all active clinic branches (e.g., Maasin City Branch, Bato Leyte Branch).
     */
    public function getBranches(): array
    {
        $stmt = $this->pdo->query('
            SELECT id, code, name, location
            FROM branches
            WHERE is_active = 1
            ORDER BY id ASC
        ');
        return $stmt->fetchAll();
    }

    /**
     * Fetch active dental services isolated by branch.
     */
    public function getActiveServices(int $branchId = 1): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, branch_id, name, description, duration_minutes, price
            FROM services
            WHERE is_active = 1 AND branch_id = :branch_id
            ORDER BY name ASC
        ');
        $stmt->execute([':branch_id' => $branchId]);
        return $stmt->fetchAll();
    }

    /**
     * Fetch active dentists isolated by branch.
     */
    public function getActiveDentists(int $branchId = 1): array
    {
        $stmt = $this->pdo->prepare('
            SELECT u.id, u.branch_id, u.first_name, u.last_name, u.specialization, u.license_number
            FROM users u
            INNER JOIN roles r ON u.role_id = r.id
            WHERE r.slug = :role AND u.is_active = 1 AND u.branch_id = :branch_id
            ORDER BY u.last_name ASC
        ');
        $stmt->execute([
            ':role'      => 'dentist',
            ':branch_id' => $branchId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Fetch active patients isolated by branch (for Receptionist walk-in booking).
     */
    public function getActivePatients(int $branchId = 1): array
    {
        $stmt = $this->pdo->prepare('
            SELECT u.id, u.branch_id, u.first_name, u.last_name, u.email, u.phone
            FROM users u
            INNER JOIN roles r ON u.role_id = r.id
            WHERE r.slug = :role AND u.is_active = 1 AND u.branch_id = :branch_id
            ORDER BY u.last_name ASC, u.first_name ASC
        ');
        $stmt->execute([
            ':role'      => 'client',
            ':branch_id' => $branchId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Compute available time slots for a given dentist, service, and date within a branch.
     */
    public function getAvailableSlots(
        int $dentistId,
        int $serviceId,
        string $date,
        ?int $excludeAppointmentId = null,
        ?int $branchId = null
    ): array {
        $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
            throw new RuntimeException('Invalid date format.');
        }

        $today = new DateTimeImmutable('today');
        if ($dateObj < $today) {
            return [];
        }

        $serviceSql = 'SELECT duration_minutes, branch_id FROM services WHERE id = :id AND is_active = 1';
        $serviceParams = [':id' => $serviceId];
        if ($branchId !== null) {
            $serviceSql .= ' AND branch_id = :branch_id';
            $serviceParams[':branch_id'] = $branchId;
        }
        $serviceSql .= ' LIMIT 1';

        $serviceStmt = $this->pdo->prepare($serviceSql);
        $serviceStmt->execute($serviceParams);
        $service = $serviceStmt->fetch();
        if (!$service) {
            throw new RuntimeException('Selected dental service does not exist in this branch.');
        }
        $durationMinutes = (int) $service['duration_minutes'];

        // Verify dentist belongs to the same branch
        if ($branchId !== null) {
            $docStmt = $this->pdo->prepare('SELECT id FROM users WHERE id = :id AND branch_id = :branch_id AND is_active = 1 LIMIT 1');
            $docStmt->execute([':id' => $dentistId, ':branch_id' => $branchId]);
            if (!$docStmt->fetch()) {
                throw new RuntimeException('Selected dentist is not assigned to this branch.');
            }
        }

        $dayOfWeek = (int) $dateObj->format('w');
        $schedStmt = $this->pdo->prepare('
            SELECT start_time, end_time, break_start, break_end, is_available
            FROM dentist_schedules
            WHERE dentist_id = :dentist_id AND day_of_week = :day_of_week
            LIMIT 1
        ');
        $schedStmt->execute([
            ':dentist_id'  => $dentistId,
            ':day_of_week' => $dayOfWeek,
        ]);
        $schedule = $schedStmt->fetch();

        if (!$schedule || (int) $schedule['is_available'] !== 1) {
            return [];
        }

        $sql = "
            SELECT start_time, end_time
            FROM appointments
            WHERE dentist_id = :dentist_id
              AND appointment_date = :appointment_date
              AND status IN ('Pending', 'Confirmed', 'Rescheduled')
        ";
        $params = [
            ':dentist_id'       => $dentistId,
            ':appointment_date' => $date,
        ];

        if ($excludeAppointmentId !== null) {
            $sql .= ' AND id != :exclude_id';
            $params[':exclude_id'] = $excludeAppointmentId;
        }
        $sql .= ' ORDER BY start_time ASC';

        $bookedStmt = $this->pdo->prepare($sql);
        $bookedStmt->execute($params);
        $existingBookings = $bookedStmt->fetchAll();

        $shiftStart = self::timeToMinutes($schedule['start_time']);
        $shiftEnd   = self::timeToMinutes($schedule['end_time']);
        $breakStart = !empty($schedule['break_start']) ? self::timeToMinutes($schedule['break_start']) : null;
        $breakEnd   = !empty($schedule['break_end']) ? self::timeToMinutes($schedule['break_end']) : null;

        $bookedIntervals = [];
        foreach ($existingBookings as $b) {
            $bookedIntervals[] = [
                'start' => self::timeToMinutes($b['start_time']),
                'end'   => self::timeToMinutes($b['end_time']),
            ];
        }

        $now = new DateTimeImmutable('now');
        $isToday = ($dateObj->format('Y-m-d') === $now->format('Y-m-d'));
        $currentMinutesToday = ((int) $now->format('H') * 60) + (int) $now->format('i');

        $availableSlots = [];
        for ($candidateStart = $shiftStart; ($candidateStart + $durationMinutes) <= $shiftEnd; $candidateStart += self::SLOT_STEP_MINUTES) {
            $candidateEnd = $candidateStart + $durationMinutes;

            if ($isToday && $candidateStart <= ($currentMinutesToday + 30)) {
                continue;
            }

            if ($breakStart !== null && $breakEnd !== null) {
                if ($candidateStart < $breakEnd && $candidateEnd > $breakStart) {
                    continue;
                }
            }

            $hasConflict = false;
            foreach ($bookedIntervals as $interval) {
                if ($candidateStart < $interval['end'] && $candidateEnd > $interval['start']) {
                    $hasConflict = true;
                    break;
                }
            }

            if (!$hasConflict) {
                $startFormatted = self::minutesToTime($candidateStart);
                $endFormatted   = self::minutesToTime($candidateEnd);
                $availableSlots[] = [
                    'start_time' => $startFormatted,
                    'end_time'   => $endFormatted,
                    'is_booked'  => false,
                    'label'      => date('g:i A', strtotime($startFormatted)) . ' - ' . date('g:i A', strtotime($endFormatted)),
                ];
            } else {
                $startFormatted = self::minutesToTime($candidateStart);
                $endFormatted   = self::minutesToTime($candidateEnd);
                $availableSlots[] = [
                    'start_time' => $startFormatted,
                    'end_time'   => $endFormatted,
                    'is_booked'  => true,
                    'label'      => date('g:i A', strtotime($startFormatted)) . ' - ' . date('g:i A', strtotime($endFormatted)),
                ];
            }
        }

        return $availableSlots;
    }

    /**
     * Return dates that are already booked or unavailable for the selected dentist/patient,
     * plus the days of the week (0-6) when the dentist is off.
     */
    public function getUnavailableDates(int $dentistId, int $serviceId, int $branchId = 1, ?int $patientId = null): array
    {
        $todayStr = (new DateTimeImmutable('today'))->format('Y-m-d');

        // 1. Determine which days of the week (0=Sun..6=Sat) the dentist works
        $schedStmt = $this->pdo->prepare('
            SELECT day_of_week
            FROM dentist_schedules
            WHERE dentist_id = :dentist_id AND is_available = 1
        ');
        $schedStmt->execute([':dentist_id' => $dentistId]);
        $workingDays = array_map('intval', $schedStmt->fetchAll(PDO::FETCH_COLUMN));

        $offDaysOfWeek = [];
        for ($d = 0; $d <= 6; $d++) {
            if (!in_array($d, $workingDays, true)) {
                $offDaysOfWeek[] = $d;
            }
        }

        // 2. Fetch dates from today onward that already have an active appointment booked
        //    for this dentist OR for this patient so already-booked dates cannot be selected.
        $sql = "
            SELECT DISTINCT appointment_date
            FROM appointments
            WHERE appointment_date >= :today
              AND status IN ('Pending', 'Confirmed', 'Rescheduled')
              AND (dentist_id = :dentist_id
        ";
        $params = [
            ':today'      => $todayStr,
            ':dentist_id' => $dentistId,
        ];
        if ($patientId !== null && $patientId > 0) {
            $sql .= ' OR patient_id = :patient_id';
            $params[':patient_id'] = $patientId;
        }
        $sql .= ') ORDER BY appointment_date ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $bookedDates = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return [
            'booked_dates'     => array_values($bookedDates),
            'off_days_of_week' => $offDaysOfWeek,
            'today'            => $todayStr,
        ];
    }

    /**
     * Atomically reserve an appointment within a specific branch using InnoDB/Postgres row locking.
     */
    public function createAppointment(
        int $patientId,
        int $dentistId,
        int $serviceId,
        string $appointmentDate,
        string $startTime,
        string $bookingType = 'Online',
        ?string $patientNotes = null,
        ?int $managedBy = null,
        int $branchId = 1
    ): array {
        $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $appointmentDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $appointmentDate) {
            return ['success' => false, 'message' => 'Invalid appointment date format.'];
        }

        // Strictly block any date in the past
        $today = new DateTimeImmutable('today');
        if ($dateObj < $today) {
            return ['success' => false, 'message' => 'You cannot schedule an appointment on a date in the past.'];
        }

        if (!preg_match('/^(?:2[0-3]|[01][0-9]):[0-5][0-9](?::[0-5][0-9])?$/', $startTime)) {
            return ['success' => false, 'message' => 'Invalid start time format.'];
        }
        $normalizedStartTime = substr($startTime, 0, 5) . ':00';

        // If booking for today, block past time slots
        $now = new DateTimeImmutable('now');
        if ($dateObj->format('Y-m-d') === $now->format('Y-m-d')) {
            $currentMins = ((int) $now->format('H') * 60) + (int) $now->format('i');
            if (self::timeToMinutes($normalizedStartTime) <= $currentMins) {
                return ['success' => false, 'message' => 'You cannot select a time slot that has already passed today.'];
            }
        }

        try {
            $this->pdo->beginTransaction();

            // Verify service belongs to this branch
            $svcStmt = $this->pdo->prepare('
                SELECT duration_minutes FROM services WHERE id = :id AND branch_id = :branch_id AND is_active = 1 LIMIT 1
            ');
            $svcStmt->execute([':id' => $serviceId, ':branch_id' => $branchId]);
            $service = $svcStmt->fetch();
            if (!$service) {
                $this->pdo->rollBack();
                return ['success' => false, 'message' => 'Selected service is unavailable in this branch.'];
            }

            // Verify dentist belongs to this branch
            $docStmt = $this->pdo->prepare('
                SELECT id FROM users WHERE id = :id AND branch_id = :branch_id AND is_active = 1 LIMIT 1
            ');
            $docStmt->execute([':id' => $dentistId, ':branch_id' => $branchId]);
            if (!$docStmt->fetch()) {
                $this->pdo->rollBack();
                return ['success' => false, 'message' => 'Selected dentist is not assigned to this branch.'];
            }

            $startMinutes = self::timeToMinutes($normalizedStartTime);
            $endMinutes   = $startMinutes + (int) $service['duration_minutes'];
            $normalizedEndTime = self::minutesToTime($endMinutes);

            $dayOfWeek = (int) $dateObj->format('w');
            $schedStmt = $this->pdo->prepare('
                SELECT start_time, end_time, break_start, break_end, is_available
                FROM dentist_schedules
                WHERE dentist_id = :dentist_id AND day_of_week = :day_of_week
                LIMIT 1
                FOR UPDATE
            ');
            $schedStmt->execute([
                ':dentist_id'  => $dentistId,
                ':day_of_week' => $dayOfWeek,
            ]);
            $schedule = $schedStmt->fetch();

            if (!$schedule || (int) $schedule['is_available'] !== 1) {
                $this->pdo->rollBack();
                return ['success' => false, 'message' => 'The selected dentist is not available on this day.'];
            }

            $shiftStart = self::timeToMinutes($schedule['start_time']);
            $shiftEnd   = self::timeToMinutes($schedule['end_time']);
            if ($startMinutes < $shiftStart || $endMinutes > $shiftEnd) {
                $this->pdo->rollBack();
                return ['success' => false, 'message' => 'Requested time falls outside the dentist\'s working hours.'];
            }

            if (!empty($schedule['break_start']) && !empty($schedule['break_end'])) {
                $breakStart = self::timeToMinutes($schedule['break_start']);
                $breakEnd   = self::timeToMinutes($schedule['break_end']);
                if ($startMinutes < $breakEnd && $endMinutes > $breakStart) {
                    $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'Requested time overlaps with the dentist\'s scheduled break.'];
                }
            }

            // Block dates already booked for this dentist
            $dateBookedStmt = $this->pdo->prepare("
                SELECT id
                FROM appointments
                WHERE dentist_id = :dentist_id
                  AND appointment_date = :appointment_date
                  AND status IN ('Pending', 'Confirmed', 'Rescheduled')
                LIMIT 1
                FOR UPDATE
            ");
            $dateBookedStmt->execute([
                ':dentist_id'       => $dentistId,
                ':appointment_date' => $appointmentDate,
            ]);
            if ($dateBookedStmt->fetch()) {
                $this->pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'This date is already booked for the selected dentist. Please choose another available date.',
                ];
            }

            $conflictStmt = $this->pdo->prepare("
                SELECT id
                FROM appointments
                WHERE dentist_id = :dentist_id
                  AND appointment_date = :appointment_date
                  AND status IN ('Pending', 'Confirmed', 'Rescheduled')
                  AND start_time < :new_end_time
                  AND end_time > :new_start_time
                LIMIT 1
                FOR UPDATE
            ");
            $conflictStmt->execute([
                ':dentist_id'       => $dentistId,
                ':appointment_date' => $appointmentDate,
                ':new_end_time'     => $normalizedEndTime,
                ':new_start_time'   => $normalizedStartTime,
            ]);

            if ($conflictStmt->fetch()) {
                $this->pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'This time slot has just been reserved or conflicts with another appointment.',
                ];
            }

            $patientConflictStmt = $this->pdo->prepare("
                SELECT id
                FROM appointments
                WHERE patient_id = :patient_id
                  AND appointment_date = :appointment_date
                  AND status IN ('Pending', 'Confirmed', 'Rescheduled')
                  AND start_time < :new_end_time
                  AND end_time > :new_start_time
                LIMIT 1
                FOR UPDATE
            ");
            $patientConflictStmt->execute([
                ':patient_id'       => $patientId,
                ':appointment_date' => $appointmentDate,
                ':new_end_time'     => $normalizedEndTime,
                ':new_start_time'   => $normalizedStartTime,
            ]);

            if ($patientConflictStmt->fetch()) {
                $this->pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'This patient already has an overlapping appointment on this date.',
                ];
            }

            $referenceCode = sprintf(
                'APT-B%d-%s-%s',
                $branchId,
                $dateObj->format('Ymd'),
                strtoupper(bin2hex(random_bytes(2)))
            );

            $insertStmt = $this->pdo->prepare('
                INSERT INTO appointments (
                    branch_id, reference_code, patient_id, dentist_id, service_id,
                    appointment_date, start_time, end_time, status,
                    booking_type, patient_notes, managed_by
                ) VALUES (
                    :branch_id, :reference_code, :patient_id, :dentist_id, :service_id,
                    :appointment_date, :start_time, :end_time, :status,
                    :booking_type, :patient_notes, :managed_by
                )
            ');

            $initialStatus = ($bookingType === 'Walk-In') ? 'Confirmed' : 'Pending';

            $insertStmt->execute([
                ':branch_id'        => $branchId,
                ':reference_code'   => $referenceCode,
                ':patient_id'       => $patientId,
                ':dentist_id'       => $dentistId,
                ':service_id'       => $serviceId,
                ':appointment_date' => $appointmentDate,
                ':start_time'       => $normalizedStartTime,
                ':end_time'         => $normalizedEndTime,
                ':status'           => $initialStatus,
                ':booking_type'     => $bookingType,
                ':patient_notes'    => $patientNotes ? mb_substr(trim($patientNotes), 0, 500) : null,
                ':managed_by'       => $managedBy,
            ]);

            $appointmentId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();

            return [
                'success'        => true,
                'appointment_id' => $appointmentId,
                'reference_code' => $referenceCode,
                'message'        => "Appointment booked! Reference Code: {$referenceCode}",
            ];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[Appointment Creation Error]: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An unexpected error occurred while processing the booking.',
            ];
        }
    }

    /**
     * Update appointment status (Confirm, Complete, Cancel) or Reschedule with branch & conflict check.
     */
    public function updateStatusOrReschedule(
        int $appointmentId,
        string $newStatus,
        int $managedByUserId,
        ?string $newDate = null,
        ?string $newStartTime = null,
        ?string $cancellationReason = null,
        ?int $branchId = null
    ): array {
        $allowedStatuses = ['Pending', 'Confirmed', 'Rescheduled', 'Completed', 'Cancelled'];
        if (!in_array($newStatus, $allowedStatuses, true)) {
            return ['success' => false, 'message' => 'Invalid appointment status.'];
        }

        try {
            $this->pdo->beginTransaction();

            $sql = '
                SELECT a.*, s.duration_minutes
                FROM appointments a
                INNER JOIN services s ON a.service_id = s.id
                WHERE a.id = :id
            ';
            $params = [':id' => $appointmentId];
            if ($branchId !== null) {
                $sql .= ' AND a.branch_id = :branch_id';
                $params[':branch_id'] = $branchId;
            }
            $sql .= ' LIMIT 1 FOR UPDATE';

            $aptStmt = $this->pdo->prepare($sql);
            $aptStmt->execute($params);
            $apt = $aptStmt->fetch();

            if (!$apt) {
                $this->pdo->rollBack();
                return ['success' => false, 'message' => 'Appointment not found in this branch.'];
            }

            $targetDate      = $apt['appointment_date'];
            $targetStartTime = $apt['start_time'];
            $targetEndTime   = $apt['end_time'];

            if ($newStatus === 'Rescheduled' && $newDate !== null && $newStartTime !== null && $newDate !== '' && $newStartTime !== '') {
                $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', $newDate);
                if (!$dateObj || $dateObj->format('Y-m-d') !== $newDate) {
                    $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'Invalid reschedule date.'];
                }
                if ($dateObj < new DateTimeImmutable('today')) {
                    $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'Cannot reschedule to a date in the past.'];
                }

                $targetDate      = $newDate;
                $targetStartTime = substr($newStartTime, 0, 5) . ':00';
                $startMins       = self::timeToMinutes($targetStartTime);
                $endMins         = $startMins + (int) $apt['duration_minutes'];
                $targetEndTime   = self::minutesToTime($endMins);

                // Block dates already booked for this dentist (excluding the appointment being rescheduled)
                $dateBookedStmt = $this->pdo->prepare("
                    SELECT id
                    FROM appointments
                    WHERE dentist_id = :dentist_id
                      AND appointment_date = :appointment_date
                      AND id != :exclude_id
                      AND status IN ('Pending', 'Confirmed', 'Rescheduled')
                    LIMIT 1
                    FOR UPDATE
                ");
                $dateBookedStmt->execute([
                    ':dentist_id'       => $apt['dentist_id'],
                    ':appointment_date' => $targetDate,
                    ':exclude_id'       => $appointmentId,
                ]);
                if ($dateBookedStmt->fetch()) {
                    $this->pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Cannot reschedule: that date is already booked for this dentist.',
                    ];
                }

                $conflictStmt = $this->pdo->prepare("
                    SELECT id
                    FROM appointments
                    WHERE dentist_id = :dentist_id
                      AND appointment_date = :appointment_date
                      AND id != :exclude_id
                      AND status IN ('Pending', 'Confirmed', 'Rescheduled')
                      AND start_time < :new_end_time
                      AND end_time > :new_start_time
                    LIMIT 1
                    FOR UPDATE
                ");
                $conflictStmt->execute([
                    ':dentist_id'       => $apt['dentist_id'],
                    ':appointment_date' => $targetDate,
                    ':exclude_id'       => $appointmentId,
                    ':new_end_time'     => $targetEndTime,
                    ':new_start_time'   => $targetStartTime,
                ]);

                if ($conflictStmt->fetch()) {
                    $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'Cannot reschedule: the requested slot conflicts with another booking.'];
                }
            }

            $updateStmt = $this->pdo->prepare('
                UPDATE appointments
                SET status = :status,
                    appointment_date = :appointment_date,
                    start_time = :start_time,
                    end_time = :end_time,
                    cancellation_reason = :cancellation_reason,
                    managed_by = :managed_by
                WHERE id = :id
            ');
            $updateStmt->execute([
                ':status'              => $newStatus,
                ':appointment_date'    => $targetDate,
                ':start_time'          => $targetStartTime,
                ':end_time'            => $targetEndTime,
                ':cancellation_reason' => $cancellationReason ? mb_substr(trim($cancellationReason), 0, 255) : $apt['cancellation_reason'],
                ':managed_by'          => $managedByUserId,
                ':id'                  => $appointmentId,
            ]);

            $this->pdo->commit();
            return ['success' => true, 'message' => "Appointment #{$apt['reference_code']} updated to {$newStatus}."];
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('[Status Update Error]: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to update appointment status.'];
        }
    }

    /**
     * Fetch appointments for a specific patient within their branch.
     */
    public function getPatientAppointments(int $patientId, int $branchId = 1): array
    {
        $stmt = $this->pdo->prepare("
            SELECT a.id, a.reference_code, a.appointment_date, a.start_time, a.end_time,
                   a.status, a.patient_notes,
                   s.name AS service_name, s.price,
                   CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS dentist_name
            FROM appointments a
            INNER JOIN services s ON a.service_id = s.id
            INNER JOIN users d ON a.dentist_id = d.id
            WHERE a.patient_id = :patient_id AND a.branch_id = :branch_id
            ORDER BY a.appointment_date DESC, a.start_time DESC
        ");
        $stmt->execute([
            ':patient_id' => $patientId,
            ':branch_id'  => $branchId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Fetch clinic appointments isolated by branch for Receptionist / Admin.
     */
    public function getAllAppointments(?string $statusFilter = null, ?string $dateFilter = null, int $branchId = 1): array
    {
        $sql = "
            SELECT a.id, a.reference_code, a.appointment_date, a.start_time, a.end_time,
                   a.status, a.booking_type, a.patient_notes, a.cancellation_reason,
                   s.name AS service_name, s.price, s.duration_minutes,
                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                   p.phone AS patient_phone,
                   CONCAT('Dr. ', d.first_name, ' ', d.last_name) AS dentist_name
            FROM appointments a
            INNER JOIN services s ON a.service_id = s.id
            INNER JOIN users p ON a.patient_id = p.id
            INNER JOIN users d ON a.dentist_id = d.id
            WHERE a.branch_id = :branch_id
        ";
        $params = [':branch_id' => $branchId];

        if (!empty($statusFilter)) {
            $sql .= ' AND a.status = :status';
            $params[':status'] = $statusFilter;
        }
        if (!empty($dateFilter)) {
            $sql .= ' AND a.appointment_date = :date';
            $params[':date'] = $dateFilter;
        }

        $sql .= ' ORDER BY a.appointment_date ASC, a.start_time ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Fetch a specific dentist's schedule of appointments within their branch.
     */
    public function getDentistAppointments(int $dentistId, ?string $dateFilter = null, int $branchId = 1): array
    {
        $sql = "
            SELECT a.id, a.reference_code, a.patient_id, a.appointment_date, a.start_time, a.end_time,
                   a.status, a.patient_notes,
                   s.name AS service_name, s.duration_minutes,
                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                   p.phone AS patient_phone, p.date_of_birth,
                   tr.id AS treatment_record_id
            FROM appointments a
            INNER JOIN services s ON a.service_id = s.id
            INNER JOIN users p ON a.patient_id = p.id
            LEFT JOIN treatment_records tr ON tr.appointment_id = a.id
            WHERE a.dentist_id = :dentist_id
              AND a.branch_id = :branch_id
              AND a.status != 'Cancelled'
        ";
        $params = [
            ':dentist_id' => $dentistId,
            ':branch_id'  => $branchId,
        ];

        if (!empty($dateFilter)) {
            $sql .= ' AND a.appointment_date = :date';
            $params[':date'] = $dateFilter;
        }

        $sql .= ' ORDER BY a.appointment_date ASC, a.start_time ASC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private static function timeToMinutes(string $timeStr): int
    {
        $parts = explode(':', $timeStr);
        return ((int) $parts[0] * 60) + (int) ($parts[1] ?? 0);
    }

    private static function minutesToTime(int $totalMinutes): string
    {
        $hours = intdiv($totalMinutes, 60);
        $mins  = $totalMinutes % 60;
        return sprintf('%02d:%02d:00', $hours, $mins);
    }
}
