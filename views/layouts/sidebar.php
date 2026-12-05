<?php
declare(strict_types=1);

use App\Core\Security;

/**
 * Responsive Non-Scrolling Left Sidebar Navigation (Icon-Free Clean Typography).
 */
$role = $currentUser['role'] ?? 'client';
$activeNav = $activeNav ?? 'dashboard';

$roleLabels = [
    'admin'        => ['label' => 'Administrator', 'badge' => 'bg-teal-400/20 text-teal-300 border-teal-400/30'],
    'dentist'      => ['label' => 'Dentist Portal', 'badge' => 'bg-emerald-400/20 text-emerald-300 border-emerald-400/30'],
    'receptionist' => ['label' => 'Front-Desk Staff', 'badge' => 'bg-indigo-400/20 text-indigo-300 border-indigo-400/30'],
    'client'       => ['label' => 'Patient Portal', 'badge' => 'bg-cyan-400/20 text-cyan-300 border-cyan-400/30'],
];
$roleMeta = $roleLabels[$role] ?? $roleLabels['client'];

$navItems = [];
if ($role === 'admin') {
    $navItems = [
        ['id' => 'overview',           'label' => 'Analytics Overview',   'href' => Security::url('/admin/dashboard.php#overview')],
        ['id' => 'performance-trends', 'label' => 'Performance & Trends', 'href' => Security::url('/admin/dashboard.php#performance-trends')],
        ['id' => 'services',           'label' => 'Dental Services',      'href' => Security::url('/admin/dashboard.php#services')],
        ['id' => 'staff',              'label' => 'Staff & Dentists',     'href' => Security::url('/admin/dashboard.php#staff')],
        ['id' => 'register_patient',   'label' => 'Register Patient',     'href' => Security::url('/register.php')],
        ['id' => 'queue',              'label' => 'Appointment Queue',    'href' => Security::url('/receptionist/appointments.php')],
    ];
} elseif ($role === 'receptionist') {
    $navItems = [
        ['id' => 'queue',            'label' => 'Appointment Queue',    'href' => Security::url('/receptionist/appointments.php#queue')],
        ['id' => 'pending',          'label' => 'Pending Approvals',    'href' => Security::url('/receptionist/appointments.php?status=Pending')],
        ['id' => 'confirmed',        'label' => 'Confirmed Schedule',   'href' => Security::url('/receptionist/appointments.php?status=Confirmed')],
        ['id' => 'walkin',           'label' => 'Walk-In Registration', 'href' => Security::url('/receptionist/appointments.php#walkin')],
        ['id' => 'services_doctors', 'label' => 'Services & Doctors',   'href' => Security::url('/receptionist/appointments.php#services-doctors')],
        ['id' => 'register_patient', 'label' => 'Register Patient',     'href' => Security::url('/register.php')],
    ];
} elseif ($role === 'dentist') {
    $navItems = [
        ['id' => 'schedule',     'label' => 'My Daily Schedule',    'href' => Security::url('/dentist/schedule.php')],
        ['id' => 'today',        'label' => 'Today\'s Patients',    'href' => Security::url('/dentist/schedule.php?date=' . date('Y-m-d'))],
        ['id' => 'history',      'label' => 'Clinical Records',     'href' => Security::url('/dentist/schedule.php#clinical-history')],
    ];
} else {
    $navItems = [
        ['id' => 'book',         'label' => 'Book Appointment',     'href' => Security::url('/client/book.php#book-section')],
        ['id' => 'appointments', 'label' => 'My Appointments',      'href' => Security::url('/client/book.php#my-appointments')],
    ];
}
?>
<!-- Mobile Backdrop Overlay -->
<style>
    /* Modern Thin Pill Scrollbars Across All Portals */
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: transparent; }
    ::-webkit-scrollbar-thumb { background: rgba(148, 163, 184, 0.45); border-radius: 9999px; }
    ::-webkit-scrollbar-thumb:hover { background: rgba(13, 148, 136, 0.75); }
    ::-webkit-scrollbar-button { display: none; }
</style>
<div id="sidebarBackdrop"
     onclick="toggleSidebar(false)"
     class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-sm hidden lg:hidden transition-opacity"></div>

<!-- Responsive Non-Scrolling Left Sidebar -->
<aside id="appSidebar"
       class="fixed inset-y-0 left-0 z-50 w-72 h-screen overflow-hidden bg-slate-950 text-slate-200 flex-shrink-0 flex flex-col justify-between border-r border-slate-800/80 select-none transform -translate-x-full lg:translate-x-0 lg:static transition-transform duration-300 ease-in-out">
    <!-- Top Brand & Navigation -->
    <div class="p-6 space-y-6">
        <!-- Clinic Brand + Mobile Close Button -->
        <div class="flex items-center justify-between pb-5 border-b border-slate-800/80">
            <div>
                <span class="font-extrabold text-white text-lg tracking-tight block leading-none">BrightSmile</span>
                <span class="inline-block mt-1.5 text-[10px] px-2.5 py-0.5 rounded-full font-bold uppercase tracking-wider border <?= $roleMeta['badge'] ?>">
                    <?= Security::escape($roleMeta['label']) ?>
                </span>
            </div>
            <button type="button" onclick="toggleSidebar(false)" aria-label="Close navigation"
                    class="lg:hidden w-8 h-8 rounded-xl bg-slate-900 text-slate-400 hover:text-white flex items-center justify-center border border-slate-800">
                ✕
            </button>
        </div>

        <!-- Navigation Menu -->
        <div class="space-y-1.5" id="sidebarNavList">
            <div class="px-3 text-[11px] font-extrabold uppercase tracking-widest text-slate-500 mb-2">
                Main Navigation
            </div>
            <?php foreach ($navItems as $item): ?>
                <?php $isActive = ($activeNav === $item['id']); ?>
                <a href="<?= Security::escape($item['href']) ?>"
                   data-nav-id="<?= Security::escape($item['id']) ?>"
                   onclick="setActiveSidebarItem(this); toggleSidebar(false);"
                   class="sidebar-nav-link flex items-center px-4 py-2.5 rounded-2xl text-sm font-semibold transition <?= $isActive ? 'bg-gradient-to-r from-teal-600 to-cyan-600 text-white shadow-lg shadow-teal-600/25' : 'text-slate-400 hover:text-white hover:bg-white/5' ?>">
                    <span><?= Security::escape($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Security & Branch Isolation Status Card -->
        <div class="p-3.5 rounded-2xl bg-slate-900/90 border border-slate-800/90 space-y-2">
            <div class="text-xs font-bold text-amber-300 truncate">
                <?= Security::escape($currentUser['branch_name'] ?? 'Maasin City Branch') ?>
            </div>
            <div class="flex items-center gap-2 text-[11px] font-semibold text-teal-400">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                <span>Branch Data Isolated &amp; Locked</span>
            </div>
            <p class="text-[11px] text-slate-400 leading-relaxed">
                All services, doctors, patients, and bookings are scoped to this branch.
            </p>
        </div>
    </div>

    <!-- Bottom User Profile & Sign Out -->
    <div class="p-5 border-t border-slate-800/80 bg-slate-900/50 space-y-3">
        <div class="overflow-hidden">
            <div class="text-sm font-bold text-white truncate"><?= Security::escape($currentUser['name'] ?? '') ?></div>
            <div class="text-xs text-slate-400 truncate"><?= Security::escape($currentUser['email'] ?? '') ?></div>
        </div>
        <a href="<?= Security::escape(Security::url('/logout.php')) ?>"
           class="w-full flex items-center justify-center py-2.5 px-4 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/25 text-xs font-bold transition">
            <span>Sign Out</span>
        </a>
    </div>
</aside>

<script>
    const ACTIVE_NAV_CLASSES = ['bg-gradient-to-r', 'from-teal-600', 'to-cyan-600', 'text-white', 'shadow-lg', 'shadow-teal-600/25'];
    const INACTIVE_NAV_CLASSES = ['text-slate-400', 'hover:text-white', 'hover:bg-white/5'];

    function setActiveSidebarItem(activeEl) {
        if (!activeEl) return;
        document.querySelectorAll('.sidebar-nav-link').forEach((link) => {
            link.classList.remove(...ACTIVE_NAV_CLASSES);
            link.classList.add(...INACTIVE_NAV_CLASSES);
        });
        activeEl.classList.remove(...INACTIVE_NAV_CLASSES);
        activeEl.classList.add(...ACTIVE_NAV_CLASSES);
    }

    function syncSidebarWithHash() {
        const hash = window.location.hash;
        if (!hash) return;
        const links = document.querySelectorAll('.sidebar-nav-link');
        for (const link of links) {
            const href = link.getAttribute('href') || '';
            if (href.endsWith(hash)) {
                setActiveSidebarItem(link);
                break;
            }
        }
    }

    window.addEventListener('DOMContentLoaded', syncSidebarWithHash);
    window.addEventListener('hashchange', syncSidebarWithHash);

    function toggleSidebar(forceOpen) {
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        if (!sidebar || !backdrop) return;

        const isOpen = !sidebar.classList.contains('-translate-x-full');
        const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : !isOpen;

        if (shouldOpen) {
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
        } else {
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
        }
    }
</script>
