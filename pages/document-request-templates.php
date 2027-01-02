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
<title>Document Request Templates — Settings</title>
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
    <h1 class="text-xl font-bold text-gray-800 mb-1">Document Request Templates</h1>
    <p class="text-sm text-gray-500 mb-6">Set the default validity window and an optional custom template body for each document type. NOC has no fixed validity here (the employee chooses the date range per request).</p>

    <div id="tplList" class="space-y-4"></div>
</div>
</main>
<?php include '../elements/floating-menus.php'; ?>

<script>
const API_BASE = "<?= $API_BASE ?>";
const API = API_BASE + '/api/document-requests/template-settings.php';

// Per document-type variable catalogue -- must mirror the $templateValues
// array each pages/generate-*.php builds for fillTemplatePlaceholders().
// Keep this list in sync whenever a generator's $templateValues changes.
const TEMPLATE_VARS = {
    noc: [
        { token: 'name', label: 'Employee Name' },
        { token: 'designation', label: 'Designation' },
        { token: 'department', label: 'Department' },
        { token: 'join_date', label: 'Date of Joining' },
        { token: 'last_working_date', label: 'Last Working Date (resigned only)' },
        { token: 'purpose_text', label: 'Purpose Phrase (e.g. "obtain a visa...")' },
        { token: 'date_clause', label: 'Date Range Clause (e.g. "for the period from...")' },
    ],
    experience_certificate: [
        { token: 'name', label: 'Employee Name' },
        { token: 'designation', label: 'Designation' },
        { token: 'department', label: 'Department' },
        { token: 'join_date', label: 'Date of Joining' },
        { token: 'last_working_date', label: 'Last Working Date' },
        { token: 'role_label', label: 'Role Label (employee / Intern / Probationary Employee)' },
    ],
    salary_certificate: [
        { token: 'name', label: 'Employee Name' },
        { token: 'designation', label: 'Designation' },
        { token: 'department', label: 'Department' },
        { token: 'join_date', label: 'Date of Joining' },
        { token: 'status_line', label: 'Employment Status Line' },
        { token: 'period_label', label: 'Period Label (if a date range was requested)' },
    ],
    appointment_letter: [
        { token: 'name', label: 'Employee Name' },
        { token: 'surname', label: 'Surname (for "Dear ...")' },
        { token: 'designation', label: 'Designation' },
        { token: 'department', label: 'Department' },
        { token: 'engagement_label', label: 'Engagement Label (permanent worker / Intern / Probationary Employee)' },
    ],
};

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
    list.innerHTML = json.data.map(t => {
        const vars = TEMPLATE_VARS[t.document_type] || [];
        const chips = vars.map(v => `
            <button type="button" class="varChip px-2 py-1 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 text-indigo-700 rounded-md text-xs font-mono"
                    data-token="${v.token}" title="${escapeHtml(v.label)}">{{${v.token}}}</button>
        `).join('');
        return `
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
                    <textarea class="customBodyInput w-full border border-gray-300 rounded-lg px-3 py-2 text-sm" rows="4">${escapeHtml(t.custom_template_body ?? '')}</textarea>
                    ${vars.length ? `
                    <div class="mt-2">
                        <div class="text-xs text-gray-500 mb-1">Click to insert at cursor:</div>
                        <div class="flex flex-wrap gap-1.5">${chips}</div>
                    </div>` : ''}
                </div>
            </div>
            <button class="saveBtn mt-3 px-4 py-1.5 bg-indigo-600 text-white rounded-lg text-xs font-semibold hover:bg-indigo-700" data-sys="${t.sys_id}">Save</button>
            <span class="saveMsg text-xs text-green-600 ml-2 hidden">Saved</span>
        </div>
    `;
    }).join('');

    // Remember the last-focused textarea per card so a chip click (which
    // blurs the textarea) still inserts at the right cursor position.
    document.querySelectorAll('.customBodyInput').forEach(ta => {
        ta.addEventListener('focus', () => { ta.dataset.lastSelStart = ta.selectionStart; ta.dataset.lastSelEnd = ta.selectionEnd; });
        ta.addEventListener('keyup', () => { ta.dataset.lastSelStart = ta.selectionStart; ta.dataset.lastSelEnd = ta.selectionEnd; });
        ta.addEventListener('click', () => { ta.dataset.lastSelStart = ta.selectionStart; ta.dataset.lastSelEnd = ta.selectionEnd; });
    });

    document.querySelectorAll('.varChip').forEach(chip => {
        chip.onclick = () => {
            const card = chip.closest('div.bg-white');
            const ta = card.querySelector('.customBodyInput');
            const token = `{{${chip.dataset.token}}}`;
            const start = ta.dataset.lastSelStart !== undefined ? parseInt(ta.dataset.lastSelStart, 10) : ta.value.length;
            const end = ta.dataset.lastSelEnd !== undefined ? parseInt(ta.dataset.lastSelEnd, 10) : ta.value.length;
            ta.value = ta.value.slice(0, start) + token + ta.value.slice(end);
            const newPos = start + token.length;
            ta.focus();
            ta.setSelectionRange(newPos, newPos);
            ta.dataset.lastSelStart = newPos;
            ta.dataset.lastSelEnd = newPos;
        };
    });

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
<script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>

</body>
</html>
