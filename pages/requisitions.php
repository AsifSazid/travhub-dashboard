<?php
// PATH: /pages/requisitions.php
// F2 Phase 1 — Asset/Requisition Request System: employee-facing request
// form + own requisition list + comment thread. Every logged-in employee
// can access this for themselves (no special permission needed to submit
// their own requisitions).

include_once('./authenticate.php');

$myId   = $_SESSION['user_id'] ?? '';
$myName = $_SESSION['user_name'] ?? '';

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
<title>My Requisitions</title>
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
        <h2 class="text-lg font-bold text-gray-800">My Requisitions</h2>
    </div>
    <p class="text-sm text-gray-500 mb-6">Request an asset or resource (monitor, laptop, a broken chair that needs replacing, etc). Requests above a small amount need Managing Director or Director approval before any purchase.</p>

    <button id="newReqBtn" class="mb-4 px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700">
        + New Requisition
    </button>

    <div id="budgetBox" class="hidden mb-6 bg-white border border-gray-200 rounded-xl p-4 text-sm"></div>

    <div id="reqList" class="space-y-3"></div>
</div>

<!-- New requisition modal -->
<div id="reqModal" class="hidden fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-md max-h-[90vh] overflow-y-auto">
        <div class="p-5 border-b flex justify-between items-center">
            <h2 class="font-bold text-gray-800">New Requisition</h2>
            <button id="closeModalBtn" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <div class="p-5 space-y-4">
            <div id="formError" class="hidden text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg p-3"></div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Item Name</label>
                <input type="text" id="itemName" placeholder="e.g. Laptop, Office Chair" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Estimated Cost (৳)</label>
                    <input type="number" id="estimatedCost" min="0" step="0.01" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Quantity</label>
                    <input type="number" id="quantity" min="1" value="1" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Urgency</label>
                <div class="flex gap-4 text-sm">
                    <label class="flex items-center gap-1.5">
                        <input type="radio" name="urgency" value="instant" checked> Instant / urgent
                    </label>
                    <label class="flex items-center gap-1.5">
                        <input type="radio" name="urgency" value="can_wait"> Can wait
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Reason / Justification</label>
                <textarea id="reason" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"></textarea>
            </div>

            <p id="tierPreview" class="text-xs text-gray-500"></p>
        </div>
        <div class="p-5 border-t flex justify-end gap-2">
            <button id="cancelBtn" class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg">Cancel</button>
            <button id="submitBtn" class="px-4 py-2 text-sm bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-semibold">Submit Requisition</button>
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
    const API = API_BASE + '/api/requisitions/endpoints.php';
    let thresholds = { tier1_max: 2000, tier2_max: 100000 };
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

    async function loadThresholds() {
        const res = await fetch(`${API}?action=thresholds`);
        const json = await res.json();
        if (json.status === 'success') thresholds = json.data;
    }

    function computeTier(cost) {
        if (cost <= Number(thresholds.tier1_max)) return 1;
        if (cost <= Number(thresholds.tier2_max)) return 2;
        return 3;
    }

    async function loadBudget() {
        const res = await fetch(`${API}?action=budget`);
        const json = await res.json();
        const box = document.getElementById('budgetBox');
        if (json.status !== 'success' || !json.data) { box.classList.add('hidden'); return; }
        const b = json.data;
        const pct = b.annual_allocation > 0 ? Math.min(100, (b.spent / b.annual_allocation) * 100) : 0;
        box.classList.remove('hidden');
        box.innerHTML = `
            <div class="flex justify-between items-center mb-1">
                <span class="font-semibold text-gray-700">${b.budget_year} Budget</span>
                <span class="text-gray-500">৳${Number(b.spent).toLocaleString()} / ৳${Number(b.annual_allocation).toLocaleString()} used</span>
            </div>
            <div class="w-full bg-gray-100 rounded-full h-2">
                <div class="h-2 rounded-full ${pct >= 90 ? 'bg-red-500' : pct >= 70 ? 'bg-amber-500' : 'bg-indigo-500'}" style="width:${pct}%"></div>
            </div>
            <p class="text-xs text-gray-400 mt-1">৳${Number(b.remaining).toLocaleString()} remaining</p>`;
    }

    async function loadRequisitions() {
        const res = await fetch(`${API}?action=my_requisitions`);
        const json = await res.json();
        const list = document.getElementById('reqList');
        if (json.status !== 'success' || !json.data.length) {
            list.innerHTML = '<p class="text-sm text-gray-400 text-center py-10">No requisitions yet.</p>';
            return;
        }
        list.innerHTML = json.data.map(r => {
            const badge = statusColors[r.status] ?? 'bg-gray-100 text-gray-600';
            const rejectedNote = r.status === 'rejected' && r.rejection_reason
                ? `<p class="text-xs text-red-600 mt-1">Reason: ${escapeHtml(r.rejection_reason)}</p>` : '';
            const staleBadge = r.is_stale
                ? `<span class="text-[11px] px-2 py-0.5 rounded-full bg-red-100 text-red-700">Pending ${r.days_pending}d — past SLA</span>` : '';
            const groupBadge = r.is_grouped
                ? `<span class="text-[11px] px-2 py-0.5 rounded-full bg-purple-100 text-purple-700">Grouped with similar requests</span>` : '';
            return `
                <div class="bg-white border ${r.is_stale ? 'border-red-200' : 'border-gray-200'} rounded-xl p-4">
                    <div class="flex justify-between items-start">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-semibold text-sm text-gray-800">${escapeHtml(r.item_name)}</span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full ${badge}">${escapeHtml(r.status)}</span>
                                <span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">${tierLabels[r.tier] ?? ''}</span>
                                ${staleBadge}
                                ${groupBadge}
                            </div>
                            <p class="text-xs text-gray-400 mt-1">${escapeHtml(r.sys_id)} &middot; ৳${Number(r.estimated_cost).toLocaleString()} &times; ${r.quantity} &middot; ${escapeHtml(r.created_at)}</p>
                            ${rejectedNote}
                        </div>
                        <button data-sys-id="${escapeHtml(r.sys_id)}" class="openThreadBtn text-xs font-semibold text-indigo-600 hover:underline whitespace-nowrap">Discussion</button>
                    </div>
                </div>`;
        }).join('');
        document.querySelectorAll('.openThreadBtn').forEach(btn => {
            btn.addEventListener('click', () => openThread(btn.dataset.sysId));
        });
    }

    document.getElementById('newReqBtn').onclick = () => document.getElementById('reqModal').classList.remove('hidden');
    document.getElementById('closeModalBtn').onclick = document.getElementById('cancelBtn').onclick =
        () => document.getElementById('reqModal').classList.add('hidden');

    document.getElementById('estimatedCost').addEventListener('input', e => {
        const cost = parseFloat(e.target.value) || 0;
        const tier = computeTier(cost);
        document.getElementById('tierPreview').textContent = cost > 0
            ? `This will route to: ${tierLabels[tier]}`
            : '';
    });

    document.getElementById('submitBtn').onclick = async () => {
        const itemName = document.getElementById('itemName').value.trim();
        const estimatedCost = parseFloat(document.getElementById('estimatedCost').value) || 0;
        const quantity = parseInt(document.getElementById('quantity').value) || 1;
        const urgency = document.querySelector('input[name="urgency"]:checked').value;
        const reason = document.getElementById('reason').value.trim();
        const errBox = document.getElementById('formError');
        errBox.classList.add('hidden');

        const res = await fetch(`${API}?action=submit`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ item_name: itemName, estimated_cost: estimatedCost, quantity, urgency, reason })
        });
        const json = await res.json();
        if (json.status !== 'success') {
            errBox.textContent = json.message;
            errBox.classList.remove('hidden');
            return;
        }
        document.getElementById('reqModal').classList.add('hidden');
        loadRequisitions();
        loadBudget();
    };

    async function openThread(sysId) {
        activeThreadSysId = sysId;
        document.getElementById('threadModal').classList.remove('hidden');
        await loadThread();
    }
    async function loadThread() {
        const res = await fetch(`${API}?action=comments&sys_id=${encodeURIComponent(activeThreadSysId)}`);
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
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ sys_id: activeThreadSysId, comment })
        });
        document.getElementById('threadInput').value = '';
        loadThread();
    };

    loadThresholds().then(loadRequisitions);
    loadBudget();
})();
</script>

<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
