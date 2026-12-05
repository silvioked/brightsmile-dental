<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db_connect.php';
require_once __DIR__ . '/../../src/Core/Security.php';
require_once __DIR__ . '/../../src/Core/AuthMiddleware.php';

use App\Config\Database;
use App\Core\AuthMiddleware;
use App\Core\Security;

AuthMiddleware::requireRole([AuthMiddleware::ROLE_ADMIN]);
AuthMiddleware::requireCsrfOnPost();

$pdo = Database::getConnection();
$feedback = null;

// Allow Admin to switch active branch via GET or POST
$switchBranchId = filter_input(INPUT_GET, 'switch_branch', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'switch_branch', FILTER_VALIDATE_INT);
if ($switchBranchId) {
    AuthMiddleware::switchBranch($switchBranchId);
}

$currentUser = $_SESSION['user'];
$branchId    = (int) ($currentUser['branch_id'] ?? 1);
$branchName  = $currentUser['branch_name'] ?? 'Maasin City Branch';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_branch') {
        $code     = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $name     = trim((string) ($_POST['name'] ?? ''));
        $location = trim((string) ($_POST['location'] ?? ''));

        if ($code !== '' && $name !== '') {
            try {
                $stmt = $pdo->prepare('
                    INSERT INTO branches (code, name, location, is_active)
                    VALUES (:code, :name, :location, 1)
                ');
                $stmt->execute([
                    ':code'     => $code,
                    ':name'     => $name,
                    ':location' => $location ?: null,
                ]);
                $newBranchId = (int) $pdo->lastInsertId();
                AuthMiddleware::switchBranch($newBranchId);
                $currentUser = $_SESSION['user'];
                $branchId    = (int) $currentUser['branch_id'];
                $branchName  = $currentUser['branch_name'];
                $feedback = ['success' => true, 'message' => "New branch '{$name}' created and set as active branch."];
            } catch (Throwable $e) {
                $feedback = ['success' => false, 'message' => 'Could not create branch (Branch Code may already exist).'];
            }
        } else {
            $feedback = ['success' => false, 'message' => 'Please provide a branch code and branch name.'];
        }
    } elseif ($action === 'add_service') {
        $name     = trim((string) ($_POST['name'] ?? ''));
        $desc     = trim((string) ($_POST['description'] ?? ''));
        $duration = filter_input(INPUT_POST, 'duration_minutes', FILTER_VALIDATE_INT);
        $price    = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);

        if ($name !== '' && $duration && $duration >= 15 && $price !== false && $price >= 0) {
            $stmt = $pdo->prepare('
                INSERT INTO services (branch_id, name, description, duration_minutes, price)
                VALUES (:branch_id, :name, :description, :duration, :price)
            ');
            $stmt->execute([
                ':branch_id'   => $branchId,
                ':name'        => $name,
                ':description' => $desc ?: null,
                ':duration'    => $duration,
                ':price'       => $price,
            ]);
            $feedback = ['success' => true, 'message' => "Service '{$name}' added to {$branchName}."];
        } else {
            $feedback = ['success' => false, 'message' => 'Please provide valid service name, duration (>=15m), and price.'];
        }
    } elseif ($action === 'edit_service') {
        $serviceId = filter_input(INPUT_POST, 'service_id', FILTER_VALIDATE_INT);
        $name      = trim((string) ($_POST['name'] ?? ''));
        $desc      = trim((string) ($_POST['description'] ?? ''));
        $duration  = filter_input(INPUT_POST, 'duration_minutes', FILTER_VALIDATE_INT);
        $price     = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
        $isActive  = isset($_POST['is_active']) ? (int) $_POST['is_active'] : 1;

        if ($serviceId && $name !== '' && $duration && $duration >= 15 && $price !== false && $price >= 0) {
            $stmt = $pdo->prepare('
                UPDATE services
                SET name = :name,
                    description = :description,
                    duration_minutes = :duration,
                    price = :price,
                    is_active = :is_active
                WHERE id = :id AND branch_id = :branch_id
            ');
            $stmt->execute([
                ':name'        => $name,
                ':description' => $desc ?: null,
                ':duration'    => $duration,
                ':price'       => $price,
                ':is_active'   => $isActive ? 1 : 0,
                ':id'          => $serviceId,
                ':branch_id'   => $branchId,
            ]);
            $feedback = ['success' => true, 'message' => "Service '{$name}' updated successfully."];
        } else {
            $feedback = ['success' => false, 'message' => 'Please provide valid service details to update.'];
        }
    } elseif ($action === 'edit_doctor') {
        $userId    = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName  = trim((string) ($_POST['last_name'] ?? ''));
        $phone     = trim((string) ($_POST['phone'] ?? ''));
        $license   = trim((string) ($_POST['license_number'] ?? ''));
        $spec      = trim((string) ($_POST['specialization'] ?? ''));
        $isActive  = isset($_POST['is_active']) ? (int) $_POST['is_active'] : 1;

        if ($userId && $firstName !== '' && $lastName !== '') {
            $stmt = $pdo->prepare('
                UPDATE users
                SET first_name = :first_name,
                    last_name = :last_name,
                    phone = :phone,
                    license_number = :license,
                    specialization = :spec,
                    is_active = :is_active
                WHERE id = :id AND branch_id = :branch_id
            ');
            $stmt->execute([
                ':first_name' => $firstName,
                ':last_name'  => $lastName,
                ':phone'      => $phone,
                ':license'    => $license ?: null,
                ':spec'       => $spec ?: null,
                ':is_active'  => $isActive ? 1 : 0,
                ':id'         => $userId,
                ':branch_id'  => $branchId,
            ]);
            $feedback = ['success' => true, 'message' => "Account for {$firstName} {$lastName} updated successfully."];
        } else {
            $feedback = ['success' => false, 'message' => 'First name and last name are required to update account.'];
        }
    } elseif ($action === 'add_staff') {
        $roleId    = filter_input(INPUT_POST, 'role_id', FILTER_VALIDATE_INT);
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName  = trim((string) ($_POST['last_name'] ?? ''));
        $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone     = trim((string) ($_POST['phone'] ?? ''));
        $password  = (string) ($_POST['password'] ?? '');
        $license   = trim((string) ($_POST['license_number'] ?? ''));
        $spec      = trim((string) ($_POST['specialization'] ?? ''));

        if ($roleId && in_array($roleId, [2, 3, 4], true) && $firstName !== '' && $lastName !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($password) >= 8) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('
                    INSERT INTO users (role_id, branch_id, first_name, last_name, email, phone, password_hash, license_number, specialization)
                    VALUES (:role_id, :branch_id, :first_name, :last_name, :email, :phone, :password_hash, :license, :spec)
                ');
                $stmt->execute([
                    ':role_id'       => $roleId,
                    ':branch_id'     => $branchId,
                    ':first_name'    => $firstName,
                    ':last_name'     => $lastName,
                    ':email'         => $email,
                    ':phone'         => $phone,
                    ':password_hash' => Security::hashPassword($password),
                    ':license'       => $license ?: null,
                    ':spec'          => $spec ?: null,
                ]);
                $newUserId = (int) $pdo->lastInsertId();

                if ($roleId === 2) {
                    $schedStmt = $pdo->prepare("
                        INSERT INTO dentist_schedules (dentist_id, day_of_week, start_time, end_time, break_start, break_end, is_available)
                        VALUES (:dentist_id, :day, '09:00:00', '17:00:00', '12:00:00', '13:00:00', 1)
                    ");
                    for ($day = 1; $day <= 5; $day++) {
                        $schedStmt->execute([':dentist_id' => $newUserId, ':day' => $day]);
                    }
                }

                $pdo->commit();
                $feedback = ['success' => true, 'message' => "Account for {$firstName} {$lastName} created under {$branchName}."];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $feedback = ['success' => false, 'message' => 'Could not create account (Email may already be in use).'];
            }
        } else {
            $feedback = ['success' => false, 'message' => 'Please complete all required fields (password min 8 chars).'];
        }
    }
}

$branches = $pdo->query('SELECT id, code, name, location FROM branches WHERE is_active = 1 ORDER BY id ASC')->fetchAll();

// Branch-isolated KPI metrics
$statsStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_appointments,
        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 'Confirmed' THEN 1 ELSE 0 END) AS confirmed_count,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_count
    FROM appointments
    WHERE branch_id = :branch_id
");
$statsStmt->execute([':branch_id' => $branchId]);
$stats = $statsStmt->fetch();

$revStmt = $pdo->prepare("
    SELECT COALESCE(SUM(s.price), 0) AS total_revenue
    FROM appointments a
    INNER JOIN services s ON a.service_id = s.id
    WHERE a.status = 'Completed' AND a.branch_id = :branch_id
");
$revStmt->execute([':branch_id' => $branchId]);
$revenue = $revStmt->fetchColumn();

$svcStmt = $pdo->prepare('SELECT * FROM services WHERE branch_id = :branch_id ORDER BY name ASC');
$svcStmt->execute([':branch_id' => $branchId]);
$services = $svcStmt->fetchAll();

$staffStmt = $pdo->prepare("
    SELECT u.id, u.role_id, u.first_name, u.last_name, u.email, u.phone, u.license_number, u.specialization, u.is_active, r.name AS role_name, r.slug AS role_slug
    FROM users u
    INNER JOIN roles r ON u.role_id = r.id
    WHERE (u.branch_id = :branch_id OR r.slug = 'admin')
      AND r.slug IN ('admin', 'dentist', 'receptionist')
    ORDER BY r.id ASC, u.last_name ASC
");
$staffStmt->execute([':branch_id' => $branchId]);
$staffList = $staffStmt->fetchAll();

// ============================================================================
// Admin-Only Business Performance & Trends Analytics (MySQL & PostgreSQL Safe)
// ============================================================================
$analyticsStmt = $pdo->prepare('
    SELECT a.appointment_date, a.status, a.booking_type, s.name AS service_name, s.price
    FROM appointments a
    INNER JOIN services s ON a.service_id = s.id
    WHERE a.branch_id = :branch_id
    ORDER BY a.appointment_date ASC
');
$analyticsStmt->execute([':branch_id' => $branchId]);
$analyticsRows = $analyticsStmt->fetchAll();

// 1. Initialize Last 6 Months buckets
$monthlyLabels   = [];
$monthlyRevenue  = [];
$monthlyBookings = [];
$monthlyKeys     = [];
$nowFirstOfMonth = new DateTimeImmutable('first day of this month');
for ($i = 5; $i >= 0; $i--) {
    $mDate = $nowFirstOfMonth->modify("-{$i} months");
    $mKey  = $mDate->format('Y-m');
    $monthlyKeys[]          = $mKey;
    $monthlyLabels[]        = $mDate->format('M Y');
    $monthlyRevenue[$mKey]  = 0.0;
    $monthlyBookings[$mKey] = 0;
}

// 2. Initialize Last 14 Days buckets
$dailyLabels   = [];
$dailyRevenue  = [];
$dailyBookings = [];
$dailyKeys     = [];
$todayObj      = new DateTimeImmutable('today');
for ($i = 13; $i >= 0; $i--) {
    $dDate = $todayObj->modify("-{$i} days");
    $dKey  = $dDate->format('Y-m-d');
    $dailyKeys[]          = $dKey;
    $dailyLabels[]        = $dDate->format('M j');
    $dailyRevenue[$dKey]  = 0.0;
    $dailyBookings[$dKey] = 0;
}

// 3. Status Distribution, Service Revenue, & Business Ratios
$statusCounts = [
    'Completed'   => 0,
    'Confirmed'   => 0,
    'Pending'     => 0,
    'Rescheduled' => 0,
    'Cancelled'   => 0,
];
$serviceRevenueMap = [];
$onlineCount       = 0;
$walkInCount       = 0;

foreach ($analyticsRows as $row) {
    $aptDate = (string) ($row['appointment_date'] ?? '');
    $status  = (string) ($row['status'] ?? 'Pending');
    $price   = (float) ($row['price'] ?? 0);
    $svcName = (string) ($row['service_name'] ?? 'Other');
    $bType   = (string) ($row['booking_type'] ?? 'Online');

    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }
    if ($bType === 'Walk-In') {
        $walkInCount++;
    } else {
        $onlineCount++;
    }

    $mKey = substr($aptDate, 0, 7);
    if (isset($monthlyBookings[$mKey])) {
        $monthlyBookings[$mKey]++;
        if ($status === 'Completed') {
            $monthlyRevenue[$mKey] += $price;
        }
    }

    if (isset($dailyBookings[$aptDate])) {
        $dailyBookings[$aptDate]++;
        if ($status === 'Completed') {
            $dailyRevenue[$aptDate] += $price;
        }
    }

    if ($status === 'Completed') {
        $serviceRevenueMap[$svcName] = ($serviceRevenueMap[$svcName] ?? 0.0) + $price;
    }
}

arsort($serviceRevenueMap);
$topServiceNames   = array_slice(array_keys($serviceRevenueMap), 0, 6);
$topServiceRevenue = array_values(array_slice($serviceRevenueMap, 0, 6));

$totalApts        = count($analyticsRows);
$completedTotal   = $statusCounts['Completed'];
$cancelledTotal   = $statusCounts['Cancelled'];
$completionRate   = $totalApts > 0 ? round(($completedTotal / $totalApts) * 100, 1) : 0.0;
$cancellationRate = $totalApts > 0 ? round(($cancelledTotal / $totalApts) * 100, 1) : 0.0;
$avgRevenueVisit  = $completedTotal > 0 ? ((float) $revenue / $completedTotal) : 0.0;
$onlineSharePct   = $totalApts > 0 ? round(($onlineCount / $totalApts) * 100, 1) : 0.0;

$chartPayload = [
    'monthly' => [
        'labels'   => $monthlyLabels,
        'revenue'  => array_values($monthlyRevenue),
        'bookings' => array_values($monthlyBookings),
    ],
    'daily' => [
        'labels'   => $dailyLabels,
        'revenue'  => array_values($dailyRevenue),
        'bookings' => array_values($dailyBookings),
    ],
    'statuses' => [
        'labels' => array_keys($statusCounts),
        'counts' => array_values($statusCounts),
    ],
    'services' => [
        'labels'  => $topServiceNames,
        'revenue' => $topServiceRevenue,
    ],
];

$activeNav = 'overview';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Console — BrightSmile Dental Clinic</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-100/80 h-screen overflow-hidden text-slate-800 flex">
    <!-- Left Sidebar -->
    <?php require __DIR__ . '/../../views/layouts/sidebar.php'; ?>

    <!-- Main Workspace Area -->
    <div class="flex-1 flex flex-col min-w-0 h-screen overflow-y-auto scroll-smooth">
        <!-- Top Workspace Header -->
        <header class="sticky top-0 z-20 bg-white/85 backdrop-blur-md border-b border-slate-200/80 px-4 sm:px-8 py-3.5 flex justify-between items-center gap-3">
            <div class="flex items-center gap-3 flex-1 min-w-0">
                <button type="button" onclick="toggleSidebar(true)" aria-label="Open menu"
                        class="lg:hidden w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-lg flex-shrink-0 shadow-sm border border-slate-200/80">
                    ☰
                </button>
                <div class="min-w-0 flex-1">
                    <h1 class="text-sm sm:text-xl font-extrabold text-slate-900 tracking-tight truncate">
                        <?= Security::escape($branchName) ?>
                    </h1>
                    <p class="text-xs text-slate-500 hidden sm:block truncate">Multi-Branch Administration — Data strictly isolated to the selected branch</p>
                </div>
            </div>
            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                <select onchange="window.location.href='?switch_branch=' + this.value"
                        aria-label="Switch Active Branch"
                        class="hidden md:block text-xs font-extrabold bg-amber-50 text-amber-800 border border-amber-300 px-3 py-2 rounded-xl focus:outline-none">
                    <?php foreach ($branches as $b): ?>
                        <option value="<?= (int) $b['id'] ?>" <?= ((int) $b['id'] === $branchId) ? 'selected' : '' ?>>
                            <?= Security::escape($b['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <a href="<?= Security::escape(Security::url('/logout.php')) ?>"
                   class="lg:hidden text-xs font-bold text-rose-600 bg-rose-50 border border-rose-200 px-3 py-2 rounded-xl whitespace-nowrap">
                    Sign Out
                </a>
            </div>
        </header>

        <main class="p-4 sm:p-8 max-w-7xl w-full mx-auto space-y-6 sm:space-y-8">
            <?php if ($feedback !== null): ?>
                <div class="p-4 rounded-2xl border text-sm font-medium <?= $feedback['success'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' ?>">
                    <span><?= Security::escape($feedback['message']) ?></span>
                </div>
            <?php endif; ?>

            <!-- Multi-Branch Switcher & Branch Creator Bar -->
            <section class="bg-white p-5 sm:p-6 rounded-3xl border border-slate-200/80 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-extrabold uppercase tracking-wider text-slate-400 mr-2">Active Branch:</span>
                    <?php foreach ($branches as $b): ?>
                        <?php $isAct = ((int) $b['id'] === $branchId); ?>
                        <a href="?switch_branch=<?= (int) $b['id'] ?>"
                           class="px-3.5 py-2 rounded-xl text-xs font-bold border transition <?= $isAct ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' ?>">
                            <?= Security::escape($b['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <details class="text-xs">
                    <summary class="cursor-pointer font-extrabold text-teal-600 hover:underline">+ Add New Clinic Branch (e.g., Sogod Branch)</summary>
                    <form method="POST" class="mt-3 flex flex-wrap items-center gap-2 bg-slate-50 p-3 rounded-2xl border border-slate-200">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="action" value="add_branch">
                        <input type="text" name="code" placeholder="Code (SOGOD)" required class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                        <input type="text" name="name" placeholder="Branch Name (Sogod Southern Leyte Branch)" required class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                        <input type="text" name="location" placeholder="Location / Address" class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                        <button type="submit" class="bg-teal-600 text-white font-bold px-4 py-2 rounded-xl hover:bg-teal-700">Create Branch</button>
                    </form>
                </details>
            </section>

            <!-- KPI Metric Cards (Scoped to Active Branch) -->
            <section id="overview" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
                <div class="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
                    <div class="text-xs text-slate-400 uppercase font-extrabold tracking-wider">Branch Pending</div>
                    <div class="text-3xl font-extrabold text-amber-600 mt-1"><?= (int) ($stats['pending_count'] ?? 0) ?></div>
                </div>

                <div class="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
                    <div class="text-xs text-slate-400 uppercase font-extrabold tracking-wider">Branch Confirmed</div>
                    <div class="text-3xl font-extrabold text-teal-600 mt-1"><?= (int) ($stats['confirmed_count'] ?? 0) ?></div>
                </div>

                <div class="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
                    <div class="text-xs text-slate-400 uppercase font-extrabold tracking-wider">Branch Completed</div>
                    <div class="text-3xl font-extrabold text-slate-900 mt-1"><?= (int) ($stats['completed_count'] ?? 0) ?></div>
                </div>

                <div class="bg-gradient-to-br from-teal-600 to-cyan-700 text-white p-6 rounded-3xl shadow-lg shadow-teal-600/20">
                    <div class="text-xs text-teal-100 uppercase font-extrabold tracking-wider">Branch Revenue</div>
                    <div class="text-3xl font-extrabold mt-1">₱<?= number_format((float) $revenue, 2) ?></div>
                </div>
            </section>

            <!-- Admin-Only Business Performance & Trends Visual Report -->
            <section id="performance-trends" class="space-y-6">
                <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 sm:gap-8">
                    <!-- Main Trend Chart: Revenue & Booking Volume -->
                    <div class="xl:col-span-8 bg-white p-6 sm:p-8 rounded-3xl border border-slate-200/80 shadow-sm flex flex-col justify-between space-y-6">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-widest text-teal-700 bg-teal-50 border border-teal-200 px-3 py-1 rounded-full">
                                    Admin Report
                                </span>
                                <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 mt-2">
                                    Business Performance &amp; Revenue Trends
                                </h2>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    Completed revenue (PHP) vs. total appointment volume for <strong><?= Security::escape($branchName) ?></strong>
                                </p>
                            </div>

                            <!-- Time Range Switcher -->
                            <div class="inline-flex rounded-xl bg-slate-100 p-1 border border-slate-200/80 text-xs font-bold">
                                <button type="button" id="btnRangeMonthly" onclick="switchTrendRange('monthly')"
                                        class="px-3.5 py-1.5 rounded-lg bg-slate-900 text-white shadow-sm transition">
                                    Last 6 Months
                                </button>
                                <button type="button" id="btnRangeDaily" onclick="switchTrendRange('daily')"
                                        class="px-3.5 py-1.5 rounded-lg text-slate-600 hover:text-slate-900 transition">
                                    Last 14 Days
                                </button>
                            </div>
                        </div>

                        <div class="relative w-full h-72 sm:h-80">
                            <canvas id="businessTrendChart"></canvas>
                        </div>

                        <!-- Key Performance Ratios Strip -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-4 border-t border-slate-100">
                            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Completion Rate</div>
                                <div class="text-lg font-extrabold text-emerald-600 mt-0.5"><?= number_format($completionRate, 1) ?>%</div>
                            </div>
                            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Cancellation Rate</div>
                                <div class="text-lg font-extrabold text-rose-600 mt-0.5"><?= number_format($cancellationRate, 1) ?>%</div>
                            </div>
                            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Avg. Revenue / Visit</div>
                                <div class="text-lg font-extrabold text-slate-900 mt-0.5">₱<?= number_format($avgRevenueVisit, 2) ?></div>
                            </div>
                            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Online Booking Share</div>
                                <div class="text-lg font-extrabold text-teal-600 mt-0.5"><?= number_format($onlineSharePct, 1) ?>%</div>
                            </div>
                        </div>
                    </div>

                    <!-- Secondary Breakdown Card: Status Distribution / Top Services -->
                    <div class="xl:col-span-4 bg-white p-6 sm:p-8 rounded-3xl border border-slate-200/80 shadow-sm flex flex-col justify-between space-y-5">
                        <div class="space-y-3">
                            <div>
                                <h2 class="text-lg font-extrabold text-slate-900">Performance Breakdown</h2>
                                <p class="text-xs text-slate-500">Appointment outcomes &amp; top earning procedures</p>
                            </div>

                            <div class="inline-flex w-full rounded-xl bg-slate-100 p-1 border border-slate-200/80 text-xs font-bold">
                                <button type="button" id="btnBreakdownStatus" onclick="switchBreakdown('status')"
                                        class="flex-1 py-1.5 rounded-lg bg-slate-900 text-white shadow-sm transition">
                                    By Status
                                </button>
                                <button type="button" id="btnBreakdownServices" onclick="switchBreakdown('services')"
                                        class="flex-1 py-1.5 rounded-lg text-slate-600 hover:text-slate-900 transition">
                                    Top Services
                                </button>
                            </div>
                        </div>

                        <div class="relative w-full h-64 flex items-center justify-center">
                            <canvas id="breakdownChart"></canvas>
                            <div id="breakdownEmptyState" class="hidden text-center px-4">
                                <p class="text-sm font-bold text-slate-600">No data recorded yet</p>
                                <p class="text-xs text-slate-400 mt-1">Completed appointments will populate this breakdown automatically.</p>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                            <span>Total Branch Bookings</span>
                            <span class="font-extrabold text-slate-900"><?= (int) $totalApts ?> Records</span>
                        </div>
                    </div>
                </div>
            </section>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-8">
                <!-- Manage Branch Dental Services -->
                <section id="services" class="xl:col-span-6 bg-white p-6 sm:p-8 rounded-3xl border border-slate-200/80 shadow-sm space-y-6">
                    <div>
                        <h2 class="text-lg font-extrabold text-slate-900">Branch Dental Services &amp; Pricing</h2>
                        <p class="text-xs text-slate-500">Procedures exclusively offered at <strong><?= Security::escape($branchName) ?></strong></p>
                    </div>

                    <form method="POST" class="space-y-3 bg-slate-50 p-5 rounded-2xl border border-slate-200/80 text-sm">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="action" value="add_service">
                        <div class="text-xs font-extrabold uppercase tracking-wider text-teal-700">+ Add Procedure to This Branch</div>
                        <input type="text" name="name" placeholder="Procedure Name (e.g., Panoramic Dental X-Ray)" required
                               class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="number" name="duration_minutes" placeholder="Duration (mins)" min="15" step="15" required
                                   class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                            <input type="number" name="price" placeholder="Rate (PHP)" min="0" step="0.01" required
                                   class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        </div>
                        <input type="text" name="description" placeholder="Short clinical description"
                               class="w-full bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        <button type="submit" class="bg-teal-600 text-white font-bold px-5 py-2.5 rounded-xl hover:bg-teal-700 shadow-sm transition">
                            Save Branch Procedure
                        </button>
                    </form>

                    <div class="divide-y divide-slate-100 text-sm">
                        <?php foreach ($services as $svc): ?>
                            <div class="py-3.5 space-y-2">
                                <div class="flex justify-between items-center gap-3">
                                    <div>
                                        <div class="font-bold text-slate-800 flex items-center gap-2">
                                            <span><?= Security::escape($svc['name']) ?></span>
                                            <?php if ((int) $svc['is_active'] !== 1): ?>
                                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 border border-rose-200 font-bold uppercase">Hidden</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-xs text-slate-500"><?= (int) $svc['duration_minutes'] ?> mins<?= !empty($svc['description']) ? ' • ' . Security::escape($svc['description']) : '' ?></div>
                                    </div>
                                    <div class="font-extrabold text-teal-700 bg-teal-50 px-3 py-1 rounded-xl flex-shrink-0">
                                        ₱<?= number_format((float) $svc['price'], 2) ?>
                                    </div>
                                </div>
                                <details class="text-xs">
                                    <summary class="cursor-pointer font-bold text-teal-600 hover:underline">Edit / Update Service</summary>
                                    <form method="POST" class="mt-2 p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                                        <?= Security::csrfField() ?>
                                        <input type="hidden" name="action" value="edit_service">
                                        <input type="hidden" name="service_id" value="<?= (int) $svc['id'] ?>">
                                        <input type="text" name="name" value="<?= Security::escape($svc['name']) ?>" required
                                               class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2">
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <input type="number" name="duration_minutes" value="<?= (int) $svc['duration_minutes'] ?>" min="15" step="15" required
                                                   class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                            <input type="number" name="price" value="<?= Security::escape((string) $svc['price']) ?>" min="0" step="0.01" required
                                                   class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                            <select name="is_active" class="bg-white border border-slate-200 rounded-xl px-3 py-2 font-semibold">
                                                <option value="1" <?= ((int) $svc['is_active'] === 1) ? 'selected' : '' ?>>Active (Shown)</option>
                                                <option value="0" <?= ((int) $svc['is_active'] !== 1) ? 'selected' : '' ?>>Hidden (Inactive)</option>
                                            </select>
                                        </div>
                                        <input type="text" name="description" value="<?= Security::escape($svc['description'] ?? '') ?>" placeholder="Description"
                                               class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2">
                                        <button type="submit" class="bg-teal-600 text-white font-bold px-4 py-2 rounded-xl hover:bg-teal-700">
                                            Update Service
                                        </button>
                                    </form>
                                </details>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Manage Branch Staff & Dentists -->
                <section id="staff" class="xl:col-span-6 bg-white p-6 sm:p-8 rounded-3xl border border-slate-200/80 shadow-sm space-y-6">
                    <div>
                        <h2 class="text-lg font-extrabold text-slate-900">Branch Staff &amp; Dentist Directory</h2>
                        <p class="text-xs text-slate-500">Accounts assigned to <strong><?= Security::escape($branchName) ?></strong></p>
                    </div>

                    <form method="POST" class="space-y-3 bg-slate-50 p-5 rounded-2xl border border-slate-200/80 text-sm">
                        <?= Security::csrfField() ?>
                        <input type="hidden" name="action" value="add_staff">
                        <div class="text-xs font-extrabold uppercase tracking-wider text-indigo-700">+ Provision Account for This Branch</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <select name="role_id" required class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 font-semibold">
                                <option value="4">Patient (Client)</option>
                                <option value="2">Dentist</option>
                                <option value="3">Receptionist / Staff</option>
                            </select>
                            <input type="text" name="phone" placeholder="Mobile Phone" required class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="text" name="first_name" placeholder="First Name" required class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                            <input type="text" name="last_name" placeholder="Last Name" required class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="email" name="email" placeholder="Email Address" required class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                            <input type="password" name="password" placeholder="Password (min 8 chars)" minlength="8" required class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <input type="text" name="license_number" placeholder="PRC License (Dentists)" class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                            <input type="text" name="specialization" placeholder="Specialization (Dentists)" class="bg-white border border-slate-200 rounded-xl px-3.5 py-2.5">
                        </div>
                        <button type="submit" class="bg-slate-900 text-white font-bold px-5 py-2.5 rounded-xl hover:bg-slate-800 shadow-sm transition">
                            Create Branch Account
                        </button>
                    </form>

                    <div class="divide-y divide-slate-100 text-sm">
                        <?php foreach ($staffList as $stf): ?>
                            <div class="py-3.5 space-y-2">
                                <div class="flex justify-between items-center gap-3">
                                    <div class="flex items-center gap-3">
                                        <span class="w-9 h-9 rounded-xl bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center">
                                            <?= Security::escape(strtoupper(substr($stf['first_name'], 0, 1) . substr($stf['last_name'], 0, 1))) ?>
                                        </span>
                                        <div>
                                            <div class="font-bold text-slate-900 flex items-center gap-2">
                                                <span><?= ($stf['role_slug'] ?? '') === 'dentist' ? 'Dr. ' : '' ?><?= Security::escape($stf['first_name'] . ' ' . $stf['last_name']) ?></span>
                                                <?php if ((int) $stf['is_active'] !== 1): ?>
                                                    <span class="text-[10px] px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 border border-rose-200 font-bold uppercase">Unavailable</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-xs text-slate-500">
                                                <?= Security::escape($stf['email']) ?>
                                                <?= !empty($stf['specialization']) ? ' • ' . Security::escape($stf['specialization']) : '' ?>
                                            </div>
                                        </div>
                                    </div>
                                    <span class="text-xs px-3 py-1 rounded-full bg-slate-100 font-bold text-slate-700">
                                        <?= Security::escape($stf['role_name']) ?>
                                    </span>
                                </div>
                                <?php if (($stf['role_slug'] ?? '') !== 'admin'): ?>
                                    <details class="text-xs">
                                        <summary class="cursor-pointer font-bold text-indigo-600 hover:underline">Edit / Update Details</summary>
                                        <form method="POST" class="mt-2 p-3.5 bg-slate-50 rounded-2xl border border-slate-200 space-y-2.5">
                                            <?= Security::csrfField() ?>
                                            <input type="hidden" name="action" value="edit_doctor">
                                            <input type="hidden" name="user_id" value="<?= (int) $stf['id'] ?>">
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                <input type="text" name="first_name" value="<?= Security::escape($stf['first_name']) ?>" placeholder="First Name" required
                                                       class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                                <input type="text" name="last_name" value="<?= Security::escape($stf['last_name']) ?>" placeholder="Last Name" required
                                                       class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                            </div>
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                <input type="text" name="phone" value="<?= Security::escape($stf['phone'] ?? '') ?>" placeholder="Mobile Phone" required
                                                       class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                                <select name="is_active" class="bg-white border border-slate-200 rounded-xl px-3 py-2 font-semibold">
                                                    <option value="1" <?= ((int) $stf['is_active'] === 1) ? 'selected' : '' ?>>Available (Active)</option>
                                                    <option value="0" <?= ((int) $stf['is_active'] !== 1) ? 'selected' : '' ?>>Unavailable (Hidden)</option>
                                                </select>
                                            </div>
                                            <?php if (($stf['role_slug'] ?? '') === 'dentist'): ?>
                                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                    <input type="text" name="license_number" value="<?= Security::escape($stf['license_number'] ?? '') ?>" placeholder="PRC License Number"
                                                           class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                                    <input type="text" name="specialization" value="<?= Security::escape($stf['specialization'] ?? '') ?>" placeholder="Specialization"
                                                           class="bg-white border border-slate-200 rounded-xl px-3 py-2">
                                                </div>
                                            <?php endif; ?>
                                            <button type="submit" class="bg-slate-900 text-white font-bold px-4 py-2 rounded-xl hover:bg-slate-800">
                                                Save Changes
                                            </button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <script>
        const CLINIC_ANALYTICS = <?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        let trendChartInstance = null;
        let breakdownChartInstance = null;

        function renderTrendChart(rangeKey) {
            const ctx = document.getElementById('businessTrendChart');
            if (!ctx || typeof Chart === 'undefined') return;

            const dataset = CLINIC_ANALYTICS[rangeKey] || CLINIC_ANALYTICS.monthly;
            if (trendChartInstance) {
                trendChartInstance.destroy();
            }

            const chartCtx = ctx.getContext('2d');
            const gradient = chartCtx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, 'rgba(13, 148, 136, 0.30)');
            gradient.addColorStop(1, 'rgba(13, 148, 136, 0.01)');

            trendChartInstance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: dataset.labels,
                    datasets: [
                        {
                            type: 'line',
                            label: 'Completed Revenue (PHP)',
                            data: dataset.revenue,
                            borderColor: '#0d9488',
                            backgroundColor: gradient,
                            borderWidth: 3,
                            pointBackgroundColor: '#0f766e',
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 2,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            fill: true,
                            tension: 0.35,
                            yAxisID: 'yRevenue',
                            order: 1
                        },
                        {
                            type: 'bar',
                            label: 'Total Appointments',
                            data: dataset.bookings,
                            backgroundColor: 'rgba(15, 23, 42, 0.14)',
                            hoverBackgroundColor: 'rgba(15, 23, 42, 0.28)',
                            borderRadius: 8,
                            maxBarThickness: 32,
                            yAxisID: 'yBookings',
                            order: 2
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            position: 'top',
                            align: 'end',
                            labels: {
                                usePointStyle: true,
                                boxWidth: 8,
                                font: { family: 'Plus Jakarta Sans', size: 11, weight: '700' },
                                color: '#475569'
                            }
                        },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            titleFont: { family: 'Plus Jakarta Sans', size: 12, weight: '700' },
                            bodyFont: { family: 'Plus Jakarta Sans', size: 12 },
                            padding: 12,
                            cornerRadius: 12,
                            callbacks: {
                                label: function (context) {
                                    if (context.dataset.yAxisID === 'yRevenue') {
                                        return ' Revenue: ₱' + Number(context.parsed.y || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                                    }
                                    return ' Appointments: ' + (context.parsed.y || 0);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { font: { family: 'Plus Jakarta Sans', size: 11, weight: '600' }, color: '#64748b' }
                        },
                        yRevenue: {
                            type: 'linear',
                            position: 'left',
                            beginAtZero: true,
                            grid: { color: 'rgba(148, 163, 184, 0.16)' },
                            ticks: {
                                font: { family: 'Plus Jakarta Sans', size: 11 },
                                color: '#0f766e',
                                callback: (v) => '₱' + Number(v).toLocaleString('en-PH')
                            }
                        },
                        yBookings: {
                            type: 'linear',
                            position: 'right',
                            beginAtZero: true,
                            grid: { drawOnChartArea: false },
                            ticks: {
                                stepSize: 1,
                                precision: 0,
                                font: { family: 'Plus Jakarta Sans', size: 11 },
                                color: '#64748b'
                            }
                        }
                    }
                }
            });
        }

        function switchTrendRange(rangeKey) {
            const btnMonthly = document.getElementById('btnRangeMonthly');
            const btnDaily   = document.getElementById('btnRangeDaily');
            const activeCls  = ['bg-slate-900', 'text-white', 'shadow-sm'];
            const idleCls    = ['text-slate-600', 'hover:text-slate-900'];

            if (rangeKey === 'daily') {
                btnDaily.classList.add(...activeCls);
                btnDaily.classList.remove(...idleCls);
                btnMonthly.classList.remove(...activeCls);
                btnMonthly.classList.add(...idleCls);
            } else {
                btnMonthly.classList.add(...activeCls);
                btnMonthly.classList.remove(...idleCls);
                btnDaily.classList.remove(...activeCls);
                btnDaily.classList.add(...idleCls);
            }
            renderTrendChart(rangeKey);
        }

        function renderBreakdownChart(mode) {
            const canvas = document.getElementById('breakdownChart');
            const emptyState = document.getElementById('breakdownEmptyState');
            if (!canvas || typeof Chart === 'undefined') return;

            if (breakdownChartInstance) {
                breakdownChartInstance.destroy();
                breakdownChartInstance = null;
            }

            if (mode === 'services') {
                const labels = CLINIC_ANALYTICS.services.labels || [];
                const values = CLINIC_ANALYTICS.services.revenue || [];
                const hasData = values.some((v) => Number(v) > 0);

                if (!hasData) {
                    canvas.classList.add('hidden');
                    emptyState.classList.remove('hidden');
                    return;
                }
                canvas.classList.remove('hidden');
                emptyState.classList.add('hidden');

                breakdownChartInstance = new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Revenue (PHP)',
                            data: values,
                            backgroundColor: '#0d9488',
                            hoverBackgroundColor: '#0f766e',
                            borderRadius: 8,
                            barThickness: 18
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: '#0f172a',
                                cornerRadius: 10,
                                callbacks: {
                                    label: (c) => ' ₱' + Number(c.parsed.x || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 })
                                }
                            }
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                grid: { color: 'rgba(148, 163, 184, 0.15)' },
                                ticks: {
                                    font: { family: 'Plus Jakarta Sans', size: 10 },
                                    callback: (v) => '₱' + Number(v).toLocaleString('en-PH')
                                }
                            },
                            y: {
                                grid: { display: false },
                                ticks: { font: { family: 'Plus Jakarta Sans', size: 11, weight: '600' }, color: '#334155' }
                            }
                        }
                    }
                });
            } else {
                const labels = CLINIC_ANALYTICS.statuses.labels || [];
                const counts = CLINIC_ANALYTICS.statuses.counts || [];
                const hasData = counts.some((v) => Number(v) > 0);

                if (!hasData) {
                    canvas.classList.add('hidden');
                    emptyState.classList.remove('hidden');
                    return;
                }
                canvas.classList.remove('hidden');
                emptyState.classList.add('hidden');

                breakdownChartInstance = new Chart(canvas, {
                    type: 'doughnut',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: counts,
                            backgroundColor: ['#0d9488', '#0284c7', '#f59e0b', '#6366f1', '#f43f5e'],
                            borderWidth: 2,
                            borderColor: '#ffffff',
                            hoverOffset: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    usePointStyle: true,
                                    boxWidth: 8,
                                    padding: 12,
                                    font: { family: 'Plus Jakarta Sans', size: 11, weight: '600' },
                                    color: '#475569'
                                }
                            },
                            tooltip: {
                                backgroundColor: '#0f172a',
                                cornerRadius: 10
                            }
                        }
                    }
                });
            }
        }

        function switchBreakdown(mode) {
            const btnStatus   = document.getElementById('btnBreakdownStatus');
            const btnServices = document.getElementById('btnBreakdownServices');
            const activeCls   = ['bg-slate-900', 'text-white', 'shadow-sm'];
            const idleCls     = ['text-slate-600', 'hover:text-slate-900'];

            if (mode === 'services') {
                btnServices.classList.add(...activeCls);
                btnServices.classList.remove(...idleCls);
                btnStatus.classList.remove(...activeCls);
                btnStatus.classList.add(...idleCls);
            } else {
                btnStatus.classList.add(...activeCls);
                btnStatus.classList.remove(...idleCls);
                btnServices.classList.remove(...activeCls);
                btnServices.classList.add(...idleCls);
            }
            renderBreakdownChart(mode);
        }

        window.addEventListener('DOMContentLoaded', () => {
            renderTrendChart('monthly');
            renderBreakdownChart('status');
        });
    </script>
</body>
</html>
