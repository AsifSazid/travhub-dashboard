<?php
// path: pages/investors-dashboard.php
include_once('./authenticate.php');
$ip_port = @file_get_contents('../ippath.txt');
$basePrice = @file_get_contents('../base-price.txt');
$cleanBasePrice = str_replace(',', '', $basePrice);
if (empty($ip_port)) {
    $ip_port = "http://103.104.219.3:898";
}
$base_ip_path = trim($ip_port, "/");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>TravHub — Investor Accounting System</title>

  <!-- Google Fonts -->
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <!-- TailwindCSS CDN -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

  <!-- Tailwind Config -->
  <style>
    /* ── Investor Profile SPA tabs ── */
    .ip-tab { padding:8px 16px; border-radius:10px; font-size:13px; font-weight:500; color:rgba(26,32,57,0.55); cursor:pointer; border:none; background:transparent; transition:all 0.2s; }
    .ip-tab.active { background:white; color:#1A2039; font-weight:600; box-shadow:0 1px 3px rgba(0,0,0,0.08); }
    /* ── Wizard step dots ── */
    .wiz-step-dot { width:8px; height:8px; border-radius:50%; background:#e8eaf0; transition:background 0.2s; }
    .wiz-step-dot.active { background:#50BC81; }
    /* ── Product parent tabs ── */
    .prod-parent-tab.selected { background:#50BC81 !important; color:white !important; border-color:#50BC81 !important; }
  </style>

  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Poppins', 'system-ui', 'sans-serif']
          },
          colors: {
            navy: {
              DEFAULT: '#1A2039',
              light: '#232d4e',
              lighter: '#2d3a5e',
            },
            brand: {
              DEFAULT: '#50BC81',
              dark: '#3da066',
              pale: 'rgba(80,188,129,0.12)',
            }
          }
        }
      }
    }
  </script>

  <!-- Custom CSS — শুধু যেটুকু Tailwind দিয়ে সম্ভব না -->
    <link rel="stylesheet" href="../assets/css/investors-dashboard.css" >
</head>

<body class="bg-[#F4F4F4] font-sans text-navy flex min-h-screen">

<!-- Side overlay -->
<div id="sideOverlay" onclick="closeSidebar()"></div>

<!-- ════════ SIDEBAR ════════ -->
<aside id="sidebar" class="w-64 bg-navy flex flex-col flex-shrink-0 min-h-screen sticky top-0">

  <!-- Logo -->
  <div class="px-5 py-[22px] border-b border-white/[0.07]">
    <div class="flex items-center gap-3">
      <div class="w-9 h-9 rounded-[10px] bg-brand flex items-center justify-center flex-shrink-0">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
      </div>
      <div>
        <div class="text-white font-bold text-base leading-tight">TravHub</div>
        <div class="text-white/35 text-[10px] font-medium tracking-wide">Investor Portal</div>
      </div>
    </div>
  </div>

  <!-- Nav -->
  <nav class="flex-1 px-3 py-4 overflow-y-auto">
    <div class="text-[10px] font-semibold tracking-widest uppercase text-white/25 px-3 pt-2 pb-1.5">Main</div>

    <?php
    $navItems = [
      ['id'=>'dashboard',  'label'=>'Dashboard',         'icon'=>'<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>'],
      ['id'=>'settings',   'label'=>'Investor Settings', 'icon'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
      ['id'=>'profiles',   'label'=>'Investor Profiles', 'icon'=>'<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>'],
    ];
    foreach ($navItems as $n): ?>
    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5 <?= $n['id']==='dashboard'?'active':'' ?>"
         onclick="nav('<?= $n['id'] ?>')" data-page="<?= $n['id'] ?>">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <?= $n['icon'] ?>
      </svg>
      <?= $n['label'] ?>
    </div>
    <?php endforeach; ?>

    <div class="text-[10px] font-semibold tracking-widest uppercase text-white/25 px-3 pt-5 pb-1.5">Finance</div>

    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5"
         onclick="nav('profitloss')" data-page="profitloss">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>
      </svg>
      Profit / Loss
    </div>

    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5"
         onclick="nav('dividend')" data-page="dividend">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
      </svg>
      Dividend
    </div>

    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5"
         onclick="nav('services')" data-page="services">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>
      </svg>
      Inv. Products
    </div>

    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5"
         onclick="nav('returns')" data-page="returns">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>
      </svg>
      Inv. Returns
    </div>
  </nav>

  <!-- Bottom user strip -->
  <div class="border-t border-[#334155] p-4">
    <div class="flex items-center justify-between">
      <div class="flex items-center min-w-0 gap-2.5">
        <div class="w-[34px] h-[34px] rounded-[10px] bg-brand flex items-center justify-center text-[13px] font-bold text-navy flex-shrink-0"><?php echo $initialName ?></div>
        <div class="overflow-hidden">
          <p class="text-white font-medium truncate"><?php echo $_SESSION['user_name'] ?></p>
          <p class="text-[#9ca3af] text-xs truncate">Managing Investor</p>
        </div>
      </div>
      <a href="../auth/logout.php" class="flex items-center justify-center w-9 h-9 rounded-lg hover:bg-white/[0.08] transition-colors flex-shrink-0" title="Logout">
        <i class="fa-solid fa-arrow-right-from-bracket text-white/60 text-sm"></i>
      </a>
    </div>
  </div>
</aside>

<!-- ════════ MAIN ════════ -->
<div class="flex-1 flex flex-col min-h-screen overflow-hidden">

  <!-- Topbar -->
  <header class="bg-white border-b border-[#e8eaf0] px-5 py-[13px] flex items-center justify-between sticky top-0 z-50">
    <div class="flex items-center gap-3">
      <button onclick="openSidebar()" id="burger" class="hidden bg-transparent border-none cursor-pointer p-1 rounded-lg hover:bg-[#f4f4f4] transition-colors">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1A2039" stroke-width="2" stroke-linecap="round">
          <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <div>
        <div id="pgTitle" class="text-[20px] font-bold text-navy leading-tight">Investor's Dashboard</div>
        <div id="pgSub" class="text-xs text-navy/45 font-normal">Overview of all investor accounts</div>
      </div>
    </div>
    <div class="flex items-center gap-2">
      <div class="hidden sm:flex items-center gap-2 bg-[#F4F4F4] border border-[#e8eaf0] rounded-[10px] px-3 py-2">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="rgba(26,32,57,0.4)" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input id="global-search" class="bg-transparent border-none outline-none font-sans text-[13px] text-navy w-28" placeholder="Search..." oninput="globalSearch(this.value)" />
      </div>
      <div class="w-9 h-9 rounded-[10px] bg-navy flex items-center justify-center text-xs font-bold text-brand"><?php echo $initialName ?></div>
    </div>
  </header>

  <!-- Pages container -->
  <main class="flex-1 overflow-y-auto p-5 lg:p-6">

    <!-- ══ DASHBOARD ══ -->
    <div id="page-dashboard" class="page active">

      <!-- KPI cards -->
      <div class="grid grid-cols-2 lg:grid-cols-3 gap-4 mb-5">

        <div class="bg-navy rounded-2xl p-5 shadow-sm col-span-2 lg:col-span-1">
          <div class="text-white/55 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Investment</div>
          <div id="d-tot-inv" class="text-white text-[22px] font-bold mb-0.5">—</div>
          <div class="text-white/40 text-xs">All investors combined</div>
        </div>

        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Investors</div>
          <div id="d-tot-dir" class="text-[22px] font-bold text-navy mb-0.5">—</div>
          <div class="text-navy/40 text-xs">Active investors</div>
        </div>

        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Top Investor</div>
          <div id="d-top-name" class="text-[18px] font-bold text-navy mb-0.5 truncate">—</div>
          <div id="d-top-amt" class="text-[13px] font-semibold text-brand">—</div>
        </div>
      </div>

      <!-- Mid row -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Ownership snapshot -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="text-[15px] font-bold text-navy">Investor Snapshot</div>
            <button onclick="nav('profiles')" class="text-[11.5px] font-semibold text-navy border border-[#d4d7e3] rounded-lg px-3 py-1.5 hover:border-navy transition-colors bg-transparent cursor-pointer">View All →</button>
          </div>
          <div id="d-snap"></div>
        </div>

        <!-- Recent Activity -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[15px] font-bold text-navy mb-4">Recent Transactions</div>
          <div id="d-act"></div>
        </div>
      </div>
    </div>

    <!-- ══ SETTINGS ══ -->
    <div id="page-settings" class="page">
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
          <div>
            <div class="text-[16px] font-bold text-navy">Investors</div>
            <div id="s-summary" class="text-[12px] font-medium text-navy/45 mt-0.5"></div>
          </div>
          <button onclick="openWizard('add')" class="flex items-center gap-2 bg-brand text-white rounded-[10px] font-semibold text-[13px] px-4 py-2.5 border-none cursor-pointer hover:opacity-90 transition-colors">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add Investor
          </button>
        </div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="th-left">Name</th>
                <th class="th-right">Investment (BDT)</th>
                <th class="th-center">Status</th>
                <th class="th-center">Actions</th>
              </tr>
            </thead>
            <tbody id="s-tbody">
              <tr><td colspan="4" class="text-center py-10 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ PROFILES ══ -->
    <div id="page-profiles" class="page">
      <div class="grid grid-cols-2 gap-4 mb-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Total Investment</div>
          <div id="p-inv" class="text-2xl font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Investors</div>
          <div id="p-cnt" class="text-2xl font-bold text-navy">—</div>
        </div>
      </div>
      <div id="prof-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <div class="section-loader col-span-4"><div class="spin"></div></div>
      </div>
    </div>

    <!-- ══ PROFIT / LOSS ══ -->
    <div id="page-profitloss" class="page">

      <!-- Add P&L Entry -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 mb-5">
        <div class="text-[16px] font-bold text-navy mb-4">Record Profit / Loss</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
          <div>
            <label class="inp-label">Type</label>
            <select id="pl-type" class="inp">
              <option value="profit">Profit</option>
              <option value="loss">Loss</option>
            </select>
          </div>
          <div>
            <label class="inp-label">Amount (BDT)</label>
            <input type="number" id="pl-amount" class="inp" placeholder="e.g. 50000" min="1" />
          </div>
          <div>
            <label class="inp-label">Date</label>
            <input type="date" id="pl-date" class="inp" />
          </div>
          <div>
            <label class="inp-label">Note</label>
            <input type="text" id="pl-note" class="inp" placeholder="Optional note" />
          </div>
        </div>
        <button onclick="savePL()" class="mt-4 bg-brand text-white rounded-[10px] font-semibold text-[13px] px-6 py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors">Add Entry</button>
      </div>

      <!-- KPI row -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Total Profit</div>
          <div id="pl-tp" class="text-xl font-bold text-[#16a34a]">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Total Loss</div>
          <div id="pl-tl" class="text-xl font-bold text-red-500">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Net</div>
          <div id="pl-net" class="text-xl font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Entries</div>
          <div id="pl-cnt" class="text-xl font-bold text-navy">—</div>
        </div>
      </div>

      <!-- Chart -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 mb-5">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
          <div id="pl-chart-label" class="text-[16px] font-bold text-navy">Monthly Overview</div>
          <div class="flex items-center gap-2">
            <?php foreach(['daily','weekly','monthly','yearly'] as $p): ?>
            <button onclick="loadPL('<?=$p?>')" data-period="<?=$p?>" class="pl-period-btn text-[11.5px] font-semibold px-3 py-1 rounded-lg border border-[#e8eaf0] text-navy/55 hover:border-brand hover:text-brand transition-colors bg-transparent cursor-pointer <?=$p==='monthly'?'border-brand text-brand':''?>">
              <?=ucfirst($p)?>
            </button>
            <?php endforeach; ?>
          </div>
        </div>
        <canvas id="plChart" height="200"></canvas>
      </div>

      <!-- Records table -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#f0f2f7] text-[16px] font-bold text-navy">Transaction Records</div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="th-left">Date</th>
                <th class="th-right">Amount (BDT)</th>
                <th class="th-center">Type</th>
                <th class="th-left">Note</th>
              </tr>
            </thead>
            <tbody id="pl-tbody">
              <tr><td colspan="4" class="text-center py-8 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ INVESTMENT PRODUCTS ══ -->
    <div id="page-services" class="page">
      <!-- Parent category tabs -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-2 mb-5 flex items-center gap-1 flex-wrap" id="prod-parent-tabs">
        <div class="text-[12px] text-navy/35 px-2">Loading…</div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-[360px_1fr] gap-5">
        <!-- Add sub-product form -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 h-fit">
          <div class="text-[15px] font-bold text-navy mb-1">Add Sub-Product</div>
          <div id="prod-parent-hint" class="text-[11.5px] text-navy/45 mb-4">Select a category above first</div>
          <input type="hidden" id="prod-edit-sys-id" />
          <div class="flex flex-col gap-3">
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Product Name *</label>
              <input id="prod-name" type="text" placeholder="e.g. Economy Flight, Deluxe Hotel…"
                class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Status</label>
              <select id="prod-status" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </select>
            </div>
            <div id="prod-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2" style="display:none"></div>
            <div class="flex gap-2">
              <button onclick="ProductsModule.save()" class="flex-1 bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:opacity-90 transition-colors">Save Product</button>
              <button id="prod-cancel-btn" onclick="ProductsModule.resetForm()" style="display:none"
                class="px-4 bg-[#F4F4F4] text-navy border border-[#e8eaf0] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
            </div>
          </div>
        </div>

        <!-- Sub-products list -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden h-fit">
          <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
            <div class="text-[15px] font-bold text-navy" id="prod-list-title">Sub-Products</div>
            <div id="prod-count" class="text-[12px] font-semibold bg-brand/10 text-brand px-2.5 py-0.5 rounded-full">0 products</div>
          </div>
          <div class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th class="th-left">Name</th>
                  <th class="th-center">Type</th>
                  <th class="th-center">Status</th>
                  <th class="th-center">Actions</th>
                </tr>
              </thead>
              <tbody id="prod-tbody">
                <tr><td colspan="4" class="text-center py-10 text-navy/35">Select a category above</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ INVESTOR PROFILE (SPA sub-page) ══ -->
    <div id="page-investor-profile" class="page">
      <!-- Back bar -->
      <div class="flex items-center gap-3 mb-5">
        <button onclick="nav('profiles')" class="flex items-center gap-2 text-[13px] font-semibold text-navy/55 hover:text-navy transition-colors bg-transparent border-none cursor-pointer p-0">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="15 18 9 12 15 6"/></svg>
          Back to Investors
        </button>
      </div>

      <!-- Profile header card -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 mb-5 flex items-center gap-5" id="ip-header">
        <div class="w-14 h-14 rounded-2xl bg-brand/10 flex items-center justify-center flex-shrink-0">
          <span id="ip-avatar" class="text-[22px] font-bold text-brand">?</span>
        </div>
        <div class="flex-1 min-w-0">
          <div id="ip-name" class="text-[18px] font-bold text-navy mb-0.5">—</div>
          <div class="flex items-center gap-4 flex-wrap">
            <span id="ip-email" class="text-[12.5px] text-navy/55">—</span>
            <span id="ip-phone" class="text-[12.5px] text-navy/55">—</span>
            <span id="ip-status-badge" class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-700">—</span>
          </div>
        </div>
        <button onclick="openWizard('edit', ProfileSPAModule.currentSysId)" class="flex items-center gap-2 border border-[#e8eaf0] text-navy rounded-[10px] font-semibold text-[12px] px-3 py-2 cursor-pointer hover:border-navy transition-colors bg-transparent flex-shrink-0">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          Edit
        </button>
      </div>

      <!-- Investment info strip -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-4">
          <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide mb-1">Agreed Rate</div>
          <div id="ip-rate" class="text-[18px] font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-4">
          <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide mb-1">Return Type</div>
          <div id="ip-return-type" class="text-[18px] font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-4">
          <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide mb-1">Tenure</div>
          <div id="ip-tenure" class="text-[18px] font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-4">
          <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide mb-1">Product Scope</div>
          <div id="ip-scope" class="text-[13px] font-semibold text-navy leading-tight">—</div>
        </div>
      </div>

      <!-- Tabs -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="flex items-center gap-1 p-2 border-b border-[#f0f2f7] bg-[#f8f9fb]">
          <button class="ip-tab active" data-tab="ip-tab-profile" onclick="ProfileSPAModule.switchTab('ip-tab-profile', this)">Profile</button>
          <button class="ip-tab" data-tab="ip-tab-transactions" onclick="ProfileSPAModule.switchTab('ip-tab-transactions', this)">Transactions</button>
          <button class="ip-tab" data-tab="ip-tab-dividends" onclick="ProfileSPAModule.switchTab('ip-tab-dividends', this)">Dividends</button>
          <button class="ip-tab" data-tab="ip-tab-returns" onclick="ProfileSPAModule.switchTab('ip-tab-returns', this)">Returns</button>
        </div>

        <!-- Tab: Profile -->
        <div id="ip-tab-profile" class="p-6">
          <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div>
              <div class="text-[13px] font-bold text-navy mb-3">Address</div>
              <div id="ip-address" class="text-[13px] text-navy/70 leading-relaxed">—</div>
            </div>
            <div>
              <div class="text-[13px] font-bold text-navy mb-3">Nominees</div>
              <div id="ip-nominees" class="text-[13px] text-navy/70">—</div>
            </div>
          </div>
          <div class="mt-5 pt-5 border-t border-[#f0f2f7]">
            <div class="text-[13px] font-bold text-navy mb-2">Notes</div>
            <div id="ip-notes" class="text-[13px] text-navy/70">—</div>
          </div>
        </div>

        <!-- Tab: Transactions -->
        <div id="ip-tab-transactions" class="hidden">
          <div class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th class="th-left">Date</th>
                  <th class="th-left">Description</th>
                  <th class="th-right">Amount (BDT)</th>
                  <th class="th-center">Type</th>
                </tr>
              </thead>
              <tbody id="ip-txn-tbody">
                <tr><td colspan="4" class="text-center py-10 text-navy/35">No transactions yet</td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Tab: Dividends -->
        <div id="ip-tab-dividends" class="hidden">
          <div class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th class="th-left">Period</th>
                  <th class="th-right">Net Profit (BDT)</th>
                  <th class="th-right">Rate</th>
                  <th class="th-right">Dividend (BDT)</th>
                  <th class="th-center">Status</th>
                </tr>
              </thead>
              <tbody id="ip-div-tbody">
                <tr><td colspan="5" class="text-center py-10 text-navy/35">No dividend records yet</td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Tab: Returns -->
        <div id="ip-tab-returns" class="hidden p-6">
          <div class="text-center py-10 text-navy/35">Returns summary coming soon</div>
        </div>
      </div>
    </div>

    <!-- ══ INVESTOR DEALS ══ -->
    <div id="page-deals" class="page">
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-navy rounded-2xl p-5 shadow-sm">
          <div class="text-white/50 text-[11px] font-semibold mb-1 uppercase tracking-wide">Active Deals</div>
          <div id="deal-active-count" class="text-white text-[22px] font-bold mb-0.5">—</div>
          <div class="text-white/35 text-xs">Currently running</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Invested</div>
          <div id="deal-total-inv" class="text-[22px] font-bold text-navy mb-0.5">—</div>
          <div class="text-navy/40 text-xs">Across all deals</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Returned</div>
          <div id="deal-total-ret" class="text-[22px] font-bold text-brand mb-0.5">—</div>
          <div class="text-navy/40 text-xs">All-time disbursed</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Investors</div>
          <div id="deal-investor-count" class="text-[22px] font-bold text-navy mb-0.5">—</div>
          <div class="text-navy/40 text-xs">With active deals</div>
        </div>
      </div>
      <div class="grid grid-cols-1 lg:grid-cols-[380px_1fr] gap-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 h-fit">
          <div class="flex items-center gap-3 mb-5">
            <div class="w-10 h-10 rounded-[12px] bg-brand/10 flex items-center justify-center flex-shrink-0">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3da066" stroke-width="2" stroke-linecap="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            </div>
            <div>
              <div class="text-[15px] font-bold text-navy">Record a Deal</div>
              <div class="text-[11.5px] text-navy/45">Link an investor to a service with an amount</div>
            </div>
          </div>
          <div class="flex flex-col gap-3">
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Investor</label>
              <select id="deal-investor" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
                <option value="">Select investor…</option>
              </select>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Investment Model</label>
              <select id="deal-service" onchange="onDealServiceChange()" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
                <option value="">Select service…</option>
              </select>
            </div>
            <div id="deal-svc-info" class="hidden bg-brand/5 border border-brand/15 rounded-xl px-3 py-2.5 text-[12px] text-navy/70">
              <span id="deal-svc-info-text"></span>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Investment Amount (BDT)</label>
              <input id="deal-amount" type="number" min="1" step="any" placeholder="Principal amount"
                class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Start Date</label>
                <input id="deal-start" type="date" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
              </div>
              <div>
                <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">End Date (optional)</label>
                <input id="deal-end" type="date" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
              </div>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Custom Rate Override (optional %)</label>
              <div class="relative">
                <input id="deal-custom-rate" type="number" min="0" step="0.01" placeholder="Leave blank to use service default"
                  class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 pr-8 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[12px] text-navy/40 font-semibold">%</span>
              </div>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Note (optional)</label>
              <input id="deal-note" type="text" placeholder="Reference or remarks…"
                class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
            </div>
            <div id="deal-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2" style="display:none"></div>
            <button onclick="createDeal()" class="w-full bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:opacity-90 transition-colors mt-1">Record Deal</button>
          </div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden h-fit">
          <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
            <div class="text-[15px] font-bold text-navy">All Deals</div>
            <select id="deal-filter-status" onchange="loadDeals()" class="text-[12px] font-medium border border-[#e8eaf0] rounded-lg px-3 py-1.5 text-navy/70 bg-white outline-none hover:border-brand transition-colors">
              <option value="">All Status</option>
              <option value="active">Active</option>
              <option value="matured">Matured</option>
              <option value="closed">Closed</option>
            </select>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-[12.5px]">
              <thead>
                <tr class="border-b border-[#f0f2f7] bg-[#fafafa]">
                  <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Investor</th>
                  <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Service</th>
                  <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Amount</th>
                  <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Rate</th>
                  <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Period</th>
                  <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Status</th>
                  <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Total Returned</th>
                </tr>
              </thead>
              <tbody id="deal-tbody">
                <tr><td colspan="7" class="text-center py-10 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ INVESTOR RETURNS ══ -->
    <div id="page-returns" class="page">
      <div class="bg-navy rounded-2xl p-6 mb-5 shadow-sm">
        <div class="text-white/50 text-[12px] font-semibold uppercase tracking-wide mb-4">Company P&amp;L Snapshot — Current Period</div>
        <div class="grid grid-cols-3 gap-4">
          <div class="bg-white/[0.07] rounded-xl p-4">
            <div class="text-white/50 text-[11px] mb-1 uppercase tracking-wide">Gross Profit</div>
            <div id="ret-gross" class="text-white text-[18px] font-bold">—</div>
            <div class="text-white/35 text-[10.5px] mt-0.5">Revenue − COGS</div>
          </div>
          <div class="bg-white/[0.07] rounded-xl p-4">
            <div class="text-white/50 text-[11px] mb-1 uppercase tracking-wide">Operating Profit</div>
            <div id="ret-operating" class="text-white text-[18px] font-bold">—</div>
            <div class="text-white/35 text-[10.5px] mt-0.5">Gross − OpEx</div>
          </div>
          <div class="bg-brand/20 rounded-xl p-4 border border-brand/20">
            <div class="text-brand text-[11px] font-semibold mb-1 uppercase tracking-wide">Available for Returns</div>
            <div id="ret-available" class="text-white text-[18px] font-bold">—</div>
            <div class="text-white/35 text-[10.5px] mt-0.5">Operating × distributable %</div>
          </div>
        </div>
      </div>
      <div class="grid grid-cols-1 lg:grid-cols-[420px_1fr] gap-5 mb-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 h-fit">
          <div class="flex items-center gap-3 mb-5">
            <div class="w-10 h-10 rounded-[12px] bg-brand/10 flex items-center justify-center flex-shrink-0">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3da066" stroke-width="2" stroke-linecap="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
            </div>
            <div>
              <div class="text-[15px] font-bold text-navy">Calculate &amp; Disburse Returns</div>
              <div class="text-[11.5px] text-navy/45">Preview returns before disbursing</div>
            </div>
          </div>
          <div class="mb-4">
            <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Period</label>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <input id="ret-period-start" type="date" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
                <div class="text-[10.5px] text-navy/35 mt-0.5">From</div>
              </div>
              <div>
                <input id="ret-period-end" type="date" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
                <div class="text-[10.5px] text-navy/35 mt-0.5">To</div>
              </div>
            </div>
          </div>
          <div class="mb-4">
            <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Investor (blank = all active deals)</label>
            <select id="ret-investor-filter" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
              <option value="">All investors with active deals</option>
            </select>
          </div>
          <div class="mb-4">
            <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Filter by Service (optional)</label>
            <select id="ret-svc-filter" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
              <option value="">All services</option>
            </select>
          </div>
          <div class="mb-4">
            <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Note (optional)</label>
            <input id="ret-note" type="text" placeholder="Batch description…"
              class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
          </div>
          <div id="ret-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3" style="display:none"></div>
          <div class="flex gap-2 mb-4">
            <button onclick="calculateReturns()" class="flex-1 border border-brand text-brand rounded-[10px] font-semibold text-[13px] py-2.5 bg-transparent cursor-pointer hover:bg-brand hover:text-white transition-colors">Calculate</button>
            <button onclick="disburseReturns()" id="ret-disburse-btn" disabled
              class="flex-1 bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-not-allowed opacity-50 transition-colors">Disburse</button>
          </div>
          <div id="ret-preview" class="hidden bg-[#F4F4F4] rounded-xl p-4">
            <div class="text-[12.5px] font-bold text-navy mb-3">Returns Preview</div>
            <div id="ret-preview-rows" class="flex flex-col gap-2 max-h-64 overflow-y-auto pr-1"></div>
            <div class="border-t border-[#e8eaf0] mt-3 pt-2 flex items-center justify-between">
              <span class="text-[12px] font-semibold text-navy/55">Total Payout</span>
              <span id="ret-preview-total" class="text-[15px] font-bold text-brand"></span>
            </div>
            <div class="mt-2 text-[11px] text-navy/40">Review above, then click Disburse to record.</div>
          </div>
        </div>
        <div class="flex flex-col gap-4">
          <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
            <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Disbursed (All Time)</div>
            <div id="ret-kpi-total" class="text-[24px] font-bold text-brand mb-0.5">—</div>
            <div class="text-navy/40 text-xs">All investor return disbursements</div>
          </div>
          <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
            <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">This Month</div>
            <div id="ret-kpi-month" class="text-[24px] font-bold text-navy mb-0.5">—</div>
            <div class="text-navy/40 text-xs">Returns disbursed in current month</div>
          </div>
          <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
            <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Disbursements</div>
            <div id="ret-kpi-count" class="text-[24px] font-bold text-navy mb-0.5">—</div>
            <div class="text-navy/40 text-xs">Total return transactions</div>
          </div>
          <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm flex-1">
            <div class="text-[13px] font-bold text-navy mb-3">By Investor (All Time)</div>
            <div id="ret-breakdown" class="flex flex-col gap-2"></div>
          </div>
        </div>
      </div>
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
          <div class="text-[15px] font-bold text-navy">Return History</div>
          <select id="ret-hist-investor" onchange="loadReturnHistory()" class="text-[12px] font-medium border border-[#e8eaf0] rounded-lg px-3 py-1.5 text-navy/70 bg-white outline-none hover:border-brand transition-colors">
            <option value="">All Investors</option>
          </select>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr class="border-b border-[#f0f2f7] bg-[#fafafa]">
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Date</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Investor</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Service</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Principal</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Rate</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Return Paid</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Period</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Note</th>
              </tr>
            </thead>
            <tbody id="ret-hist-tbody">
              <tr><td colspan="8" class="text-center py-10 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ DIVIDEND ══ -->
    <div id="page-dividend" class="page">

      <!-- Snapshot selector + calculate -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 mb-5">
        <div class="text-[16px] font-bold text-navy mb-1">Dividend Calculator</div>
        <div class="text-[11.5px] text-navy/45 mb-4">Independent Contract Model: each investor's dividend = agreed_rate% × net profit from selected snapshot</div>
        <div class="flex flex-wrap gap-3 items-end">
          <div class="flex-1 min-w-[260px]">
            <label class="inp-label">P&amp;L Snapshot (Investor View)</label>
            <select id="div-snapshot" class="inp" onchange="calcDiv()">
              <option value="">— Select period —</option>
            </select>
          </div>
          <div class="flex-1 min-w-[220px]">
            <label class="inp-label">Note (optional)</label>
            <input type="text" id="div-note" class="inp" placeholder="e.g. Q1 2025 dividend" />
          </div>
          <button onclick="disburseDiv()" id="div-disburse-btn" disabled
            class="bg-brand text-white rounded-[10px] font-semibold text-[13px] px-5 py-2.5 border-none cursor-not-allowed opacity-50 transition-colors flex items-center gap-2">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg>
            Disburse &amp; Save
          </button>
        </div>
        <!-- Snapshot net profit display -->
        <div id="div-snapshot-info" class="hidden mt-3 bg-[#f0faf4] border border-brand/20 rounded-xl px-4 py-3 flex items-center gap-4">
          <div>
            <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide">Snapshot Net Profit</div>
            <div id="div-snap-net" class="text-[18px] font-bold text-[#16a34a]">—</div>
          </div>
          <div class="w-px h-10 bg-[#e8eaf0]"></div>
          <div>
            <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide">Period</div>
            <div id="div-snap-period" class="text-[14px] font-semibold text-navy">—</div>
          </div>
          <div class="w-px h-10 bg-[#e8eaf0]"></div>
          <div>
            <div class="text-[10.5px] font-semibold text-navy/40 uppercase tracking-wide">Total Dividends</div>
            <div id="div-total-preview" class="text-[18px] font-bold text-brand">—</div>
          </div>
        </div>
      </div>

      <!-- Per-investor breakdown -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden mb-5">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
          <div class="text-[16px] font-bold text-navy">Dividend Breakdown</div>
          <div id="div-totbadge" class="text-[12px] font-semibold text-brand"></div>
        </div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="th-left">Investor</th>
                <th class="th-right">Agreed Rate</th>
                <th class="th-right">Net Profit (BDT)</th>
                <th class="th-right">Dividend (BDT)</th>
              </tr>
            </thead>
            <tbody id="div-tbody"></tbody>
          </table>
          <div id="div-empty" class="flex flex-col items-center justify-center py-10 text-navy/35">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#d4d7e3" stroke-width="1.5" class="mb-2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            <div class="text-[13px] font-medium">Select a P&amp;L snapshot above to preview.</div>
          </div>
        </div>
      </div>

      <!-- Dividend History -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#f0f2f7] text-[16px] font-bold text-navy">Disbursement History</div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="th-left">Period</th>
                <th class="th-right">Net Profit (BDT)</th>
                <th class="th-right">Total Distributed</th>
                <th class="th-center">Investors</th>
                <th class="th-left">Note</th>
              </tr>
            </thead>
            <tbody id="div-hist-tbody">
              <tr><td colspan="5" class="text-center py-8 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </main><!-- /main -->
</div><!-- /flex-1 -->

<!-- ════════════════ MODALS ════════════════ -->

<!-- ── Add Investment ── -->
<div id="m-invest" class="modal-bg" onclick="if(event.target===this)closeModal('m-invest')">
  <div class="modal-box">
    <div class="text-[20px] font-bold text-navy mb-1">Add Investment</div>
    <div id="mi-name" class="text-[13px] text-navy/50 mb-4 font-medium"></div>
    <div class="bg-[#F4F4F4] rounded-xl p-4 mb-4">
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">Current Investment</span>
        <span id="mi-cur" class="font-semibold text-navy"></span>
      </div>
    </div>
    <div class="form-group">
      <label class="inp-label">Amount to Add (BDT)</label>
      <input type="number" id="mi-amt" class="inp" placeholder="Enter amount" min="1" oninput="prevInvest()" />
    </div>
    <div class="form-group">
      <label class="inp-label">Note</label>
      <input type="text" id="mi-note" class="inp" placeholder="e.g. Initial capital" value="Investment" />
    </div>
    <div id="mi-prev" class="bg-brand/10 border border-brand/25 rounded-xl p-4 mb-4" style="display:none">
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">New Total Investment</span>
        <span id="mi-ni" class="font-bold text-navy"></span>
      </div>
    </div>
    <div class="flex flex-col gap-2 mt-2">
      <button onclick="confirmInvest()" class="w-full bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors">Confirm Investment</button>
      <button onclick="closeModal('m-invest')" class="w-full bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
    </div>
  </div>
</div>

<!-- ── Withdraw ── -->
<div id="m-withdraw" class="modal-bg" onclick="if(event.target===this)closeModal('m-withdraw')">
  <div class="modal-box">
    <div class="text-[20px] font-bold text-navy mb-1">Withdraw Investment</div>
    <div id="mw-name" class="text-[13px] text-navy/50 mb-4 font-medium"></div>
    <div class="bg-[#F4F4F4] rounded-xl p-4 mb-4">
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">Current Investment</span>
        <span id="mw-cur" class="font-semibold text-navy"></span>
      </div>
    </div>
    <div class="form-group">
      <label class="inp-label">Amount to Withdraw (BDT)</label>
      <input type="number" id="mw-amt" class="inp" placeholder="Enter amount" min="1" oninput="prevWithdraw()" />
    </div>
    <div class="form-group">
      <label class="inp-label">Note</label>
      <input type="text" id="mw-note" class="inp" placeholder="Reason for withdrawal" value="Withdrawal" />
    </div>
    <div id="mw-prev" class="bg-red-50 border border-red-100 rounded-xl p-4 mb-3" style="display:none">
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">Remaining Investment</span>
        <span id="mw-ni" class="font-bold text-navy"></span>
      </div>
    </div>
    <div id="mw-err" class="text-red-500 text-[12.5px] font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3" style="display:none">Amount exceeds current investment.</div>
    <div class="flex flex-col gap-2 mt-2">
      <button onclick="confirmWithdraw()" class="w-full bg-red-500 text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-red-600 transition-colors">Confirm Withdraw</button>
      <button onclick="closeModal('m-withdraw')" class="w-full bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
    </div>
  </div>
</div>

<!-- ── Add/Edit Investor Wizard ── -->
<div id="m-add-investor" class="modal-bg" onclick="if(event.target===this)WizardModule.close()">
  <div class="modal-box" style="max-width:520px">
    <!-- Header -->
    <div class="flex items-center justify-between mb-5">
      <div>
        <div id="wiz-title" class="text-[18px] font-bold text-navy">Add Investor</div>
        <div id="wiz-sub" class="text-[12px] text-navy/45 mt-0.5">Step 1 of 3 — Basic Info</div>
      </div>
      <div class="flex items-center gap-1.5">
        <div class="wiz-step-dot active" id="wdot-1"></div>
        <div class="wiz-step-dot" id="wdot-2"></div>
        <div class="wiz-step-dot" id="wdot-3"></div>
        <button onclick="WizardModule.close()" class="ml-2 w-8 h-8 rounded-lg bg-[#F4F4F4] flex items-center justify-center cursor-pointer border-none hover:bg-[#e8eaf0] transition-colors">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#1A2039" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
    </div>
    <input type="hidden" id="wiz-sys-id" />

    <!-- Step 1: Basic Info -->
    <div id="wiz-step-1">
      <div class="flex flex-col gap-3">
        <div>
          <label class="inp-label">Full Name *</label>
          <input id="wiz-name" type="text" class="inp" placeholder="e.g. Arif Rahman" />
        </div>
        <div>
          <label class="inp-label">Email *</label>
          <input id="wiz-email" type="email" class="inp" placeholder="e.g. arif@example.com" />
        </div>
        <div>
          <label class="inp-label">Phone *</label>
          <input id="wiz-phone" type="text" class="inp" placeholder="e.g. 01700000000" />
        </div>
        <div>
          <label class="inp-label">Status</label>
          <select id="wiz-status" class="inp">
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
      </div>
    </div>

    <!-- Step 2: Investment Info -->
    <div id="wiz-step-2">
      <div class="flex flex-col gap-3">
        <div>
          <label class="inp-label">Agreed Rate % *</label>
          <div class="relative">
            <input id="wiz-agreed-rate" type="number" min="0" step="0.001" class="inp pr-8" placeholder="e.g. 12.5" />
            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[12px] text-navy/40 font-semibold">%</span>
          </div>
        </div>
        <div>
          <label class="inp-label">Return Type</label>
          <select id="wiz-return-type" class="inp">
            <option value="percentage_yearly">Yearly %</option>
            <option value="percentage_monthly">Monthly %</option>
            <option value="fixed">Fixed Amount</option>
          </select>
        </div>
        <div>
          <label class="inp-label">Tenure (days, 0 = open-ended)</label>
          <input id="wiz-tenure" type="number" min="0" step="1" class="inp" placeholder="e.g. 365" />
        </div>
        <div>
          <label class="inp-label">Product Scope (investment covers these products)</label>
          <div id="wiz-scope-checks" class="border border-[#e8eaf0] rounded-[10px] p-3 max-h-44 overflow-y-auto flex flex-col gap-1.5">
            <div class="text-[12px] text-navy/40">Loading products…</div>
          </div>
        </div>
        <div>
          <label class="inp-label">Notes</label>
          <textarea id="wiz-notes" rows="2" class="inp resize-none" placeholder="Investment notes or terms…"></textarea>
        </div>
      </div>
    </div>

    <!-- Step 3: Address + Nominees -->
    <div id="wiz-step-3">
      <div class="flex flex-col gap-3">
        <div class="text-[12px] font-bold text-navy/50 uppercase tracking-wide">Address</div>
        <div>
          <label class="inp-label">Address Line 1</label>
          <input id="wiz-addr1" type="text" class="inp" placeholder="House / Road" />
        </div>
        <div>
          <label class="inp-label">Address Line 2</label>
          <input id="wiz-addr2" type="text" class="inp" placeholder="Area / Sector" />
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="inp-label">City</label>
            <input id="wiz-city" type="text" class="inp" placeholder="Dhaka" />
          </div>
          <div>
            <label class="inp-label">ZIP</label>
            <input id="wiz-zip" type="text" class="inp" placeholder="1212" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="inp-label">State</label>
            <input id="wiz-state" type="text" class="inp" placeholder="Dhaka Division" />
          </div>
          <div>
            <label class="inp-label">Country</label>
            <input id="wiz-country" type="text" class="inp" placeholder="Bangladesh" />
          </div>
        </div>
        <div class="mt-1 text-[12px] font-bold text-navy/50 uppercase tracking-wide">Nominees</div>
        <div id="wiz-nominees-list" class="flex flex-col gap-2"></div>
        <button type="button" onclick="WizardModule.addNominee()" class="text-[12px] text-brand font-semibold flex items-center gap-1 bg-transparent border-none cursor-pointer p-0 self-start hover:opacity-70 transition-opacity">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Add Nominee
        </button>
      </div>
    </div>

    <!-- Error -->
    <div id="wiz-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2 mt-3" style="display:none"></div>

    <!-- Footer nav -->
    <div class="flex gap-2 mt-5">
      <button id="wiz-back-btn" onclick="WizardModule.back()" style="display:none"
        class="px-4 bg-[#F4F4F4] text-navy border border-[#e8eaf0] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">
        Back
      </button>
      <button id="wiz-next-btn" onclick="WizardModule.next()"
        class="flex-1 bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:opacity-90 transition-colors">
        Next →
      </button>
    </div>
  </div>
</div>

<!-- ── Delete confirmation ── -->
<div id="m-delete" class="modal-bg" onclick="if(event.target===this)closeModal('m-delete')">
  <div class="modal-box">
    <div class="w-12 h-12 rounded-[14px] bg-red-50 flex items-center justify-center mb-4">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
    </div>
    <div class="text-[18px] font-bold text-navy mb-2">Deactivate Investor?</div>
    <div id="del-msg" class="text-[13px] text-navy/55 mb-5"></div>
    <div class="flex flex-col gap-2">
      <button onclick="confirmDelete()" class="w-full bg-red-500 text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-red-600 transition-colors">Yes, Deactivate</button>
      <button onclick="closeModal('m-delete')" class="w-full bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
    </div>
  </div>
</div>

<!-- Dividend Details -->
<div id="m-div-details" class="modal-bg" onclick="if(event.target===this)closeModal('m-div-details')">
  <div class="modal-box">
    <div class="modal-title">Dividend Breakdown</div>
    <div id="mdd-meta" class="modal-sub"></div>
    <div class="modal-info-box" style="padding:0; overflow:hidden;">
      <table style="margin:0;">
        <thead>
          <tr>
            <th class="th-left">Investor</th>
            <th class="th-right">Amount</th>
          </tr>
        </thead>
        <tbody id="mdd-tbody">
          <tr><td colspan="2" class="td-center" style="padding:24px; color:var(--c-text-muted);">
            <div class="section-loader"><div class="spin"></div></div>
          </td></tr>
        </tbody>
      </table>
    </div>
    <div id="mdd-total" class="dis-sum-row" style="margin-top:12px; padding-top:12px; border-top:1px solid var(--c-border); border-bottom:none; padding-bottom:0; margin-bottom:0;"></div>
    <div class="modal-actions" style="margin-top:16px;">
      <button onclick="closeModal('m-div-details')" class="btn-outline btn-full">Close</button>
    </div>
  </div>
</div>

<!-- ── Toast ── -->
<div id="notif">
  <span id="notif-icon"></span>
  <span id="notif-msg"></span>
</div>

<!-- ════════════════════════════════════════
     JAVASCRIPT
════════════════════════════════════════ -->
<script>
// ── Config ───────────────────────────────────────────────────────────────────
const API = {
  investors: {
    getAll:       '../api/investors/get-all.php',
    createWizard: '../api/investors/create-wizard.php',
    delete:       '../api/investors/delete.php',
    summary:      '../api/investors/summary.php',
    details:      id => `../api/investors/details.php?id=${id}`,
  },
  tx: {
    get:      id => `../api/investor_transactions/get.php?investor_id=${id}`,
    investor: id => `../api/investor_transactions/get.php?investor_id=${id}`,
    invest:   '../api/investor_transactions/invest.php',
    withdraw: '../api/investor_transactions/withdraw.php',
  },
  pl: {
    get:       p => `../api/profit-loss/get.php?period=${p}`,
    create:    '../api/profit-loss/create.php',
    snapshots: t => `../api/profit-loss/snapshots.php?user_type=${t}`,
  },
  div: {
    disburse: '../api/dividends/disburse-investor.php',
    history:  '../api/dividends/history.php',
    details:  id => `../api/dividends/details.php?sys_id=${id}`,
    investor: id => `../api/dividends/investor.php?investor_sys_id=${id}`,
  },
  products: {
    all:  '../api/investment_products/get-all.php',
    save: '../api/investment_products/save.php',
  },
  deals: {
    store: '../api/investors/store-deal.php',
    all:   '../api/investors/all-deals.php',
  },
  returns: {
    calculate: '../api/investors/calculate-returns.php',
    disburse:  '../api/investors/disburse-return.php',
    history:   '../api/investors/all-deals.php',
  },
};

// ── State ────────────────────────────────────────────────────────────────────
const BASE_PRICE = <?php echo (int)$cleanBasePrice; ?>;
// alert(BASE_PRICE)
let S = { dirs: [], summary: {}, plChart: null };
let modalTarget = null;
const AV = ['#50BC81','#3b82f6','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#ec4899','#14b8a6'];

// ── Helpers ───────────────────────────────────────────────────────────────────
const fmt   = v => 'BDT ' + Number(v).toLocaleString('en-BD', {minimumFractionDigits:2, maximumFractionDigits:2});
const pct   = v => (Number(v)||0).toFixed(4) + '%';
const own   = inv => ((inv/BASE_PRICE)*12.5);
const avCol = i  => AV[i % AV.length];
const avLtr = n  => (n||'?')[0].toUpperCase();
const dateStr = d => new Date(d).toLocaleDateString('en-GB',{day:'2-digit',month:'short',year:'numeric'});

async function api(url, method='GET', body=null) {
  const opts = { method, headers:{ 'Content-Type':'application/json' } };
  if (body) opts.body = JSON.stringify(body);
  const res = await fetch(url, opts);
  const json = await res.json();
  if (json.status !== 'success') throw new Error(json.message || 'API error');
  return json.data;
}

// ── Navigation ───────────────────────────────────────────────────────────────
const pageTitles = {
  dashboard:        ["Investor's Dashboard",'Overview of all investor accounts'],
  settings:         ['Investor Settings','Add or manage investor accounts'],
  profiles:         ['Investor Profiles','Detailed view of each investor'],
  'investor-profile':['Investor Profile','Detailed investor profile'],
  profitloss:       ['Profit / Loss','Track financial performance over time'],
  dividend:         ['Dividend','Calculate & disburse investor dividends'],
  services:         ['Investment Products','Manage investment product categories'],
  returns:          ['Investor Returns','Calculate and disburse investor returns'],
};

function nav(page) {
    document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
    document.getElementById('page-' + page).classList.add('active');
    const navLink = document.querySelector(`.nav-link[data-page="${page}"]`);
    if (navLink) navLink.classList.add('active');
    const [title, sub] = pageTitles[page] || ['',''];
    document.getElementById('pgTitle').textContent = title;
    document.getElementById('pgSub').textContent   = sub;
    closeSidebar();
    // Load data per page
    if (page === 'dashboard')   renderDashboard();
    if (page === 'settings')    renderSettings();
    if (page === 'profiles')    renderProfiles();
    if (page === 'profitloss')  loadPL('monthly');
    if (page === 'dividend')    { loadDivSnapshots(); loadDivHistory(); }
    if (page === 'services')    loadProducts();
    if (page === 'returns')     loadReturnsPage();
}

// ── Sidebar (mobile) ─────────────────────────────────────────────────────────
function openSidebar()  { document.getElementById('sidebar').classList.add('open'); document.getElementById('sideOverlay').classList.add('open'); }
function closeSidebar() { document.getElementById('sidebar').classList.remove('open'); document.getElementById('sideOverlay').classList.remove('open'); }
window.addEventListener('resize', () => {
  if (window.innerWidth > 768) closeSidebar();
  if (window.innerWidth <= 768) document.getElementById('burger').style.display = 'block';
  else document.getElementById('burger').style.display = 'none';
});

// ── Global search (client-side) ───────────────────────────────────────────────
function globalSearch(q) {
  const lq = q.toLowerCase();
  document.querySelectorAll('#s-tbody tr[data-dir-id]').forEach(tr => {
    tr.style.display = tr.dataset.name.toLowerCase().includes(lq) ? '' : 'none';
  });
  document.querySelectorAll('#prof-grid .prof-card').forEach(c => {
    c.style.display = (c.dataset.name||'').toLowerCase().includes(lq) ? '' : 'none';
  });
}

// ── Toast ─────────────────────────────────────────────────────────────────────
let toastTimer;
function toast(msg, type='success') {
  const icons = {
    success: `<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#50BC81" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg>`,
    warn:    `<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>`,
    error:   `<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>`,
  };
  document.getElementById('notif-icon').innerHTML = icons[type] || icons.success;
  document.getElementById('notif-msg').textContent = msg;
  const el = document.getElementById('notif');
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 3500);
}

// ── Modal helpers ─────────────────────────────────────────────────────────────
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

// ═══════════════════════════════════════════════════
//  DASHBOARD
// ═══════════════════════════════════════════════════
async function renderDashboard() {
  try {
    const [sum, dirs] = await Promise.all([
      api(API.investors.summary),
      api(API.investors.getAll)
    ]);
    S.dirs = dirs;

    document.getElementById('d-tot-inv').textContent = fmt(sum.total_investment);
    document.getElementById('d-tot-dir').textContent = sum.total_directors;

    // Top investor
    const sorted = [...dirs].sort((a,b) => b.total_investment - a.total_investment);
    if (sorted.length) {
      document.getElementById('d-top-name').textContent = sorted[0].name;
      document.getElementById('d-top-amt').textContent  = fmt(sorted[0].total_investment);
    }

    // Investor snapshot — amount-based bars
    const snap = document.getElementById('d-snap');
    if (!dirs.length) { snap.innerHTML = '<div class="text-center py-6 text-navy/35 text-sm">No investors yet.</div>'; return; }
    const maxInv = sorted[0].total_investment || 1;
    snap.innerHTML = dirs.slice(0,6).map((d,i) => {
      const barW = Math.min((d.total_investment / maxInv) * 100, 100);
      return `<div class="own-row">
        <div class="w-6 h-6 rounded-md flex items-center justify-center text-[10px] font-bold text-white flex-shrink-0" style="background:${avCol(i)}">${avLtr(d.name)}</div>
        <div class="own-name">${d.name}</div>
        <div class="flex-1 min-w-0"><div class="prog-track"><div class="prog-fill" style="width:${barW}%"></div></div></div>
        <div class="own-pct">${fmt(d.total_investment)}</div>
      </div>`;
    }).join('');

    // Recent activity — get latest transactions across all directors
    await renderRecentActivity();
  } catch(e) { toast('Failed to load dashboard: ' + e.message, 'error'); }
}

async function renderRecentActivity() {
  const actEl = document.getElementById('d-act');
  actEl.innerHTML = '<div class="section-loader"><div class="spin"></div></div>';
  try {
    // Fetch last transactions for the first few directors
    const topDirs = S.dirs.slice(0, 4);
    const txArrays = await Promise.all(topDirs.map(d => api(API.tx.get(d.sys_id)).catch(()=>[])));
    let all = [];
    txArrays.forEach((txs, i) => {
      txs.slice(0,3).forEach(tx => all.push({ ...tx, dir_name: topDirs[i].name }));
    });
    all.sort((a,b) => new Date(b.created_at) - new Date(a.created_at));
    all = all.slice(0, 8);

    if (!all.length) { actEl.innerHTML = '<div class="text-center py-6 text-navy/35 text-sm">No transactions yet.</div>'; return; }

    actEl.innerHTML = all.map(tx => {
      const isInv = tx.type === 'invest';
      const col   = isInv ? '#50BC81' : '#ef4444';
      const icon  = isInv ? '↑' : '↓';
      return `<div class="flex items-center gap-3 py-2.5 border-b border-[#f7f8fb] last:border-0">
        <div class="w-7 h-7 rounded-lg flex items-center justify-center text-[12px] font-bold border border-[#e8eaf0]" style="color:${col};">${icon}</div>
        <div class="flex-1 min-w-0">
          <div class="text-[12.5px] font-semibold text-navy truncate">${tx.dir_name}</div>
          <div class="text-[11px] text-navy/40">${dateStr(tx.created_at)}</div>
        </div>
        <div class="text-[12.5px] font-bold flex-shrink-0" style="color:${col}">${isInv?'+':'-'}${fmt(tx.amount)}</div>
      </div>`;
    }).join('');
  } catch(e) { actEl.innerHTML = ''; }
}

// ═══════════════════════════════════════════════════
//  SETTINGS
// ═══════════════════════════════════════════════════
async function renderSettings() {
  try {
    S.dirs = await api(API.investors.getAll);
    const tbody = document.getElementById('s-tbody');
    const totalInv = S.dirs.reduce((a,d) => a + d.total_investment, 0);
    document.getElementById('s-summary').textContent =
      `${S.dirs.length} investor${S.dirs.length!==1?'s':''} · ${fmt(totalInv)} total`;

    if (!S.dirs.length) {
      tbody.innerHTML = '<tr><td colspan="5" class="text-center py-10 text-navy/35 text-sm">No investors yet. Add one!</td></tr>';
      return;
    }

    tbody.innerHTML = S.dirs.map((d,i) => `
      <tr data-dir-id="${d.id}" data-name="${d.name}">
        <td>
          <div class="flex items-center gap-2.5">
            <div class="w-7 h-7 rounded-lg flex items-center justify-center text-[11px] font-bold text-white flex-shrink-0" style="background:${avCol(i)}">${avLtr(d.name)}</div>
            <div>
              <div class="font-semibold text-[13px]">${d.name}</div>
              <div class="text-[11px] text-navy/40">${d.sys_id}</div>
            </div>
          </div>
        </td>
        <td class="right font-semibold">${fmt(d.total_investment)}</td>
        <td class="center"><span class="badge-${d.status}">${d.status}</span></td>
        <td class="center">
          <div class="flex items-center justify-center gap-1.5">
            <button onclick="openInvest(${d.id})" title="Add Investment" class="w-7 h-7 rounded-lg bg-brand/10 text-brand flex items-center justify-center cursor-pointer border-none hover:bg-brand/20 transition-colors text-[11px] font-bold">+</button>
            <button onclick="openWithdraw(${d.id})" title="Withdraw" class="w-7 h-7 rounded-lg bg-red-50 text-red-500 flex items-center justify-center cursor-pointer border-none hover:bg-red-100 transition-colors text-[11px] font-bold">−</button>
            <button onclick="openWizard('edit','${d.sys_id}')" title="Edit" class="w-7 h-7 rounded-lg bg-[#F4F4F4] text-navy/60 flex items-center justify-center cursor-pointer border-none hover:bg-[#e8eaf0] transition-colors">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            </button>
            <button onclick="openDelete(${d.id})" title="Deactivate" class="w-7 h-7 rounded-lg bg-red-50 text-red-400 flex items-center justify-center cursor-pointer border-none hover:bg-red-100 transition-colors">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
            </button>
          </div>
        </td>
      </tr>
    `).join('');
  } catch(e) { toast('Failed to load directors: ' + e.message, 'error'); }
}

// openWizard is defined in WizardModule below; stub here for inline onclick handlers
function openWizard(mode, sysId) { WizardModule.open(mode, sysId); }

// ═══════════════════════════════════════════════════
//  PROFILES
// ═══════════════════════════════════════════════════
async function renderProfiles() {
    const grid = document.getElementById('prof-grid');
    grid.innerHTML = '<div class="section-loader col-span-4"><div class="spin"></div></div>';
    
    try {
        S.dirs = await api(API.investors.getAll);
        
        // console.log(S.dirs)
        
        const totalInv = S.dirs.reduce((a,d) => a + d.total_investment, 0);

        document.getElementById('p-inv').textContent = fmt(totalInv);
        document.getElementById('p-cnt').textContent = S.dirs.length;
        
        if (!S.dirs.length) {
          grid.innerHTML = '<div class="col-span-4 text-center py-12 text-navy/35 text-sm">No investors found.</div>';
          return;
    }
    
    grid.innerHTML = S.dirs.map((d,i) => `
      <div class="prof-card bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5 cursor-pointer hover:shadow-md transition-all hover:-translate-y-0.5"
           data-name="${d.name}" onclick="openInvestorProfile('${d.sys_id}')">
        <div class="flex items-center gap-3 mb-4">
          <div class="w-11 h-11 rounded-[12px] flex items-center justify-center text-[18px] font-bold text-white flex-shrink-0" style="background:${avCol(i)}">${avLtr(d.name)}</div>
          <div class="flex-1 min-w-0">
            <div class="font-bold text-[14px] text-navy truncate">${d.name}</div>
            <div class="text-[11px] text-navy/40 truncate">${d.sys_id}</div>
          </div>
          <span class="badge-${d.status}">${d.status}</span>
        </div>
        <div class="bg-[#F4F4F4] rounded-xl p-3 mb-4">
          <div class="text-[10px] font-semibold text-navy/40 mb-0.5 uppercase tracking-wide">Total Investment</div>
          <div class="text-[14px] font-bold text-navy">${fmt(d.total_investment)}</div>
        </div>
        <div class="flex gap-2 mt-1">
          <button onclick="event.stopPropagation();openInvest(${d.id})" class="flex-1 bg-brand/10 text-brand border-none rounded-lg py-1.5 text-[11.5px] font-semibold cursor-pointer hover:bg-brand/20 transition-colors">Invest</button>
          <button onclick="event.stopPropagation();openWithdraw(${d.id})" class="flex-1 bg-red-50 text-red-500 border-none rounded-lg py-1.5 text-[11.5px] font-semibold cursor-pointer hover:bg-red-100 transition-colors">Withdraw</button>
        </div>
      </div>
    `).join('');
    } catch(e) { grid.innerHTML = '<div class="col-span-4 text-center py-8 text-red-400">Failed to load profiles.</div>'; }
}

// ── Investor Profile SPA ──────────────────────────────────────────────────────
function openInvestorProfile(sysId) {
  ProfileSPAModule.load(sysId);
  nav('investor-profile');
}

// ═══════════════════════════════════════════════════
//  INVEST / WITHDRAW MODALS
// ═══════════════════════════════════════════════════
function openInvest(id) {
  const d = S.dirs.find(d => d.id == id);
  modalTarget = d.sys_id;
  document.getElementById('mi-name').textContent = d.name;
  document.getElementById('mi-cur').textContent  = fmt(d.total_investment);
  document.getElementById('mi-amt').value  = '';
  document.getElementById('mi-note').value = 'Investment';
  document.getElementById('mi-prev').style.display = 'none';
  openModal('m-invest');
  setTimeout(() => document.getElementById('mi-amt').focus(), 200);
}

function prevInvest() {
  const d   = S.dirs.find(d => d.sys_id == modalTarget);
  const add = parseFloat(document.getElementById('mi-amt').value) || 0;
  const prev = document.getElementById('mi-prev');
  if (add > 0) {
    document.getElementById('mi-ni').textContent = fmt(d.total_investment + add);
    prev.style.display = 'block';
  } else prev.style.display = 'none';
}

async function confirmInvest() {
  const add  = parseFloat(document.getElementById('mi-amt').value) || 0;
  const note = document.getElementById('mi-note').value.trim() || 'Investment';
  if (add <= 0) { toast('Enter a valid amount', 'warn'); return; }
  try {
    const res = await api(API.tx.invest, 'POST', { investor_sys_id: modalTarget, amount: add, note });
    // Update local state
    const d = S.dirs.find(d => d.sys_id == modalTarget);
    if (d && res.new_total !== undefined) d.total_investment = res.new_total;
    toast(`${fmt(add)} invested for ${d?.name}`, 'success');
    closeModal('m-invest');
    refreshCurrentPage();
  } catch(e) { toast(e.message, 'error'); }
}

function openWithdraw(id) {
  const d = S.dirs.find(d => d.id == id);
  modalTarget = d.sys_id;
  document.getElementById('mw-name').textContent = d.name;
  document.getElementById('mw-cur').textContent  = fmt(d.total_investment);
  document.getElementById('mw-amt').value  = '';
  document.getElementById('mw-note').value = 'Withdrawal';
  document.getElementById('mw-prev').style.display = 'none';
  document.getElementById('mw-err').style.display  = 'none';
  openModal('m-withdraw');
  setTimeout(() => document.getElementById('mw-amt').focus(), 200);
}

function prevWithdraw() {
  const d   = S.dirs.find(d => d.sys_id == modalTarget);
  const amt = parseFloat(document.getElementById('mw-amt').value) || 0;
  const prev = document.getElementById('mw-prev');
  const err  = document.getElementById('mw-err');
  if (amt > d.total_investment) { prev.style.display='none'; err.style.display='block'; return; }
  err.style.display = 'none';
  if (amt > 0) {
    document.getElementById('mw-ni').textContent = fmt(d.total_investment - amt);
    prev.style.display = 'block';
  } else prev.style.display = 'none';
}

async function confirmWithdraw() {
  const amt  = parseFloat(document.getElementById('mw-amt').value) || 0;
  const note = document.getElementById('mw-note').value.trim() || 'Withdrawal';
  if (amt <= 0) { toast('Enter a valid amount', 'warn'); return; }
  const d = S.dirs.find(d => d.sys_id == modalTarget);
  if (amt > (d?.total_investment || 0)) { toast('Exceeds current investment', 'warn'); return; }
  try {
    const res = await api(API.tx.withdraw, 'POST', { investor_sys_id: modalTarget, amount: amt, note });
    if (d && res.new_total !== undefined) d.total_investment = res.new_total;
    toast(`${fmt(amt)} withdrawn from ${d?.name}`, 'success');
    closeModal('m-withdraw');
    refreshCurrentPage();
  } catch(e) { toast(e.message, 'error'); }
}

// ── Delete ────────────────────────────────────────────────────────────────────
function openDelete(id) {
  modalTarget = id;
  const d = S.dirs.find(d => d.id == id);
  document.getElementById('del-msg').textContent = `This will deactivate "${d?.name}" as an investor. Their transaction history will be preserved.`;
  openModal('m-delete');
}

async function confirmDelete() {
  try {
    await api(API.investors.delete, 'POST', { id: modalTarget });
    toast('Investor deactivated.', 'success');
    closeModal('m-delete');
    renderSettings();
    renderDashboard();
  } catch(e) { toast(e.message, 'error'); }
}

// Refresh whichever page is currently active
function refreshCurrentPage() {
  if (document.getElementById('page-dashboard').classList.contains('active'))      renderDashboard();
  if (document.getElementById('page-settings').classList.contains('active'))       renderSettings();
  if (document.getElementById('page-profiles').classList.contains('active'))       renderProfiles();
  if (document.getElementById('page-dividend').classList.contains('active'))       { loadDivSnapshots(); loadDivHistory(); }
  if (document.getElementById('page-investor-profile').classList.contains('active') && ProfileSPAModule?.currentSysId)
    ProfileSPAModule.load(ProfileSPAModule.currentSysId);
}

// ═══════════════════════════════════════════════════
//  PROFIT / LOSS
// ═══════════════════════════════════════════════════
let plChartInst = null;

async function loadPL(period = 'monthly') {
  // Period button active state
  document.querySelectorAll('.pl-period-btn').forEach(b => {
    const active = b.dataset.period === period;
    b.classList.toggle('border-brand', active);
    b.classList.toggle('text-brand', active);
    b.classList.toggle('text-navy/55', !active);
  });
  document.getElementById('pl-chart-label').textContent = `${period.charAt(0).toUpperCase()+period.slice(1)} Overview`;

  try {
    const data = await api(API.pl.get(period));
    const { grouped, records } = data;

    // KPIs
    const totP = records.filter(r=>r.type==='profit').reduce((a,r)=>a+r.amount,0);
    const totL = records.filter(r=>r.type==='loss').reduce((a,r)=>a+r.amount,0);
    document.getElementById('pl-tp').textContent  = fmt(totP);
    document.getElementById('pl-tl').textContent  = fmt(totL);
    document.getElementById('pl-net').textContent = fmt(totP - totL);
    document.getElementById('pl-cnt').textContent = records.length;

    // Chart
    const labels  = grouped.map(r => r.period_key);
    const profits = grouped.map(r => r.total_profit);
    const losses  = grouped.map(r => r.total_loss);

    if (plChartInst) plChartInst.destroy();
    const ctx = document.getElementById('plChart').getContext('2d');
    plChartInst = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          { label:'Profit', data:profits, backgroundColor:'rgba(80,188,129,0.75)', borderRadius:6 },
          { label:'Loss',   data:losses,  backgroundColor:'rgba(239,68,68,0.65)',  borderRadius:6 }
        ]
      },
      options: {
        responsive:true, maintainAspectRatio:true,
        plugins:{ legend:{ position:'top', labels:{ font:{ family:'Poppins', size:12 } } } },
        scales:{
          x:{ grid:{ display:false }, ticks:{ font:{ family:'Poppins', size:11 } } },
          y:{ grid:{ color:'#f0f2f7' }, ticks:{ font:{ family:'Poppins', size:11 }, callback: v => 'BDT ' + v.toLocaleString() } }
        }
      }
    });

    // Records table
    const tbody = document.getElementById('pl-tbody');
    if (!records.length) {
      tbody.innerHTML = '<tr><td colspan="4" class="text-center py-8 text-navy/35 text-sm">No records yet.</td></tr>';
      return;
    }
    tbody.innerHTML = records.map(r => `
      <tr>
        <td>${dateStr(r.date)}</td>
        <td class="right font-semibold">${fmt(r.amount)}</td>
        <td class="center"><span class="badge-${r.type}">${r.type}</span></td>
        <td class="text-navy/55">${r.note || '—'}</td>
      </tr>
    `).join('');
  } catch(e) { toast('Failed to load P&L data: ' + e.message, 'error'); }
}

async function savePL() {
  const type   = document.getElementById('pl-type').value;
  const amount = parseFloat(document.getElementById('pl-amount').value) || 0;
  const date   = document.getElementById('pl-date').value;
  const note   = document.getElementById('pl-note').value.trim();

  if (amount <= 0) { toast('Enter a valid amount', 'warn'); return; }
  if (!date)       { toast('Select a date', 'warn'); return; }

  try {
    await api(API.pl.create, 'POST', { type, amount, date, note });
    toast(`${type} of ${fmt(amount)} recorded!`, 'success');
    document.getElementById('pl-amount').value = '';
    document.getElementById('pl-note').value   = '';
    const period = document.querySelector('.pl-period-btn.border-brand')?.dataset.period || 'monthly';
    loadPL(period);
  } catch(e) { toast(e.message, 'error'); }
}

// ═══════════════════════════════════════════════════
//  DIVIDEND  — Independent Contract Model
// ═══════════════════════════════════════════════════
let _divSnapshots = [];
let _divCurrentSnap = null;

async function loadDivSnapshots() {
  const sel = document.getElementById('div-snapshot');
  sel.innerHTML = '<option value="">— Select period —</option>';
  _divSnapshots = [];
  _divCurrentSnap = null;
  try {
    _divSnapshots = await api(API.pl.snapshots('investor'));
    _divSnapshots.forEach(s => {
      const opt = document.createElement('option');
      opt.value = s.sys_id;
      opt.textContent = s.period_label;
      opt.dataset.net = s.net_amount;
      sel.appendChild(opt);
    });
  } catch(e) { toast('Could not load P&L snapshots.', 'warn'); }
}

function calcDiv() {
  const sel     = document.getElementById('div-snapshot');
  const opt     = sel.selectedOptions[0];
  const empty   = document.getElementById('div-empty');
  const tbody   = document.getElementById('div-tbody');
  const badge   = document.getElementById('div-totbadge');
  const infoBox = document.getElementById('div-snapshot-info');
  const disbBtn = document.getElementById('div-disburse-btn');

  if (!opt || !opt.value) {
    tbody.innerHTML = '';
    empty.style.display = 'flex';
    badge.textContent = '';
    infoBox.classList.add('hidden');
    disbBtn.disabled = true;
    disbBtn.classList.add('opacity-50','cursor-not-allowed');
    _divCurrentSnap = null;
    return;
  }

  const netProfit = parseFloat(opt.dataset.net) || 0;
  _divCurrentSnap = { sys_id: opt.value, period_label: opt.textContent, net_amount: netProfit };

  // Independent Contract Model: each investor's dividend = agreed_rate% × netProfit
  const activeInvestors = S.dirs.filter(d => d.status === 'active');
  if (!activeInvestors.length) {
    empty.style.display = 'flex';
    badge.textContent = '';
    infoBox.classList.add('hidden');
    return;
  }

  const breakdown = activeInvestors
    .filter(inv => parseFloat(inv.agreed_rate) > 0)
    .map(inv => ({
      name:      inv.name,
      sys_id:    inv.sys_id,
      rate:      parseFloat(inv.agreed_rate) || 0,
      net:       netProfit,
      dividend:  (parseFloat(inv.agreed_rate) / 100) * netProfit,
    }));

  const totalDiv = breakdown.reduce((a, b) => a + b.dividend, 0);

  document.getElementById('div-snap-net').textContent    = fmt(netProfit);
  document.getElementById('div-snap-period').textContent = opt.textContent;
  document.getElementById('div-total-preview').textContent = fmt(totalDiv);
  infoBox.classList.remove('hidden');

  empty.style.display = 'none';
  badge.textContent = `Total: ${fmt(totalDiv)}`;
  tbody.innerHTML = breakdown.map(b => `
    <tr>
      <td class="font-semibold">${b.name}</td>
      <td class="right font-bold text-brand">${b.rate.toFixed(3)}%</td>
      <td class="right">${fmt(b.net)}</td>
      <td class="right font-bold">${fmt(b.dividend)}</td>
    </tr>
  `).join('');

  if (breakdown.length) {
    disbBtn.disabled = false;
    disbBtn.classList.remove('opacity-50','cursor-not-allowed');
    disbBtn.classList.add('cursor-pointer');
  }
}

async function disburseDiv() {
  if (!_divCurrentSnap) { toast('Select a P&L snapshot first', 'warn'); return; }
  const note = document.getElementById('div-note').value.trim();
  const netProfit = _divCurrentSnap.net_amount;

  const activeInvestors = S.dirs.filter(d => d.status === 'active' && parseFloat(d.agreed_rate) > 0);
  if (!activeInvestors.length) { toast('No investors with agreed_rate set.', 'warn'); return; }

  const breakdown = activeInvestors.map(inv => ({
    investor_sys_id: inv.sys_id,
    agreed_rate:     parseFloat(inv.agreed_rate),
    amount:          (parseFloat(inv.agreed_rate) / 100) * netProfit,
  }));

  try {
    await api(API.div.disburse, 'POST', {
      snapshot_sys_id:  _divCurrentSnap.sys_id,
      net_profit:       netProfit,
      period_label:     _divCurrentSnap.period_label,
      note,
      breakdown,
    });
    const totalPaid = breakdown.reduce((a, b) => a + b.amount, 0);
    toast(`Dividend disbursed! Total: ${fmt(totalPaid)}`, 'success');
    document.getElementById('div-snapshot').value = '';
    document.getElementById('div-note').value = '';
    document.getElementById('div-tbody').innerHTML = '';
    document.getElementById('div-empty').style.display = 'flex';
    document.getElementById('div-totbadge').textContent = '';
    document.getElementById('div-snapshot-info').classList.add('hidden');
    _divCurrentSnap = null;
    loadDivHistory();
  } catch(e) { toast(e.message, 'error'); }
}

async function loadDivHistory() {
  const tbody = document.getElementById('div-hist-tbody');
  tbody.innerHTML = '<tr><td colspan="5" class="text-center py-6"><div class="section-loader"><div class="spin"></div></div></td></tr>';
  try {
    const history = await api(API.div.history);
    if (!history.length) {
      tbody.innerHTML = '<tr><td colspan="5" class="text-center py-8 text-navy/35 text-sm">No disbursements yet.</td></tr>';
      return;
    }
    
    console.log(history);
    tbody.innerHTML = history.map(h => `
      <tr>
        <td>${dateStr(h.created_at)}</td>
        <td class="right font-semibold">${fmt(h.total_profit)}</td>
        <td class="right font-bold text-brand">${fmt(h.total_distributed)}</td>
        <td class="center">${h.investor_count}</td>
        <td class="text-navy/55">${h.note || '—'}</td>
        <td>
          <button onclick="showDetails('${h.sys_id}')" 
            class="text-xs text-blue-500 underline">
            <i class="fa-regular fa-eye"></i>
          </button>
        </td>
      </tr>
    `).join('');
  } catch(e) { tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-red-400">Failed to load history.</td></tr>'; }
}

async function showDetails(sys_id, meta = {}) {
  document.getElementById('mdd-meta').textContent =
    meta.date ? `Disbursement on ${meta.date}` : 'Loading details…';
  document.getElementById('mdd-total').innerHTML = '';
  document.getElementById('mdd-tbody').innerHTML = `
    <tr><td colspan="2" class="td-center" style="padding:24px; color:var(--c-text-muted);">
      <div class="section-loader"><div class="spin"></div></div>
    </td></tr>`;

  openModal('m-div-details');

  try {
    const data = await api(API.div.details(sys_id));

    if (!data || !data.length) {
      document.getElementById('mdd-tbody').innerHTML =
        `<tr><td colspan="2" class="td-center" style="padding:24px; color:var(--c-text-muted); font-size:13px;">No records found.</td></tr>`;
      return;
    }

    const total = data.reduce((s, d) => s + Number(d.amount), 0);
    const AV_COLORS = ['#50BC81','#1A2039','#2d7dd2','#e63946','#f4a261','#8338ec'];

    document.getElementById('mdd-tbody').innerHTML = data.map((d, i) => `
      <tr>
        <td>
          <div class="dir-name-cell">
            <div class="dir-av" style="background:${AV_COLORS[i % AV_COLORS.length]}">${d.investor_name[0]}</div>
            <span class="dir-name">${d.investor_name}</span>
          </div>
        </td>
        <td class="td-right" style="font-weight:700; color:var(--c-green);">${fmt(d.amount)}</td>
      </tr>`).join('');

    document.getElementById('mdd-total').innerHTML = `
      <span class="dis-sum-label" style="font-weight:600; color:var(--c-navy);">Total Distributed</span>
      <span style="font-weight:700; color:var(--c-green); font-size:15px;">${fmt(total)}</span>`;

    if (meta.date) document.getElementById('mdd-meta').textContent = `Disbursement on ${meta.date}`;

  } catch (e) {
    document.getElementById('mdd-tbody').innerHTML =
      `<tr><td colspan="2" class="td-center" style="padding:24px; color:var(--c-red); font-size:13px;">Failed to load details.</td></tr>`;
  }
}
// ════════════════════════════════════════════════════
//  PRODUCTS MODULE  (Investment Products)
// ════════════════════════════════════════════════════
const ProductsModule = (function() {

  let _allParents = [];        // [{id, sys_id, name, type, children:[…]}, …]
  let _activeParent = null;    // currently selected parent object

  async function load() {
    const tabBar = document.getElementById('prod-parent-tabs');
    tabBar.innerHTML = '<div class="text-[12px] text-navy/35 px-2">Loading…</div>';
    try {
      _allParents = await api(API.products.all);
      _renderParentTabs();
      if (_allParents.length) _selectParent(_allParents[0]);
    } catch(e) {
      tabBar.innerHTML = '<div class="text-[12px] text-red-400 px-2">Failed to load products.</div>';
    }
  }

  function _renderParentTabs() {
    const tabBar = document.getElementById('prod-parent-tabs');
    tabBar.innerHTML = _allParents.map(p => `
      <button class="prod-parent-tab px-3.5 py-1.5 rounded-[8px] text-[12.5px] font-semibold border border-[#e8eaf0] text-navy/60 cursor-pointer hover:border-brand hover:text-brand transition-all bg-transparent"
        onclick="ProductsModule.selectParent('${p.sys_id}')">
        ${p.name}
      </button>
    `).join('');
  }

  function _selectParent(parent) {
    _activeParent = parent;
    document.querySelectorAll('.prod-parent-tab').forEach((btn, i) => {
      btn.classList.toggle('selected', _allParents[i]?.sys_id === parent.sys_id);
    });
    document.getElementById('prod-parent-hint').textContent = `Adding under: ${parent.name}`;
    document.getElementById('prod-list-title').textContent  = `${parent.name} — Sub-Products`;
    _renderChildren(parent.children || []);
  }

  function _renderChildren(children) {
    const tbody   = document.getElementById('prod-tbody');
    const badge   = document.getElementById('prod-count');
    badge.textContent = `${children.length} product${children.length !== 1 ? 's' : ''}`;
    if (!children.length) {
      tbody.innerHTML = '<tr><td colspan="4" class="text-center py-8 text-navy/35 text-[13px]">No sub-products yet.</td></tr>';
      return;
    }
    tbody.innerHTML = children.map(c => {
      const statusBadge = c.status === 'active'
        ? `<span class="bg-brand/10 text-brand text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Active</span>`
        : `<span class="bg-[#f0f2f7] text-navy/50 text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Inactive</span>`;
      return `<tr>
        <td class="font-semibold">${c.name}</td>
        <td class="center text-navy/55 capitalize">${(c.type||'').replace('_',' ')}</td>
        <td class="center">${statusBadge}</td>
        <td class="center">
          <button onclick="ProductsModule.edit('${c.sys_id}')"
            class="text-[11.5px] font-semibold text-navy/60 border border-[#e8eaf0] rounded-lg px-2.5 py-1 hover:border-brand hover:text-brand transition-all cursor-pointer bg-transparent">Edit</button>
        </td>
      </tr>`;
    }).join('');
  }

  async function save() {
    if (!_activeParent) { toast('Select a category first', 'warn'); return; }
    const name    = document.getElementById('prod-name').value.trim();
    const status  = document.getElementById('prod-status').value;
    const editSid = document.getElementById('prod-edit-sys-id').value;
    const errEl   = document.getElementById('prod-err');
    errEl.style.display = 'none';
    if (!name) { errEl.textContent = 'Product name is required.'; errEl.style.display = 'block'; return; }
    const payload = {
      parent_id: _activeParent.id,
      type:      _activeParent.type,
      name, status,
    };
    if (editSid) payload.sys_id = editSid;
    try {
      await api(API.products.save, 'POST', payload);
      toast(`Product ${editSid ? 'updated' : 'created'}!`, 'success');
      resetForm();
      load();
    } catch(e) { errEl.textContent = e.message; errEl.style.display = 'block'; }
  }

  function edit(sysId) {
    const child = (_activeParent?.children || []).find(c => c.sys_id === sysId);
    if (!child) return;
    document.getElementById('prod-edit-sys-id').value = child.sys_id;
    document.getElementById('prod-name').value         = child.name || '';
    document.getElementById('prod-status').value       = child.status || 'active';
    document.getElementById('prod-cancel-btn').style.display = '';
    document.getElementById('prod-name').focus();
  }

  function resetForm() {
    document.getElementById('prod-edit-sys-id').value = '';
    document.getElementById('prod-name').value = '';
    document.getElementById('prod-status').value = 'active';
    document.getElementById('prod-cancel-btn').style.display = 'none';
    document.getElementById('prod-err').style.display = 'none';
  }

  // Expose all products as flat array for wizard scope checkboxes
  function getAllFlat() { return _allParents; }

  return {
    load,
    save,
    edit,
    resetForm,
    getAllFlat,
    selectParent: sysId => {
      const p = _allParents.find(p => p.sys_id === sysId);
      if (p) _selectParent(p);
    },
  };
})();

window.loadProducts = () => ProductsModule.load();

// ════════════════════════════════════════════════════
//  WIZARD MODULE  (3-step Add / Edit Investor modal)
// ════════════════════════════════════════════════════
const WizardModule = (function() {

  let _step = 1;
  let _mode = 'add';   // 'add' | 'edit'

  function open(mode, sysId) {
    _mode = mode || 'add';
    _step = 1;
    _resetAll();
    document.getElementById('wiz-sys-id').value = sysId || '';
    document.getElementById('wiz-title').textContent =
      _mode === 'edit' ? 'Edit Investor' : 'Add Investor';
    _syncStep();

    if (_mode === 'edit' && sysId) {
      _prefillFromCache(sysId);
    }
    // Populate product scope checkboxes
    _buildScopeChecks();
    openModal('m-add-investor');
  }

  function close() {
    closeModal('m-add-investor');
  }

  function _prefillFromCache(sysId) {
    // Try to find from already-loaded list; full data fetched lazily
    const inv = (window.S?.dirs || []).find(d => d.sys_id === sysId);
    if (!inv) return;
    _set('wiz-name',        inv.name  || '');
    const em = typeof inv.email === 'object' ? (inv.email?.primary || '') : (inv.email || '');
    const ph = typeof inv.phone === 'object' ? (inv.phone?.primary_no || '') : (inv.phone || '');
    _set('wiz-email',       em);
    _set('wiz-phone',       ph);
    _set('wiz-status',      inv.status || 'active');
    _set('wiz-rate',        inv.agreed_rate || '');
    _set('wiz-return-type', inv.return_type || 'percentage_yearly');
    _set('wiz-tenure',      inv.tenure_days || '');
    _set('wiz-notes',       inv.invest_notes || '');
    // address fields prefilled from details API when user reaches step 3
  }

  function _buildScopeChecks() {
    const container = document.getElementById('wiz-scope-checks');
    if (!container) return;
    const parents = ProductsModule.getAllFlat();
    if (!parents.length) {
      container.innerHTML = '<div class="text-[12px] text-navy/40">No products defined yet.</div>';
      return;
    }
    container.innerHTML = parents.map(p => `
      <div class="mb-2">
        <div class="text-[11px] font-bold text-navy/50 uppercase tracking-wider mb-1">${p.name}</div>
        ${(p.children || []).map(c => `
          <label class="flex items-center gap-2 text-[12.5px] text-navy cursor-pointer mb-1">
            <input type="checkbox" class="wiz-scope-cb" value="${c.sys_id}"
              style="accent-color: var(--brand, #0d6efd);">
            ${c.name}
          </label>
        `).join('')}
        ${!(p.children || []).length ? `<div class="text-[11.5px] text-navy/35 pl-1">No sub-products</div>` : ''}
      </div>
    `).join('');
  }

  function _syncStep() {
    [1,2,3].forEach(n => {
      const stepEl = document.getElementById(`wiz-step-${n}`);
      const dot    = document.getElementById(`wdot-${n}`);
      if (stepEl) stepEl.style.display = (n === _step) ? '' : 'none';
      if (dot) {
        dot.className = `w-2 h-2 rounded-full transition-all ${n === _step ? 'bg-brand w-4' : (n < _step ? 'bg-brand/40' : 'bg-[#e8eaf0]')}`;
      }
    });
    const backBtn = document.getElementById('wiz-back-btn');
    const nextBtn = document.getElementById('wiz-next-btn');
    if (backBtn) backBtn.style.display = _step > 1 ? '' : 'none';
    if (nextBtn) nextBtn.textContent = _step === 3 ? (_mode === 'edit' ? 'Save Changes' : 'Create Investor') : 'Next →';
    document.getElementById('wiz-err').style.display = 'none';
  }

  function next() {
    const err = _validate(_step);
    if (err) { _showErr(err); return; }
    if (_step < 3) { _step++; _syncStep(); }
    else           { _submit(); }
  }

  function back() {
    if (_step > 1) { _step--; _syncStep(); }
  }

  function _validate(step) {
    if (step === 1) {
      if (!_val('wiz-name').trim())  return 'Name is required.';
      if (!_val('wiz-email').trim()) return 'Email is required.';
    }
    if (step === 2) {
      const rate = parseFloat(_val('wiz-rate'));
      if (isNaN(rate) || rate < 0 || rate > 100) return 'Agreed rate must be between 0 and 100.';
    }
    return null;
  }

  async function _submit() {
    const sysId = document.getElementById('wiz-sys-id').value.trim();

    // Collect scope checkboxes
    const scopeChecks = [...document.querySelectorAll('.wiz-scope-cb:checked')].map(cb => cb.value);

    // Collect nominees
    const nominees = [];
    document.querySelectorAll('.wiz-nominee-row').forEach(row => {
      const name  = row.querySelector('.nom-name')?.value.trim();
      const rel   = row.querySelector('.nom-rel')?.value.trim();
      const phone = row.querySelector('.nom-phone')?.value.trim();
      const pct   = row.querySelector('.nom-pct')?.value.trim();
      if (name) nominees.push({ name, relation: rel, phone, percentage: pct || 0 });
    });

    const payload = {
      name:          _val('wiz-name').trim(),
      email:         _val('wiz-email').trim(),
      phone:         _val('wiz-phone').trim(),
      status:        _val('wiz-status'),
      agreed_rate:   parseFloat(_val('wiz-rate')) || 0,
      return_type:   _val('wiz-return-type'),
      tenure_days:   parseInt(_val('wiz-tenure')) || 0,
      invest_notes:  _val('wiz-notes').trim(),
      product_scope: scopeChecks,
      address_line1: _val('wiz-addr1').trim(),
      address_line2: _val('wiz-addr2').trim(),
      city:          _val('wiz-city').trim(),
      zip:           _val('wiz-zip').trim(),
      state:         _val('wiz-state').trim(),
      country:       _val('wiz-country').trim(),
      nominees,
    };
    if (sysId) payload.sys_id = sysId;

    document.getElementById('wiz-next-btn').disabled = true;
    document.getElementById('wiz-next-btn').textContent = 'Saving…';
    try {
      await api(API.investors.createWizard, 'POST', payload);
      toast(`Investor ${sysId ? 'updated' : 'created'}!`, 'success');
      close();
      refreshCurrentPage();
    } catch(e) {
      _showErr(e.message);
      document.getElementById('wiz-next-btn').disabled = false;
      _syncStep();  // restore button text
    }
  }

  function addNominee() {
    const list = document.getElementById('wiz-nominees-list');
    const row  = document.createElement('div');
    row.className = 'wiz-nominee-row grid grid-cols-2 gap-2 mb-2 p-2 rounded-[8px] bg-[#f9f9fb] border border-[#e8eaf0]';
    row.innerHTML = `
      <input class="nom-name inp text-[12.5px]" placeholder="Full name" />
      <input class="nom-rel inp text-[12.5px]"  placeholder="Relation" />
      <input class="nom-phone inp text-[12.5px]" placeholder="Phone" />
      <div class="flex items-center gap-1">
        <input class="nom-pct inp text-[12.5px]" placeholder="Share %" type="number" min="0" max="100" style="flex:1" />
        <button onclick="this.closest('.wiz-nominee-row').remove()"
          class="text-red-400 text-[16px] leading-none font-bold bg-transparent border-none cursor-pointer px-1 hover:text-red-600">×</button>
      </div>`;
    list.appendChild(row);
  }

  function _resetAll() {
    ['wiz-name','wiz-email','wiz-phone','wiz-rate','wiz-tenure','wiz-notes',
     'wiz-addr1','wiz-addr2','wiz-city','wiz-zip','wiz-state','wiz-country'].forEach(id => _set(id, ''));
    _set('wiz-status', 'active');
    _set('wiz-return-type', 'percentage_yearly');
    document.getElementById('wiz-nominees-list').innerHTML = '';
    document.getElementById('wiz-err').style.display = 'none';
  }

  function _val(id) { return document.getElementById(id)?.value || ''; }
  function _set(id, v) { const el = document.getElementById(id); if (el) el.value = v; }
  function _showErr(msg) {
    const el = document.getElementById('wiz-err');
    el.textContent = msg;
    el.style.display = 'block';
  }

  return { open, close, next, back, addNominee };
})();

// ════════════════════════════════════════════════════
//  PROFILE SPA MODULE  (Investor Profile sub-page)
// ════════════════════════════════════════════════════
const ProfileSPAModule = (function() {

  let currentSysId = null;

  async function load(sysId) {
    currentSysId = sysId;
    _setLoading(true);
    try {
      const d = await api(API.investors.details(sysId));
      _render(d);
    } catch(e) {
      toast('Could not load investor profile.', 'error');
    } finally {
      _setLoading(false);
    }
  }

  function _setLoading(on) {
    const header = document.getElementById('ip-header');
    if (header && on) header.innerHTML = `<div class="p-6 text-center text-navy/35 text-[13px]">Loading…</div>`;
  }

  function _render(d) {
    // Decode email / phone
    const email = typeof d.email === 'object' ? (d.email?.primary || '—') : (d.email || '—');
    const phone = typeof d.phone === 'object' ? (d.phone?.primary_no || '—') : (d.phone || '—');
    const initials = (d.name || '?').split(' ').slice(0,2).map(w => w[0]).join('').toUpperCase();
    const statusBadge = d.status === 'active'
      ? `<span class="bg-brand/10 text-brand text-[11px] font-bold px-3 py-1 rounded-full">Active</span>`
      : `<span class="bg-[#f0f2f7] text-navy/50 text-[11px] font-bold px-3 py-1 rounded-full">Inactive</span>`;

    document.getElementById('ip-header').innerHTML = `
      <div class="flex items-center gap-4 flex-wrap">
        <div class="w-14 h-14 rounded-2xl bg-brand/10 flex items-center justify-center text-brand font-bold text-[22px] flex-shrink-0">${initials}</div>
        <div class="flex-1 min-w-0">
          <div class="text-[18px] font-bold text-navy">${d.name || '—'}</div>
          <div class="text-[13px] text-navy/55 mt-0.5">${email} · ${phone}</div>
        </div>
        <div class="flex items-center gap-3">
          ${statusBadge}
          <button onclick="openWizard('edit','${d.sys_id}')"
            class="flex items-center gap-2 border border-[#e8eaf0] text-navy rounded-[10px] font-semibold text-[12px] px-3 py-2 cursor-pointer hover:border-navy transition-colors bg-transparent">
            ✎ Edit
          </button>
        </div>
      </div>`;

    // KPI strip
    _setText('ip-rate',        (d.agreed_rate ? d.agreed_rate + '%' : '—'));
    _setText('ip-return-type', _retTypeLabel(d.return_type));
    _setText('ip-tenure',      d.tenure_days ? d.tenure_days + ' days' : 'Open');

    const scopeNames = (d.product_scopes || []).map(s => s.name).join(', ') || 'All';
    _setText('ip-scope', scopeNames);

    // Profile tab content
    const addr = [d.address_line1, d.address_line2, d.city, d.zip, d.state, d.country].filter(Boolean).join(', ') || '—';
    const nomHtml = (d.nominees || []).length
      ? `<table class="w-full text-[12.5px]"><thead><tr>
           <th class="th-left">Name</th><th class="th-left">Relation</th><th class="th-right">Share%</th></tr></thead>
           <tbody>${(d.nominees || []).map(n => `<tr>
             <td class="px-3 py-2">${n.name}</td>
             <td class="px-3 py-2 text-navy/55">${n.relation || '—'}</td>
             <td class="px-3 py-2 text-right">${n.percentage || 0}%</td>
           </tr>`).join('')}</tbody></table>`
      : '<div class="text-[12.5px] text-navy/35">No nominees on file.</div>';

    const profileContent = document.getElementById('ip-tab-profile');
    if (profileContent) profileContent.innerHTML = `
      <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
          <div class="text-[11px] font-bold text-navy/40 uppercase tracking-wider mb-2">Address</div>
          <div class="text-[13px] text-navy">${addr}</div>
        </div>
        <div>
          <div class="text-[11px] font-bold text-navy/40 uppercase tracking-wider mb-2">Notes</div>
          <div class="text-[13px] text-navy/70">${d.invest_notes || '—'}</div>
        </div>
        <div class="md:col-span-2">
          <div class="text-[11px] font-bold text-navy/40 uppercase tracking-wider mb-2">Nominees</div>
          ${nomHtml}
        </div>
      </div>`;

    // Load transactions tab data
    _loadTransactions(d.sys_id);
    _loadDividendHistory(d.sys_id);
  }

  async function _loadTransactions(sysId) {
    const tbody = document.getElementById('ip-txn-tbody');
    if (!tbody) return;
    tbody.innerHTML = `<tr><td colspan="4" class="text-center py-6 text-navy/35 text-[12.5px]">Loading…</td></tr>`;
    try {
      const rows = await api(API.tx.investor(sysId));
      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="4" class="text-center py-6 text-navy/35 text-[12.5px]">No transactions.</td></tr>`;
        return;
      }
      tbody.innerHTML = rows.map(r => `<tr>
        <td class="px-4 py-2 text-[12.5px] text-navy/60">${r.tx_date || '—'}</td>
        <td class="px-4 py-2 text-[12.5px] text-navy">${r.description || '—'}</td>
        <td class="px-4 py-2 text-[12.5px] font-semibold text-right ${r.tx_type === 'credit' ? 'text-green-600' : 'text-red-500'}">${fmt(r.amount)}</td>
        <td class="px-4 py-2 text-center text-[11px] capitalize">
          <span class="px-2 py-0.5 rounded-full ${r.tx_type === 'credit' ? 'bg-green-50 text-green-600' : 'bg-red-50 text-red-500'} font-semibold">${r.tx_type}</span>
        </td>
      </tr>`).join('');
    } catch(e) {
      tbody.innerHTML = `<tr><td colspan="4" class="text-center py-4 text-red-400 text-[12.5px]">Failed to load.</td></tr>`;
    }
  }

  async function _loadDividendHistory(sysId) {
    const tbody = document.getElementById('ip-div-tbody');
    if (!tbody) return;
    tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-navy/35 text-[12.5px]">Loading…</td></tr>`;
    try {
      const rows = await api(API.div.investor(sysId));
      if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-navy/35 text-[12.5px]">No dividends yet.</td></tr>`;
        return;
      }
      tbody.innerHTML = rows.map(r => `<tr>
        <td class="px-4 py-2 text-[12.5px] text-navy/60">${r.period_label || '—'}</td>
        <td class="px-4 py-2 text-[12.5px] text-right font-semibold">${fmt(r.net_profit)}</td>
        <td class="px-4 py-2 text-[12.5px] text-center">${r.agreed_rate}%</td>
        <td class="px-4 py-2 text-[12.5px] text-right font-bold text-brand">${fmt(r.amount)}</td>
        <td class="px-4 py-2 text-center">
          <span class="text-[10.5px] font-semibold px-2 py-0.5 rounded-full ${r.status === 'paid' ? 'bg-brand/10 text-brand' : 'bg-yellow-50 text-yellow-600'}">${r.status || 'paid'}</span>
        </td>
      </tr>`).join('');
    } catch(e) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-red-400 text-[12.5px]">Failed to load.</td></tr>`;
    }
  }

  function switchTab(tabId, btn) {
    document.querySelectorAll('[id^="ip-tab-"]').forEach(el => el.classList.add('hidden'));
    document.querySelectorAll('.ip-tab').forEach(b => b.classList.remove('active'));
    document.getElementById(tabId)?.classList.remove('hidden');
    btn?.classList.add('active');
  }

  function _retTypeLabel(t) {
    return { fixed: 'Fixed Amount', percentage_monthly: 'Monthly %', percentage_yearly: 'Yearly %' }[t] || (t || '—');
  }

  function _setText(id, v) { const el = document.getElementById(id); if (el) el.textContent = v; }

  return { load, switchTab, get currentSysId() { return currentSysId; } };
})();

// ════════════════════════════════════════════════════
//  DEALS MODULE
// ════════════════════════════════════════════════════
(function DealsModule() {

  window.loadDeals = async function() {
    const statusF = document.getElementById('deal-filter-status')?.value || '';
    const tbody = document.getElementById('deal-tbody');
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>`;
    try {
      const deals = await api(API.deals.all + (statusF ? `?status=${statusF}` : ''));
      const active  = deals.filter(d => d.status === 'active');
      const totalInv  = deals.reduce((s, d) => s + Number(d.investment_amount), 0);
      const totalRet  = deals.reduce((s, d) => s + Number(d.total_returned || 0), 0);
      const uniqInv   = new Set(active.map(d => d.investor_sys_id)).size;
      const setEl = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
      setEl('deal-active-count', active.length);
      setEl('deal-total-inv',    fmt(totalInv));
      setEl('deal-total-ret',    fmt(totalRet));
      setEl('deal-investor-count', uniqInv);
      if (!deals.length) { tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-navy/35 text-[13px]">No deals recorded.</td></tr>`; return; }
      tbody.innerHTML = deals.map(d => {
        const sc = { active: 'bg-brand/10 text-brand', matured: 'bg-amber-50 text-amber-600', closed: 'bg-[#f0f2f7] text-navy/50' };
        const badge = `<span class="${sc[d.status]||sc.closed} text-[10.5px] font-semibold px-2 py-0.5 rounded-full capitalize">${d.status}</span>`;
        const period = `${dateStr(d.start_date)}${d.end_date ? ' → ' + dateStr(d.end_date) : ''}`;
        const rate = d.custom_rate ? `${d.custom_rate}% <span class="text-[10px] text-navy/35">(custom)</span>` : (d.service_rate ? `${d.service_rate}%` : '—');
        return `<tr class="border-b border-[#f0f2f7] hover:bg-[#fafafa] transition-colors">
          <td class="px-4 py-3 font-semibold text-navy">${d.investor_name || d.investor_sys_id}</td>
          <td class="px-4 py-3 text-navy/70">${d.service_name || '—'}</td>
          <td class="px-4 py-3 text-right font-semibold">${fmt(d.investment_amount)}</td>
          <td class="px-4 py-3 text-right text-navy/60">${rate}</td>
          <td class="px-4 py-3 text-navy/50 text-[11.5px]">${period}</td>
          <td class="px-4 py-3 text-center">${badge}</td>
          <td class="px-4 py-3 text-right font-semibold text-brand">${d.total_returned ? fmt(d.total_returned) : '—'}</td>
        </tr>`;
      }).join('');
    } catch(e) { tbody.innerHTML = `<tr><td colspan="7" class="text-center py-4 text-red-400">Failed to load.</td></tr>`; }
  };

  window.onDealServiceChange = function() {
    const sel  = document.getElementById('deal-service');
    const info = document.getElementById('deal-svc-info');
    const txt  = document.getElementById('deal-svc-info-text');
    const opt  = sel.options[sel.selectedIndex];
    if (sel.value && opt.dataset.rate) {
      const tl = { fixed: 'Fixed Amount', percentage_monthly: 'Monthly %', percentage_yearly: 'Yearly %' }[opt.dataset.type] || opt.dataset.type;
      txt.textContent = `Default: ${opt.dataset.rate}% · Type: ${tl}`;
      info.classList.remove('hidden');
    } else { info.classList.add('hidden'); }
  };

  window.createDeal = async function() {
    const investor   = document.getElementById('deal-investor').value;
    const service    = document.getElementById('deal-service').value;
    const amount     = parseFloat(document.getElementById('deal-amount').value);
    const start      = document.getElementById('deal-start').value;
    const end        = document.getElementById('deal-end').value;
    const customRate = document.getElementById('deal-custom-rate').value;
    const note       = document.getElementById('deal-note').value.trim();
    const errEl      = document.getElementById('deal-err');
    errEl.style.display = 'none';
    if (!investor) { errEl.textContent = 'Select an investor.'; errEl.style.display = 'block'; return; }
    if (!service)  { errEl.textContent = 'Select a service.';   errEl.style.display = 'block'; return; }
    if (!amount || amount <= 0) { errEl.textContent = 'Enter a valid amount.'; errEl.style.display = 'block'; return; }
    if (!start)    { errEl.textContent = 'Set a start date.';   errEl.style.display = 'block'; return; }
    const payload = { investor_sys_id: investor, service_sys_id: service, investment_amount: amount, start_date: start, note };
    if (end)        payload.end_date    = end;
    if (customRate) payload.custom_rate = parseFloat(customRate);
    try {
      await api(API.deals.store, 'POST', payload);
      toast('Deal recorded!', 'success');
      ['deal-investor','deal-service','deal-amount','deal-start','deal-end','deal-custom-rate','deal-note'].forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
      document.getElementById('deal-svc-info').classList.add('hidden');
      loadDeals();
    } catch(e) { errEl.textContent = e.message; errEl.style.display = 'block'; }
  };

})();

// ════════════════════════════════════════════════════
//  RETURNS MODULE
// ════════════════════════════════════════════════════
(function ReturnsModule() {

  let _calcResult = null;
  const setEl = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };

  window.loadReturnsPage = async function() {
    try {
      const pl = await api(API.pl.get('monthly'));
      if (pl && pl.records) {
        const totP = pl.records.filter(r=>r.type==='profit').reduce((a,r)=>a+Number(r.amount),0);
        const totL = pl.records.filter(r=>r.type==='loss').reduce((a,r)=>a+Number(r.amount),0);
        const net  = totP - totL;
        setEl('ret-gross',     fmt(totP));
        setEl('ret-operating', fmt(net));
        setEl('ret-available', fmt(net > 0 ? net : 0));
      }
    } catch(e) {}
    try {
      const investors = await api(API.investors.getAll);
      ['ret-investor-filter','ret-hist-investor'].forEach(id => {
        const sel = document.getElementById(id);
        if (!sel || sel.options.length > 1) return;
        investors.filter(i => i.status === 'active' || i.status === '1').forEach(inv => {
          const opt = document.createElement('option');
          opt.value = inv.sys_id; opt.textContent = inv.name;
          sel.appendChild(opt);
        });
      });
    } catch(e) {}
    loadReturnHistory();
    loadReturnKPIs();
  };

  window.loadReturnKPIs = async function() {
    try {
      const history = await api(API.returns.history + '?with_returns=1');
      const allRet  = history.flatMap(d => d.returns || []);
      const total   = allRet.reduce((s, r) => s + Number(r.return_amount), 0);
      setEl('ret-kpi-total', fmt(total));
      setEl('ret-kpi-count', allRet.length);
      const now = new Date();
      const monthRet = allRet.filter(r => { const d = new Date(r.created_at); return d.getFullYear()===now.getFullYear()&&d.getMonth()===now.getMonth(); });
      setEl('ret-kpi-month', fmt(monthRet.reduce((s, r) => s + Number(r.return_amount), 0)));
      const byInv = {};
      allRet.forEach(r => { byInv[r.investor_name||r.investor_sys_id] = (byInv[r.investor_name||r.investor_sys_id]||0) + Number(r.return_amount); });
      const sorted = Object.entries(byInv).sort((a,b) => b[1]-a[1]);
      const maxAmt = sorted[0]?.[1] || 1;
      const breakEl = document.getElementById('ret-breakdown');
      if (breakEl) breakEl.innerHTML = sorted.slice(0,6).map(([name,amt]) => `
        <div>
          <div class="flex justify-between text-[11.5px] mb-0.5"><span class="text-navy/70 font-medium truncate">${name}</span><span class="font-semibold text-brand ml-2 flex-shrink-0">${fmt(amt)}</span></div>
          <div class="h-1.5 bg-[#e8eaf0] rounded-full overflow-hidden"><div class="h-full bg-brand rounded-full" style="width:${Math.round((amt/maxAmt)*100)}%"></div></div>
        </div>`).join('');
    } catch(e) {}
  };

  window.loadReturnHistory = async function() {
    const invFilter = document.getElementById('ret-hist-investor')?.value || '';
    const tbody = document.getElementById('ret-hist-tbody');
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>`;
    try {
      const url = API.returns.history + '?with_returns=1' + (invFilter ? `&investor_sys_id=${invFilter}` : '');
      const deals = await api(url);
      const rows = [];
      deals.forEach(d => {
        (d.returns || []).forEach(r => {
          rows.push({ ...r, investor_name: d.investor_name, service_name: d.service_name, investment_amount: d.investment_amount, rate: d.custom_rate || d.service_rate });
        });
      });
      rows.sort((a,b) => new Date(b.created_at) - new Date(a.created_at));
      if (!rows.length) { tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-navy/35 text-[13px]">No return disbursements yet.</td></tr>`; return; }
      tbody.innerHTML = rows.map(r => `
        <tr class="border-b border-[#f0f2f7] hover:bg-[#fafafa] transition-colors">
          <td class="px-4 py-3 text-navy/60 text-[11.5px]">${dateStr(r.created_at)}</td>
          <td class="px-4 py-3 font-semibold text-navy">${r.investor_name||r.investor_sys_id}</td>
          <td class="px-4 py-3 text-navy/70">${r.service_name||'—'}</td>
          <td class="px-4 py-3 text-right text-navy/70">${fmt(r.investment_amount)}</td>
          <td class="px-4 py-3 text-right text-navy/60">${r.rate ? r.rate + '%' : '—'}</td>
          <td class="px-4 py-3 text-right font-bold text-brand">${fmt(r.return_amount)}</td>
          <td class="px-4 py-3 text-navy/50 text-[11.5px]">${r.period_start ? dateStr(r.period_start) + ' → ' + dateStr(r.period_end) : '—'}</td>
          <td class="px-4 py-3 text-navy/50">${r.note||'—'}</td>
        </tr>`).join('');
    } catch(e) { tbody.innerHTML = `<tr><td colspan="8" class="text-center py-4 text-red-400">Failed to load.</td></tr>`; }
  };

  window.calculateReturns = async function() {
    _calcResult = null;
    const btn   = document.getElementById('ret-disburse-btn');
    const errEl = document.getElementById('ret-err');
    btn.disabled = true; btn.classList.add('opacity-50','cursor-not-allowed'); btn.classList.remove('cursor-pointer');
    errEl.style.display = 'none';
    const payload = {
      period_start:    document.getElementById('ret-period-start').value,
      period_end:      document.getElementById('ret-period-end').value,
      investor_sys_id: document.getElementById('ret-investor-filter').value || null,
      service_sys_id:  document.getElementById('ret-svc-filter').value || null,
    };
    if (!payload.period_start || !payload.period_end) { errEl.textContent = 'Set both period dates.'; errEl.style.display = 'block'; return; }
    try {
      const result = await api(API.returns.calculate, 'POST', payload);
      _calcResult = result;
      const totalAmt = result.items ? result.items.reduce((s,r) => s+Number(r.return_amount),0) : (result.total||0);
      document.getElementById('ret-preview-rows').innerHTML = (result.items||[]).map(r => `
        <div class="flex items-start justify-between gap-2 text-[12px] bg-white rounded-lg px-3 py-2">
          <div><div class="font-semibold text-navy">${r.investor_name}</div><div class="text-navy/45">${r.service_name} · ${r.rate}% on ${fmt(r.investment_amount)}</div></div>
          <span class="font-bold text-brand flex-shrink-0">${fmt(r.return_amount)}</span>
        </div>`).join('') || '<div class="text-navy/40 text-center text-[12.5px] py-2">No active deals match this filter.</div>';
      document.getElementById('ret-preview-total').textContent = fmt(totalAmt);
      document.getElementById('ret-preview').classList.remove('hidden');
      if ((result.items||[]).length) { btn.disabled=false; btn.classList.remove('opacity-50','cursor-not-allowed'); btn.classList.add('cursor-pointer'); }
    } catch(e) { errEl.textContent = e.message; errEl.style.display = 'block'; }
  };

  window.disburseReturns = async function() {
    if (!_calcResult) { toast('Run Calculate first.', 'error'); return; }
    const errEl = document.getElementById('ret-err');
    errEl.style.display = 'none';
    const payload = { ..._calcResult, note: document.getElementById('ret-note').value.trim(), period_start: document.getElementById('ret-period-start').value, period_end: document.getElementById('ret-period-end').value };
    try {
      await api(API.returns.disburse, 'POST', payload);
      toast('Returns disbursed!', 'success');
      _calcResult = null;
      document.getElementById('ret-preview').classList.add('hidden');
      const btn = document.getElementById('ret-disburse-btn');
      btn.disabled = true; btn.classList.add('opacity-50','cursor-not-allowed');
      loadReturnHistory(); loadReturnKPIs();
    } catch(e) { errEl.textContent = e.message; errEl.style.display = 'block'; }
  };

})();

async function populateDealInvestorSelect() {
  const sel = document.getElementById('deal-investor');
  if (!sel || sel.options.length > 1) return;
  try {
    const investors = await api(API.investors.getAll);
    investors.filter(i => i.status === 'active' || i.status === '1').forEach(inv => {
      const opt = document.createElement('option');
      opt.value = inv.sys_id; opt.textContent = inv.name;
      sel.appendChild(opt);
    });
  } catch(e) {}
}

// ═══════════════════════════════════════════════════
//  INIT
// ═══════════════════════════════════════════════════
// Set today's date as default for P&L form
document.getElementById('pl-date').value = new Date().toISOString().split('T')[0];

// Mobile burger button
if (window.innerWidth <= 768) document.getElementById('burger').style.display = 'block';

// Boot dashboard
renderDashboard();
</script>
</body>
</html>