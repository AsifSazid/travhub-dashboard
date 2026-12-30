<?php
// PATH: /pages/document-request-templates.php
// F1 — super-admin-only template settings (default validity days + custom
// template body override, per document type). Gated the same way the API
// is (role='0' direct check), not the granular permission system.

include_once('./authenticate.php');

if ((string)($_SESSION['role'] ?? '') !== '0') {
    http_response_code(403);
    echo '<div style="font-family:Arial,sans-serif;padding:60px;text-align:center;color:#666;">
            <h2 style="color:#dc2626;">Access Restricted</h2>
            <p>This page is super-admin only.</p>
          </div>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Document Request Templates — Settings</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 min-h-screen">

<div class="max-w-3xl mx-auto px-4 py-6">
    <h1 class="text-xl font-bold text-gray-800 mb-1">Document Request Templates</h1>
    <p class="text-sm text-gray-500 mb-6">Set the default validity window and an optional custom template body for each document type. NOC has no fixed validity here (the employee chooses the date range per request).</p>

    <div id="tplList" class="space-y-4"></div>
</div>

<script>
const API = 'api/document-requests/template-settings.php';

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, ch => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[ch]));
}

async function loadTemplates() {
    const res = await fetch(`${API}?action=list`);
    const json = await res.json();
    const list = document.getElementById('tplList');
    if (json.status !== 'success') {
        list.innerHTML = `<p class="text-sm text-red-600">${escapeHtml(json.message)}</p>`;
        return;
    }
    list.innerHTML = json.data.map(t => `
        <div class="bg-white border border-gray-200 rounded-xl p-4">
            <h3 class="font-semibold text-sm text-gray-800 mb-3">${escapeHtml(t.display_name)}</h3>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-start">
                <div>
                    <label class="block text-xs font-medium text-gray-600 mb-1">Default validity (days)</label>
                    <input type="number" min="0" class="validityInput w-full border border-gray-300 rounded-lg px-3 py-2 text-sm"
                           value="${t.default_validity_days ?? ''}" placeholder="No fixed window"
                           ${t.document_type === 'noc' ? 'disabled title="NOC validity is set per-request by the employee"' : ''}>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-gray-600 mb-1">Custom template override (optional, leave blank for default wording)</label>
                    <textarea class="customBodyInput w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" rows="2">${escapeHtml(t.custom_template_body ?? '')}</textarea>
                </div>
            </div>
            <button class="saveBtn mt-3 px-4 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-semibold hover:bg-indigo-700" data-sys="${t.sys_id}">Save</button>
            <span class="saveMsg text-xs text-green-600 ml-2 hidden">Saved</span>
        </div>
    `).join('');

    document.querySelectorAll('.saveBtn').forEach(btn => {
        btn.onclick = async () => {
            const card = btn.closest('div.bg-white');
            const validity = card.querySelector('.validityInput').value;
            const customBody = card.querySelector('.customBodyInput').value;
            const res = await fetch(`${API}?action=update`, {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ sys_id: btn.dataset.sys, default_validity_days: validity, custom_template_body: customBody })
            });
            const json = await res.json();
            if (json.status === 'success') {
                const msg = card.querySelector('.saveMsg');
                msg.classList.remove('hidden');
                setTimeout(() => msg.classList.add('hidden'), 2000);
            } else {
                alert(json.message);
            }
        };
    });
}

loadTemplates();
</script>

</body>
</html>
