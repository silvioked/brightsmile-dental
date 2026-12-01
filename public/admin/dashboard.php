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

$activeNav = 'overview';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Console — BrightSmile Dental Clinic</title>
    <script src="https://cdn.tailwindcss.com"></script>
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
</body>
</html>
