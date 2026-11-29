<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../src/Core/Security.php';
require_once __DIR__ . '/../src/Core/AuthMiddleware.php';
require_once __DIR__ . '/../src/Models/Appointment.php';

use App\Core\AuthMiddleware;
use App\Core\Security;
use App\Models\Appointment;

AuthMiddleware::redirectIfAuthenticated();
AuthMiddleware::requireCsrfOnPost();

$branches = [];
$selectedBranchId = filter_input(INPUT_GET, 'branch_id', FILTER_VALIDATE_INT)
    ?: filter_input(INPUT_POST, 'branch_id', FILTER_VALIDATE_INT)
    ?: 1;

try {
    $appointmentModel = new Appointment();
    $branches = $appointmentModel->getBranches();
} catch (Throwable $e) {
    // Fallback if DB is temporarily unreachable
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $branchId = filter_input(INPUT_POST, 'branch_id', FILTER_VALIDATE_INT) ?: 1;
    $selectedBranchId = $branchId;

    try {
        $result = AuthMiddleware::attemptLogin($email, $password, $branchId);
        if ($result['success']) {
            header('Location: ' . $result['redirect']);
            exit;
        }
        $error = $result['message'];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Fetch live Services Offered & Available Doctors isolated to the selected branch
$services = [];
$dentists = [];
$activeBranchName = ($selectedBranchId === 2) ? 'Place B - Bato Leyte Branch' : 'Place A - Maasin City Branch';
try {
    if (isset($appointmentModel)) {
        foreach ($branches as $b) {
            if ((int) $b['id'] === $selectedBranchId) {
                $activeBranchName = $b['name'];
                break;
            }
        }
        $services = $appointmentModel->getActiveServices($selectedBranchId);
        $dentists = $appointmentModel->getActiveDentists($selectedBranchId);
    }
} catch (Throwable $e) {
}
$shortBranchLabel = trim(preg_split('/\s*[-—]\s*/u', $activeBranchName)[0] ?: $activeBranchName);

// Branch-aware demo credentials for One-Click Demo Login
$demoPatientEmail = ($selectedBranchId === 2) ? 'patient.b@dentalclinic.local' : 'patient@dentalclinic.local';
$demoStaffEmail   = ($selectedBranchId === 2) ? 'frontdesk.b@dentalclinic.local' : 'frontdesk@dentalclinic.local';
$demoDentistEmail = !empty($dentists[0]['id'])
    ? (($selectedBranchId === 2) ? 'dr.santos@dentalclinic.local' : 'dr.reyes@dentalclinic.local')
    : 'dr.reyes@dentalclinic.local';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — BrightSmile Dental Clinic</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        /* Sleek Glassmorphic Dark Scrollbar */
        .dark-scroll {
            scrollbar-width: thin;
            scrollbar-color: rgba(45, 212, 191, 0.4) rgba(255, 255, 255, 0.05);
        }
        .dark-scroll::-webkit-scrollbar {
            width: 6px;
        }
        .dark-scroll::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 9999px;
        }
        .dark-scroll::-webkit-scrollbar-thumb {
            background: rgba(45, 212, 191, 0.35);
            border-radius: 9999px;
            transition: background 0.2s ease;
        }
        .dark-scroll::-webkit-scrollbar-thumb:hover {
            background: rgba(45, 212, 191, 0.7);
        }
        .dark-scroll::-webkit-scrollbar-button {
            display: none;
        }
    </style>
</head>
<body class="min-h-screen bg-slate-950 text-slate-800 flex items-center justify-center p-4 sm:p-6 relative overflow-x-hidden">
    <!-- Ambient Decorative Background Glows -->
    <div class="fixed -top-32 -left-32 w-96 h-96 rounded-full bg-teal-500/20 blur-3xl pointer-events-none"></div>
    <div class="fixed -bottom-32 -right-32 w-96 h-96 rounded-full bg-cyan-500/20 blur-3xl pointer-events-none"></div>

    <div class="w-full max-w-5xl bg-white rounded-3xl shadow-2xl overflow-hidden grid grid-cols-1 lg:grid-cols-12 border border-white/10 relative z-10">
        <!-- Left Hero Panel: Branch Selector + Live Services Offered & Available Doctors -->
        <div class="lg:col-span-7 bg-gradient-to-br from-teal-900 via-teal-800 to-slate-900 text-white p-7 sm:p-10 flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -right-16 -bottom-16 w-64 h-64 rounded-full bg-teal-400/10 blur-2xl pointer-events-none"></div>

            <div class="space-y-5">
                <!-- Brand Header -->
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div class="inline-flex items-center gap-3 bg-white/10 backdrop-blur-md px-4 py-2 rounded-2xl border border-white/15">
                        <span class="w-8 h-8 rounded-xl bg-teal-400 text-slate-950 flex items-center justify-center font-extrabold text-lg shadow">
                            ✦
                        </span>
                        <div>
                            <span class="font-bold tracking-tight text-white block leading-none">BrightSmile</span>
                            <span class="text-[11px] text-teal-200 uppercase tracking-widest">Multi-Branch Dental Network</span>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold bg-emerald-400/15 text-emerald-300 border border-emerald-400/30 px-3 py-1 rounded-full">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        Branch Data Isolated
                    </span>
                </div>

                <!-- Interactive Clinic Branch Switcher Pills -->
                <?php if (!empty($branches)): ?>
                    <div>
                        <div class="text-[11px] font-extrabold uppercase tracking-widest text-teal-300 mb-2">
                            📍 Select Clinic Branch Location
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <?php foreach ($branches as $b): ?>
                                <?php $isSelected = ((int) $b['id'] === $selectedBranchId); ?>
                                <a href="?branch_id=<?= (int) $b['id'] ?>"
                                   class="p-3 rounded-2xl border text-left transition flex items-start gap-2.5 <?= $isSelected ? 'bg-teal-400 text-slate-950 border-teal-300 shadow-lg shadow-teal-500/20' : 'bg-white/5 hover:bg-white/10 text-white border-white/15' ?>">
                                    <span class="text-base leading-none mt-0.5">📍</span>
                                    <div class="min-w-0">
                                        <div class="font-extrabold text-xs sm:text-sm truncate"><?= Security::escape($b['name']) ?></div>
                                        <div class="text-[11px] truncate <?= $isSelected ? 'text-slate-800 font-medium' : 'text-teal-200/70' ?>">
                                            <?= Security::escape($b['location'] ?? $b['code']) ?>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight leading-tight">
                        <?= Security::escape($activeBranchName) ?>
                    </h1>
                    <p class="text-teal-100/80 text-xs mt-0.5">
                        Showing live specialists and dental procedures exclusively for this branch.
                    </p>
                </div>

                <!-- 1. Available Doctors / Dentists for Selected Branch -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-teal-300">
                            👨‍⚕️ Branch Doctors Available (<?= count($dentists) ?>)
                        </span>
                        <span class="text-[11px] text-teal-200/70">Dedicated Schedule</span>
                    </div>

                    <?php if (empty($dentists)): ?>
                        <div class="bg-white/5 border border-white/10 rounded-xl p-3 text-xs text-teal-100/70">
                            No doctors currently listed for this branch.
                        </div>
                    <?php else: ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <?php foreach ($dentists as $doc): ?>
                                <div class="bg-white/10 backdrop-blur-sm border border-white/15 rounded-2xl p-3 flex items-start gap-3">
                                    <span class="w-9 h-9 rounded-xl bg-teal-400/20 border border-teal-300/30 text-teal-200 font-extrabold text-xs flex items-center justify-center flex-shrink-0">
                                        Dr
                                    </span>
                                    <div class="min-w-0">
                                        <div class="font-bold text-white text-sm truncate">
                                            Dr. <?= Security::escape($doc['first_name'] . ' ' . $doc['last_name']) ?>
                                        </div>
                                        <div class="text-xs text-teal-200/90 truncate">
                                            <?= Security::escape($doc['specialization'] ?? 'General Dentistry') ?>
                                        </div>
                                        <?php if (!empty($doc['license_number'])): ?>
                                            <span class="inline-block mt-1 text-[10px] font-mono bg-black/25 text-teal-200/80 px-2 py-0.5 rounded">
                                                <?= Security::escape($doc['license_number']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- 2. Dental Services Offered for Selected Branch -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-teal-300">
                            🦷 Branch Services Offered (<?= count($services) ?>)
                        </span>
                        <span class="text-[11px] text-teal-200/70">Branch Rate</span>
                    </div>

                    <?php if (empty($services)): ?>
                        <div class="bg-white/5 border border-white/10 rounded-xl p-3 text-xs text-teal-100/70">
                            No services configured for this branch yet.
                        </div>
                    <?php else: ?>
                        <div class="dark-scroll space-y-2 max-h-44 overflow-y-auto pr-2">
                            <?php foreach ($services as $svc): ?>
                                <div class="bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3.5 py-2 flex items-center justify-between gap-3 transition">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-white text-xs sm:text-sm truncate">
                                            <?= Security::escape($svc['name']) ?>
                                        </div>
                                        <div class="text-[11px] text-teal-200/70 truncate">
                                            ⏱ <?= (int) $svc['duration_minutes'] ?> mins<?= !empty($svc['description']) ? ' • ' . Security::escape($svc['description']) : '' ?>
                                        </div>
                                    </div>
                                    <span class="text-xs font-extrabold bg-teal-400/20 text-teal-200 border border-teal-400/30 px-2.5 py-1 rounded-lg flex-shrink-0">
                                        ₱<?= number_format((float) $svc['price'], 2) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick-Fill Demo Switcher (Scoped to Selected Branch) -->
            <div class="mt-5 pt-4 border-t border-white/10">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-teal-300 mb-2">
                    One-Click Demo Login for <?= Security::escape($activeBranchName) ?> (Password: <code class="bg-black/30 px-1.5 py-0.5 rounded">password</code>)
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <button type="button" onclick="fillDemo('<?= Security::escape($demoPatientEmail) ?>')"
                            class="text-xs bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl py-2 px-2.5 font-semibold transition text-center">
                        👤 Patient
                    </button>
                    <button type="button" onclick="fillDemo('<?= Security::escape($demoStaffEmail) ?>')"
                            class="text-xs bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl py-2 px-2.5 font-semibold transition text-center">
                        🗂 Staff
                    </button>
                    <button type="button" onclick="fillDemo('<?= Security::escape($demoDentistEmail) ?>')"
                            class="text-xs bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl py-2 px-2.5 font-semibold transition text-center">
                        🦷 Dentist
                    </button>
                    <button type="button" onclick="fillDemo('admin@dentalclinic.local')"
                            class="text-xs bg-white/10 hover:bg-white/20 border border-white/15 rounded-xl py-2 px-2.5 font-semibold transition text-center">
                        ⚡ Admin
                    </button>
                </div>
            </div>
        </div>

        <!-- Right Login Form Panel -->
        <div class="lg:col-span-5 p-8 sm:p-10 flex flex-col justify-center bg-white">
            <div class="max-w-sm mx-auto w-full">
                <div class="mb-6">
                    <span class="text-xs font-bold uppercase tracking-widest text-teal-600 bg-teal-50 px-3 py-1 rounded-full">
                        📍 <?= Security::escape($activeBranchName) ?>
                    </span>
                    <h2 class="text-2xl font-extrabold text-slate-900 mt-3">Sign in to Branch Portal</h2>
                    <p class="text-sm text-slate-500 mt-1">Each branch maintains its own separate accounts, doctors, and appointment records.</p>
                </div>

                <?php if ($error): ?>
                    <div class="mb-6 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-sm flex items-start gap-3">
                        <span class="font-bold text-rose-500">⚠</span>
                        <span><?= Security::escape($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="space-y-4">
                    <?= Security::csrfField() ?>

                    <div>
                        <label for="branch_id" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Clinic Branch</label>
                        <select id="branch_id" name="branch_id"
                                onchange="window.location.href='?branch_id=' + this.value"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 text-sm font-bold text-slate-900 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:outline-none transition">
                            <?php if (empty($branches)): ?>
                                <option value="1">Place A - Maasin City Branch</option>
                                <option value="2">Place B - Bato Leyte Branch</option>
                            <?php else: ?>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?= (int) $b['id'] ?>" <?= ((int) $b['id'] === $selectedBranchId) ? 'selected' : '' ?>>
                                        <?= Security::escape($b['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div>
                        <label for="email" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Email Address</label>
                        <input type="email" id="email" name="email" required autocomplete="email"
                               placeholder="you@example.com"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 text-sm text-slate-900 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:border-teal-500 focus:outline-none transition">
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-600 mb-1.5">Password</label>
                        <input type="password" id="password" name="password" required autocomplete="current-password"
                               placeholder="••••••••"
                               class="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 text-sm text-slate-900 focus:bg-white focus:ring-2 focus:ring-teal-500 focus:border-teal-500 focus:outline-none transition">
                    </div>

                    <button type="submit"
                            class="w-full bg-gradient-to-r from-teal-600 to-cyan-600 hover:from-teal-500 hover:to-cyan-500 text-white font-bold py-3.5 rounded-xl shadow-lg shadow-teal-600/25 transition transform active:scale-[0.99]">
                        Sign In to <?= Security::escape($shortBranchLabel) ?> →
                    </button>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                    <p class="text-xs text-slate-500 leading-relaxed">
                        New patient at BrightSmile? Please contact our <strong class="text-slate-700">Front-Desk Staff</strong> or <strong class="text-slate-700">Administrator</strong> at your branch to have your patient account registered.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function fillDemo(email) {
            document.getElementById('email').value = email;
            document.getElementById('password').value = 'password';
        }
    </script>
</body>
</html>
