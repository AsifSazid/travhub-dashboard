<?php
/**
 * FILE PATH: pages/processing-jobs.php
 *
 * Feature F4 (2026-12-27) — "Processing Jobs" dashboard.
 *
 * Standalone page (not inside Smart Upload / show-travelers.php), so it
 * survives browser/PC shutdown: all state lives in the classify_jobs DB
 * table and the cron worker (api/cron/classify-worker-tick.php, moved out of
 * server/ on 2026-12-30 to follow this project's cron convention) keeps advancing
 * jobs regardless of whether anyone is looking at this page.
 *
 * Default view: the logged-in employee's own jobs in full detail, plus a
 * small aggregate strip showing how many jobs other employees collectively
 * have active (no per-job detail for others). Super-admin (role '0') also
 * sees a full cross-employee table and an N (concurrent slots) settings
 * control.
 */
include_once('./authenticate.php');
include_once('../server/db_connection.php');
$ip_port = @file_get_contents('../ippath.txt');
if (empty($ip_port)) {
    $ip_port = "http://103.104.219.3:898";
}
$isSuperAdmin = (string)($_SESSION['role'] ?? '') === '0';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processing Jobs | TMSS</title>
    <link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .pj-progress-track { background: #e5e7eb; border-radius: 9999px; overflow: hidden; height: 8px; }
        .pj-progress-fill { background: #3b82f6; height: 100%; transition: width 0.3s ease; }
        .pj-status-pending { color: #92400e; background: #fef3c7; }
        .pj-status-processing { color: #1e40af; background: #dbeafe; }
        .pj-status-completed { color: #065f46; background: #d1fae5; }
        .pj-status-failed { color: #991b1b; background: #fee2e2; }
        .pj-badge { display: inline-block; padding: 2px 10px; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; }
    </style>
</head>

<body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>

    <main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
        <div class="p-6 max-w-6xl mx-auto">
            <div class="mb-6 flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-gray-800 flex items-center">
                        <i class="fas fa-tasks mr-2 text-purple-600"></i>
                        Processing Jobs
                    </h2>
                    <p class="text-sm text-gray-600">বড় PDF classify করার ব্যাকগ্রাউন্ড job-এর progress — browser/PC বন্ধ হলেও হারায় না।</p>
                </div>
                <button id="refreshBtn" class="px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium hover:bg-gray-50">
                    <i class="fas fa-rotate mr-1"></i> Refresh
                </button>
            </div>

            <!-- Others' aggregate strip -->
            <div id="othersStrip" class="mb-4 p-3 bg-gray-100 rounded-lg text-sm text-gray-600 hidden"></div>

            <?php if ($isSuperAdmin): ?>
            <!-- Super-admin: N (concurrent slots) setting -->
            <div class="mb-6 p-4 bg-white border border-gray-200 rounded-lg flex items-center gap-4">
                <label class="text-sm font-medium text-gray-700">Concurrent slots (N):</label>
                <input id="nSlotsInput" type="number" min="1" max="100" class="w-20 border border-gray-300 rounded px-2 py-1 text-sm">
                <button id="saveSlotsBtn" class="px-3 py-1 bg-purple-600 text-white rounded text-sm hover:bg-purple-700">Save</button>
                <span id="slotsSaveMsg" class="text-sm"></span>
                <span class="text-xs text-gray-500 ml-auto">N কমালে চলমান job force-stop হবে না — graceful drain (নতুন job নেওয়া বন্ধ হবে যতক্ষণ না active job সংখ্যা নতুন N-এ নামে)।</span>
            </div>

            <div class="mb-3 flex items-center gap-3">
                <h3 class="text-sm font-semibold text-gray-700">সব Employee-এর Job (Super Admin view)</h3>
                <input id="employeeFilter" placeholder="employee_id দিয়ে filter..." class="border border-gray-300 rounded px-2 py-1 text-xs">
            </div>
            <div id="allJobsTable" class="mb-8 bg-white border border-gray-200 rounded-lg overflow-hidden"></div>
            <?php endif; ?>

            <h3 class="text-sm font-semibold text-gray-700 mb-3">আমার Job</h3>
            <div id="ownJobsTable" class="bg-white border border-gray-200 rounded-lg overflow-hidden"></div>
        </div>
    </main>

    <?php include '../elements/floating-menus.php'; ?>
    <script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

    <script>
        const API_BASE = <?= json_encode($ip_port ?? '') ?>;
        const IS_SUPER_ADMIN = <?= json_encode($isSuperAdmin) ?>;
        let pollTimer = null;

        function statusBadge(status) {
            const labels = { pending: 'অপেক্ষমান', processing: 'চলছে', completed: 'সম্পন্ন', failed: 'ব্যর্থ' };
            return `<span class="pj-badge pj-status-${status}">${labels[status] || status}</span>`;
        }

        function progressBar(job) {
            const pct = job.total_windows > 0 ? Math.round((job.current_window / job.total_windows) * 100) : 0;
            return `
                <div class="pj-progress-track w-40">
                    <div class="pj-progress-fill" style="width:${pct}%"></div>
                </div>
                <div class="text-xs text-gray-500 mt-1">${job.processed_pages}/${job.total_pages} page (${pct}%)</div>
            `;
        }

        function renderJobsTable(containerId, jobs, showEmployee) {
            const el = document.getElementById(containerId);
            if (!jobs.length) {
                el.innerHTML = `<div class="p-6 text-center text-gray-400 text-sm">কোনো job নেই</div>`;
                return;
            }
            let rows = jobs.map(j => `
                <tr class="border-t border-gray-100">
                    <td class="px-4 py-3 text-sm">${j.traveler_sys_id}</td>
                    ${showEmployee ? `<td class="px-4 py-3 text-sm">${j.employee_name || j.employee_id || '-'}</td>` : ''}
                    <td class="px-4 py-3 text-sm">${j.original_filename}</td>
                    <td class="px-4 py-3">${progressBar(j)}</td>
                    <td class="px-4 py-3">${statusBadge(j.status)}</td>
                    <td class="px-4 py-3 text-xs text-gray-500">${j.created_at}</td>
                    <td class="px-4 py-3 text-sm">
                        ${j.status === 'completed'
                            ? `<a href="smart-upload.php?traveler_id=${encodeURIComponent(j.traveler_sys_id)}&review_job=${j.job_id}" class="text-blue-600 hover:underline">Review &amp; Commit</a>`
                            : (j.status === 'failed' ? `<span class="text-red-600 text-xs" title="${(j.error_message||'').replace(/"/g,'&quot;')}">Error</span>` : '-')}
                    </td>
                </tr>
            `).join('');

            el.innerHTML = `
                <table class="w-full">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase">
                        <tr>
                            <th class="px-4 py-2 text-left">Traveler</th>
                            ${showEmployee ? '<th class="px-4 py-2 text-left">Employee</th>' : ''}
                            <th class="px-4 py-2 text-left">File</th>
                            <th class="px-4 py-2 text-left">Progress</th>
                            <th class="px-4 py-2 text-left">Status</th>
                            <th class="px-4 py-2 text-left">Uploaded</th>
                            <th class="px-4 py-2 text-left">Action</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            `;
        }

        async function loadOwnJobs() {
            try {
                const res = await fetch(`${API_BASE}api/travelers/jobs-list.php?action=list`);
                const data = await res.json();
                if (!data.success) return;
                renderJobsTable('ownJobsTable', data.jobs, false);

                const strip = document.getElementById('othersStrip');
                if (data.others && data.others.active_job_count > 0) {
                    strip.classList.remove('hidden');
                    strip.innerHTML = `<i class="fas fa-users mr-1"></i> বাকি ${data.others.active_employee_count} জন employee বর্তমানে মোট ${data.others.active_job_count}টা job-এ কাজ করছে।`;
                } else {
                    strip.classList.add('hidden');
                }
            } catch (e) { console.error(e); }
        }

        async function loadAllJobs(employeeFilter) {
            if (!IS_SUPER_ADMIN) return;
            try {
                let url = `${API_BASE}api/travelers/jobs-list.php?action=list_all`;
                if (employeeFilter) url += `&employee_id=${encodeURIComponent(employeeFilter)}`;
                const res = await fetch(url);
                const data = await res.json();
                if (!data.success) return;
                renderJobsTable('allJobsTable', data.jobs, true);
            } catch (e) { console.error(e); }
        }

        async function loadSlots() {
            if (!IS_SUPER_ADMIN) return;
            try {
                const res = await fetch(`${API_BASE}api/travelers/jobs-list.php?action=get_slots`);
                const data = await res.json();
                if (data.success) document.getElementById('nSlotsInput').value = data.n;
            } catch (e) { console.error(e); }
        }

        async function saveSlots() {
            const n = parseInt(document.getElementById('nSlotsInput').value, 10);
            const msgEl = document.getElementById('slotsSaveMsg');
            if (!n || n < 1 || n > 100) { msgEl.textContent = 'N অবশ্যই 1-100'; msgEl.className = 'text-sm text-red-600'; return; }
            try {
                const res = await fetch(`${API_BASE}api/travelers/jobs-list.php?action=set_slots`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ n })
                });
                const data = await res.json();
                msgEl.textContent = data.success ? 'সেভ হয়েছে' : (data.message || 'ব্যর্থ হয়েছে');
                msgEl.className = data.success ? 'text-sm text-green-600' : 'text-sm text-red-600';
            } catch (e) { msgEl.textContent = 'নেটওয়ার্ক এরর'; msgEl.className = 'text-sm text-red-600'; }
        }

        function refreshAll() {
            loadOwnJobs();
            if (IS_SUPER_ADMIN) loadAllJobs(document.getElementById('employeeFilter')?.value?.trim());
        }

        document.getElementById('refreshBtn').addEventListener('click', refreshAll);
        if (IS_SUPER_ADMIN) {
            document.getElementById('saveSlotsBtn').addEventListener('click', saveSlots);
            document.getElementById('employeeFilter').addEventListener('input', () => loadAllJobs(document.getElementById('employeeFilter').value.trim()));
            loadSlots();
        }

        refreshAll();
        pollTimer = setInterval(refreshAll, 5000); // poll every 5s — cron ticks every minute, this is just UI refresh
    </script>
</body>

</html>
