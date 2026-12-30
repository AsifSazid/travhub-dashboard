<?php
// PATH: /pages/qr-generator.php
//
// Simple tool: user pastes any link/text, page shows a live QR preview and
// lets them download it as a PNG at a chosen pixel size (minimum 500x500,
// default 500x500), always 1:1 (square) ratio.
//
// Uses the same QRServer API already used for the ID-card / invoice QR
// codes (api.qrserver.com) -- no new dependency to install.

include_once('./authenticate.php');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Code Generator</title>
    <link rel="icon" type="image/png" href="../assets/images/logo/round-logo.png" sizes="16x16">
    <script src="../assets/tailwind/script.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        :root {
          --bg:        #f8f9fb;
          --bg-3:      #eaecf0;
          --surface:   #ffffff;
          --border:    rgba(0,0,0,.08);
          --border-2:  rgba(0,0,0,.13);
          --ink:       #1a1a2e;
          --ink-2:     #4a4a6a;
          --ink-3:     #8888a8;
          --accent:    #5b4ef0;
          --accent-2:  #7c6dfa;
          --green:     #00a87e;
          --red:       #e03050;
          --radius-md: 14px;
          --radius-lg: 22px;
          --font-display: 'Syne', sans-serif;
          --font-body:    'DM Sans', sans-serif;
          --font-mono:    'DM Mono', monospace;
          --t: .2s cubic-bezier(.4,0,.2,1);
        }
        *, *::before, *::after { box-sizing: border-box; }
        body { font-family: var(--font-body), 'Segoe UI', Arial, sans-serif; }
        .page { width:100%; max-width:560px; margin: 0 auto; }
        .header { display:flex; align-items:center; gap:14px; margin-bottom:24px; }
        .logo { width:46px; height:46px; background:linear-gradient(135deg, var(--accent), var(--accent-2)); border-radius:13px; display:grid; place-items:center; font-size:22px; box-shadow:0 6px 18px rgba(91,78,240,.22); flex-shrink:0; }
        .brand-name { font-family:var(--font-display); font-size:24px; font-weight:800; letter-spacing:-.5px; color:var(--ink); }
        .brand-sub { font-size:12px; color:var(--ink-3); letter-spacing:.03em; margin-top:1px; }

        .card { background:var(--surface); border:1px solid var(--border); border-radius:var(--radius-lg); overflow:hidden; box-shadow:0 4px 24px rgba(0,0,0,.06), 0 1px 4px rgba(0,0,0,.04); padding: 28px; }

        label { display:block; font-size:12.5px; font-weight:700; color:var(--ink-2); margin-bottom:6px; letter-spacing:.02em; }
        .field { margin-bottom: 18px; }
        input[type=text], input[type=url] {
            width:100%; padding:12px 14px; border:1.5px solid var(--border-2); border-radius:10px;
            font-size:14px; color:var(--ink); background:var(--bg); transition: border-color var(--t);
        }
        input[type=text]:focus, input[type=url]:focus { outline:none; border-color:var(--accent); background:#fff; }

        .size-row { display:flex; align-items:center; gap:12px; }
        .size-row input[type=range] { flex:1; accent-color: var(--accent); }
        .size-row .size-val { font-family:var(--font-mono); font-size:13px; font-weight:700; color:var(--accent); min-width:92px; text-align:right; }
        .hint { font-size:11.5px; color:var(--ink-3); margin-top:6px; }

        .preview-wrap { display:flex; flex-direction:column; align-items:center; gap:16px; margin-top:22px; padding-top:22px; border-top:1px dashed var(--border-2); }
        .preview-box {
            width:220px; height:220px; border-radius:12px; background:#fff; border:1px solid var(--border-2);
            display:flex; align-items:center; justify-content:center; overflow:hidden; box-shadow: 0 2px 10px rgba(0,0,0,.04);
        }
        .preview-box img { width:100%; height:100%; object-fit:contain; display:block; }
        .preview-placeholder { color: var(--ink-3); font-size:12.5px; text-align:center; padding: 0 16px; }

        .btn-row { display:flex; gap:10px; width:100%; }
        .btn {
            flex:1; display:flex; align-items:center; justify-content:center; gap:8px;
            padding:12px 18px; border-radius:10px; font-size:13.5px; font-weight:700;
            cursor:pointer; border:none; transition: transform var(--t), box-shadow var(--t), opacity var(--t);
        }
        .btn:disabled { opacity:.45; cursor:not-allowed; }
        .btn-primary { background: linear-gradient(135deg, var(--accent), var(--accent-2)); color:#fff; box-shadow: 0 6px 16px rgba(91,78,240,.25); }
        .btn-primary:hover:not(:disabled) { transform: translateY(-1px); }
        .btn-secondary { background: var(--bg-3); color: var(--ink-2); }
        .btn-secondary:hover:not(:disabled) { background: var(--border-2); }

        .status { font-size:12px; margin-top:4px; min-height:16px; }
        .status.err { color: var(--red); }
        .status.ok { color: var(--green); }
    </style>
</head>

<body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>
    <?php include '../elements/preview-model.php'; ?>

    <main id="mainContent" class="pt-16 pl-64 transition-all duration-300">
        <div class="p-3 md:p-6">
            <div class="page">

                <div class="header">
                    <div class="logo"><i class="fa-solid fa-qrcode"></i></div>
                    <div>
                        <div class="brand-name">QR Code Generator</div>
                        <div class="brand-sub">যেকোনো লিংক/টেক্সট থেকে QR কোড — 1:1 রেশিওতে PNG ডাউনলোড</div>
                    </div>
                </div>

                <div class="card">
                    <div class="field">
                        <label for="qrInput">লিংক বা টেক্সট</label>
                        <input type="text" id="qrInput" placeholder="https://example.com অথবা যেকোনো টেক্সট" autocomplete="off">
                    </div>

                    <div class="field">
                        <label for="qrSize">সাইজ (পিক্সেল, 1:1)</label>
                        <div class="size-row">
                            <input type="range" id="qrSize" min="500" max="2000" step="10" value="500">
                            <span class="size-val" id="qrSizeVal">500 × 500 px</span>
                        </div>
                        <div class="hint">মিনিমাম 500×500 px — সবসময় স্কয়ার (1:1) থাকবে</div>
                    </div>

                    <div class="preview-wrap">
                        <div class="preview-box" id="previewBox">
                            <div class="preview-placeholder">লিংক দিলে এখানে QR কোড প্রিভিউ দেখাবে</div>
                        </div>

                        <div class="btn-row">
                            <button type="button" class="btn btn-secondary" id="copyBtn" disabled>
                                <i class="fa-regular fa-copy"></i> Copy Image
                            </button>
                            <button type="button" class="btn btn-primary" id="downloadBtn" disabled>
                                <i class="fa-solid fa-download"></i> Download PNG
                            </button>
                        </div>
                        <div class="status" id="statusMsg"></div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    (function () {
        const qrInput     = document.getElementById('qrInput');
        const qrSize      = document.getElementById('qrSize');
        const qrSizeVal   = document.getElementById('qrSizeVal');
        const previewBox  = document.getElementById('previewBox');
        const downloadBtn = document.getElementById('downloadBtn');
        const copyBtn     = document.getElementById('copyBtn');
        const statusMsg   = document.getElementById('statusMsg');

        let debounceTimer = null;
        let currentUrl    = '';

        function setStatus(msg, type) {
            statusMsg.textContent = msg || '';
            statusMsg.className = 'status' + (type ? ' ' + type : '');
        }

        function buildQrUrl(size) {
            const data = qrInput.value.trim();
            if (!data) return '';
            // ecc=M is enough here (no logo overlay on this generic tool); margin small but present.
            return 'https://api.qrserver.com/v1/create-qr-code/?size=' + size + 'x' + size +
                   '&margin=10&ecc=M&data=' + encodeURIComponent(data);
        }

        function renderPreview() {
            const size = parseInt(qrSize.value, 10);
            qrSizeVal.textContent = size + ' × ' + size + ' px';

            const data = qrInput.value.trim();
            if (!data) {
                previewBox.innerHTML = '<div class="preview-placeholder">লিংক দিলে এখানে QR কোড প্রিভিউ দেখাবে</div>';
                downloadBtn.disabled = true;
                copyBtn.disabled = true;
                currentUrl = '';
                setStatus('', '');
                return;
            }

            // Preview box stays small (220x220) regardless of actual download size.
            currentUrl = buildQrUrl(size);
            const previewImgUrl = buildQrUrl(300);

            setStatus('লোড হচ্ছে…', '');
            const img = new Image();
            img.onload = function () {
                previewBox.innerHTML = '';
                previewBox.appendChild(img);
                downloadBtn.disabled = false;
                copyBtn.disabled = false;
                setStatus('প্রস্তুত — ' + size + '×' + size + ' px এ ডাউনলোড করা যাবে', 'ok');
            };
            img.onerror = function () {
                previewBox.innerHTML = '<div class="preview-placeholder">QR কোড লোড করা যায়নি। আবার চেষ্টা করুন।</div>';
                downloadBtn.disabled = true;
                copyBtn.disabled = true;
                setStatus('লোড ব্যর্থ হয়েছে', 'err');
            };
            img.alt = 'QR Preview';
            img.src = previewImgUrl;
        }

        function debouncedRender() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(renderPreview, 350);
        }

        qrInput.addEventListener('input', debouncedRender);
        qrSize.addEventListener('input', function () {
            qrSizeVal.textContent = qrSize.value + ' × ' + qrSize.value + ' px';
            if (qrInput.value.trim()) debouncedRender();
        });

        downloadBtn.addEventListener('click', async function () {
            if (!currentUrl) return;
            downloadBtn.disabled = true;
            setStatus('ডাউনলোডের জন্য প্রস্তুত হচ্ছে…', '');
            try {
                const resp = await fetch(currentUrl);
                if (!resp.ok) throw new Error('fetch failed');
                const blob = await resp.blob();
                const blobUrl = URL.createObjectURL(blob);
                const a = document.createElement('a');
                const size = qrSize.value;
                a.href = blobUrl;
                a.download = 'qr-code-' + size + 'x' + size + '.png';
                document.body.appendChild(a);
                a.click();
                a.remove();
                URL.revokeObjectURL(blobUrl);
                setStatus('ডাউনলোড সম্পন্ন', 'ok');
            } catch (e) {
                setStatus('ডাউনলোড ব্যর্থ হয়েছে, আবার চেষ্টা করুন', 'err');
            } finally {
                downloadBtn.disabled = false;
            }
        });

        copyBtn.addEventListener('click', async function () {
            if (!currentUrl) return;
            try {
                const resp = await fetch(currentUrl);
                const blob = await resp.blob();
                await navigator.clipboard.write([
                    new ClipboardItem({ [blob.type]: blob })
                ]);
                setStatus('ছবি ক্লিপবোর্ডে কপি হয়েছে', 'ok');
            } catch (e) {
                setStatus('কপি করা যায়নি (ব্রাউজার সাপোর্ট করে না)', 'err');
            }
        });
    })();
    </script>
</body>
</html>
