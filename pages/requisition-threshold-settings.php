<?php
// PATH: /pages/requisition-threshold-settings.php
// F2 Phase 1 — super-admin-only tier threshold settings for the
// Asset/Requisition Request System. Gated the same way the API is
// (role='0' direct check), not the granular permission system.

include_once('./authenticate.php');

if ((string)($_SESSION['role'] ?? '') !== '0') {
    http_response_code(403);
    echo '<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
            <h2 style="color:#dc2626;">Access Restricted</h2>
            <p>This page is super-admin only.</p>
          </div>';
    exit;
}

$ip_port  = @file_get_contents('../ippath.txt');
if (empty($ip_port)) { $ip_port = "https://dev.travhub.com.bd/"; }
$ip_port  = rtrim($ip_port, '/') . '/';
$API_BASE = rtrim($ip_port, '/');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Requisition Tier Thresholds — Settings</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-gray-50 font-sans min-h-screen">
<?php include '../elements/header.php'; ?>
<?php include '../elements/aside.php'; ?>

<main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
<div class="max-w-3xl mx-auto px-4 py-6">
    <h1 class="text-xl font-bold text-gray-800 mb-1">Requisition Tier Thresholds</h1>
    <p class="text-sm text-gray-500 mb-6">
        Controls which amount routes a requisition to HR (Tier 1), Managing Director (Tier 2),
        or the Directors (Tier 3). Every change here is logged below with who changed it and why.
    </p>

    <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 mb-6">
        <div id="formError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3 mb-4"></div>
        <div id="formSuccess" class="hidden text-sm text-green-700 bg-green-50 border border-green-200 rounded-lg p-3 mb-4"></div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 1 max (৳) — HR can approve up to this</label>
                <input type="number" id="tier1Max" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 2 max (৳) — MD can approve up to this</label>
                <input type="number" id="tier2Max" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>
        <p class="text-xs text-gray-400 mb-4">Anything above Tier 2 max routes to Tier 3 (Directors).</p>

        <div class="mb-4">
            <label class="block text-sm font-medium text-gray-700 mb-1">Reason for this change (who asked, why)</label>
            <input type="text" id="requestedByNote" placeholder="e.g. at the Chairman's request, decided in 2027 Q1 meeting" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
        </div>

        <button id="saveBtn" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
            Save Thresholds
        </button>
    </div>

    <h2 class="text-base font-bold text-gray-800 mb-3">Last Changed</h2>
    <div id="lastChange" class="mb-4"></div>

    <button id="toggleHistoryBtn" class="text-sm font-semibold text-indigo-600 hover:underline mb-3">
        Show full history
    </button>
    <div id="fullHistoryWrap" class="hidden mb-8">
        <h2 class="text-base font-bold text-gray-800 mb-3">Full History</h2>
        <div id="auditList" class="space-y-2"></div>
    </div>

    <!-- ── SLA AGING THRESHOLDS (Phase 2) ───────────────────── -->
    <h1 class="text-xl font-bold text-gray-800 mb-1 mt-4">SLA Aging Thresholds</h1>
    <p class="text-sm text-gray-500 mb-4">
        How many days a pending requisition may sit before it's highlighted as overdue for its tier.
    </p>
    <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 mb-8">
        <div id="slaError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3 mb-4"></div>
        <div id="slaSuccess" class="hidden text-sm text-green-700 bg-green-50 border border-green-200 rounded-lg p-3 mb-4"></div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 1 (days)</label>
                <input type="number" id="slaTier1" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 2 (days)</label>
                <input type="number" id="slaTier2" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier 3 (days)</label>
                <input type="number" id="slaTier3" min="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>
        <button id="saveSlaBtn" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
            Save SLA Thresholds
        </button>
    </div>

    <!-- ── RE-REQUEST FREQUENCY CAP (Phase 2) ──────────────────── -->
    <h1 class="text-xl font-bold text-gray-800 mb-1">Re-request Frequency Cap</h1>
    <p class="text-sm text-gray-500 mb-4">
        Optional abuse-control cap on how many requisitions one employee may submit in a rolling window. Leave the cap empty for no limit.
    </p>
    <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 mb-8">
        <div id="freqError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3 mb-4"></div>
        <div id="freqSuccess" class="hidden text-sm text-green-700 bg-green-50 border border-green-200 rounded-lg p-3 mb-4"></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Max requisitions (empty = no cap)</label>
                <input type="number" id="freqMax" min="1" placeholder="No cap" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Per how many days</label>
                <input type="number" id="freqDays" min="1" value="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>
        <button id="saveFreqBtn" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
            Save Frequency Cap
        </button>
    </div>

    <!-- ── PER-EMPLOYEE ANNUAL BUDGET (Phase 2) ─────────────────── -->
    <h1 class="text-xl font-bold text-gray-800 mb-1">Employee Annual Budgets</h1>
    <p class="text-sm text-gray-500 mb-4">
        Set each employee's annual requisition budget. "Spent" is calculated live from their approved requisitions.
    </p>
    <div class="bg-white border border-gray-200 rounded-xl shadow-sm p-5 mb-4">
        <div id="budgetError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3 mb-4"></div>
        <div id="budgetSuccess" class="hidden text-sm text-green-700 bg-green-50 border border-green-200 rounded-lg p-3 mb-4"></div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Employee</label>
                <select id="budgetEmployee" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">Loading employees...</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Year</label>
                <input type="number" id="budgetYear" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Annual Allocation (৳)</label>
                <input type="number" id="budgetAmount" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>
        </div>
        <button id="saveBudgetBtn" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
            Save Allocation
        </button>
    </div>
    <div id="budgetList" class="space-y-2"></div>
</div>
</main>
<?php include '../elements/floating-menus.php'; ?>

<script>
(function() {
    const API_BASE = "<?= $API_BASE ?>";
    const API = API_BASE + '/api/requisitions/threshold-settings.php';

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    async function loadCurrent() {
        const res = await fetch(`${API}?action=get`);
        const json = await res.json();
        if (json.status === 'success') {
            document.getElementById('tier1Max').value = json.data.tier1_max;
            document.getElementById('tier2Max').value = json.data.tier2_max;
        }
    }

    let auditData = [];

    function renderAuditCard(a, isLast) {
        // Restore loads these OLD values (the state before this change) back
        // into the form so the user can review/edit and Save deliberately --
        // it never overwrites the live thresholds by itself.
        const restoreBtn = !isLast ? `
            <button data-tier1="${a.old_tier1_max}" data-tier2="${a.old_tier2_max}" data-date="${escapeHtml(a.created_at)}"
                class="restoreBtn mt-2 px-3 py-1.5 text-xs bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 font-semibold">
                Restore these values
            </button>` : '';
        // Deliberately NOT an "old → new" arrow here: read in sequence down
        // the history list, that reads like a continuous range/chain across
        // entries, which is wrong -- each entry is its own independent
        // change. Instead: the resulting max, with the old value it
        // replaced shown separately in parentheses.
        return `
            <div class="bg-white border border-gray-200 rounded-xl p-4 text-sm">
                <p class="text-gray-800">
                    Tier 1 Max: ৳${Number(a.new_tier1_max).toLocaleString()}
                    <span class="text-gray-400">(old value was: ৳${Number(a.old_tier1_max).toLocaleString()})</span>
                    &middot;
                    Tier 2 Max: ৳${Number(a.new_tier2_max).toLocaleString()}
                    <span class="text-gray-400">(old value was: ৳${Number(a.old_tier2_max).toLocaleString()})</span>
                </p>
                <p class="text-xs text-gray-400 mt-1">${escapeHtml(a.changed_by)} &middot; ${escapeHtml(a.created_at)}</p>
                ${a.requested_by_note ? `<p class="text-xs text-gray-600 mt-1">${escapeHtml(a.requested_by_note)}</p>` : ''}
                ${restoreBtn}
            </div>`;
    }

    async function loadAudit() {
        const res = await fetch(`${API}?action=audit`);
        const json = await res.json();
        auditData = (json.status === 'success') ? json.data : [];

        const lastWrap = document.getElementById('lastChange');
        if (!auditData.length) {
            lastWrap.innerHTML = '<p class="text-sm text-gray-400">No changes yet.</p>';
            document.getElementById('auditList').innerHTML = '';
            return;
        }
        lastWrap.innerHTML = renderAuditCard(auditData[0], true);

        const list = document.getElementById('auditList');
        const older = auditData.slice(1);
        list.innerHTML = older.length
            ? older.map(a => renderAuditCard(a, false)).join('')
            : '<p class="text-sm text-gray-400 text-center py-6">No earlier changes.</p>';

        document.querySelectorAll('.restoreBtn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.getElementById('tier1Max').value = btn.dataset.tier1;
                document.getElementById('tier2Max').value = btn.dataset.tier2;
                document.getElementById('requestedByNote').value = `Restored from values set on ${btn.dataset.date}`;
                document.getElementById('requestedByNote').scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });
    }

    document.getElementById('saveBtn').onclick = async () => {
        const tier1Max = parseFloat(document.getElementById('tier1Max').value) || 0;
        const tier2Max = parseFloat(document.getElementById('tier2Max').value) || 0;
        const requestedByNote = document.getElementById('requestedByNote').value.trim();
        const errBox = document.getElementById('formError');
        const okBox = document.getElementById('formSuccess');
        errBox.classList.add('hidden');
        okBox.classList.add('hidden');

        const res = await fetch(`${API}?action=update`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier1_max: tier1Max, tier2_max: tier2Max, requested_by_note: requestedByNote })
        });
        const json = await res.json();
        if (json.status !== 'success') {
            errBox.textContent = json.message;
            errBox.classList.remove('hidden');
            return;
        }
        okBox.textContent = 'Thresholds updated.';
        okBox.classList.remove('hidden');
        document.getElementById('requestedByNote').value = '';
        loadAudit();
    };

    document.getElementById('toggleHistoryBtn').addEventListener('click', function() {
        const wrap = document.getElementById('fullHistoryWrap');
        const hidden = wrap.classList.toggle('hidden');
        this.textContent = hidden ? 'Show full history' : 'Hide full history';
    });

    loadCurrent();
    loadAudit();

    // ── SLA AGING THRESHOLDS ─────────────────────────────────
    async function loadSla() {
        const res = await fetch(`${API}?action=sla_get`);
        const json = await res.json();
        if (json.status === 'success') {
            document.getElementById('slaTier1').value = json.data.tier1_days;
            document.getElementById('slaTier2').value = json.data.tier2_days;
            document.getElementById('slaTier3').value = json.data.tier3_days;
        }
    }
    document.getElementById('saveSlaBtn').onclick = async () => {
        const tier1_days = parseInt(document.getElementById('slaTier1').value) || 0;
        const tier2_days = parseInt(document.getElementById('slaTier2').value) || 0;
        const tier3_days = parseInt(document.getElementById('slaTier3').value) || 0;
        const errBox = document.getElementById('slaError');
        const okBox = document.getElementById('slaSuccess');
        errBox.classList.add('hidden'); okBox.classList.add('hidden');

        const res = await fetch(`${API}?action=sla_update`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier1_days, tier2_days, tier3_days })
        });
        const json = await res.json();
        if (json.status !== 'success') { errBox.textContent = json.message; errBox.classList.remove('hidden'); return; }
        okBox.textContent = 'SLA thresholds updated.'; okBox.classList.remove('hidden');
    };

    // ── RE-REQUEST FREQUENCY CAP ─────────────────────────────
    async function loadFreq() {
        const res = await fetch(`${API}?action=frequency_get`);
        const json = await res.json();
        if (json.status === 'success') {
            document.getElementById('freqMax').value = json.data.max_per_period ?? '';
            document.getElementById('freqDays').value = json.data.period_days;
        }
    }
    document.getElementById('saveFreqBtn').onclick = async () => {
        const maxVal = document.getElementById('freqMax').value.trim();
        const period_days = parseInt(document.getElementById('freqDays').value) || 1;
        const errBox = document.getElementById('freqError');
        const okBox = document.getElementById('freqSuccess');
        errBox.classList.add('hidden'); okBox.classList.add('hidden');

        const res = await fetch(`${API}?action=frequency_update`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ max_per_period: maxVal === '' ? null : parseInt(maxVal), period_days })
        });
        const json = await res.json();
        if (json.status !== 'success') { errBox.textContent = json.message; errBox.classList.remove('hidden'); return; }
        okBox.textContent = 'Frequency cap updated.'; okBox.classList.remove('hidden');
    };

    // ── PER-EMPLOYEE ANNUAL BUDGETS ──────────────────────────
    async function loadEmployeesForBudget() {
        const res = await fetch(`${API_BASE}/api/requisitions/delegation-endpoints.php?action=employees_basic`);
        const json = await res.json();
        const sel = document.getElementById('budgetEmployee');
        if (json.status !== 'success') { sel.innerHTML = '<option value="">Failed to load</option>'; return; }
        sel.innerHTML = json.data.map(e => `<option value="${escapeHtml(e.sys_id)}">${escapeHtml(e.name)}</option>`).join('');
    }
    async function loadBudgetList() {
        const year = parseInt(document.getElementById('budgetYear').value) || new Date().getFullYear();
        const res = await fetch(`${API}?action=budgets_list&year=${year}`);
        const json = await res.json();
        const list = document.getElementById('budgetList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-6">No budget allocations set for this year yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(b => `
            <div class="bg-white border border-gray-200 rounded-xl p-4 text-sm flex justify-between items-center">
                <div>
                    <span class="font-semibold text-gray-800">${escapeHtml(b.employee_name || b.employee_sys_id)}</span>
                    <span class="text-gray-400 ml-2">৳${Number(b.spent).toLocaleString()} / ৳${Number(b.annual_allocation).toLocaleString()} used</span>
                </div>
                <span class="text-xs text-gray-400">৳${Number(b.remaining).toLocaleString()} left</span>
            </div>`).join('');
    }
    document.getElementById('saveBudgetBtn').onclick = async () => {
        const employee_sys_id = document.getElementById('budgetEmployee').value;
        const budget_year = parseInt(document.getElementById('budgetYear').value) || new Date().getFullYear();
        const annual_allocation = parseFloat(document.getElementById('budgetAmount').value) || 0;
        const errBox = document.getElementById('budgetError');
        const okBox = document.getElementById('budgetSuccess');
        errBox.classList.add('hidden'); okBox.classList.add('hidden');

        const res = await fetch(`${API}?action=budget_set`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ employee_sys_id, budget_year, annual_allocation })
        });
        const json = await res.json();
        if (json.status !== 'success') { errBox.textContent = json.message; errBox.classList.remove('hidden'); return; }
        okBox.textContent = 'Budget allocation saved.'; okBox.classList.remove('hidden');
        loadBudgetList();
    };
    document.getElementById('budgetYear').value = new Date().getFullYear();
    document.getElementById('budgetYear').addEventListener('change', loadBudgetList);

    loadSla();
    loadFreq();
    loadEmployeesForBudget();
    loadBudgetList();
})();
</script>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
