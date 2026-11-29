<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/../../src/Core/Security.php';
require_once __DIR__ . '/../../src/Core/AuthMiddleware.php';
require_once __DIR__ . '/../../src/Models/Appointment.php';

use App\Core\AuthMiddleware;
use App\Models\Appointment;

header('Content-Type: application/json; charset=UTF-8');

AuthMiddleware::requireRole([
    AuthMiddleware::ROLE_CLIENT,
    AuthMiddleware::ROLE_RECEPTIONIST,
    AuthMiddleware::ROLE_ADMIN,
]);

$dentistId = filter_input(INPUT_GET, 'dentist_id', FILTER_VALIDATE_INT);
$serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
$date      = trim((string) ($_GET['date'] ?? ''));
$mode      = trim((string) ($_GET['mode'] ?? 'slots'));

if (!$dentistId || !$serviceId) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please select a dental service and dentist.',
        'slots'   => [],
    ]);
    exit;
}

try {
    $branchId  = (int) ($_SESSION['user']['branch_id'] ?? 1);
    $patientId = (($_SESSION['user']['role'] ?? '') === AuthMiddleware::ROLE_CLIENT)
        ? (int) ($_SESSION['user']['id'] ?? 0)
        : null;

    $appointmentModel = new Appointment();
    $availabilityMeta = $appointmentModel->getUnavailableDates($dentistId, $serviceId, $branchId, $patientId);

    if ($mode === 'dates' || $date === '') {
        echo json_encode([
            'success'          => true,
            'booked_dates'     => $availabilityMeta['booked_dates'],
            'off_days_of_week' => $availabilityMeta['off_days_of_week'],
            'today'            => $availabilityMeta['today'],
            'slots'            => [],
        ]);
        exit;
    }

    // Reject if the requested date is in the past or already booked
    if ($date < $availabilityMeta['today']) {
        echo json_encode([
            'success'      => false,
            'message'      => 'You cannot select a date in the past.',
            'booked_dates' => $availabilityMeta['booked_dates'],
            'slots'        => [],
        ]);
        exit;
    }

    if (in_array($date, $availabilityMeta['booked_dates'], true)) {
        echo json_encode([
            'success'      => false,
            'message'      => 'This date is already booked. Please select an open date on the calendar.',
            'booked_dates' => $availabilityMeta['booked_dates'],
            'slots'        => [],
        ]);
        exit;
    }

    $slots = $appointmentModel->getAvailableSlots($dentistId, $serviceId, $date, null, $branchId);

    echo json_encode([
        'success'          => true,
        'booked_dates'     => $availabilityMeta['booked_dates'],
        'off_days_of_week' => $availabilityMeta['off_days_of_week'],
        'today'            => $availabilityMeta['today'],
        'slots'            => $slots,
    ]);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'slots'   => [],
    ]);
}
