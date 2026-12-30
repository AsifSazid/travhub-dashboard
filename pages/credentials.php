<!-- FILE PATH: pages/credentials.php -->
<!-- Credentials tab — show-employees.php এ include হয়। -->
<!--
    Personal credential vault (2026-12-30): kon URL-e kon username/password
    use kora hoyeche, ta organize kore save rakhar jonno. Age ekta static
    hardcoded dummy card chilo ei file-e ("Asif M Sazid", fake data) -- seta
    shoriye ekhon ei feature-er real API (api/credentials/endpoints.php,
    employee_credentials table, AES-256-GCM encrypted password) er sathe
    connect kora hoyeche. Shudhu logged-in employee nijer credentials
    dekhte/add/edit/delete korte parbe (API-side employee_sys_id = session
    user_id diye scoped -- HR/Super Admin er kono access nei ei data-te).

    UI pattern: pages/st-credentials.php (traveler credentials tab)-er
    sathe mil rekhe banano hoyeche, kintu field/API contract ei file-er
    nijer (per-row add/update/delete, 'title' field -- 'portal' na) onujayi.
-->

<div class="bg-white rounded-lg shadow p-4 flex flex-col text-left">
    <div class="flex items-center justify-between mb-4">
        <h2 class="text-2xl font-semibold text-gray-800">My Credentials</h2>
        <button onclick="openAddCredential()"
                class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-600 text-white text-xs rounded-lg hover:bg-blue-700">
            <i class="fas fa-plus"></i> Add
        </button>
    </div>

    <!-- Loading -->
    <div id="credLoading" class="flex items-center gap-2 text-sm text-gray-500 py-4">
        <span class="w-4 h-4 border-2 border-gray-300 border-t-blue-500 rounded-full animate-spin"></span>
        Loading...
    </div>

    <!-- List -->
    <div id="credList" class="hidden grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4"></div>

    <!-- Empty -->
    <div id="credEmpty" class="hidden flex flex-col items-center justify-center text-center text-gray-400 py-10">
        <i class="fas fa-key text-3xl mb-2"></i>
        <p class="text-sm">No credentials saved yet</p>
        <button onclick="openAddCredential()"
                class="mt-4 px-4 py-2 bg-blue-600 text-white text-sm rounded-lg hover:bg-blue-700">
            Add Credential
        </button>
    </div>
</div>

<!-- Add/Edit Modal -->
<div id="credModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <h3 class="font-semibold text-gray-800" id="credModalTitle">Add Credential</h3>
            <button onclick="closeCredModal()" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="p-5 space-y-3">
            <input type="hidden" id="credEditSysId" value="">
            <div>
                <label class="text-xs font-medium text-gray-600 mb-1 block">Title</label>
                <input type="text" id="credTitle" placeholder="e.g. Gmail, cPanel, Office Laptop"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="text-xs font-medium text-gray-600 mb-1 block">URL (optional)</label>
                <input type="url" id="credUrl" placeholder="https://..."
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="text-xs font-medium text-gray-600 mb-1 block">Username / Email</label>
                <input type="text" id="credUsername" placeholder="username or email"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div>
                <label class="text-xs font-medium text-gray-600 mb-1 block">Password</label>
                <div class="relative">
                    <input type="password" id="credPassword" placeholder="leave blank to keep unchanged (when editing)"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 pr-10">
                    <button type="button" onclick="toggleCredPassword()"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600">
                        <i id="credPasswordEye" class="fas fa-eye text-xs"></i>
                    </button>
                </div>
            </div>
            <div>
                <label class="text-xs font-medium text-gray-600 mb-1 block">Notes (optional)</label>
                <textarea id="credNotes" rows="2" placeholder="Additional notes..."
                          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 resize-none"></textarea>
            </div>
        </div>
        <div class="flex gap-2 px-5 pb-5">
            <button onclick="saveCredential()"
                    class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-medium hover:bg-blue-700">
                Save
            </button>
            <button onclick="closeCredModal()"
                    class="px-4 py-2 border border-gray-300 text-gray-600 rounded-lg text-sm hover:bg-gray-50">
                Cancel
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    // $ip_port is already in scope here (set by show-employees.php before
    // this file is include()'d), same convention as st-credentials.php.
    const API_BASE = <?= json_encode($ip_port ?? '') ?>;
    const CRED_API = API_BASE + 'api/credentials/endpoints.php';
    let credentials = [];

    function escHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
        }[c]));
    }

    async function callApi(action, params = {}) {
        const res = await fetch(CRED_API, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            credentials: 'include',
            body: JSON.stringify({ action, ...params }),
        });
        return res.json();
    }

    // ── Load (list -- passwords NOT included, matches endpoints.php's
    //    'list' action, which deliberately omits password_enc) ──────────
    async function loadCredentials() {
        try {
            const data = await callApi('list');
            document.getElementById('credLoading').classList.add('hidden');

            if (!data.success) { showCredError(data.message || 'Load failed'); return; }

            credentials = data.data || [];
            renderCredentials();
        } catch (err) {
            document.getElementById('credLoading').classList.add('hidden');
            showCredError(err.message);
        }
    }

    function showCredError(msg) {
        const l = document.getElementById('credLoading');
        l.innerHTML = `<span class="text-red-500 text-sm">Error: ${escHtml(msg)}</span>`;
        l.classList.remove('hidden');
    }

    function renderCredentials() {
        document.getElementById('credList').classList.add('hidden');
        document.getElementById('credEmpty').classList.add('hidden');

        if (!credentials.length) {
            document.getElementById('credEmpty').classList.remove('hidden');
            return;
        }

        const list = document.getElementById('credList');
        list.classList.remove('hidden');
        list.innerHTML = credentials.map(cred => `
            <div class="bg-white border border-gray-200 rounded-xl px-4 py-3">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <i class="fas fa-globe text-gray-400 text-xs"></i>
                            <span class="font-medium text-sm text-gray-800">${escHtml(cred.title)}</span>
                        </div>
                        ${cred.url ? `<a href="${escHtml(cred.url)}" target="_blank" class="text-xs text-blue-500 hover:underline truncate block">${escHtml(cred.url)}</a>` : ''}
                        <div class="mt-2 space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-gray-400 w-16">Username</span>
                                <span class="text-xs font-mono text-gray-700">${escHtml(cred.username)}</span>
                                <button onclick="copyCredField('${escHtml(cred.sys_id)}', 'username', this)" title="Copy username"
                                        class="text-gray-300 hover:text-gray-600">
                                    <i class="fas fa-copy text-xs"></i>
                                </button>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-gray-400 w-16">Password</span>
                                <span class="text-xs font-mono text-gray-700 select-all" id="credPass_${escHtml(cred.sys_id)}">••••••••</span>
                                <button onclick="toggleShow('${escHtml(cred.sys_id)}')" title="Show / hide"
                                        class="text-gray-300 hover:text-gray-600">
                                    <i class="fas fa-eye text-xs" id="credEye_${escHtml(cred.sys_id)}"></i>
                                </button>
                                <button onclick="copyCredField('${escHtml(cred.sys_id)}', 'password', this)" title="Copy password"
                                        class="text-gray-300 hover:text-gray-600">
                                    <i class="fas fa-copy text-xs"></i>
                                </button>
                            </div>
                            ${cred.notes ? `<p class="text-xs text-gray-400 mt-1">${escHtml(cred.notes)}</p>` : ''}
                            ${cred.updated_at ? `<p class="text-[10px] text-gray-300 mt-1">Updated ${escHtml(cred.updated_at)}</p>` : ''}
                        </div>
                    </div>
                    <div class="flex flex-col gap-1">
                        <button onclick="editCredential('${escHtml(cred.sys_id)}')" class="text-gray-300 hover:text-blue-500">
                            <i class="fas fa-pen text-xs"></i>
                        </button>
                        <button onclick="deleteCredential('${escHtml(cred.sys_id)}')" class="text-gray-300 hover:text-red-500">
                            <i class="fas fa-trash text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>
        `).join('');
    }

    // ── Save (add or update) ───────────────────────────────────────────
    async function saveCredential() {
        const sysId    = document.getElementById('credEditSysId').value;
        const title    = document.getElementById('credTitle').value.trim();
        const url      = document.getElementById('credUrl').value.trim();
        const username = document.getElementById('credUsername').value.trim();
        const password = document.getElementById('credPassword').value; // not trimmed -- a password may start/end with a space
        const notes    = document.getElementById('credNotes').value.trim();

        if (!title) {
            alert('Title is required');
            return;
        }

        try {
            const action = sysId ? 'update' : 'add';
            const params = sysId
                ? { sys_id: sysId, title, url, username, password, notes }
                : { title, url, username, password, notes };
            const data = await callApi(action, params);
            if (!data.success) { alert('Save failed: ' + (data.message || 'unknown error')); return; }

            closeCredModal();
            await loadCredentials();
        } catch (e) {
            alert('Save failed: ' + e.message);
        }
    }

    async function deleteCredential(sysId) {
        if (!confirm('Delete this credential?')) return;
        try {
            const data = await callApi('delete', { sys_id: sysId });
            if (!data.success) { alert('Delete failed: ' + (data.message || 'unknown error')); return; }
            await loadCredentials();
        } catch (e) {
            alert('Delete failed: ' + e.message);
        }
    }

    // ── Modal ───────────────────────────────────────────────────────────
    window.openAddCredential = function() {
        document.getElementById('credModalTitle').textContent = 'Add Credential';
        document.getElementById('credEditSysId').value = '';
        document.getElementById('credTitle').value    = '';
        document.getElementById('credUrl').value      = '';
        document.getElementById('credUsername').value = '';
        document.getElementById('credPassword').value = '';
        document.getElementById('credNotes').value    = '';
        document.getElementById('credModal').classList.remove('hidden');
    };

    window.editCredential = async function(sysId) {
        try {
            // 'get' action returns the decrypted password (unlike 'list') --
            // only fetched on demand, when the user actually opens edit.
            const data = await callApi('get', { sys_id: sysId });
            if (!data.success) { alert('Load failed: ' + (data.message || 'unknown error')); return; }
            const c = data.data;

            document.getElementById('credModalTitle').textContent = 'Edit Credential';
            document.getElementById('credEditSysId').value = c.sys_id;
            document.getElementById('credTitle').value    = c.title    || '';
            document.getElementById('credUrl').value      = c.url      || '';
            document.getElementById('credUsername').value = c.username || '';
            document.getElementById('credPassword').value = c.password || '';
            document.getElementById('credNotes').value    = c.notes    || '';
            document.getElementById('credModal').classList.remove('hidden');
        } catch (e) {
            alert('Load failed: ' + e.message);
        }
    };

    window.saveCredential   = saveCredential;
    window.deleteCredential = deleteCredential;
    window.closeCredModal   = () => document.getElementById('credModal').classList.add('hidden');

    window.toggleCredPassword = function() {
        const input = document.getElementById('credPassword');
        const eye   = document.getElementById('credPasswordEye');
        if (input.type === 'password') {
            input.type = 'text';
            eye.className = 'fas fa-eye-slash text-xs';
        } else {
            input.type = 'password';
            eye.className = 'fas fa-eye text-xs';
        }
    };

    // Show/copy fetch the decrypted password on demand via 'get' (list never
    // carries it) -- keeps the password out of the DOM/list payload until
    // the user explicitly asks to see it.
    const _revealed = {};
    window.toggleShow = async function(sysId) {
        const el  = document.getElementById(`credPass_${sysId}`);
        const eye = document.getElementById(`credEye_${sysId}`);
        if (el.textContent !== '••••••••') {
            el.textContent = '••••••••';
            eye.className = 'fas fa-eye text-xs';
            return;
        }
        if (!(sysId in _revealed)) {
            const data = await callApi('get', { sys_id: sysId });
            if (!data.success) { alert('Could not load password: ' + (data.message || 'unknown error')); return; }
            _revealed[sysId] = data.data.password || '';
        }
        el.textContent = _revealed[sysId] || '(empty)';
        eye.className = 'fas fa-eye-slash text-xs';
    };

    window.copyCredField = async function(sysId, field, btn) {
        try {
            let text = '';
            if (field === 'password') {
                if (!(sysId in _revealed)) {
                    const data = await callApi('get', { sys_id: sysId });
                    if (!data.success) { alert('Could not load password: ' + (data.message || 'unknown error')); return; }
                    _revealed[sysId] = data.data.password || '';
                }
                text = _revealed[sysId];
            } else {
                const cred = credentials.find(c => c.sys_id === sysId);
                text = cred ? (cred[field] || '') : '';
            }
            if (!text) return;

            window.focus();
            await new Promise(r => setTimeout(r, 100)); // clipboard user-gesture quirk
            await navigator.clipboard.writeText(text);
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check text-xs text-green-500"></i>';
            setTimeout(() => btn.innerHTML = orig, 1200);
        } catch (e) {
            alert('Copy failed: ' + e.message);
        }
    };

    loadCredentials();
})();
</script>
