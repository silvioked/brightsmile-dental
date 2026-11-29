<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../src/Core/Security.php';
require_once __DIR__ . '/../src/Core/AuthMiddleware.php';

use App\Config\Database;
use App\Core\AuthMiddleware;
use App\Core\Security;

// Strictly restricted to Receptionist (Staff) and Administrator roles
AuthMiddleware::requireRole([
    AuthMiddleware::ROLE_RECEPTIONIST,
    AuthMiddleware::ROLE_ADMIN,
]);
AuthMiddleware::requireCsrfOnPost();

$pdo = Database::getConnection();
$currentUser = $_SESSION['user'];
$branchId = (int) ($currentUser['branch_id'] ?? 1);
$branchName = $currentUser['branch_name'] ?? 'Place A — Main Downtown Branch';
$activeNav = 'register_patient';
$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim((string) ($_POST['first_name'] ?? ''));
    $lastName  = trim((string) ($_POST['last_name'] ?? ''));
    $email     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone     = trim((string) ($_POST['phone'] ?? ''));
    $dob       = trim((string) ($_POST['date_of_birth'] ?? ''));
    $password  = (string) ($_POST['password'] ?? '');

    if ($firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || strlen($password) < 8) {
        $error = 'Please fill out all required fields and provide a password of at least 8 characters.';
    } else {
        try {
            $stmt = $pdo->prepare('
                INSERT INTO users (role_id, branch_id, first_name, last_name, email, phone, date_of_birth, password_hash)
                VALUES (4, :branch_id, :first_name, :last_name, :email, :phone, :dob, :password_hash)
            ');
            $stmt->execute([
                ':branch_id'     => $branchId,
                ':first_name'    => $firstName,
                ':last_name'     => $lastName,
                ':email'         => $email,
                ':phone'         => $phone,
                ':dob'           => $dob ?: null,
                ':password_hash' => Security::hashPassword($password),
            ]);
            $success = "Patient account for {$firstName} {$lastName} ({$email}) registered under {$branchName}.";
        } catch (Throwable $e) {
            $error = 'Unable to create patient account. That email address may already be registered.';
        }
    }
}

$ptStmt = $pdo->prepare("
    SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.date_of_birth, u.created_at
    FROM users u
    INNER JOIN roles r ON u.role_id = r.id
    WHERE r.slug = 'client' AND u.branch_id = :branch_id
    ORDER BY u.id DESC
    LIMIT 25
");
$ptStmt->execute([':branch_id' => $branchId]);
$patients = $ptStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Patient Account — BrightSmile Dental Clinic</title>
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
    <?php require __DIR__ . '/../views/layouts/sidebar.php'; ?>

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
                    <h1 class="text-sm sm:text-xl font-extrabold text-slate-900 tracking-tight truncate">Patient Account Provisioning</h1>
                    <p class="text-xs text-slate-500 hidden sm:block truncate">Authorized Staff &amp; Administrator portal for registering patient accounts</p>
                </div>
            </div>
            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                <span class="hidden sm:inline-flex items-center gap-2 text-xs font-semibold bg-teal-50 text-teal-700 border border-teal-200 px-3.5 py-1.5 rounded-full">
                    <span>🛡</span>
                    <span>Staff / Admin Privilege</span>
                </span>
                <a href="<?= Security::escape(Security::url('/logout.php')) ?>"
                   class="lg:hidden text-xs font-bold text-rose-600 bg-rose-50 border border-rose-200 px-3 py-2 rounded-xl">
                    Sign Out
                </a>
            </div>
        </header>

        <main class="p-4 sm:p-8 max-w-7xl w-full mx-auto grid grid-cols-1 xl:grid-cols-12 gap-8">
            <!-- Left Column: Create Patient Form -->
            <section class="xl:col-span-6 bg-white p-6 sm:p-8 rounded-3xl shadow-sm border border-slate-200/80 h-fit">
                <div class="mb-6">
                    <span class="text-xs font-bold uppercase tracking-widest text-teal-600 bg-teal-50 px-3 py-1 rounded-full">Patient Onboarding</span>
                    <h2 class="text-xl font-extrabold text-slate-900 mt-2">Register New Patient Account</h2>
                    <p class="text-xs text-slate-500 mt-1">Create login credentials for a patient so they can book appointments or be scheduled for walk-in visits.</p>
                </div>

                <?php if ($error): ?>
                    <div class="mb-5 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-sm flex items-center gap-2.5">
                        <span class="font-bold">⚠</span>
                        <span><?= Security::escape($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="mb-5 p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center justify-between gap-3">
                        <span>✓ <?= Security::escape($success) ?></span>
                        <a href="<?= Security::escape(Security::url('/receptionist/appointments.php#walkin')) ?>"
                           class="bg-emerald-600 text-white px-3.5 py-1.5 rounded-xl font-bold text-xs hover:bg-emerald-700 flex-shrink-0">
                            Book Walk-In →
                        </a>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="space-y-4 text-sm">
                    <?= Security::csrfField() ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">First Name *</label>
                            <input type="text" name="first_name" required placeholder="Juan"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Last Name *</label>
                            <input type="text" name="last_name" required placeholder="Dela Cruz"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Patient Email Address *</label>
                        <input type="email" name="email" required placeholder="patient@example.com"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Mobile Phone *</label>
                            <input type="text" name="phone" required placeholder="+63 917 000 0000"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Date of Birth</label>
                            <input type="date" name="date_of_birth"
                                   class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Initial Password (Min. 8 Characters) *</label>
                        <input type="password" name="password" minlength="8" required placeholder="••••••••"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none">
                    </div>
                    <button type="submit"
                            class="w-full bg-gradient-to-r from-teal-600 to-cyan-600 hover:from-teal-500 hover:to-cyan-500 text-white font-bold py-3.5 rounded-xl shadow-lg shadow-teal-600/25 transition mt-2">
                        Create Patient Account →
                    </button>
                </form>
            </section>

            <!-- Right Column: Registered Patients Directory -->
            <section class="xl:col-span-6 bg-white p-6 sm:p-8 rounded-3xl shadow-sm border border-slate-200/80 h-fit">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h2 class="text-lg font-extrabold text-slate-900">Registered Patients Directory</h2>
                        <p class="text-xs text-slate-500">Recently created patient accounts</p>
                    </div>
                    <span class="text-xs font-bold bg-slate-100 text-slate-700 px-3 py-1 rounded-full">
                        <?= count($patients) ?> Listed
                    </span>
                </div>

                <div class="divide-y divide-slate-100 text-sm max-h-[520px] overflow-y-auto pr-1">
                    <?php foreach ($patients as $pt): ?>
                        <div class="py-3 flex justify-between items-center gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-9 h-9 rounded-xl bg-cyan-50 text-cyan-700 border border-cyan-200 font-bold text-xs flex items-center justify-center flex-shrink-0">
                                    <?= Security::escape(strtoupper(substr($pt['first_name'], 0, 1) . substr($pt['last_name'], 0, 1))) ?>
                                </span>
                                <div class="truncate">
                                    <div class="font-bold text-slate-900 truncate"><?= Security::escape($pt['first_name'] . ' ' . $pt['last_name']) ?></div>
                                    <div class="text-xs text-slate-500 truncate"><?= Security::escape($pt['email']) ?></div>
                                </div>
                            </div>
                            <div class="text-right text-xs flex-shrink-0">
                                <div class="font-semibold text-slate-700"><?= Security::escape($pt['phone']) ?></div>
                                <?php if (!empty($pt['date_of_birth'])): ?>
                                    <div class="text-slate-400">DOB: <?= Security::escape($pt['date_of_birth']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
