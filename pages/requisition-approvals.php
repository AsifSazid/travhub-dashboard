<?php
// PATH: /pages/requisition-approvals.php
// F2 Phase 1 — Asset/Requisition Request System: approval queue for
// whoever holds requisition_tier1/2/3_approve. Shows only the tiers the
// logged-in approver has authority over, plus a toggle to "See All" for
// anyone who can approve at least one tier (MD/Directors can always see
// every requisition regardless of tier, per the project spec -- only the
// approval action itself is tier-gated).

include_once('./authenticate.php');
require_once __DIR__ . '/../server/db_connection.php';
require_once __DIR__ . '/../server/requisition_permissions.php';

requireAnyRequisitionApprovalAccess($pdo, false);

$myId = $_SESSION['user_id'] ?? '';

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
<title>Requisition Approvals</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-gray-50 font-sans min-h-screen">
<?php include '../elements/header.php'; ?>
<?php include '../elements/aside.php'; ?>

<main id="mainContent" class="pt-16 pl-64 transition-all duration-300">

<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-1 flex-wrap gap-2">
        <h2 class="text-lg font-bold text-gray-800">Requisition Approvals</h2>
        <div class="flex items-center gap-3 text-sm">
            <a href="requisition-delegations.php" class="text-indigo-600 hover:underline font-semibold">Manage Delegations</a>
            <label class="flex items-center gap-1.5">
                <input type="checkbox" id="seeAllToggle"> Show all requisitions (every tier)
            </label>
        </div>
    </div>
    <p class="text-sm text-gray-500 mb-6">Requests routed to your approval authority. "Show all" gives full visibility across every tier without changing who can act.</p>

    <div class="flex gap-2 mb-4 text-sm">
        <select id="statusFilter" class="border border-gray-300 rounded-lg px-3 py-1.5">
            <option value="">All statuses</option>
            <option value="pending" selected>Pending</option>
            <option value="under_review">Under review</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
        </select>
    </div>

    <div id="reqList" class="space-y-3"></div>
</div>

<!-- Reject reason modal -->
<div id="rejectModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">Reject Requisition</h2>
            <button id="closeRejectBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-3">
            <div id="rejectError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Reason (required)</label>
            <textarea id="rejectReason" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
        </div>
        <div class="p-5 border-t flex justify-end gap-2">
            <button id="cancelRejectBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="confirmRejectBtn" class="px-4 py-2 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 font-semibold">Reject</button>
        </div>
    </div>
</div>

<!-- Comment thread modal -->
<div id="threadModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto flex flex-col">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">Discussion</h2>
            <button id="closeThreadBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div id="threadList" class="p-5 space-y-3 flex-1 overflow-y-auto"></div>
        <div class="p-4 border-t flex gap-2">
            <input type="text" id="threadInput" placeholder="Add a comment..." class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-sm">
            <button id="threadSendBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Send</button>
        </div>
    </div>
</div>

</main>
<?php include '../elements/floating-menus.php'; ?>

<script>
(function() {
    const API_BASE = "<?= $API_BASE ?>";
    const API = API_BASE + '/api/requisitions/approval-endpoints.php';
    let activeRejectSysId = null;
    let activeThreadSysId = null;

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }
    const statusColors = {
        pending: 'bg-amber-100 text-amber-700', under_review: 'bg-blue-100 text-blue-700',
        approved: 'bg-green-100 text-green-700', rejected: 'bg-red-100 text-red-700'
    };
    const tierLabels = { 1: 'Tier 1 (HR)', 2: 'Tier 2 (MD)', 3: 'Tier 3 (Directors)' };
    const urgencyLabels = { instant: 'Instant / urgent', can_wait: 'Can wait' };

    async function loadRequisitions() {
        const seeAll = document.getElementById('seeAllToggle').checked;
        const status = document.getElementById('statusFilter').value;
        const action = seeAll ? 'all' : 'list';
        let url = `${API}?action=${action}`;
        if (status) url += `&status=${encodeURIComponent(status)}`;

        const res = await fetch(url);
        const json = await res.json();
        const list = document.getElementById('reqList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-10">Nothing here.</p>';
            return;
        }
        list.innerHTML = json.data.map(r => {
            const badge = statusColors[r.status] ?? 'bg-gray-100 text-gray-600';
            const canAct = ['pending', 'under_review'].includes(r.status);
            const rejectedNote = r.status === 'rejected' && r.rejection_reason
                ? `<p class="text-xs text-red-600 mt-1">Reason: ${escapeHtml(r.rejection_reason)}</p>` : '';
            const actions = canAct ? `
                <div class="flex gap-2 mt-2">
                    <button data-sys-id="${escapeHtml(r.sys_id)}" data-tier="${r.tier}" class="approveBtn px-3 py-1.5 text-xs bg-green-600 text-white rounded-lg hover:bg-green-700 font-semibold">Approve</button>
                    <button data-sys-id="${escapeHtml(r.sys_id)}" data-tier="${r.tier}" class="rejectBtn px-3 py-1.5 text-xs bg-red-600 text-white rounded-lg hover:bg-red-700 font-semibold">Reject</button>
                </div>` : '';
            const staleBadge = r.is_stale
                ? `<span class="text-[11px] px-2 py-0.5 rounded-full bg-red-100 text-red-700">Pending ${r.days_pending}d — past SLA</span>` : '';
            const groupBadge = r.is_grouped
                ? `<span class="text-[11px] px-2 py-0.5 rounded-full bg-purple-100 text-purple-700">Grouped with similar requests</span>` : '';
            return `
                <div class="bg-white border ${r.is_stale ? 'border-red-200' : 'border-gray-200'} rounded-xl p-4">
                    <div class="flex justify-between items-start flex-wrap gap-2">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-semibold text-sm text-gray-800">${escapeHtml(r.item_name)}</span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full ${badge}">${escapeHtml(r.status)}</span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">${tierLabels[r.tier] ?? ''}</span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full bg-purple-50 text-purple-600">${urgencyLabels[r.urgency] ?? ''}</span>
                                ${staleBadge}
                                ${groupBadge}
                            </div>
                            <p class="text-xs text-gray-400 mt-1">${escapeHtml(r.employee_name || r.employee_sys_id)} &middot; ${escapeHtml(r.sys_id)} &middot; ৳${Number(r.estimated_cost).toLocaleString()} &times; ${r.quantity} &middot; ${escapeHtml(r.created_at)}</p>
                            ${r.reason ? `<p class="text-sm text-gray-600 mt-1">${escapeHtml(r.reason)}</p>` : ''}
                            ${rejectedNote}
                            ${actions}
                        </div>
                        <button data-sys-id="${escapeHtml(r.sys_id)}" class="openThreadBtn text-xs font-semibold text-indigo-600 hover:underline whitespace-nowrap">Discussion</button>
                    </div>
                </div>`;
        }).join('');

        document.querySelectorAll('.approveBtn').forEach(btn => btn.addEventListener('click', () => approve(btn.dataset.sysId)));
        document.querySelectorAll('.rejectBtn').forEach(btn => btn.addEventListener('click', () => openReject(btn.dataset.sysId)));
        document.querySelectorAll('.openThreadBtn').forEach(btn => btn.addEventListener('click', () => openThread(btn.dataset.sysId)));
    }

    async function approve(sysId) {
        const res = await fetch(`${API}?action=approve`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sys_id: sysId })
        });
        const json = await res.json();
        if (json.status !== 'success') { alert(json.message); return; }
        loadRequisitions();
    }

    function openReject(sysId) {
        activeRejectSysId = sysId;
        document.getElementById('rejectReason').value = '';
        document.getElementById('rejectError').classList.add('hidden');
        document.getElementById('rejectModal').classList.remove('hidden');
    }
    document.getElementById('closeRejectBtn').onclick = document.getElementById('cancelRejectBtn').onclick =
        () => document.getElementById('rejectModal').classList.add('hidden');
    document.getElementById('confirmRejectBtn').onclick = async () => {
        const reason = document.getElementById('rejectReason').value.trim();
        const errBox = document.getElementById('rejectError');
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
        document.getElementById('rejectModal').classList.add('hidden');
        loadRequisitions();
    };

    async function openThread(sysId) {
        activeThreadSysId = sysId;
        document.getElementById('threadModal').classList.remove('hidden');
        await loadThread();
    }
    async function loadThread() {
        // Approver side reads the thread via the employee-facing endpoint
        // (it already allows any approval-tier holder to read any thread).
        const res = await fetch(`${API_BASE}/api/requisitions/endpoints.php?action=comments&sys_id=${encodeURIComponent(activeThreadSysId)}`);
        const json = await res.json();
        const list = document.getElementById('threadList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-6">No comments yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(c => `
            <div class="bg-gray-50 rounded-lg p-3">
                <div class="flex justify-between items-baseline">
                    <span class="text-xs font-semibold text-gray-700">${escapeHtml(c.employee_name || c.employee_sys_id)}${c.designation ? ` <span class="font-normal text-gray-400">(${escapeHtml(c.designation)})</span>` : ''}</span>
                    <span class="text-[10px] text-gray-400">${escapeHtml(c.created_at)}</span>
                </div>
                <p class="text-sm text-gray-700 mt-1">${escapeHtml(c.comment)}</p>
            </div>`).join('');
    }
    document.getElementById('closeThreadBtn').onclick = () => document.getElementById('threadModal').classList.add('hidden');
    document.getElementById('threadSendBtn').onclick = async () => {
        const comment = document.getElementById('threadInput').value.trim();
        if (!comment) return;
        await fetch(`${API}?action=comment`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sys_id: activeThreadSysId, comment })
        });
        document.getElementById('threadInput').value = '';
        loadThread();
    };

    document.getElementById('seeAllToggle').addEventListener('change', loadRequisitions);
    document.getElementById('statusFilter').addEventListener('change', loadRequisitions);

    loadRequisitions();
})();
</script>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
