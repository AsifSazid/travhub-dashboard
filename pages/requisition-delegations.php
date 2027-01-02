<?php
// PATH: /pages/requisition-delegations.php
// F2 Phase 2 — Approval delegation. Self-requested by the person going
// on leave (request someone else to cover a tier), only active once
// approved by the senior authority for that tier (see
// requisitionDelegationApproverTier() in server/requisition_permissions.php).
// Every logged-in employee can reach this page: anyone who currently
// holds approval authority for some tier can request a delegate for it,
// and anyone may be named as someone else's delegate or need to sign
// off on a delegation request as a senior authority.

include_once('./authenticate.php');
require_once __DIR__ . '/../server/db_connection.php';
require_once __DIR__ . '/../server/requisition_permissions.php';

$myId = $_SESSION['user_id'] ?? '';
$myApprovableTiers = approvableRequisitionTiers($pdo);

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
<title>Requisition Delegations</title>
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
    <div class="flex items-center justify-between mb-1">
        <h2 class="text-lg font-bold text-gray-800">Requisition Delegations</h2>
    </div>
    <p class="text-sm text-gray-500 mb-6">Going on leave? Request someone to cover your approval duties while you're away — it becomes active once your senior authority approves it.</p>

    <?php if ($myApprovableTiers): ?>
    <button id="newDelegBtn" class="mb-6 px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
        + Request a Delegate
    </button>
    <?php endif; ?>

    <!-- Requests waiting on MY sign-off as senior authority -->
    <div id="pendingApprovalSection" class="hidden mb-8">
        <h3 class="text-sm font-bold text-gray-700 mb-2">Waiting on Your Approval</h3>
        <div id="pendingApprovalList" class="space-y-2"></div>
    </div>

    <!-- Delegations I requested -->
    <div class="mb-8">
        <h3 class="text-sm font-bold text-gray-700 mb-2">Delegations I Requested</h3>
        <div id="myDelegList" class="space-y-2"></div>
    </div>

    <!-- Delegations naming me as the delegate -->
    <div>
        <h3 class="text-sm font-bold text-gray-700 mb-2">I'm Covering For</h3>
        <div id="coveringList" class="space-y-2"></div>
    </div>
</div>

<!-- New delegation request modal -->
<div id="delegModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">Request a Delegate</h2>
            <button id="closeDelegModalBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-4">
            <div id="delegFormError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Tier to Delegate</label>
                <select id="delegTier" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <?php foreach ($myApprovableTiers as $t): ?>
                        <option value="<?= $t ?>">Tier <?= $t ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Delegate To</label>
                <select id="delegTo" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                    <option value="">Loading employees...</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">From</label>
                    <input type="date" id="delegStart" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">To</label>
                    <input type="date" id="delegEnd" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Reason (optional)</label>
                <textarea id="delegReason" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" placeholder="e.g. Annual leave"></textarea>
            </div>
            <p class="text-xs text-gray-400">This will be sent to your senior authority for approval before it becomes active.</p>
        </div>
        <div class="p-5 border-t flex justify-end gap-2">
            <button id="cancelDelegBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="submitDelegBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Send Request</button>
        </div>
    </div>
</div>

<!-- Reject reason modal (for senior-authority sign-off) -->
<div id="delegRejectModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">Reject Delegation Request</h2>
            <button id="closeDelegRejectBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-3">
            <div id="delegRejectError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Reason (required)</label>
            <textarea id="delegRejectReason" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
        </div>
        <div class="p-5 border-t flex justify-end gap-2">
            <button id="cancelDelegRejectBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="confirmDelegRejectBtn" class="px-4 py-2 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 font-semibold">Reject</button>
        </div>
    </div>
</div>

</main>
<?php include '../elements/floating-menus.php'; ?>

<script>
(function() {
    const API_BASE = "<?= $API_BASE ?>";
    const API = API_BASE + '/api/requisitions/delegation-endpoints.php';
    let activeRejectSysId = null;

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }
    const statusColors = {
        pending: 'bg-amber-100 text-amber-700', approved: 'bg-green-100 text-green-700',
        rejected: 'bg-red-100 text-red-700', revoked: 'bg-gray-100 text-gray-500'
    };

    async function loadEmployeePicker() {
        const res = await fetch(`${API}?action=employees_basic`);
        const json = await res.json();
        const sel = document.getElementById('delegTo');
        if (json.status !== 'success') { sel.innerHTML = '<option value="">Failed to load</option>'; return; }
        sel.innerHTML = json.data.map(e => `<option value="${escapeHtml(e.sys_id)}">${escapeHtml(e.name)}</option>`).join('');
    }

    async function loadPendingMyApproval() {
        const res = await fetch(`${API}?action=pending_my_approval`);
        const json = await res.json();
        const section = document.getElementById('pendingApprovalSection');
        const list = document.getElementById('pendingApprovalList');
        if (json.status !== 'success' || !json.data.length) { section.classList.add('hidden'); return; }
        section.classList.remove('hidden');
        list.innerHTML = json.data.map(d => `
            <div class="bg-white border border-amber-200 rounded-xl p-4">
                <p class="text-sm text-gray-800">
                    <span class="font-semibold">${escapeHtml(d.from_employee_name || d.from_employee_sys_id)}</span>
                    wants <span class="font-semibold">${escapeHtml(d.to_employee_name || d.to_employee_sys_id)}</span>
                    to cover <span class="font-semibold">Tier ${d.tier}</span>
                    from ${escapeHtml(d.start_date)} to ${escapeHtml(d.end_date)}
                </p>
                ${d.reason ? `<p class="text-xs text-gray-500 mt-1">${escapeHtml(d.reason)}</p>` : ''}
                <div class="flex gap-2 mt-2">
                    <button data-sys-id="${escapeHtml(d.sys_id)}" class="delegApproveBtn px-3 py-1.5 text-xs bg-green-600 text-white rounded-lg hover:bg-green-700 font-semibold">Approve</button>
                    <button data-sys-id="${escapeHtml(d.sys_id)}" class="delegRejectBtn px-3 py-1.5 text-xs bg-red-600 text-white rounded-lg hover:bg-red-700 font-semibold">Reject</button>
                </div>
            </div>`).join('');
        document.querySelectorAll('.delegApproveBtn').forEach(btn => btn.addEventListener('click', () => approveDelegation(btn.dataset.sysId)));
        document.querySelectorAll('.delegRejectBtn').forEach(btn => btn.addEventListener('click', () => openDelegReject(btn.dataset.sysId)));
    }

    async function loadMyDelegations() {
        const res = await fetch(`${API}?action=my_delegations`);
        const json = await res.json();
        const list = document.getElementById('myDelegList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 py-4">No delegation requests yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(d => {
            const badge = statusColors[d.status] ?? 'bg-gray-100 text-gray-600';
            const canRevoke = ['pending', 'approved'].includes(d.status);
            return `
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-sm text-gray-800">Tier ${d.tier} &rarr; <span class="font-semibold">${escapeHtml(d.to_employee_name || d.to_employee_sys_id)}</span></span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full ${badge}">${escapeHtml(d.status)}</span>
                </div>
                <p class="text-xs text-gray-400 mt-1">${escapeHtml(d.start_date)} to ${escapeHtml(d.end_date)} &middot; ${escapeHtml(d.sys_id)}</p>
                ${d.status === 'rejected' && d.rejection_reason ? `<p class="text-xs text-red-600 mt-1">Reason: ${escapeHtml(d.rejection_reason)}</p>` : ''}
                ${canRevoke ? `<button data-sys-id="${escapeHtml(d.sys_id)}" class="revokeBtn text-xs text-gray-500 hover:underline mt-2">Revoke</button>` : ''}
            </div>`;
        }).join('');
        document.querySelectorAll('.revokeBtn').forEach(btn => btn.addEventListener('click', () => revokeDelegation(btn.dataset.sysId)));
    }

    async function loadCoveringForMe() {
        const res = await fetch(`${API}?action=covering_for_me`);
        const json = await res.json();
        const list = document.getElementById('coveringList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 py-4">No one has named you as their delegate.</p>';
            return;
        }
        list.innerHTML = json.data.map(d => {
            const badge = statusColors[d.status] ?? 'bg-gray-100 text-gray-600';
            return `
            <div class="bg-white border border-gray-200 rounded-xl p-4">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-sm text-gray-800">Tier ${d.tier} for <span class="font-semibold">${escapeHtml(d.from_employee_name || d.from_employee_sys_id)}</span></span>
                    <span class="text-[11px] px-2 py-0.5 rounded-full ${badge}">${escapeHtml(d.status)}</span>
                </div>
                <p class="text-xs text-gray-400 mt-1">${escapeHtml(d.start_date)} to ${escapeHtml(d.end_date)}</p>
            </div>`;
        }).join('');
    }

    async function refreshAll() {
        loadPendingMyApproval();
        loadMyDelegations();
        loadCoveringForMe();
    }

    const newBtn = document.getElementById('newDelegBtn');
    if (newBtn) {
        newBtn.onclick = () => { document.getElementById('delegModal').classList.remove('hidden'); loadEmployeePicker(); };
    }
    document.getElementById('closeDelegModalBtn').onclick = document.getElementById('cancelDelegBtn').onclick =
        () => document.getElementById('delegModal').classList.add('hidden');

    document.getElementById('submitDelegBtn').onclick = async () => {
        const tier = parseInt(document.getElementById('delegTier').value);
        const toEmp = document.getElementById('delegTo').value;
        const start = document.getElementById('delegStart').value;
        const end = document.getElementById('delegEnd').value;
        const reason = document.getElementById('delegReason').value.trim();
        const errBox = document.getElementById('delegFormError');
        errBox.classList.add('hidden');

        const res = await fetch(`${API}?action=request`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tier, to_employee_sys_id: toEmp, start_date: start, end_date: end, reason })
        });
        const json = await res.json();
        if (json.status !== 'success') {
            errBox.textContent = json.message;
            errBox.classList.remove('hidden');
            return;
        }
        document.getElementById('delegModal').classList.add('hidden');
        refreshAll();
    };

    async function approveDelegation(sysId) {
        const res = await fetch(`${API}?action=approve`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sys_id: sysId })
        });
        const json = await res.json();
        if (json.status !== 'success') { alert(json.message); return; }
        refreshAll();
    }

    function openDelegReject(sysId) {
        activeRejectSysId = sysId;
        document.getElementById('delegRejectReason').value = '';
        document.getElementById('delegRejectError').classList.add('hidden');
        document.getElementById('delegRejectModal').classList.remove('hidden');
    }
    document.getElementById('closeDelegRejectBtn').onclick = document.getElementById('cancelDelegRejectBtn').onclick =
        () => document.getElementById('delegRejectModal').classList.add('hidden');
    document.getElementById('confirmDelegRejectBtn').onclick = async () => {
        const reason = document.getElementById('delegRejectReason').value.trim();
        const errBox = document.getElementById('delegRejectError');
        if (!reason) {
            errBox.textContent = 'A rejection reason is required.';
            errBox.classList.remove('hidden');
            return;
        }
        const res = await fetch(`${API}?action=reject`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sys_id: activeRejectSysId, rejection_reason: reason })
        });
        const json = await res.json();
        if (json.status !== 'success') {
            errBox.textContent = json.message;
            errBox.classList.remove('hidden');
            return;
        }
        document.getElementById('delegRejectModal').classList.add('hidden');
        refreshAll();
    };

    async function revokeDelegation(sysId) {
        if (!confirm('Revoke this delegation?')) return;
        const res = await fetch(`${API}?action=revoke`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sys_id: sysId })
        });
        const json = await res.json();
        if (json.status !== 'success') { alert(json.message); return; }
        refreshAll();
    }

    refreshAll();
})();
</script>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
