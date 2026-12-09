<?php
include_once('./authenticate.php');
require_once('../server/db_connection.php');
require_once('../server/director-calculation.php');
$ip_port = @file_get_contents('../ippath.txt');
if (empty($ip_port)) {
    $ip_port = "http://103.104.219.3:898";
}
$base_ip_path = trim($ip_port, "/");

// Director Fixed Quota — single source of truth is app_config
// (director_fixed_quota), read the same way quota-config.php and
// director-calculation.php's getDirectorQuota() read it. The old
// base-price.txt file is no longer used — ownership is headcount-based
// now (100 / active directors), not amount-based, so there is no "base
// unit = 12.5%" relationship anymore. This value is shown only as the
// current fixed contribution amount.
$cleanBasePrice = getDirectorQuota();
$basePrice = number_format($cleanBasePrice, 2);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>TravHub — Director Accounting System</title>

  <!-- Google Fonts -->
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

  <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <!-- TailwindCSS CDN -->
  <script src="https://cdn.tailwindcss.com"></script>

  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>

  <!-- Tailwind Config -->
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
    <link rel="stylesheet" href="../assets/css/directors-dashboard.css">
</head>

<body class="bg-[#F4F4F4] font-sans text-navy flex h-screen overflow-hidden">

<!-- Side overlay -->
<div id="sideOverlay" onclick="closeSidebar()"></div>

<!-- ════════ SIDEBAR ════════ -->
<aside id="sidebar" class="w-64 bg-navy flex flex-col flex-shrink-0 h-screen overflow-y-auto">

  <!-- Logo -->
  <div class="px-5 py-[22px] border-b border-white/[0.07]">
    <div class="flex items-center gap-3">
      <div class="w-9 h-9 rounded-[10px] bg-brand flex items-center justify-center flex-shrink-0">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.5" stroke-linecap="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
      </div>
      <div>
        <div class="text-white font-bold text-base leading-tight">TravHub</div>
        <div class="text-white/35 text-[10px] font-medium tracking-wide">Director Portal</div>
      </div>
    </div>
  </div>

  <!-- Nav -->
  <nav class="flex-1 px-3 py-4 overflow-y-auto">
    <div class="text-[10px] font-semibold tracking-widest uppercase text-white/25 px-3 pt-2 pb-1.5">Main</div>

    <?php
    $navItems = [
      ['id'=>'dashboard',  'label'=>'Dashboard',         'icon'=>'<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>'],
      ['id'=>'settings',   'label'=>'Director Settings', 'icon'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
      ['id'=>'profiles',   'label'=>'Director Profiles', 'icon'=>'<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>'],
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
         onclick="nav('loans')" data-page="loans">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><line x1="12" y1="12" x2="12" y2="16"/><line x1="10" y1="14" x2="14" y2="14"/>
      </svg>
      Director Loans
    </div>

    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5"
         onclick="nav('reinvest')" data-page="reinvest">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
      </svg>
      Reinvestment
    </div>

    <div class="nav-link flex items-center gap-3 px-4 py-[11px] rounded-[10px] text-[13.5px] font-medium text-white/55 cursor-pointer transition-all hover:text-white hover:bg-white/[0.07] my-0.5"
         onclick="nav('clearing')" data-page="clearing">
      <svg class="w-[17px] h-[17px] flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
      </svg>
      Instrument Clearing
      <span id="clearing-badge" class="ml-auto bg-amber-400 text-navy text-[10px] font-bold px-1.5 py-0.5 rounded-full" style="display:none">0</span>
    </div>
  </nav>

  <!-- Bottom user strip -->
  <div class="border-t border-[#334155] p-4">
    <div class="flex items-center justify-between">
      <div class="flex items-center min-w-0 gap-2.5">
        <div class="w-[34px] h-[34px] rounded-[10px] bg-brand flex items-center justify-center text-[13px] font-bold text-navy flex-shrink-0"><?php echo $initialName ?></div>
        <div class="overflow-hidden">
          <p class="text-white font-medium truncate"><?php echo $_SESSION['user_name'] ?></p>
          <p class="text-[#9ca3af] text-xs truncate"><?php echo $_SESSION['designation'] ?></p>
        </div>
      </div>
      <a href="../auth/logout.php" class="flex items-center justify-center w-9 h-9 rounded-lg hover:bg-white/[0.08] transition-colors flex-shrink-0" title="Logout">
        <i class="fa-solid fa-arrow-right-from-bracket text-white/60 text-sm"></i>
      </a>
    </div>
  </div>
</aside>

<!-- ════════ MAIN ════════ -->
<div class="flex-1 flex flex-col h-screen overflow-hidden">

  <!-- Topbar -->
  <header class="bg-white border-b border-[#e8eaf0] px-5 py-[13px] flex items-center justify-between sticky top-0 z-50">
    <div class="flex items-center gap-3">
      <button onclick="openSidebar()" id="burger" class="hidden bg-transparent border-none cursor-pointer p-1 rounded-lg hover:bg-[#f4f4f4] transition-colors">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#1A2039" stroke-width="2" stroke-linecap="round">
          <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <div>
        <div id="pgTitle" class="text-[20px] font-bold text-navy leading-tight">Director's Dashboard</div>
        <div id="pgSub" class="text-xs text-navy/45 font-normal">Overview of all director accounts</div>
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
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">

        <div class="bg-navy rounded-2xl p-5 shadow-sm col-span-2 lg:col-span-1">
          <div class="text-white/55 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Investment</div>
          <div id="d-tot-inv" class="text-white text-[22px] font-bold mb-0.5">—</div>
          <div class="text-white/40 text-xs mb-3">All directors combined</div>
          <div class="flex items-center gap-1.5">
            <div class="w-[20px] h-[20px] rounded-md bg-brand/20 flex items-center justify-center">
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="#50BC81" stroke-width="2.5" stroke-linecap="round"><polyline points="18 15 12 9 6 15"/></svg>
            </div>
            <span class="text-[11px] text-white/50 font-medium">Fixed quota: BDT <?php echo $basePrice; ?> per director</span>
          </div>
        </div>

        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Ownership</div>
          <div id="d-tot-own" class="text-[22px] font-bold text-navy mb-0.5">—</div>
          <div class="text-navy/40 text-xs mb-3">Equal share per active director</div>
          <div class="prog-track"><div class="prog-fill" id="d-own-bar" style="width:0%"></div></div>
        </div>

        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Directors</div>
          <div id="d-tot-dir" class="text-[22px] font-bold text-navy mb-0.5">—</div>
          <div class="text-navy/40 text-xs">Active members</div>
        </div>

        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Fixed Quota</div>
          <div class="text-[22px] font-bold text-navy mb-0.5">BDT <?php echo $basePrice; ?></div>
          <div class="text-navy/40 text-xs">per director</div>
        </div>
      </div>

      <!-- Mid row -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Ownership snapshot -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="flex items-center justify-between mb-4">
            <div class="text-[15px] font-bold text-navy">Ownership Snapshot</div>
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

      <!-- Info banner -->
      <div class="flex items-start gap-3 bg-brand/10 border border-brand/25 rounded-xl px-4 py-3 mb-5">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3da066" stroke-width="2" stroke-linecap="round" class="mt-0.5 flex-shrink-0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <div class="text-[12.5px] text-navy/70">
          <strong class="text-navy">Equal Ownership:</strong> Every active director holds an equal share — Ownership % = 100 ÷ (number of active directors). The amount a director invests does not change their %.
        </div>
      </div>

      <?php if ((string)($_SESSION['role'] ?? '') === '0'): ?>
      <!-- Director Fixed Quota (base contribution amount) — super-admin only -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5 mb-5">
        <div class="flex items-center justify-between mb-1">
          <div class="text-[14.5px] font-bold text-navy">Director Fixed Quota</div>
          <span id="quota-fulfilled-badge" class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-brand/10 text-brand" style="display:none"></span>
        </div>
        <div class="text-[12px] text-navy/50 mb-3">The base contribution amount every director is expected to put in. Changing this here raises it immediately for everyone — use the quota-raise request flow instead if you want directors to catch up gradually.</div>
        <div class="flex items-center gap-2 flex-wrap">
          <div class="relative">
            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-[12px] text-navy/40 font-semibold">BDT</span>
            <input type="number" id="quota-input" min="1" step="0.01"
                   class="pl-11 pr-3 py-2 rounded-lg border border-[#e8eaf0] text-[13px] font-semibold text-navy w-[200px] focus:outline-none focus:border-brand"
                   placeholder="e.g. 12500">
          </div>
          <button onclick="saveDirectorQuota()" class="bg-brand text-white rounded-[10px] font-semibold text-[13px] px-5 py-2 border-none cursor-pointer hover:bg-brand-dark transition-colors">Save</button>
          <span id="quota-current-label" class="text-[12px] text-navy/45"></span>
        </div>
      </div>

      <!-- Bank Charge Rates (auto-suggest config) — super-admin only -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5 mb-5">
        <div class="text-[14.5px] font-bold text-navy mb-1">Bank Charge Rates</div>
        <div class="text-[12px] text-navy/50 mb-3">Auto-suggested charge amount per transfer method on the Invest/Withdraw forms. Users can still override it manually when recording a transaction.</div>
        <div id="charge-rates-rows" class="flex flex-col gap-2"></div>
      </div>
      <?php endif; ?>

      <div class="grid grid-cols-1 lg:grid-cols-[300px_1fr] gap-5">

          <!-- Add Director panel -->
          <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 flex flex-col items-center justify-center gap-4 min-h-[200px] text-center">
            <div class="w-14 h-14 rounded-2xl bg-brand/10 flex items-center justify-center">
              <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#3da066" stroke-width="2" stroke-linecap="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
            </div>
            <div>
              <div class="text-[14.5px] font-bold text-navy mb-1">Add a Director</div>
              <div class="text-[12px] text-navy/50 leading-relaxed">Fill in details across<br>3 simple steps</div>
            </div>
            <button onclick="openAddDirectorWizard()" class="bg-brand text-white rounded-[10px] font-semibold text-[13px] px-6 py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors flex items-center gap-2">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
              Add Director
            </button>
          </div>
        
          <!-- Directors Table -->
          <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
              <div class="text-[16px] font-bold text-navy">Directors</div>
              <div id="s-summary" class="text-[12px] font-medium text-navy/45"></div>
            </div>
            <div class="table-scroll">
              <table>
                <thead>
                  <tr>
                    <th class="th-left">Name</th>
                    <th class="th-right">Investment (BDT)</th>
                    <th class="th-right">Ownership %</th>
                    <th class="th-center">Status</th>
                    <th class="th-center">Actions</th>
                  </tr>
                </thead>
                <tbody id="s-tbody">
                  <tr><td colspan="5" class="text-center py-10 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
    </div>

    <!-- ══ PROFILES ══ -->
    <div id="page-profiles" class="page">
      <div class="grid grid-cols-3 gap-4 mb-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Total Investment</div>
          <div id="p-inv" class="text-2xl font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Total Ownership</div>
          <div id="p-own" class="text-2xl font-bold text-brand">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Directors</div>
          <div id="p-cnt" class="text-2xl font-bold text-navy">—</div>
        </div>
      </div>
      <div id="prof-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <div class="section-loader col-span-4"><div class="spin"></div></div>
      </div>
    </div>

    <!-- ══ PROFIT / LOSS ══ -->
    <div id="page-profitloss" class="page">

      <!-- KPI row -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Revenue</div>
          <div id="pl-rev" class="text-xl font-bold text-[#16a34a]">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">COGS + OpEx</div>
          <div id="pl-tl" class="text-xl font-bold text-red-500">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Net P&L</div>
          <div id="pl-net" class="text-xl font-bold text-navy">—</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Active Days</div>
          <div id="pl-cnt" class="text-xl font-bold text-navy">—</div>
        </div>
      </div>

      <!-- Chart -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 mb-5">

        <!-- Row 1: title + period tabs -->
        <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
          <div id="pl-chart-label" class="text-[16px] font-bold text-navy">Monthly Overview</div>
          <div class="flex items-center gap-1 flex-wrap">
            <?php
              $periods = ['daily'=>'Daily','weekly'=>'Weekly','monthly'=>'Monthly','quarterly'=>'Quarterly','half_yearly'=>'Half-Yearly','yearly'=>'Yearly'];
              foreach($periods as $key => $label):
            ?>
            <button onclick="switchPLPeriod('<?=$key?>')" data-period="<?=$key?>" class="pl-period-btn text-[11.5px] font-semibold px-3 py-1 rounded-lg border border-[#e8eaf0] text-navy/55 hover:border-brand hover:text-brand transition-colors bg-transparent cursor-pointer <?=$key==='monthly'?'border-brand text-brand':''?>">
              <?=$label?>
            </button>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Row 2: carousel navigation + jump-to selector -->
        <div class="flex items-center gap-2 mb-4 flex-wrap">
          <button id="pl-prev-btn" onclick="navPL(1)"
            class="flex items-center gap-1 text-[12px] font-semibold px-3 py-1.5 rounded-lg border border-[#e8eaf0] text-navy/60 hover:border-brand hover:text-brand transition-colors bg-transparent cursor-pointer disabled:opacity-30 disabled:cursor-default">
            ← Prev
          </button>
          <span id="pl-range-label" class="flex-1 text-center text-[13px] font-semibold text-navy/70 min-w-[160px]">Loading…</span>
          <button id="pl-next-btn" onclick="navPL(-1)"
            class="flex items-center gap-1 text-[12px] font-semibold px-3 py-1.5 rounded-lg border border-[#e8eaf0] text-navy/60 hover:border-brand hover:text-brand transition-colors bg-transparent cursor-pointer disabled:opacity-30 disabled:cursor-default">
            Next →
          </button>
          <select id="pl-specific-sel" onchange="setPLSpecific(this.value)"
            class="hidden text-[12px] font-medium px-3 py-1.5 rounded-lg border border-[#e8eaf0] text-navy/70 bg-white cursor-pointer hover:border-brand transition-colors outline-none">
          </select>
        </div>

        <canvas id="plChart" height="200"></canvas>
      </div>

      <!-- Records table -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#f0f2f7] text-[16px] font-bold text-navy">Transaction Records <span class="text-[12px] font-normal text-navy/40">(P&L-relevant entries only)</span></div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="th-left">Date</th>
                <th class="th-right">Amount (BDT)</th>
                <th class="th-center">Account Head</th>
                <th class="th-center">Type</th>
                <th class="th-left">Note</th>
              </tr>
            </thead>
            <tbody id="pl-tbody">
              <tr><td colspan="5" class="text-center py-8 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ LOANS ══ -->
    <div id="page-loans" class="page">

      <!-- KPI row -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-navy rounded-2xl p-5 shadow-sm">
          <div class="text-white/50 text-[11px] font-semibold mb-1 uppercase tracking-wide">Active Loans</div>
          <div id="ln-active-count" class="text-white text-[22px] font-bold mb-0.5">—</div>
          <div class="text-white/35 text-xs">Currently running</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Outstanding</div>
          <div id="ln-outstanding" class="text-[22px] font-bold text-red-500 mb-0.5">—</div>
          <div class="text-navy/40 text-xs">Remaining to repay</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Disbursed</div>
          <div id="ln-total-disbursed" class="text-[22px] font-bold text-navy mb-0.5">—</div>
          <div class="text-navy/40 text-xs">All-time loan amount</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
          <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Fully Settled</div>
          <div id="ln-settled-count" class="text-[22px] font-bold text-brand mb-0.5">—</div>
          <div class="text-navy/40 text-xs">Completed repayments</div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-[340px_1fr] gap-5 mb-5">
        <!-- Create Loan panel -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 h-fit">
          <div class="flex items-center gap-3 mb-5">
            <div class="w-10 h-10 rounded-[12px] bg-brand/10 flex items-center justify-center flex-shrink-0">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3da066" stroke-width="2" stroke-linecap="round"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><line x1="12" y1="12" x2="12" y2="16"/><line x1="10" y1="14" x2="14" y2="14"/></svg>
            </div>
            <div>
              <div class="text-[15px] font-bold text-navy">Issue a Loan</div>
              <div class="text-[11.5px] text-navy/45">Director-to-director internal loan</div>
            </div>
          </div>
          <div class="flex flex-col gap-3">
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Borrower (Director)</label>
              <select id="ln-borrower" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
                <option value="">Select borrower…</option>
              </select>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Lender (Director)</label>
              <select id="ln-lender" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
                <option value="">Select lender…</option>
              </select>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Loan Amount (BDT)</label>
              <input id="ln-amount" type="number" min="1" step="any" placeholder="e.g. 100000"
                class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Repayment % from each Dividend</label>
              <div class="relative">
                <input id="ln-repay-pct" type="number" min="1" max="100" step="0.01" placeholder="e.g. 30"
                  class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 pr-8 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[12px] text-navy/40 font-semibold">%</span>
              </div>
              <div class="text-[11px] text-navy/40 mt-1">Auto-deducted from borrower's dividend on each disbursement.</div>
            </div>
            <div>
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Note (optional)</label>
              <input id="ln-note" type="text" placeholder="Reason or reference…"
                class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
            </div>
            <div id="ln-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2" style="display:none"></div>
            <button onclick="createLoan()" class="w-full bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:opacity-90 transition-opacity mt-1">
              Issue Loan
            </button>
          </div>
        </div>

        <!-- Active Loans cards -->
        <div>
          <div class="flex items-center justify-between mb-3">
            <div class="text-[15px] font-bold text-navy">Active Loans</div>
            <select id="ln-filter" onchange="loadLoans()" class="text-[12px] font-medium border border-[#e8eaf0] rounded-lg px-3 py-1.5 text-navy/70 bg-white outline-none hover:border-brand transition-colors">
              <option value="">All Status</option>
              <option value="active">Active</option>
              <option value="settled">Settled</option>
            </select>
          </div>
          <div id="ln-cards" class="flex flex-col gap-3">
            <div class="flex items-center gap-2 py-6 text-navy/35 text-[13px]">
              <div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…
            </div>
          </div>
        </div>
      </div>

      <!-- Loan history table -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
          <div class="text-[15px] font-bold text-navy">Loan History</div>
          <div class="text-[12px] text-navy/40">All loans — active &amp; settled</div>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr class="border-b border-[#f0f2f7] bg-[#fafafa]">
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Borrower</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Lender</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Amount</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Paid</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Remaining</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Status</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Repay %</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Action</th>
              </tr>
            </thead>
            <tbody id="ln-hist-tbody">
              <tr><td colspan="8" class="text-center py-10 text-navy/35">
                <div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div>
              </td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ REINVESTMENT ══ -->
    <div id="page-reinvest" class="page">

      <div class="grid grid-cols-1 lg:grid-cols-[1fr_280px] gap-5 mb-5">
        <!-- Reinvest form card -->
        <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6">
          <div class="flex items-center justify-between mb-5">
            <div>
              <div class="text-[16px] font-bold text-navy">Collective Reinvestment</div>
              <div class="text-[12px] text-navy/45 mt-0.5">Reinvest dividends or manual cash into director equity</div>
            </div>
            <div class="flex items-center bg-[#F4F4F4] rounded-[10px] p-1 gap-1">
              <button id="ri-src-dividend" onclick="switchReinvestSource('dividend')"
                class="ri-src-btn px-3 py-1.5 rounded-lg text-[12px] font-semibold transition-all bg-white text-navy shadow-sm">
                📈 Dividend
              </button>
              <button id="ri-src-manual" onclick="switchReinvestSource('manual')"
                class="ri-src-btn px-3 py-1.5 rounded-lg text-[12px] font-semibold transition-all text-navy/55">
                💵 Manual
              </button>
            </div>
          </div>

          <div class="mb-4">
            <div class="flex items-center justify-between mb-2">
              <label class="text-[11.5px] font-semibold text-navy/55 uppercase tracking-wide">Select Directors</label>
              <button onclick="toggleAllReinvest()" class="text-[11.5px] font-semibold text-brand hover:underline bg-transparent border-none cursor-pointer">Select All</button>
            </div>
            <div id="ri-dir-grid" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2">
              <div class="col-span-4 text-navy/35 text-[13px] flex items-center gap-2 py-3">
                <div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…
              </div>
            </div>
          </div>

          <div class="mb-4">
            <div class="flex items-center gap-3 mb-3">
              <label class="text-[11.5px] font-semibold text-navy/55 uppercase tracking-wide">Amount Mode</label>
              <div class="flex items-center gap-2">
                <button id="ri-amt-shared" onclick="switchAmtMode('shared')"
                  class="ri-amt-btn text-[11.5px] font-semibold px-3 py-1 rounded-lg border border-brand bg-brand text-white transition-all cursor-pointer">
                  Equal Split
                </button>
                <button id="ri-amt-custom" onclick="switchAmtMode('custom')"
                  class="ri-amt-btn text-[11.5px] font-semibold px-3 py-1 rounded-lg border border-[#e8eaf0] text-navy/55 transition-all cursor-pointer hover:border-brand hover:text-brand">
                  Custom per Director
                </button>
              </div>
            </div>
            <div id="ri-shared-wrap">
              <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Total Amount to Reinvest (BDT)</label>
              <input id="ri-shared-amt" type="number" min="1" step="any" placeholder="Total amount to split equally"
                class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
              <div class="text-[11px] text-navy/40 mt-1">Will be split equally among selected directors.</div>
            </div>
            <div id="ri-custom-wrap" class="hidden">
              <div class="text-[11.5px] font-semibold text-navy/55 mb-2">Individual amounts:</div>
              <div id="ri-custom-inputs" class="flex flex-col gap-2"></div>
            </div>
          </div>

          <div id="ri-dividend-fields" class="mb-4">
            <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Dividend Reference (optional)</label>
            <select id="ri-dividend-ref" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
              <option value="">No reference — standalone reinvestment</option>
            </select>
          </div>

          <div id="ri-manual-fields" class="mb-4 hidden">
            <div class="flex items-start gap-3 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 mb-3">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2" stroke-linecap="round" class="mt-0.5 flex-shrink-0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
              <div class="text-[11.5px] text-amber-800">Manual reinvestment records a cash deposit into director equity. A bank account debit will be recorded.</div>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Bank Account</label>
                <select id="ri-bank-id" class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy bg-white outline-none focus:border-brand transition-colors">
                  <option value="">Select bank…</option>
                </select>
              </div>
              <div>
                <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Bank Name</label>
                <input id="ri-bank-name" type="text" placeholder="e.g. Dutch-Bangla Bank"
                  class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
              </div>
            </div>
          </div>

          <div class="mb-4">
            <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Note (optional)</label>
            <input id="ri-note" type="text" placeholder="Reinvestment purpose or reference…"
              class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
          </div>

          <div id="ri-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3" style="display:none"></div>

          <div class="flex gap-3">
            <button onclick="previewReinvest()" class="flex-1 border border-brand text-brand rounded-[10px] font-semibold text-[13px] py-2.5 bg-transparent cursor-pointer hover:bg-brand hover:text-white transition-colors">
              Preview
            </button>
            <button onclick="submitReinvest()" class="flex-1 bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:opacity-90 transition-opacity">
              Confirm Reinvestment
            </button>
          </div>

          <div id="ri-preview" class="hidden mt-4 bg-[#F4F4F4] rounded-xl p-4">
            <div class="text-[12.5px] font-bold text-navy mb-2">Reinvestment Preview</div>
            <div id="ri-preview-rows" class="flex flex-col gap-1.5"></div>
            <div class="border-t border-[#e8eaf0] mt-3 pt-2 flex items-center justify-between">
              <span class="text-[12px] font-semibold text-navy/55">Total</span>
              <span id="ri-preview-total" class="text-[14px] font-bold text-brand"></span>
            </div>
          </div>
        </div>

        <!-- Right stats -->
        <div class="flex flex-col gap-4">
          <div class="bg-navy rounded-2xl p-5 shadow-sm">
            <div class="text-white/50 text-[11px] font-semibold mb-1 uppercase tracking-wide">Total Reinvested</div>
            <div id="ri-total-amt" class="text-white text-[22px] font-bold mb-0.5">—</div>
            <div class="text-white/35 text-xs">All directors combined</div>
          </div>
          <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
            <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Dividend Reinvests</div>
            <div id="ri-div-count" class="text-[22px] font-bold text-navy mb-0.5">—</div>
            <div class="text-navy/40 text-xs">From dividend redirects</div>
          </div>
          <div class="bg-white rounded-2xl border border-[#e8eaf0] p-5 shadow-sm">
            <div class="text-navy/45 text-[11px] font-semibold mb-1 uppercase tracking-wide">Manual Cash-Ins</div>
            <div id="ri-manual-count" class="text-[22px] font-bold text-navy mb-0.5">—</div>
            <div class="text-navy/40 text-xs">Direct capital injections</div>
          </div>
        </div>
      </div>

      <!-- Reinvestment History -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
          <div class="text-[15px] font-bold text-navy">Reinvestment History</div>
          <select id="ri-hist-filter" onchange="loadReinvestHistory()" class="text-[12px] font-medium border border-[#e8eaf0] rounded-lg px-3 py-1.5 text-navy/70 bg-white outline-none hover:border-brand transition-colors">
            <option value="all">All Sources</option>
            <option value="dividend">Dividend</option>
            <option value="manual">Manual</option>
          </select>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr class="border-b border-[#f0f2f7] bg-[#fafafa]">
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Date</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Director</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Amount</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Source</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Total Investment</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Ownership</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Note</th>
              </tr>
            </thead>
            <tbody id="ri-hist-tbody">
              <tr><td colspan="7" class="text-center py-10 text-navy/35">
                <div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div>
              </td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ══ INSTRUMENT CLEARING ══ -->
    <div id="page-clearing" class="page">
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6">
        <div class="flex items-center justify-between mb-5">
          <div>
            <div class="text-[16px] font-bold text-navy">Director Instrument Clearing</div>
            <div class="text-[12px] text-navy/45 mt-0.5">RTGS / EFT / Cheque / Gateway investments &amp; withdrawals pending clearance</div>
          </div>
          <button onclick="loadPendingInstruments()" class="bg-[#F4F4F4] text-navy rounded-[10px] font-semibold text-[12.5px] px-4 py-2 border-none cursor-pointer hover:bg-[#e8eaf0] transition-colors">⟳ Refresh</button>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-[12.5px]">
            <thead>
              <tr class="border-b border-[#f0f2f7] bg-[#fafafa]">
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Date</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Director</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Type</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Method</th>
                <th class="text-left px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Instrument No.</th>
                <th class="text-right px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Amount</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Status</th>
                <th class="text-center px-4 py-3 font-semibold text-navy/50 uppercase tracking-wide text-[10.5px]">Action</th>
              </tr>
            </thead>
            <tbody id="clearing-tbody">
              <tr><td colspan="8" class="text-center py-10 text-navy/35">
                <div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div>
              </td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Confirm Clear Instrument Modal -->
    <div id="m-clear-instrument" class="modal-bg" onclick="if(event.target===this)closeModal('m-clear-instrument')">
      <div class="modal-box">
        <div class="text-[20px] font-bold text-navy mb-1">Clear Instrument</div>
        <div id="clear-inst-summary" class="text-[13px] text-navy/60 mb-4 font-medium"></div>
        <div class="text-[12.5px] text-navy/50 bg-[#F4F4F4] rounded-xl p-4 mb-4">
          Clearing this instrument will finalize the director's investment/withdrawal, update ownership %, and move the bank balance now. This cannot be undone from here.
        </div>
        <div class="flex flex-col gap-2 mt-2">
          <button onclick="confirmClearInstrument()" class="w-full bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors">Confirm Clear</button>
          <button onclick="closeModal('m-clear-instrument')" class="w-full bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
        </div>
      </div>
    </div>

    <!-- Manual Repay Modal -->
    <div id="m-loan-repay" class="modal-bg" onclick="if(event.target===this)closeModal('m-loan-repay')">
      <div class="modal-box">
        <div class="flex items-center justify-between mb-5">
          <div class="text-[18px] font-bold text-navy">Manual Repayment</div>
          <button onclick="closeModal('m-loan-repay')" class="w-8 h-8 rounded-lg bg-[#F4F4F4] flex items-center justify-center cursor-pointer border-none hover:bg-[#e8eaf0] transition-colors">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#1A2039" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
        <div id="repay-loan-info" class="bg-[#F4F4F4] rounded-xl p-4 mb-4 text-[12.5px]"></div>
        <input type="hidden" id="repay-loan-sys-id" />
        <div class="mb-3">
          <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Repayment Amount (BDT)</label>
          <input id="repay-amount" type="number" min="1" step="any" placeholder="Amount to repay"
            class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
        </div>
        <div class="mb-4">
          <label class="text-[11.5px] font-semibold text-navy/55 mb-1 block">Note (optional)</label>
          <input id="repay-note" type="text" placeholder="Payment reference…"
            class="w-full border border-[#e8eaf0] rounded-[10px] px-3 py-2.5 text-[13px] text-navy outline-none focus:border-brand transition-colors" />
        </div>
        <div id="repay-err" class="text-[12px] text-red-500 font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3" style="display:none"></div>
        <div class="flex flex-col gap-2">
          <button onclick="confirmRepay()" class="w-full bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:opacity-90 transition-opacity">Confirm Repayment</button>
          <button onclick="closeModal('m-loan-repay')" class="w-full bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
        </div>
      </div>
    </div>

    <!-- ══ DIVIDEND ══ -->
    <div id="page-dividend" class="page">

      <!-- Calculator — P&L Month Selector -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-6 mb-5">
        <div class="flex items-center justify-between mb-1">
          <div class="text-[16px] font-bold text-navy">Select P&amp;L Months</div>
          <span id="div-sel-badge" style="display:none" class="text-[12px] font-semibold text-brand bg-brand/10 px-3 py-1 rounded-full"></span>
        </div>
        <div class="text-[11.5px] text-navy/45 mb-4">Select one or more months — their net profits will be summed for dividend calculation.</div>

        <!-- Month checkboxes grid -->
        <div id="div-months-grid" class="grid grid-cols-2 md:grid-cols-3 gap-2 mb-5">
          <div class="col-span-3 flex items-center gap-2 py-4 text-navy/35 text-sm">
            <div class="spin w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full"></div> Loading months…
          </div>
        </div>

        <!-- Totals row -->
        <div id="div-totals-row" style="display:none" class="flex flex-wrap gap-3 items-center bg-[#F4F4F4] rounded-xl px-4 py-3 mb-5">
          <div class="flex-1 min-w-0">
            <div class="text-[11px] font-semibold text-navy/45 uppercase tracking-wide mb-0.5">Selected Net Profit</div>
            <div id="div-sel-total" class="text-[18px] font-bold text-navy">BDT 0.00</div>
          </div>
          <div class="text-[11.5px] text-navy/45">Formula: Dividend = (Ownership% ÷ 100) × Selected Net Profit</div>
        </div>

        <!-- Note + Bank + Disburse -->
        <div class="flex flex-wrap gap-3 items-end pt-4 border-t border-[#f0f2f7]">
          <div class="flex-1 min-w-[200px]">
            <label class="inp-label">Note (optional)</label>
            <input type="text" id="div-note" class="inp" placeholder="e.g. Q1 2025 dividend" />
          </div>
          <div class="flex-1 min-w-[200px]">
            <label class="inp-label">Bank Account <span class="text-red-400">*</span></label>
            <select id="div-bank" class="inp">
              <option value="">— Select Bank Account —</option>
            </select>
          </div>
          <button onclick="disburseDiv()" class="bg-brand text-white rounded-[10px] font-semibold text-[13px] px-5 py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors flex items-center gap-2">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg>
            Disburse &amp; Save
          </button>
        </div>
      </div>

      <!-- Breakdown table -->
      <div class="bg-white rounded-2xl border border-[#e8eaf0] shadow-sm overflow-hidden mb-5">
        <div class="flex items-center justify-between px-5 py-4 border-b border-[#f0f2f7]">
          <div class="text-[16px] font-bold text-navy">Dividend Breakdown</div>
          <div id="div-totbadge" class="text-[12px] font-semibold text-brand"></div>
        </div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="th-left">Director</th>
                <th class="th-right">Investment (BDT)</th>
                <th class="th-right">Ownership %</th>
                <th class="th-right">Dividend (BDT)</th>
              </tr>
            </thead>
            <tbody id="div-tbody"></tbody>
          </table>
          <div id="div-empty" class="flex flex-col items-center justify-center py-10 text-navy/35">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#d4d7e3" stroke-width="1.5" class="mb-2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            <div class="text-[13px] font-medium">Enter a profit amount above to preview.</div>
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
                <th class="th-left">Date</th>
                <th class="th-right">Total Profit</th>
                <th class="th-right">Distributed</th>
                <th class="th-center">Directors</th>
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
      <div class="flex justify-between text-[13px] mb-2">
        <span class="text-navy/50 font-medium">Current Investment</span>
        <span id="mi-cur" class="font-semibold text-navy"></span>
      </div>
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">Current Ownership</span>
        <span id="mi-own" class="font-semibold text-brand"></span>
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
    <div class="form-group">
      <label class="inp-label">Bank Account <span class="text-red-400">*</span></label>
      <select id="mi-bank" class="inp">
        <option value="">— Select Bank Account —</option>
      </select>
    </div>
    <div class="form-group">
      <label class="inp-label">Transfer Type <span class="text-red-400">*</span></label>
      <select id="mi-method" class="inp" onchange="onTransferMethodChange('mi')">
        <option value="cash">Cash</option>
        <option value="npsb">NPSB</option>
        <option value="bftn">BFTN</option>
        <option value="rtgs">RTGS (Instrument — pending clearance)</option>
        <option value="eft">EFT (Instrument — pending clearance)</option>
        <option value="cheque">Cheque (Instrument — pending clearance)</option>
        <option value="gateway">Gateway (Instrument — pending clearance)</option>
      </select>
    </div>
    <div id="mi-instrument-fields" style="display:none">
      <div class="form-group">
        <label class="inp-label">Instrument No.</label>
        <input type="text" id="mi-instrument-no" class="inp" placeholder="Cheque/RTGS/EFT reference no." />
      </div>
      <div class="form-group">
        <label class="inp-label">Instrument Date</label>
        <input type="date" id="mi-instrument-date" class="inp" />
      </div>
    </div>
    <div id="mi-charge-fields" style="display:none">
      <div class="form-group">
        <label class="inp-label">Bank Charge (BDT)</label>
        <input type="number" id="mi-charge-amt" class="inp" placeholder="0.00" min="0" />
      </div>
      <div class="form-group">
        <label class="inp-label">Charge Borne By</label>
        <select id="mi-charge-by" class="inp">
          <option value="director">Director (deducted from investment)</option>
          <option value="company">Company (deducted from company bank)</option>
        </select>
      </div>
    </div>
    <div id="mi-prev" class="bg-brand/10 border border-brand/25 rounded-xl p-4 mb-4" style="display:none">
      <div class="flex justify-between text-[13px] mb-2">
        <span class="text-navy/50 font-medium">New Investment</span>
        <span id="mi-ni" class="font-bold text-navy"></span>
      </div>
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">New Ownership</span>
        <span id="mi-no" class="font-bold text-brand"></span>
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
      <div class="flex justify-between text-[13px] mb-2">
        <span class="text-navy/50 font-medium">Current Investment</span>
        <span id="mw-cur" class="font-semibold text-navy"></span>
      </div>
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">Current Ownership</span>
        <span id="mw-own" class="font-semibold text-brand"></span>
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
    <div class="form-group">
      <label class="inp-label">Bank Account <span class="text-red-400">*</span></label>
      <select id="mw-bank" class="inp">
        <option value="">— Select Bank Account —</option>
      </select>
    </div>
    <div class="form-group">
      <label class="inp-label">Transfer Type <span class="text-red-400">*</span></label>
      <select id="mw-method" class="inp" onchange="onTransferMethodChange('mw')">
        <option value="cash">Cash</option>
        <option value="npsb">NPSB</option>
        <option value="bftn">BFTN</option>
        <option value="rtgs">RTGS (Instrument — pending clearance)</option>
        <option value="eft">EFT (Instrument — pending clearance)</option>
        <option value="cheque">Cheque (Instrument — pending clearance)</option>
        <option value="gateway">Gateway (Instrument — pending clearance)</option>
      </select>
    </div>
    <div id="mw-instrument-fields" style="display:none">
      <div class="form-group">
        <label class="inp-label">Instrument No.</label>
        <input type="text" id="mw-instrument-no" class="inp" placeholder="Cheque/RTGS/EFT reference no." />
      </div>
      <div class="form-group">
        <label class="inp-label">Instrument Date</label>
        <input type="date" id="mw-instrument-date" class="inp" />
      </div>
    </div>
    <div id="mw-charge-fields" style="display:none">
      <div class="form-group">
        <label class="inp-label">Bank Charge (BDT)</label>
        <input type="number" id="mw-charge-amt" class="inp" placeholder="0.00" min="0" />
      </div>
      <div class="form-group">
        <label class="inp-label">Charge Borne By</label>
        <select id="mw-charge-by" class="inp">
          <option value="director">Director (deducted from payout)</option>
          <option value="company">Company (deducted from company bank)</option>
        </select>
      </div>
    </div>
    <div id="mw-prev" class="bg-red-50 border border-red-100 rounded-xl p-4 mb-3" style="display:none">
      <div class="flex justify-between text-[13px] mb-2">
        <span class="text-navy/50 font-medium">New Investment</span>
        <span id="mw-ni" class="font-bold text-navy"></span>
      </div>
      <div class="flex justify-between text-[13px]">
        <span class="text-navy/50 font-medium">New Ownership</span>
        <span id="mw-no" class="font-bold text-red-500"></span>
      </div>
    </div>
    <div id="mw-err" class="text-red-500 text-[12.5px] font-medium bg-red-50 border border-red-100 rounded-lg px-3 py-2 mb-3" style="display:none">Amount exceeds current investment.</div>
    <div class="flex flex-col gap-2 mt-2">
      <button onclick="confirmWithdraw()" class="w-full bg-red-500 text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-red-600 transition-colors">Confirm Withdraw</button>
      <button onclick="closeModal('m-withdraw')" class="w-full bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors">Cancel</button>
    </div>
  </div>
</div>

<!-- ── Profile / Transaction History ── -->
<div id="m-profile" class="modal-bg" onclick="if(event.target===this)closeModal('m-profile')">
  <div class="modal-box modal-box-lg">
    <!-- Header -->
    <div class="flex items-center gap-4 mb-4">
      <div id="pm-av" class="w-[52px] h-[52px] rounded-[14px] flex items-center justify-center text-[22px] font-bold text-white flex-shrink-0"></div>
      <div class="flex-1 min-w-0">
        <div id="pm-name" class="text-[18px] font-bold text-navy truncate"></div>
        <div id="pm-own" class="text-[12.5px] text-navy/50 font-medium"></div>
      </div>
      <button onclick="closeModal('m-profile')" class="w-8 h-8 rounded-lg bg-[#F4F4F4] flex items-center justify-center cursor-pointer border-none hover:bg-[#e8eaf0] transition-colors flex-shrink-0">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#1A2039" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </button>
    </div>
    <!-- Tabs -->
    <div class="flex border-b border-[#f0f2f7] mb-4">
      <button onclick="switchProfileTab('overview')" id="pt-overview-btn" class="px-4 py-2 text-[13px] font-semibold text-brand border-b-2 border-brand -mb-px cursor-pointer bg-transparent">Overview</button>
      <button onclick="switchProfileTab('statement')" id="pt-statement-btn" class="px-4 py-2 text-[13px] font-semibold text-navy/45 border-b-2 border-transparent -mb-px cursor-pointer bg-transparent hover:text-navy transition-colors">Statement</button>
    </div>

    <!-- Overview tab -->
    <div id="pt-overview">
      <div class="grid grid-cols-2 gap-3 mb-4">
        <div class="bg-[#F4F4F4] rounded-xl p-4">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Investment</div>
          <div id="pm-inv" class="text-[16px] font-bold text-navy"></div>
        </div>
        <div class="bg-[#F4F4F4] rounded-xl p-4">
          <div class="text-[11px] font-semibold text-navy/45 mb-1 uppercase tracking-wide">Ownership</div>
          <div id="pm-pct" class="text-[16px] font-bold text-brand"></div>
        </div>
      </div>
      <div class="text-[13px] font-bold text-navy mb-3">Recent Transactions</div>
      <div id="pm-hist" class="flex flex-col gap-2 max-h-[260px] overflow-y-auto"></div>
    </div>

    <!-- Statement tab -->
    <div id="pt-statement" style="display:none">
      <div id="pm-stmt-wrap" class="max-h-[400px] overflow-y-auto">
        <table class="w-full text-[12.5px]">
          <thead>
            <tr class="border-b border-[#f0f2f7]">
              <th class="th-left py-2">Date</th>
              <th class="th-left py-2">Type</th>
              <th class="th-left py-2">Note</th>
              <th class="th-right py-2">Amount (BDT)</th>
            </tr>
          </thead>
          <tbody id="pm-stmt-tbody">
            <tr><td colspan="4" class="text-center py-6 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ── Delete confirmation ── -->
<div id="m-delete" class="modal-bg" onclick="if(event.target===this)closeModal('m-delete')">
  <div class="modal-box">
    <div class="w-12 h-12 rounded-[14px] bg-red-50 flex items-center justify-center mb-4">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2" stroke-linecap="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
    </div>
    <div class="text-[18px] font-bold text-navy mb-2">Deactivate Director?</div>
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
            <th class="th-left">Director</th>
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

<!-- ── Add Director Wizard ── -->
<div id="m-add-director" class="modal-bg" onclick="if(event.target===this)closeAddDirectorWizard()">
  <div class="modal-box modal-box-lg" style="max-width:520px;position:relative">
    <!-- Close -->
    <button onclick="closeAddDirectorWizard()" class="w-8 h-8 rounded-lg bg-[#F4F4F4] flex items-center justify-center cursor-pointer border-none hover:bg-[#e8eaf0] transition-colors" style="position:absolute;top:20px;right:20px">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#1A2039" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </button>
    <input type="hidden" id="wz-edit-id" value="" />

    <!-- Step indicator -->
    <div class="flex gap-2 mb-6 mt-1">
      <div id="wz-ind-1" class="flex items-center gap-1.5 text-[12px] font-semibold text-brand">
        <div class="w-5 h-5 rounded-full bg-brand text-white flex items-center justify-center text-[10px] font-bold">1</div> Basic Info
      </div>
      <div class="flex-1 flex items-center"><div class="h-px bg-[#e8eaf0] w-full"></div></div>
      <div id="wz-ind-2" class="flex items-center gap-1.5 text-[12px] font-semibold text-navy/40">
        <div class="w-5 h-5 rounded-full bg-[#e8eaf0] text-navy/40 flex items-center justify-center text-[10px] font-bold" id="wz-num-2">2</div> Address
      </div>
      <div class="flex-1 flex items-center"><div class="h-px bg-[#e8eaf0] w-full"></div></div>
      <div id="wz-ind-3" class="flex items-center gap-1.5 text-[12px] font-semibold text-navy/40">
        <div class="w-5 h-5 rounded-full bg-[#e8eaf0] text-navy/40 flex items-center justify-center text-[10px] font-bold" id="wz-num-3">3</div> Investment
      </div>
    </div>

    <!-- Step 1: Basic Info -->
    <div id="wz-step-1">
      <div class="text-[15px] font-bold text-navy mb-4">Basic Information</div>
      <div class="form-group">
        <label class="inp-label">Full Name *</label>
        <input type="text" id="wz-name" class="inp" placeholder="e.g. Arif Rahman" />
      </div>
      <div class="form-group">
        <label class="inp-label">Email *</label>
        <input type="email" id="wz-email" class="inp" placeholder="e.g. arif@example.com" />
      </div>
      <div class="form-group">
        <label class="inp-label">Phone *</label>
        <input type="text" id="wz-phone" class="inp" placeholder="e.g. 01700000000" />
      </div>
    </div>

    <!-- Step 2: Address -->
    <div id="wz-step-2" style="display:none">
      <div class="text-[15px] font-bold text-navy mb-4">Address <span class="text-[12px] font-normal text-navy/40">(optional)</span></div>
      <div class="grid grid-cols-2 gap-3">
        <div class="form-group col-span-2">
          <label class="inp-label">Address Line 1</label>
          <input type="text" id="wz-addr1" class="inp" placeholder="e.g. House #12, Road #5" />
        </div>
        <div class="form-group col-span-2">
          <label class="inp-label">Address Line 2</label>
          <input type="text" id="wz-addr2" class="inp" placeholder="e.g. Sector #10" />
        </div>
        <div class="form-group">
          <label class="inp-label">City</label>
          <input type="text" id="wz-city" class="inp" placeholder="e.g. Dhaka" />
        </div>
        <div class="form-group">
          <label class="inp-label">State / Division</label>
          <input type="text" id="wz-state" class="inp" placeholder="e.g. Dhaka Division" />
        </div>
        <div class="form-group">
          <label class="inp-label">ZIP Code</label>
          <input type="text" id="wz-zip" class="inp" placeholder="e.g. 1212" />
        </div>
        <div class="form-group">
          <label class="inp-label">Country</label>
          <input type="text" id="wz-country" class="inp" placeholder="e.g. Bangladesh" />
        </div>
      </div>
    </div>

    <!-- Step 3: Investment + Bank + Status -->
    <div id="wz-step-3" style="display:none">
      <div class="text-[15px] font-bold text-navy mb-4">Investment &amp; Status</div>
      <div class="form-group">
        <label class="inp-label">Initial Investment Amount (BDT) *</label>
        <input type="number" id="wz-invest" class="inp" placeholder="e.g. 1200000" min="0" oninput="wzInvestPreview()" />
      </div>
      <div class="form-group">
        <label class="inp-label">Bank Account <span class="text-red-400">*</span></label>
        <select id="wz-bank" class="inp">
          <option value="">— Select Bank Account —</option>
        </select>
        <div class="text-[11px] text-navy/40 mt-1">The investment will be deposited into this account.</div>
      </div>
      <!-- Ownership preview -->
      <div id="wz-own-preview" class="bg-brand/8 border border-brand/20 rounded-xl p-3 mb-4" style="display:none">
        <div class="flex justify-between text-[12.5px]">
          <span class="text-navy/55 font-medium">Ownership</span>
          <span id="wz-own-pct" class="font-bold text-brand"></span>
        </div>
      </div>
      <div class="form-group">
        <label class="inp-label">Status</label>
        <select id="wz-status" class="inp">
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
          <option value="suspended">Suspended</option>
        </select>
      </div>
    </div>

    <!-- Navigation -->
    <div class="flex gap-2 mt-5">
      <button id="wz-back-btn" onclick="wizardBack()" class="flex-1 bg-transparent text-navy border border-[#d4d7e3] rounded-[10px] font-semibold text-[13px] py-2.5 cursor-pointer hover:border-navy transition-colors" style="display:none">← Back</button>
      <button id="wz-next-btn" onclick="wizardNext()" class="flex-1 bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors">Next →</button>
      <button id="wz-save-btn" onclick="saveDirWizard()" class="flex-1 bg-brand text-white rounded-[10px] font-semibold text-[13px] py-2.5 border-none cursor-pointer hover:bg-brand-dark transition-colors flex items-center justify-center gap-2" style="display:none">
        <span id="wz-save-lbl">Add Director</span>
      </button>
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
  directors: {
    getAll:  '../api/directors/get-all.php',
    create:  '../api/directors/store-from-dashboard.php',
    update:  '../api/directors/update.php',
    delete:  '../api/directors/delete.php',
    summary: '../api/directors/summary.php',
    details: id => `../api/directors/details.php?id=${id}`,
    quotaConfig:     '../api/directors/quota-config.php',
    quotaRaise:      '../api/directors/quota-raise-request.php',
    quotaFulfillment:'../api/directors/quota-fulfillment.php',
    pendingInstruments: '../api/directors/pending-instruments.php',
    clearInstrument:    '../api/directors/clear-instrument.php',
    chargeRates:        '../api/directors/charge-rates.php',
  },
  tx: {
    get:      id => `../api/director_transactions/get.php?director_id=${id}`,
    invest:   '../api/director_transactions/invest.php',
    withdraw: '../api/director_transactions/withdraw.php',
  },
  pl: {
    chart:    (p, pg = 0, sp = null) => `../api/profit-loss/chart-data.php?period=${p}&page=${pg}` + (sp ? `&specific=${encodeURIComponent(sp)}` : ''),
    snapshot: '../api/profit-loss/get.php',
    months:   '../api/dividends/pl-months.php',
  },
  div: {
    calculate: '../api/dividends/calculate.php',
    disburse:  '../api/dividends/disburse.php',
    history:   '../api/dividends/history.php',
    details:  id => `../api/dividends/details.php?sys_id=${id}`,
  },
  accounts: {
    transactionable: '../api/accounts/all-trxnable-accounts.php',
  },
  loans: {
    create : '../api/director_loans/create.php',
    all    : '../api/director_loans/all-loans.php',
    repay  : '../api/director_loans/repay.php',
  },
  reinvest: {
    submit  : '../api/director_transactions/collective-reinvest.php',
    history : '../api/director_transactions/reinvest-history.php',
  },
};

// ── State ────────────────────────────────────────────────────────────────────
// Director Fixed Quota (BDT) — the base contribution amount, read from
// app_config.director_fixed_quota via quota-config.php. This is NOT used
// for ownership % anymore (see own() below) — ownership is headcount-based.
const BASE_PRICE = <?php echo (float)$cleanBasePrice; ?>;
let S = { dirs: [], summary: {}, plChart: null, bankAccounts: [] };
let modalTarget = null;
const AV = ['#50BC81','#3b82f6','#f59e0b','#ef4444','#8b5cf6','#06b6d4','#ec4899','#14b8a6'];

// ── Helpers ───────────────────────────────────────────────────────────────────
const fmt   = v => 'BDT ' + Number(v).toLocaleString('en-BD', {minimumFractionDigits:2, maximumFractionDigits:2});
const pct   = v => (Number(v)||0).toFixed(4) + '%';
// Ownership is headcount-based now (100 / active directors) — the amount
// invested does NOT change it. This replaces the old unit-based formula
// (inv/BASE_PRICE)*12.5, which no longer matches how the backend
// (director-calculation.php's calcOwnership()) actually computes it.
// Preview functions call this just to show "ownership stays the same".
const own = () => S.dirs.length ? round4(100 / S.dirs.length) : 0;
const round4 = v => Math.round(v * 10000) / 10000;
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

// ── Bank Accounts ─────────────────────────────────────────────────────────────
async function loadBankAccounts() {
  try {
    const res = await fetch(API.accounts.transactionable);
    const json = await res.json();
    S.bankAccounts = json.accounts || [];
  } catch(e) {
    console.warn('Could not load bank accounts:', e.message);
    S.bankAccounts = [];
  }
}

function populateBankSelect(selectId) {
  const sel = document.getElementById(selectId);
  if (!sel) return;
  sel.innerHTML = '<option value="">— Select Bank Account —</option>';
  S.bankAccounts.forEach(acc => {
    const opt = document.createElement('option');
    opt.value = acc.sys_id;
    opt.textContent = acc.acc_name + (acc.account_code ? ' — ' + acc.account_code : '');
    sel.appendChild(opt);
  });
}

// ── Navigation ───────────────────────────────────────────────────────────────
const pageTitles = {
  dashboard: ['Director\'s Dashboard','Overview of all director accounts'],
  settings:  ['Director Settings','Add or manage director investment accounts'],
  profiles:  ['Director Profiles','Detailed view of each director'],
  profitloss:['Profit / Loss','Track financial performance over time'],
  dividend:  ['Dividend','Calculate & disburse director dividends'],
  loans:     ['Director Loans','Issue & track director-to-director loans'],
  reinvest:  ['Reinvestment','Reinvest dividends or manual cash into equity'],
  clearing:  ['Instrument Clearing','Clear pending RTGS/EFT/Cheque/Gateway director transactions'],
};

function nav(page) {
    document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
    document.getElementById('page-' + page).classList.add('active');
    document.querySelector(`.nav-link[data-page="${page}"]`).classList.add('active');
    const [title, sub] = pageTitles[page] || ['',''];
    document.getElementById('pgTitle').textContent = title;
    document.getElementById('pgSub').textContent   = sub;
    closeSidebar();
    // Load data per page
    if (page === 'dashboard')   renderDashboard();
    if (page === 'settings')    renderSettings();
    if (page === 'profiles')    renderProfiles();
    if (page === 'profitloss')  { plPeriod = 'monthly'; plPage = 0; loadPL(); }
    if (page === 'dividend')    { loadDivMonths(); loadDivHistory(); populateBankSelect('div-bank'); }
    if (page === 'loans')       { loadLoans(); populateLoanDirectorSelects(); }
    if (page === 'reinvest')    { loadReinvestData(); populateBankSelect('ri-bank-id'); }
    if (page === 'clearing')    loadPendingInstruments();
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
      api(API.directors.summary),
      api(API.directors.getAll)
    ]);
    S.dirs = dirs;

    document.getElementById('d-tot-inv').textContent = fmt(sum.total_investment);
    document.getElementById('d-tot-own').textContent = pct(sum.total_ownership);
    document.getElementById('d-tot-dir').textContent = sum.total_directors;
    const ownPct = Math.min((sum.total_ownership / 100) * 100, 100);
    document.getElementById('d-own-bar').style.width = ownPct + '%';

    // Ownership snapshot bars
    const snap = document.getElementById('d-snap');
    if (!dirs.length) { snap.innerHTML = '<div class="text-center py-6 text-navy/35 text-sm">No directors yet.</div>'; return; }
    snap.innerHTML = dirs.slice(0,6).map((d,i) => {
      const o = d.ownership_percent;
      const barW = Math.min((o / 100) * 100, 100);
      return `<div class="own-row">
        <div class="w-6 h-6 rounded-md flex items-center justify-center text-[10px] font-bold text-white flex-shrink-0" style="background:${avCol(i)}">${avLtr(d.name)}</div>
        <div class="own-name">${d.name}</div>
        <div class="flex-1 min-w-0"><div class="prog-track"><div class="prog-fill" style="width:${barW}%"></div></div></div>
        <div class="own-pct">${pct(o)}</div>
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
  loadDirectorQuota();
  renderChargeRatesPanel();
  try {
    S.dirs = await api(API.directors.getAll);
    const tbody = document.getElementById('s-tbody');
    const totalInv = S.dirs.reduce((a,d) => a + d.total_investment, 0);
    document.getElementById('s-summary').textContent =
      `${S.dirs.length} director${S.dirs.length!==1?'s':''} · ${fmt(totalInv)} total`;

    if (!S.dirs.length) {
      tbody.innerHTML = '<tr><td colspan="5" class="text-center py-10 text-navy/35 text-sm">No directors yet. Add one!</td></tr>';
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
        <td class="right font-bold text-brand">${pct(d.ownership_percent)}</td>
        <td class="center"><span class="badge-${d.status}">${d.status}</span></td>
        <td class="center">
          <div class="flex items-center justify-center gap-1.5">
            <button onclick="openInvest(${d.id})" title="Add Investment" class="w-7 h-7 rounded-lg bg-brand/10 text-brand flex items-center justify-center cursor-pointer border-none hover:bg-brand/20 transition-colors text-[11px] font-bold">+</button>
            <button onclick="openWithdraw(${d.id})" title="Withdraw" class="w-7 h-7 rounded-lg bg-red-50 text-red-500 flex items-center justify-center cursor-pointer border-none hover:bg-red-100 transition-colors text-[11px] font-bold">−</button>
            <button onclick="editDir(${d.id})" title="Edit" class="w-7 h-7 rounded-lg bg-[#F4F4F4] text-navy/60 flex items-center justify-center cursor-pointer border-none hover:bg-[#e8eaf0] transition-colors">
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

// ── Director Fixed Quota (base contribution amount) ───────────────────────────
async function loadDirectorQuota() {
  const input = document.getElementById('quota-input');
  if (!input) return; // not rendered for this user (non-super-admin)
  try {
    const data = await api(API.directors.quotaConfig);
    input.value = data.director_fixed_quota;
    document.getElementById('quota-current-label').textContent =
      `Current: ${fmt(data.director_fixed_quota)} · ${data.active_directors} active director${data.active_directors!==1?'s':''}`;
  } catch(e) {
    document.getElementById('quota-current-label').textContent = 'Could not load current quota.';
  }
}

async function saveDirectorQuota() {
  const input = document.getElementById('quota-input');
  const val = parseFloat(input.value);
  if (!val || val <= 0) { toast('Enter a valid quota amount', 'error'); return; }
  try {
    const data = await api(API.directors.quotaConfig, 'POST', { director_fixed_quota: val });
    toast(data.message || 'Quota updated', 'success');
    loadDirectorQuota();
  } catch(e) { toast('Failed to update quota: ' + e.message, 'error'); }
}

// ═══════════════════════════════════════════════════
//  ADD DIRECTOR WIZARD
// ═══════════════════════════════════════════════════
let wzStep = 1;

function openAddDirectorWizard(id = null) {
  wzStep = 1;
  document.getElementById('wz-edit-id').value = id || '';

  // Clear all fields
  ['wz-name','wz-email','wz-phone','wz-addr1','wz-addr2','wz-city','wz-state','wz-zip','wz-country'].forEach(f => {
    const el = document.getElementById(f); if (el) el.value = '';
  });
  document.getElementById('wz-invest').value = '';
  document.getElementById('wz-status').value = 'active';
  document.getElementById('wz-own-preview').style.display = 'none';

  // If editing — pre-fill from S.dirs
  if (id) {
    const d = S.dirs.find(d => d.id == id);
    if (d) {
      document.getElementById('wz-name').value  = d.name  || '';
      document.getElementById('wz-email').value = d.email || '';
      document.getElementById('wz-phone').value = d.phone || '';
      document.getElementById('wz-status').value = d.status || 'active';
      // Address — parse from JSON if available
      try {
        const addr = typeof d.address === 'string' ? JSON.parse(d.address) : (d.address || {});
        document.getElementById('wz-addr1').value  = addr.address_line_1 || '';
        document.getElementById('wz-addr2').value  = addr.address_line_2 || '';
        document.getElementById('wz-city').value   = addr.city           || '';
        document.getElementById('wz-state').value  = addr.state          || '';
        document.getElementById('wz-zip').value    = addr.zip_code       || '';
        document.getElementById('wz-country').value= addr.country        || '';
      } catch(e) {}
      // For edit — no bank required; hide bank field on step 3
      document.getElementById('wz-save-lbl').textContent = 'Save Changes';
    }
  } else {
    document.getElementById('wz-save-lbl').textContent = 'Add Director';
  }

  populateBankSelect('wz-bank');
  wzRenderStep();
  openModal('m-add-director');
  setTimeout(() => document.getElementById('wz-name').focus(), 200);
}

function closeAddDirectorWizard() {
  closeModal('m-add-director');
  wzStep = 1;
}

function wzRenderStep() {
  [1,2,3].forEach(n => {
    document.getElementById(`wz-step-${n}`).style.display = n === wzStep ? '' : 'none';
    const ind = document.getElementById(`wz-ind-${n}`);
    const num = document.getElementById(`wz-num-${n}`);
    if (n < wzStep) {
      ind.className = 'flex items-center gap-1.5 text-[12px] font-semibold text-brand';
      if (num) { num.className = 'w-5 h-5 rounded-full bg-brand text-white flex items-center justify-center text-[10px] font-bold'; num.textContent = '✓'; }
    } else if (n === wzStep) {
      ind.className = 'flex items-center gap-1.5 text-[12px] font-semibold text-brand';
      if (num) { num.className = 'w-5 h-5 rounded-full bg-brand text-white flex items-center justify-center text-[10px] font-bold'; num.textContent = n; }
    } else {
      ind.className = 'flex items-center gap-1.5 text-[12px] font-semibold text-navy/40';
      if (num) { num.className = 'w-5 h-5 rounded-full bg-[#e8eaf0] text-navy/40 flex items-center justify-center text-[10px] font-bold'; num.textContent = n; }
    }
  });
  document.getElementById('wz-back-btn').style.display = wzStep > 1 ? '' : 'none';
  document.getElementById('wz-next-btn').style.display = wzStep < 3 ? '' : 'none';
  document.getElementById('wz-save-btn').style.display = wzStep === 3 ? '' : 'none';

  // On edit, hide bank account field (bank already set at creation)
  const isEdit = !!document.getElementById('wz-edit-id').value;
  if (wzStep === 3) {
    const bankGroup = document.getElementById('wz-bank').closest('.form-group');
    if (bankGroup) bankGroup.style.display = isEdit ? 'none' : '';
  }
}

function wizardNext() {
  if (wzStep === 1) {
    const name  = document.getElementById('wz-name').value.trim();
    const email = document.getElementById('wz-email').value.trim();
    const phone = document.getElementById('wz-phone').value.trim();
    if (!name)  { toast('Name is required', 'warn'); return; }
    if (!email) { toast('Email is required', 'warn'); return; }
    if (!phone) { toast('Phone is required', 'warn'); return; }
  }
  if (wzStep < 3) { wzStep++; wzRenderStep(); }
}

function wizardBack() {
  if (wzStep > 1) { wzStep--; wzRenderStep(); }
}

function wzInvestPreview() {
  const inv  = parseFloat(document.getElementById('wz-invest').value) || 0;
  const prev = document.getElementById('wz-own-preview');
  if (inv > 0) {
    // Adding a new director changes the headcount (n+1), so ownership %
    // is recalculated for the new total — it is NOT based on the amount.
    const isEdit = !!document.getElementById('wz-edit-id').value;
    const newCount = S.dirs.length + (isEdit ? 0 : 1);
    document.getElementById('wz-own-pct').textContent = pct(newCount ? round4(100 / newCount) : 0);
    prev.style.display = '';
  } else {
    prev.style.display = 'none';
  }
}

async function saveDirWizard() {
  const editId     = document.getElementById('wz-edit-id').value;
  const name       = document.getElementById('wz-name').value.trim();
  const email      = document.getElementById('wz-email').value.trim();
  const phone      = document.getElementById('wz-phone').value.trim();
  const investAmount = document.getElementById('wz-invest').value.trim();
  const bankId     = document.getElementById('wz-bank').value;
  const address_01 = document.getElementById('wz-addr1').value.trim();
  const address_02 = document.getElementById('wz-addr2').value.trim();
  const address_city    = document.getElementById('wz-city').value.trim();
  const address_state   = document.getElementById('wz-state').value.trim();
  const address_zip     = document.getElementById('wz-zip').value.trim();
  const address_country = document.getElementById('wz-country').value.trim();
  const status          = document.getElementById('wz-status').value;

  if (!editId && !investAmount) { toast('Investment amount is required', 'warn'); return; }
  if (!editId && !bankId)       { toast('Please select a bank account', 'warn'); return; }

  const btn = document.getElementById('wz-save-btn');
  btn.disabled = true;
  btn.innerHTML = '<div class="spin w-4 h-4 border-2 border-white/40 border-t-white rounded-full"></div>';

  try {
    if (editId) {
      await api(API.directors.update, 'POST', {
        id: parseInt(editId), name, email, phone,
        investAmount: investAmount || undefined,
        address_01, address_02, address_city, address_zip, address_state, address_country, status
      });
      toast(`${name} updated!`, 'success');
    } else {
      await api(API.directors.create, 'POST', {
        name, email, phone, investAmount, bank_account_id: bankId,
        address_01, address_02, address_city, address_zip, address_state, address_country, status
      });
      toast(`${name} added!`, 'success');
    }
    closeAddDirectorWizard();
    renderSettings();
    if (document.getElementById('page-dashboard').classList.contains('active')) renderDashboard();
  } catch(e) {
    toast(e.message, 'error');
  } finally {
    btn.disabled = false;
    btn.innerHTML = `<span id="wz-save-lbl">${editId ? 'Save Changes' : 'Add Director'}</span>`;
  }
}

// Keep editDir as alias for wizard
function editDir(id) { openAddDirectorWizard(id); }
function cancelEdit() { closeAddDirectorWizard(); }
function saveDir()    { saveDirWizard(); }

// ═══════════════════════════════════════════════════
//  PROFILES
// ═══════════════════════════════════════════════════
async function renderProfiles() {
    const grid = document.getElementById('prof-grid');
    grid.innerHTML = '<div class="section-loader col-span-4"><div class="spin"></div></div>';
    
    try {
        S.dirs = await api(API.directors.getAll);
        
        // console.log(S.dirs)
        
        const totalInv = S.dirs.reduce((a,d) => a + d.total_investment, 0);
        const totalOwn = S.dirs.reduce((a,d) => a + d.ownership_percent, 0);
        
        document.getElementById('p-inv').textContent = fmt(totalInv);
        document.getElementById('p-own').textContent = pct(totalOwn);
        document.getElementById('p-cnt').textContent = S.dirs.length;
        
        if (!S.dirs.length) {
          grid.innerHTML = '<div class="col-span-4 text-center py-12 text-navy/35 text-sm">No directors found.</div>';
          return;
    }
    
    grid.innerHTML = S.dirs.map((d,i) => `
      <div class="prof-card bg-white rounded-2xl border border-[#e8eaf0] shadow-sm p-5 cursor-pointer hover:shadow-md transition-all hover:-translate-y-0.5"
           data-name="${d.name}" onclick="openProfile('${d.sys_id}')">
        <div class="flex items-center gap-3 mb-4">
          <div class="w-11 h-11 rounded-[12px] flex items-center justify-center text-[18px] font-bold text-white flex-shrink-0" style="background:${avCol(i)}">${avLtr(d.name)}</div>
          <div class="flex-1 min-w-0">
            <div class="font-bold text-[14px] text-navy truncate">${d.name}</div>
            <div class="text-[11px] text-navy/40 truncate">${d.sys_id}</div>
          </div>
          <span class="badge-${d.status}">${d.status}</span>
        </div>
        <div class="grid grid-cols-2 gap-3 mb-4">
          <div class="bg-[#F4F4F4] rounded-xl p-3">
            <div class="text-[10px] font-semibold text-navy/40 mb-0.5 uppercase tracking-wide">Investment</div>
            <div class="text-[13px] font-bold text-navy">${fmt(d.total_investment)}</div>
          </div>
          <div class="bg-brand/10 rounded-xl p-3">
            <div class="text-[10px] font-semibold text-navy/40 mb-0.5 uppercase tracking-wide">Ownership</div>
            <div class="text-[13px] font-bold text-brand">${pct(d.ownership_percent)}</div>
          </div>
        </div>
        <div class="prog-track"><div class="prog-fill" style="width:${Math.min((d.ownership_percent/100)*100,100)}%"></div></div>
        <div class="flex gap-2 mt-3">
          <button onclick="event.stopPropagation();openInvest(${d.id})" class="flex-1 bg-brand/10 text-brand border-none rounded-lg py-1.5 text-[11.5px] font-semibold cursor-pointer hover:bg-brand/20 transition-colors">Invest</button>
          <button onclick="event.stopPropagation();openWithdraw(${d.id})" class="flex-1 bg-red-50 text-red-500 border-none rounded-lg py-1.5 text-[11.5px] font-semibold cursor-pointer hover:bg-red-100 transition-colors">Withdraw</button>
        </div>
      </div>
    `).join('');
    } catch(e) { grid.innerHTML = '<div class="col-span-4 text-center py-8 text-red-400">Failed to load profiles.</div>'; }
}

// ── Profile modal ─────────────────────────────────────────────────────────────
function switchProfileTab(tab) {
  document.getElementById('pt-overview').style.display   = tab === 'overview'  ? '' : 'none';
  document.getElementById('pt-statement').style.display  = tab === 'statement' ? '' : 'none';
  const ob = document.getElementById('pt-overview-btn');
  const sb = document.getElementById('pt-statement-btn');
  ob.className = tab === 'overview'
    ? 'px-4 py-2 text-[13px] font-semibold text-brand border-b-2 border-brand -mb-px cursor-pointer bg-transparent'
    : 'px-4 py-2 text-[13px] font-semibold text-navy/45 border-b-2 border-transparent -mb-px cursor-pointer bg-transparent hover:text-navy transition-colors';
  sb.className = tab === 'statement'
    ? 'px-4 py-2 text-[13px] font-semibold text-brand border-b-2 border-brand -mb-px cursor-pointer bg-transparent'
    : 'px-4 py-2 text-[13px] font-semibold text-navy/45 border-b-2 border-transparent -mb-px cursor-pointer bg-transparent hover:text-navy transition-colors';
}

async function openProfile(sys_id) {
  const d = S.dirs.find(d => d.sys_id == sys_id);
  const i = S.dirs.indexOf(d);
  document.getElementById('pm-av').textContent      = avLtr(d.name);
  document.getElementById('pm-av').style.background = avCol(i);
  document.getElementById('pm-name').textContent    = d.name;
  document.getElementById('pm-own').textContent     = `${pct(d.ownership_percent)} ownership · ${d.email}`;
  document.getElementById('pm-inv').textContent     = fmt(d.total_investment);
  document.getElementById('pm-pct').textContent     = pct(d.ownership_percent);
  document.getElementById('pm-hist').innerHTML      = '<div class="section-loader"><div class="spin"></div></div>';
  document.getElementById('pm-stmt-tbody').innerHTML = '<tr><td colspan="4" class="text-center py-6 text-navy/35"><div class="section-loader"><div class="spin"></div></div></td></tr>';

  // Reset to overview tab
  switchProfileTab('overview');
  openModal('m-profile');

  try {
    const txs = await api(API.tx.get(sys_id));

    // ── Overview: recent transactions ───────────────────────────
    if (!txs.length) {
      document.getElementById('pm-hist').innerHTML = '<div class="text-center py-6 text-navy/35 text-sm">No transactions yet.</div>';
    } else {
      const TX_COLOR = { invest:'#50BC81', withdraw:'#ef4444', dividend:'#2d7dd2' };
      const TX_ICON  = { invest:'↑', withdraw:'↓', dividend:'$' };
      document.getElementById('pm-hist').innerHTML = txs.slice(0,6).map(tx => {
        const col  = TX_COLOR[tx.type] || '#888';
        const icon = TX_ICON[tx.type]  || '·';
        const sign = tx.type === 'invest' ? '+' : (tx.type === 'withdraw' ? '-' : '');
        return `<div class="flex items-center gap-3 bg-[#F4F4F4] rounded-[10px] px-3 py-2.5">
          <div class="w-7 h-7 rounded-lg flex items-center justify-center text-[12px] font-bold bg-white border border-[#e8eaf0] flex-shrink-0" style="color:${col}">${icon}</div>
          <div class="flex-1 min-w-0">
            <div class="text-[12.5px] font-semibold text-navy">${tx.note || tx.type}</div>
            <div class="text-[11px] text-navy/40">${dateStr(tx.created_at)}</div>
          </div>
          <div class="text-[12.5px] font-bold flex-shrink-0" style="color:${col}">${sign}${fmt(tx.amount)}</div>
        </div>`;
      }).join('');
    }

    // ── Statement: full ledger table ────────────────────────────
    if (!txs.length) {
      document.getElementById('pm-stmt-tbody').innerHTML = '<tr><td colspan="4" class="text-center py-8 text-navy/35 text-sm">No transactions yet.</td></tr>';
    } else {
      const TX_LABEL = { invest:'Investment', withdraw:'Withdrawal', dividend:'Dividend' };
      const TX_COLOR = { invest:'#50BC81', withdraw:'#ef4444', dividend:'#2d7dd2' };
      document.getElementById('pm-stmt-tbody').innerHTML = txs.map(tx => {
        const col   = TX_COLOR[tx.type] || '#888';
        const label = TX_LABEL[tx.type] || tx.type;
        const sign  = tx.type === 'invest' ? '+' : '-';
        return `<tr class="border-b border-[#f7f8fb] hover:bg-[#fafbfd]">
          <td class="py-2.5 text-[12px] text-navy/55">${dateStr(tx.created_at)}</td>
          <td class="py-2.5"><span class="inline-block px-2 py-0.5 rounded text-[11px] font-semibold" style="color:${col};background:${col}18">${label}</span></td>
          <td class="py-2.5 text-[12px] text-navy/70 max-w-[160px] truncate">${tx.note || '—'}</td>
          <td class="py-2.5 text-right text-[12.5px] font-bold" style="color:${col}">${sign} ${fmt(tx.amount)}</td>
        </tr>`;
      }).join('');
    }
  } catch(e) {
    document.getElementById('pm-hist').innerHTML = '<div class="text-center py-4 text-red-400 text-sm">Failed to load.</div>';
    document.getElementById('pm-stmt-tbody').innerHTML = '<tr><td colspan="4" class="text-center py-4 text-red-400 text-sm">Failed to load.</td></tr>';
  }
}

// ═══════════════════════════════════════════════════
//  INVEST / WITHDRAW MODALS
// ═══════════════════════════════════════════════════
function openInvest(id) {
  const d = S.dirs.find(d => d.id == id);
  modalTarget = d.sys_id;
  document.getElementById('mi-name').textContent = d.name;
  document.getElementById('mi-cur').textContent  = fmt(d.total_investment);
  document.getElementById('mi-own').textContent  = pct(d.ownership_percent);
  document.getElementById('mi-amt').value  = '';
  document.getElementById('mi-note').value = 'Investment';
  document.getElementById('mi-prev').style.display = 'none';
  document.getElementById('mi-method').value = 'cash';
  document.getElementById('mi-instrument-no').value = '';
  document.getElementById('mi-instrument-date').value = '';
  document.getElementById('mi-charge-amt').value = '';
  onTransferMethodChange('mi');
  populateBankSelect('mi-bank');
  openModal('m-invest');
  setTimeout(() => document.getElementById('mi-amt').focus(), 200);
}

function prevInvest() {
  const d   = S.dirs.find(d => d.sys_id == modalTarget);
  const add = parseFloat(document.getElementById('mi-amt').value) || 0;
  const prev = document.getElementById('mi-prev');
  if (add > 0) {
    document.getElementById('mi-ni').textContent = fmt(d.total_investment + add);
    // Headcount doesn't change on an investment — ownership % stays the same.
    document.getElementById('mi-no').textContent = pct(own());
    prev.style.display = 'block';
  } else prev.style.display = 'none';
}

async function confirmInvest() {
  const add    = parseFloat(document.getElementById('mi-amt').value) || 0;
  const note   = document.getElementById('mi-note').value.trim() || 'Investment';
  const bankId = document.getElementById('mi-bank').value;
  if (add <= 0)   { toast('Enter a valid amount', 'warn'); return; }
  if (!bankId)    { toast('Please select a bank account', 'warn'); return; }
  const payload = buildTransferPayload('mi', { director_id: modalTarget, amount: add, note, bank_account_id: bankId });
  if (payload === null) return; // validation failed, message already shown
  try {
    const res = await api(API.tx.invest, 'POST', payload);
    const d = S.dirs.find(d => d.sys_id == modalTarget);
    if (res.status === 'pending') {
      toast(`${fmt(add)} queued as a pending ${payload.transfer_method.toUpperCase()} instrument for ${d?.name}`, 'success');
    } else {
      if (d) { d.total_investment = res.total_investment; d.ownership_percent = res.ownership_percent; }
      toast(`${fmt(add)} invested for ${d?.name}`, 'success');
    }
    closeModal('m-invest');
    refreshCurrentPage();
  } catch(e) { toast(e.message, 'error'); }
}

function openWithdraw(id) {
  const d = S.dirs.find(d => d.id == id);
  modalTarget = d.sys_id;
  document.getElementById('mw-name').textContent = d.name;
  document.getElementById('mw-cur').textContent  = fmt(d.total_investment);
  document.getElementById('mw-own').textContent  = pct(d.ownership_percent);
  document.getElementById('mw-amt').value  = '';
  document.getElementById('mw-note').value = 'Withdrawal';
  document.getElementById('mw-prev').style.display = 'none';
  document.getElementById('mw-err').style.display  = 'none';
  document.getElementById('mw-method').value = 'cash';
  document.getElementById('mw-instrument-no').value = '';
  document.getElementById('mw-instrument-date').value = '';
  document.getElementById('mw-charge-amt').value = '';
  onTransferMethodChange('mw');
  populateBankSelect('mw-bank');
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
    // Headcount doesn't change on a withdrawal — ownership % stays the same.
    document.getElementById('mw-no').textContent = pct(own());
    prev.style.display = 'block';
  } else prev.style.display = 'none';
}

async function confirmWithdraw() {
  const amt    = parseFloat(document.getElementById('mw-amt').value) || 0;
  const note   = document.getElementById('mw-note').value.trim() || 'Withdrawal';
  const bankId = document.getElementById('mw-bank').value;
  if (amt <= 0) { toast('Enter a valid amount', 'warn'); return; }
  if (!bankId)  { toast('Please select a bank account', 'warn'); return; }
  const d = S.dirs.find(d => d.sys_id == modalTarget);
  if (amt > (d?.total_investment || 0)) { toast('Exceeds current investment', 'warn'); return; }
  const payload = buildTransferPayload('mw', { director_id: modalTarget, amount: amt, note, bank_account_id: bankId });
  if (payload === null) return;
  try {
    const res = await api(API.tx.withdraw, 'POST', payload);
    if (res.status === 'pending') {
      toast(`${fmt(amt)} queued as a pending ${payload.transfer_method.toUpperCase()} instrument for ${d?.name}`, 'success');
    } else {
      if (d) { d.total_investment = res.total_investment; d.ownership_percent = res.ownership_percent; }
      toast(`${fmt(amt)} withdrawn from ${d?.name}`, 'success');
    }
    closeModal('m-withdraw');
    refreshCurrentPage();
  } catch(e) { toast(e.message, 'error'); }
}

// ── Transfer method / charge helpers (shared by Invest & Withdraw modals) ──

// Cache of admin-configured charge rates, loaded once at boot via
// api/directors/charge-rates.php. { npsb: {charge_amount, is_variable}, ... }
let chargeRatesCache = null;

async function loadChargeRates() {
  try {
    const res = await api(API.directors.chargeRates, 'GET');
    chargeRatesCache = res.rates || {};
  } catch(e) {
    chargeRatesCache = {}; // fall back to manual entry if this fails
  }
}

const CHARGE_METHOD_LABELS = { npsb: 'NPSB', bftn: 'BFTN', rtgs: 'RTGS', eft: 'EFT', gateway: 'Gateway' };

// Renders the super-admin "Bank Charge Rates" panel in Settings (no-op if
// the panel isn't in the DOM — e.g. a non-super-admin viewing the page).
async function renderChargeRatesPanel() {
  const container = document.getElementById('charge-rates-rows');
  if (!container) return;

  if (!chargeRatesCache) await loadChargeRates();

  container.innerHTML = Object.keys(CHARGE_METHOD_LABELS).map(method => {
    const rate = chargeRatesCache[method] || { charge_amount: 0, is_variable: false };
    return `<div class="flex items-center gap-2 flex-wrap">
      <span class="text-[12.5px] font-semibold text-navy w-[70px]">${CHARGE_METHOD_LABELS[method]}</span>
      <div class="relative">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-[12px] text-navy/40 font-semibold">BDT</span>
        <input type="number" id="cr-amt-${method}" min="0" step="0.01" value="${rate.charge_amount}"
               class="pl-11 pr-3 py-1.5 rounded-lg border border-[#e8eaf0] text-[12.5px] font-semibold text-navy w-[150px] focus:outline-none focus:border-brand" />
      </div>
      <label class="flex items-center gap-1.5 text-[11.5px] text-navy/55 cursor-pointer">
        <input type="checkbox" id="cr-var-${method}" ${rate.is_variable ? 'checked' : ''} />
        Variable (leave blank for manual entry)
      </label>
      <button onclick="saveChargeRate('${method}')" class="bg-[#F4F4F4] text-navy rounded-lg font-semibold text-[11.5px] px-3 py-1.5 border-none cursor-pointer hover:bg-[#e8eaf0] transition-colors">Save</button>
    </div>`;
  }).join('');
}

async function saveChargeRate(method) {
  const amount     = parseFloat(document.getElementById(`cr-amt-${method}`).value) || 0;
  const isVariable = document.getElementById(`cr-var-${method}`).checked;
  try {
    await api(API.directors.chargeRates, 'POST', {
      transfer_method: method, charge_amount: amount, is_variable: isVariable ? 1 : 0
    });
    toast(`${CHARGE_METHOD_LABELS[method]} charge rate updated`, 'success');
    await loadChargeRates(); // refresh cache so new Invest/Withdraw modals use it
  } catch(e) { toast(e.message, 'error'); }
}

function onTransferMethodChange(prefix) {
  const method = document.getElementById(`${prefix}-method`).value;
  const isInstrument = ['rtgs', 'eft', 'cheque', 'gateway'].includes(method);
  const hasCharge     = ['npsb', 'bftn', 'rtgs', 'eft', 'gateway'].includes(method);
  document.getElementById(`${prefix}-instrument-fields`).style.display = isInstrument ? '' : 'none';
  document.getElementById(`${prefix}-charge-fields`).style.display    = hasCharge ? '' : 'none';

  const chargeInput = document.getElementById(`${prefix}-charge-amt`);
  if (!hasCharge) {
    chargeInput.value = '';
    return;
  }

  // Auto-suggest the charge from the configured rate table — the user
  // can still type over this value manually before confirming.
  const rate = chargeRatesCache && chargeRatesCache[method];
  if (rate && !rate.is_variable) {
    chargeInput.value = rate.charge_amount > 0 ? rate.charge_amount : '';
  } else {
    chargeInput.value = ''; // variable (e.g. Gateway) — leave for manual entry
  }
}

// Reads the Transfer Type + charge + instrument fields for modal `prefix`
// (mi / mw), validates them, and merges into `base`. Returns null (and
// shows a toast) if validation fails.
function buildTransferPayload(prefix, base) {
  const method = document.getElementById(`${prefix}-method`).value || 'cash';
  const payload = { ...base, transfer_method: method };

  const isInstrument = ['rtgs', 'eft', 'cheque', 'gateway'].includes(method);
  if (isInstrument) {
    payload.instrument_no   = document.getElementById(`${prefix}-instrument-no`).value.trim();
    payload.instrument_date = document.getElementById(`${prefix}-instrument-date`).value;
  }

  const hasCharge = ['npsb', 'bftn', 'rtgs', 'eft', 'gateway'].includes(method);
  if (hasCharge) {
    const chargeAmt = parseFloat(document.getElementById(`${prefix}-charge-amt`).value) || 0;
    if (chargeAmt > 0) {
      payload.charge_amount   = chargeAmt;
      payload.charge_borne_by = document.getElementById(`${prefix}-charge-by`).value;
    }
  }

  return payload;
}

// ── Delete ────────────────────────────────────────────────────────────────────
function openDelete(id) {
  modalTarget = id;
  const d = S.dirs.find(d => d.id == id);
  document.getElementById('del-msg').textContent = `This will deactivate "${d?.name}". Their transaction history will be preserved.`;
  openModal('m-delete');
}

async function confirmDelete() {
  try {
    await api(API.directors.delete, 'POST', { id: modalTarget });
    toast('Director deactivated.', 'success');
    closeModal('m-delete');
    renderSettings();
    renderDashboard();
  } catch(e) { toast(e.message, 'error'); }
}

// Refresh whichever page is currently active
function refreshCurrentPage() {
  if (document.getElementById('page-dashboard').classList.contains('active'))  renderDashboard();
  if (document.getElementById('page-settings').classList.contains('active'))   renderSettings();
  if (document.getElementById('page-profiles').classList.contains('active'))   renderProfiles();
  if (document.getElementById('page-dividend').classList.contains('active'))   renderDivTable();
  if (document.getElementById('page-clearing').classList.contains('active'))   loadPendingInstruments();
  refreshClearingBadge();
}

// ═══════════════════════════════════════════════════
//  DIRECTOR INSTRUMENT CLEARING
// ═══════════════════════════════════════════════════
let clearingTarget = null; // sys_id of the instrument awaiting confirmation

const CLEARING_METHOD_LABEL = { rtgs:'RTGS', eft:'EFT', cheque:'Cheque', gateway:'Gateway', npsb:'NPSB', bftn:'BFTN', cash:'Cash' };

async function loadPendingInstruments() {
  const tbody = document.getElementById('clearing-tbody');
  tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>`;
  try {
    const res = await api(API.directors.pendingInstruments, 'GET');
    const rows = res.instruments || [];
    if (!rows.length) {
      tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-navy/35">No instrument records yet.</td></tr>`;
      return;
    }
    tbody.innerHTML = rows.map(r => {
      const typeLabel = r.direction === 'debit' ? 'Withdrawal' : 'Investment';
      const typeColor = r.direction === 'debit' ? 'text-red-500' : 'text-brand';
      const statusBadge = r.status === 'pending'
        ? `<span class="bg-amber-100 text-amber-700 text-[10.5px] font-bold px-2 py-1 rounded-full">PENDING</span>`
        : `<span class="bg-green-100 text-green-700 text-[10.5px] font-bold px-2 py-1 rounded-full">CLEARED</span>`;
      const actionBtn = r.status === 'pending'
        ? `<button onclick="openClearInstrument('${r.sys_id}', '${r.director_name.replace(/'/g,"\\'")}', '${r.transfer_method}', ${r.amount}, '${typeLabel}')" class="bg-brand text-white rounded-lg font-semibold text-[11.5px] px-3 py-1.5 border-none cursor-pointer hover:bg-brand-dark transition-colors">Clear</button>`
        : `<span class="text-navy/30 text-[11.5px]">—</span>`;
      return `<tr class="border-b border-[#f0f2f7] hover:bg-[#fafafa]">
        <td class="px-4 py-3 text-navy/70">${r.instrument_date || r.date || '—'}</td>
        <td class="px-4 py-3 font-medium text-navy">${r.director_name || '—'}</td>
        <td class="px-4 py-3 text-center font-semibold ${typeColor}">${typeLabel}</td>
        <td class="px-4 py-3 text-center text-navy/70">${CLEARING_METHOD_LABEL[r.transfer_method] || r.transfer_method.toUpperCase()}</td>
        <td class="px-4 py-3 text-navy/60">${r.instrument_no || '—'}</td>
        <td class="px-4 py-3 text-right font-semibold text-navy">${fmt(r.amount)}</td>
        <td class="px-4 py-3 text-center">${statusBadge}</td>
        <td class="px-4 py-3 text-center">${actionBtn}</td>
      </tr>`;
    }).join('');
    refreshClearingBadge(rows.filter(r => r.status === 'pending').length);
  } catch(e) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center py-10 text-red-400">${e.message}</td></tr>`;
  }
}

async function refreshClearingBadge(knownCount = null) {
  const badge = document.getElementById('clearing-badge');
  if (!badge) return;
  let count = knownCount;
  if (count === null) {
    try {
      const res = await api(API.directors.pendingInstruments, 'GET');
      count = (res.instruments || []).filter(r => r.status === 'pending').length;
    } catch(e) { return; }
  }
  if (count > 0) { badge.textContent = count; badge.style.display = ''; }
  else { badge.style.display = 'none'; }
}

function openClearInstrument(sysId, directorName, method, amount, typeLabel) {
  clearingTarget = sysId;
  document.getElementById('clear-inst-summary').textContent =
    `${typeLabel} of ${fmt(amount)} for ${directorName} via ${CLEARING_METHOD_LABEL[method] || method.toUpperCase()}`;
  openModal('m-clear-instrument');
}

async function confirmClearInstrument() {
  if (!clearingTarget) return;
  try {
    const res = await api(API.directors.clearInstrument, 'POST', { sys_id: clearingTarget });
    toast(res.message || 'Instrument cleared', 'success');
    closeModal('m-clear-instrument');
    loadPendingInstruments();
  } catch(e) { toast(e.message, 'error'); }
}

// ═══════════════════════════════════════════════════
//  PROFIT / LOSS
// ═══════════════════════════════════════════════════
let plChartInst = null;
let plPage      = 0;
let plPeriod    = 'monthly';
let plMaxPages  = 5;

const PL_PERIOD_LABELS = {
  daily:'Daily', weekly:'Weekly', monthly:'Monthly',
  quarterly:'Quarterly', half_yearly:'Half-Yearly', yearly:'Yearly'
};

// Switch period tab — resets page to 0
function switchPLPeriod(period) {
  plPeriod = period;
  plPage   = 0;
  loadPL();
}

// Navigate prev (older) or next (newer) block
// dir = 1 → prev (older, higher page index)
// dir = -1 → next (newer, lower page index)
function navPL(dir) {
  const newPage = plPage + dir;
  if (newPage < 0 || newPage >= plMaxPages) return;
  plPage = newPage;
  loadPL();
}

// Jump to a specific period key via the dropdown
function setPLSpecific(val) {
  if (!val) return;
  plPage = 0; // server will resolve the right page
  loadPL(val);
}

// Build "Jump to" dropdown options for the current period
function buildSpecificSelector() {
  const sel = document.getElementById('pl-specific-sel');
  const periodsWithJump = ['monthly','quarterly','half_yearly','yearly'];
  if (!periodsWithJump.includes(plPeriod)) { sel.classList.add('hidden'); return; }

  sel.classList.remove('hidden');
  const now = new Date();
  const nowY = now.getFullYear();
  const nowM = now.getMonth() + 1;

  let opts = '<option value="">Jump to…</option>';

  if (plPeriod === 'monthly') {
    for (let i = 0; i < 36; i++) {
      let m = nowM - i, y = nowY;
      while (m <= 0) { m += 12; y--; }
      const val   = `${y}-${String(m).padStart(2,'0')}`;
      const label = new Date(y, m - 1, 1).toLocaleString('en-US', { month: 'short', year: 'numeric' });
      opts += `<option value="${val}">${label}</option>`;
    }
  } else if (plPeriod === 'quarterly') {
    let q = Math.ceil(nowM / 3), y = nowY;
    for (let i = 0; i < 20; i++) {
      opts += `<option value="${y}-Q${q}">${y} Q${q}</option>`;
      q--; if (q <= 0) { q = 4; y--; }
    }
  } else if (plPeriod === 'half_yearly') {
    let h = nowM <= 6 ? 1 : 2, y = nowY;
    const hLabel = n => n === 1 ? 'Jan–Jun' : 'Jul–Dec';
    for (let i = 0; i < 12; i++) {
      opts += `<option value="${y}-H${h}">${y} H${h} (${hLabel(h)})</option>`;
      h--; if (h <= 0) { h = 2; y--; }
    }
  } else if (plPeriod === 'yearly') {
    for (let y = nowY; y >= nowY - 15; y--) {
      opts += `<option value="${y}">${y}</option>`;
    }
  }

  sel.innerHTML = opts;
}

async function loadPL(specific = null) {
  // Update active period button
  document.querySelectorAll('.pl-period-btn').forEach(b => {
    const active = b.dataset.period === plPeriod;
    b.classList.toggle('border-brand', active);
    b.classList.toggle('text-brand',   active);
    b.classList.toggle('text-navy/55', !active);
  });
  document.getElementById('pl-chart-label').textContent = (PL_PERIOD_LABELS[plPeriod] || plPeriod) + ' Overview';

  // Build/update jump-to selector
  buildSpecificSelector();

  // Disable nav while loading
  document.getElementById('pl-prev-btn').disabled = true;
  document.getElementById('pl-next-btn').disabled = true;
  document.getElementById('pl-range-label').textContent = 'Loading…';

  try {
    const data = await api(API.pl.chart(plPeriod, plPage, specific));
    const { grouped, summary, recent, range_label, page: serverPage, max_pages, can_prev, can_next } = data;

    // Server may have adjusted page (for specific jump)
    plPage     = serverPage;
    plMaxPages = max_pages;

    // Navigation buttons
    document.getElementById('pl-prev-btn').disabled = !can_prev;
    document.getElementById('pl-next-btn').disabled = !can_next;
    document.getElementById('pl-range-label').textContent = range_label;

    // KPIs (period totals)
    document.getElementById('pl-rev').textContent = fmt(summary.total_revenue);
    document.getElementById('pl-tl').textContent  = fmt(summary.total_cogs + summary.total_opex);
    const netEl = document.getElementById('pl-net');
    netEl.textContent = fmt(summary.period_net);
    netEl.className   = 'text-xl font-bold ' + (summary.period_net >= 0 ? 'text-[#16a34a]' : 'text-red-500');
    document.getElementById('pl-cnt').textContent = summary.active_days;

    // Chart labels — format nicely for display
    const fmtLabel = (key, period) => {
      if (period === 'daily')   return key.slice(5);            // MM-DD
      if (period === 'weekly')  return 'W/e ' + key.slice(5);  // W/e MM-DD
      if (period === 'monthly') {
        const [y, m] = key.split('-');
        return new Date(y, m - 1, 1).toLocaleString('en-US', { month: 'short' }) + ' ' + y.slice(2);
      }
      return key; // quarterly / half_yearly / yearly already readable
    };

    const chartLabels = grouped.map(r => fmtLabel(r.period_key, plPeriod));
    const revenues    = grouped.map(r => r.revenue);
    const costs       = grouped.map(r => r.cogs + r.opex);
    const nets        = grouped.map(r => r.net);

    if (plChartInst) plChartInst.destroy();
    const ctx = document.getElementById('plChart').getContext('2d');
    plChartInst = new Chart(ctx, {
      type: 'bar',
      data: {
        labels: chartLabels,
        datasets: [
          { label: 'Revenue', data: revenues, backgroundColor: 'rgba(80,188,129,0.75)', borderRadius: 5 },
          { label: 'Cost',    data: costs,    backgroundColor: 'rgba(239,68,68,0.60)',  borderRadius: 5 },
          { label: 'Net P&L', data: nets, type: 'line', borderColor: '#1A2039',
            backgroundColor: 'rgba(26,32,57,0.08)', pointBackgroundColor: '#1A2039',
            borderWidth: 2, pointRadius: 3, fill: true, tension: 0.3, yAxisID: 'y' }
        ]
      },
      options: {
        responsive: true, maintainAspectRatio: true,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'top', labels: { font: { family: 'Poppins', size: 12 } } } },
        scales: {
          x: { grid: { display: false }, ticks: { font: { family: 'Poppins', size: 11 } } },
          y: { grid: { color: '#f0f2f7' }, ticks: { font: { family: 'Poppins', size: 11 },
            callback: v => 'BDT ' + v.toLocaleString() } }
        }
      }
    });

    // Records table
    renderPLTable(recent);

  } catch(e) {
    document.getElementById('pl-prev-btn').disabled = false;
    document.getElementById('pl-next-btn').disabled = false;
    toast('Failed to load P&L data: ' + e.message, 'error');
  }
}

function renderPLTable(recent) {
  const tbody = document.getElementById('pl-tbody');
  if (!recent.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="text-center py-8 text-navy/35 text-sm">No P&L entries in this period.</td></tr>';
    return;
  }
  const headBadge = h => {
    const map = { sales: 'bg-green-100 text-green-700', purchase: 'bg-orange-100 text-orange-700',
                  expense: 'bg-red-100 text-red-700', payroll_expense: 'bg-purple-100 text-purple-700' };
    return `<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ${map[h]||'bg-gray-100 text-gray-600'}">${h}</span>`;
  };
  tbody.innerHTML = recent.map(r => `
    <tr>
      <td>${dateStr(r.date)}</td>
      <td class="right font-semibold">${fmt(r.amount)}</td>
      <td class="center">${headBadge(r.account_head)}</td>
      <td class="center"><span class="badge-${r.type==='credit'?'profit':'loss'}">${r.type}</span></td>
      <td class="text-navy/55">${r.note || '—'}</td>
    </tr>
  `).join('');
}

// savePL removed — manual entry no longer supported.
// profit_loss table is an untouchable official monthly snapshot (cron-only).

async function _legacy_savePL() {
  // kept as dead code for reference
  try {
    await api(API.pl.create, 'POST', { type, amount, date, note });
    toast(`${type} of ${fmt(amount)} recorded!`, 'success');
    document.getElementById('pl-amount').value = '';
    document.getElementById('pl-note').value   = '';
    loadPL();
  } catch(e) { toast(e.message, 'error'); }
}

// ═══════════════════════════════════════════════════
//  DIVIDEND
// ═══════════════════════════════════════════════════
// ── Dividend: P&L month selector ─────────────────────────────────────────────
let divMonths = [];   // all loaded months from profit_loss

async function loadDivMonths() {
  const grid = document.getElementById('div-months-grid');
  grid.innerHTML = `<div class="col-span-3 flex items-center gap-2 py-4 text-navy/35 text-sm">
    <div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full" style="animation:spin .7s linear infinite"></div> Loading months…
  </div>`;
  try {
    const res = await fetch(API.pl.months);
    const json = await res.json();
    divMonths = (json.data || []);
  } catch(e) {
    divMonths = [];
  }
  renderDivMonthGrid();
}

function renderDivMonthGrid() {
  const grid = document.getElementById('div-months-grid');
  if (!divMonths.length) {
    grid.innerHTML = `<div class="col-span-3 text-center py-6 text-navy/35 text-sm">No P&amp;L records found. Profit/Loss data is generated automatically each month.</div>`;
    return;
  }
  grid.innerHTML = divMonths.map(m => {
    const isPositive = m.net_profit > 0;
    const col = isPositive ? '#50BC81' : '#ef4444';
    return `<label class="div-month-label flex items-center gap-3 border border-[#e8eaf0] rounded-xl px-3 py-3 cursor-pointer transition-all" style="hover-border-color:#50BC81">
      <input type="checkbox" class="div-month-chk w-4 h-4 cursor-pointer" style="accent-color:#50BC81" value="${m.net_profit}" data-key="${m.period_key}" onchange="onDivMonthChange(this)" />
      <div class="flex-1 min-w-0">
        <div class="text-[12.5px] font-semibold text-navy">${m.period_label}</div>
        <div class="text-[11px] font-bold mt-0.5" style="color:${col}">${isPositive ? '+' : ''}${fmt(m.net_profit)}</div>
      </div>
    </label>`;
  }).join('');
}

async function onDivMonthChange(el) {
  // Visual highlight on the label
  if (el) {
    const lbl = el.closest('.div-month-label');
    if (lbl) {
      lbl.style.borderColor = el.checked ? '#50BC81' : '#e8eaf0';
      lbl.style.background  = el.checked ? 'rgba(80,188,129,0.07)' : '';
    }
  }
  const checked = [...document.querySelectorAll('.div-month-chk:checked')];
  const totalProfit = checked.reduce((s, el) => s + parseFloat(el.value), 0);
  const selKeys = checked.map(el => el.dataset.key);

  // Update badge
  const badge = document.getElementById('div-sel-badge');
  if (checked.length) {
    badge.textContent = `${checked.length} month${checked.length > 1 ? 's' : ''} selected`;
    badge.style.display = 'inline-block';
  } else {
    badge.style.display = 'none';
  }

  // Update totals row
  const totRow = document.getElementById('div-totals-row');
  document.getElementById('div-sel-total').textContent = fmt(totalProfit);
  totRow.style.display = totalProfit > 0 ? 'flex' : 'none';

  // Update breakdown table
  const empty  = document.getElementById('div-empty');
  const tbody  = document.getElementById('div-tbody');
  const totbadge = document.getElementById('div-totbadge');

  if (totalProfit <= 0) {
    tbody.innerHTML = '';
    empty.style.display = 'flex';
    totbadge.textContent = '';
    return;
  }

  try {
    const data = await api(API.div.calculate, 'POST', { total_profit: totalProfit });
    empty.style.display = 'none';
    totbadge.textContent = `Total: ${fmt(data.total_dividend)}`;
    tbody.innerHTML = data.breakdown.map(b => `
      <tr>
        <td class="font-semibold">${b.director_name}</td>
        <td class="right">${fmt(b.investment)}</td>
        <td class="right font-bold text-brand">${pct(b.ownership_percent)}</td>
        <td class="right font-bold">${fmt(b.dividend_amount)}</td>
      </tr>
    `).join('');
  } catch(e) { toast(e.message, 'error'); }
}

async function disburseDiv() {
  const checked = [...document.querySelectorAll('.div-month-chk:checked')];
  const totalProfit = checked.reduce((s, el) => s + parseFloat(el.value), 0);
  const selKeys = checked.map(el => el.dataset.key);
  const note   = document.getElementById('div-note').value.trim();
  const bankId = document.getElementById('div-bank').value;

  if (totalProfit <= 0) { toast('Select at least one profitable month', 'warn'); return; }
  if (!bankId)          { toast('Please select a bank account', 'warn'); return; }

  try {
    const data = await api(API.div.disburse, 'POST', {
      total_profit: totalProfit,
      selected_months: selKeys,
      note,
      bank_account_id: bankId
    });
    const total = data.breakdown.reduce((a,b)=>a+b.dividend_amount, 0);
    toast(`Dividend disbursed! Total: ${fmt(total)}`, 'success');
    // Reset
    document.querySelectorAll('.div-month-chk').forEach(el => {
      el.checked = false;
      const lbl = el.closest('.div-month-label');
      if (lbl) { lbl.style.borderColor = '#e8eaf0'; lbl.style.background = ''; }
    });
    document.getElementById('div-note').value = '';
    document.getElementById('div-tbody').innerHTML = '';
    document.getElementById('div-empty').style.display = 'flex';
    document.getElementById('div-totbadge').textContent = '';
    document.getElementById('div-sel-badge').style.display = 'none';
    document.getElementById('div-totals-row').style.display = 'none';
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
        <td class="center">${h.director_count}</td>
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
            <div class="dir-av" style="background:${AV_COLORS[i % AV_COLORS.length]}">${d.director_name[0]}</div>
            <span class="dir-name">${d.director_name}</span>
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
//  LOANS MODULE
// ════════════════════════════════════════════════════
(function LoansModule() {

  const AVC = ['#50BC81','#1A2039','#2d7dd2','#e63946','#f4a261','#8338ec'];

  window.loadLoans = async function() {
    const statusFilter = document.getElementById('ln-filter')?.value || '';
    const cards = document.getElementById('ln-cards');
    const tbody = document.getElementById('ln-hist-tbody');
    if (cards) cards.innerHTML = `<div class="flex items-center gap-2 py-6 text-navy/35 text-[13px]"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div>`;
    if (tbody) tbody.innerHTML = lnLoadCell(8);

    try {
      const raw   = await api(API.loans.all + (statusFilter ? `?status=${statusFilter}` : ''));
      const loans = Array.isArray(raw) ? raw : (Array.isArray(raw?.loans) ? raw.loans : Object.values(raw?.loans||{}));
      const active  = loans.filter(l => l.status === 'active');
      const settled = loans.filter(l => l.status === 'settled');
      const outstanding = active.reduce((s, l) => s + (Number(l.loan_amount) - Number(l.paid_amount)), 0);
      const totalDisbursed = loans.reduce((s, l) => s + Number(l.loan_amount), 0);
      lnSetEl('ln-active-count', active.length);
      lnSetEl('ln-outstanding', fmt(outstanding));
      lnSetEl('ln-total-disbursed', fmt(totalDisbursed));
      lnSetEl('ln-settled-count', settled.length);

      if (cards) {
        if (!active.length) { cards.innerHTML = `<div class="text-navy/35 text-[13px] text-center py-6">No active loans.</div>`; }
        else { cards.innerHTML = active.map(l => lnCard(l)).join(''); }
      }
      if (tbody) {
        if (!loans.length) { tbody.innerHTML = `<tr><td colspan="8" class="text-center py-8 text-navy/35 text-[13px]">No loan records.</td></tr>`; return; }
        tbody.innerHTML = loans.map(l => {
          const rem = Number(l.loan_amount) - Number(l.paid_amount);
          const badge = l.status === 'active'
            ? `<span class="bg-blue-50 text-blue-600 text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Active</span>`
            : `<span class="bg-brand/10 text-brand text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Settled</span>`;
          return `<tr class="border-b border-[#f0f2f7] hover:bg-[#fafafa] transition-colors">
            <td class="px-4 py-3 font-medium text-navy">${l.borrower_name||l.borrower_sys_id}</td>
            <td class="px-4 py-3 text-navy/70">${l.lender_name||l.lender_sys_id}</td>
            <td class="px-4 py-3 text-right font-semibold">${fmt(l.loan_amount)}</td>
            <td class="px-4 py-3 text-right text-brand font-semibold">${fmt(l.paid_amount)}</td>
            <td class="px-4 py-3 text-right text-red-500 font-semibold">${fmt(rem)}</td>
            <td class="px-4 py-3 text-center">${badge}</td>
            <td class="px-4 py-3 text-center text-navy/60">${l.repayment_pct}%</td>
            <td class="px-4 py-3 text-center">${l.status==='active'?`<button onclick="openRepayModal('${l.sys_id}','${(l.borrower_name||'').replace(/'/g,"\\'")}',${rem},${l.repayment_pct})" class="text-[11.5px] font-semibold text-brand border border-brand/30 rounded-lg px-2.5 py-1 hover:bg-brand hover:text-white hover:border-brand transition-all cursor-pointer bg-transparent">Repay</button>`:'—'}</td>
          </tr>`;
        }).join('');
      }
    } catch(e) {
      if (cards) cards.innerHTML = `<div class="text-red-400 text-[13px]">Failed to load loans.</div>`;
    }
  };

  function lnCard(l) {
    const rem = Number(l.loan_amount) - Number(l.paid_amount);
    const pct = Number(l.loan_amount) > 0 ? Math.min(100, Math.round((Number(l.paid_amount)/Number(l.loan_amount))*100)) : 0;
    const col = AVC[(l.borrower_name||'A').charCodeAt(0) % AVC.length];
    return `<div class="bg-white border border-[#e8eaf0] rounded-2xl p-4 shadow-sm">
      <div class="flex items-start justify-between mb-3">
        <div class="flex items-center gap-3">
          <div class="w-9 h-9 rounded-[10px] flex items-center justify-center text-white text-[13px] font-bold flex-shrink-0" style="background:${col}">${(l.borrower_name||'?')[0]}</div>
          <div>
            <div class="text-[13.5px] font-bold text-navy">${l.borrower_name||l.borrower_sys_id}</div>
            <div class="text-[11px] text-navy/40">from ${l.lender_name||l.lender_sys_id}</div>
          </div>
        </div>
        <span class="bg-blue-50 text-blue-600 text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Active</span>
      </div>
      <div class="grid grid-cols-3 gap-2 mb-3">
        <div class="bg-[#F4F4F4] rounded-xl p-2.5 text-center"><div class="text-[10px] font-semibold text-navy/40 uppercase mb-0.5">Loan</div><div class="text-[12.5px] font-bold text-navy">${fmt(l.loan_amount)}</div></div>
        <div class="bg-brand/5 rounded-xl p-2.5 text-center"><div class="text-[10px] font-semibold text-navy/40 uppercase mb-0.5">Paid</div><div class="text-[12.5px] font-bold text-brand">${fmt(l.paid_amount)}</div></div>
        <div class="bg-red-50 rounded-xl p-2.5 text-center"><div class="text-[10px] font-semibold text-navy/40 uppercase mb-0.5">Left</div><div class="text-[12.5px] font-bold text-red-500">${fmt(rem)}</div></div>
      </div>
      <div class="mb-3">
        <div class="flex justify-between text-[10.5px] text-navy/40 mb-1"><span>Repaid</span><span>${pct}%</span></div>
        <div class="h-1.5 bg-[#e8eaf0] rounded-full overflow-hidden"><div class="h-full bg-brand rounded-full transition-all" style="width:${pct}%"></div></div>
      </div>
      <div class="flex items-center justify-between">
        <span class="text-[11px] text-navy/45">Auto-repay: <strong>${l.repayment_pct}%</strong>/dividend</span>
        <button onclick="openRepayModal('${l.sys_id}','${(l.borrower_name||'').replace(/'/g,"\\'")}',${rem},${l.repayment_pct})" class="text-[11.5px] font-semibold text-brand border border-brand/30 rounded-lg px-3 py-1 hover:bg-brand hover:text-white hover:border-brand transition-all cursor-pointer bg-transparent">Manual Repay</button>
      </div>
    </div>`;
  }

  window.createLoan = async function() {
    const borrower = document.getElementById('ln-borrower').value;
    const lender   = document.getElementById('ln-lender').value;
    const amount   = parseFloat(document.getElementById('ln-amount').value);
    const repayPct = parseFloat(document.getElementById('ln-repay-pct').value);
    const note     = document.getElementById('ln-note').value.trim();
    const errEl    = document.getElementById('ln-err');
    errEl.style.display = 'none';
    if (!borrower)           { lnShowErr(errEl,'Select a borrower.'); return; }
    if (!lender)             { lnShowErr(errEl,'Select a lender.'); return; }
    if (borrower === lender) { lnShowErr(errEl,'Borrower and lender cannot be the same.'); return; }
    if (!amount || amount<=0){ lnShowErr(errEl,'Enter a valid loan amount.'); return; }
    if (!repayPct||repayPct<=0||repayPct>100){ lnShowErr(errEl,'Repayment % must be 1–100.'); return; }
    try {
      await api(API.loans.create,'POST',{borrower_sys_id:borrower,lender_sys_id:lender,loan_amount:amount,repayment_pct:repayPct,note});
      toast('Loan issued!','success');
      ['ln-borrower','ln-lender','ln-amount','ln-repay-pct','ln-note'].forEach(id => { const el = document.getElementById(id); if(el) el.value=''; });
      loadLoans();
    } catch(e) { lnShowErr(errEl,e.message); }
  };

  window.openRepayModal = function(sysId, borrowerName, remaining, repayPct) {
    document.getElementById('repay-loan-sys-id').value = sysId;
    document.getElementById('repay-amount').value = '';
    document.getElementById('repay-note').value   = '';
    document.getElementById('repay-err').style.display = 'none';
    document.getElementById('repay-loan-info').innerHTML = `
      <div class="flex justify-between items-center mb-1"><span class="font-semibold text-navy">${borrowerName}</span><span class="text-[11px] text-navy/40">Auto ${repayPct}%/dividend</span></div>
      <div class="text-[12px] text-navy/55">Outstanding: <strong class="text-red-500">${fmt(remaining)}</strong></div>`;
    openModal('m-loan-repay');
  };

  window.confirmRepay = async function() {
    const sysId  = document.getElementById('repay-loan-sys-id').value;
    const amount = parseFloat(document.getElementById('repay-amount').value);
    const note   = document.getElementById('repay-note').value.trim();
    const errEl  = document.getElementById('repay-err');
    errEl.style.display = 'none';
    if (!amount||amount<=0) { lnShowErr(errEl,'Enter a valid amount.'); return; }
    try {
      await api(API.loans.repay,'POST',{loan_sys_id:sysId,amount,note});
      toast('Repayment recorded!','success');
      closeModal('m-loan-repay');
      loadLoans();
    } catch(e) { lnShowErr(errEl,e.message); }
  };

  window.populateLoanDirectorSelects = async function() {
    const selB = document.getElementById('ln-borrower');
    const selL = document.getElementById('ln-lender');
    if (!selB || selB.options.length > 1) return;
    try {
      const dirs = S.dirs.length ? S.dirs : await api(API.directors.getAll);
      const opts = dirs.filter(d => d.status==='active'||d.status==='1').map(d => `<option value="${d.sys_id}">${d.name}</option>`).join('');
      selB.innerHTML = `<option value="">Select borrower…</option>${opts}`;
      selL.innerHTML = `<option value="">Select lender…</option>${opts}`;
    } catch(e) {}
  };

  function lnLoadCell(cols) { return `<tr><td colspan="${cols}" class="text-center py-10 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>`; }
  function lnShowErr(el,msg) { el.textContent=msg; el.style.display='block'; }
  function lnSetEl(id,val) { const el=document.getElementById(id); if(el) el.textContent=val; }

})();

// ════════════════════════════════════════════════════
//  REINVESTMENT MODULE
// ════════════════════════════════════════════════════
(function ReinvestModule() {

  let _riSrc = 'dividend', _riAmt = 'shared';

  window.switchReinvestSource = function(src) {
    _riSrc = src;
    document.querySelectorAll('.ri-src-btn').forEach(b => { b.classList.remove('bg-white','text-navy','shadow-sm'); b.classList.add('text-navy/55'); });
    const a = document.getElementById(`ri-src-${src}`);
    a.classList.add('bg-white','text-navy','shadow-sm'); a.classList.remove('text-navy/55');
    document.getElementById('ri-dividend-fields').style.display = src==='dividend'?'':'none';
    document.getElementById('ri-manual-fields').style.display   = src==='manual'?'':'none';
    riHidePreview();
  };

  window.switchAmtMode = function(mode) {
    _riAmt = mode;
    document.querySelectorAll('.ri-amt-btn').forEach(b => {
      b.className = 'ri-amt-btn text-[11.5px] font-semibold px-3 py-1 rounded-lg border border-[#e8eaf0] text-navy/55 transition-all cursor-pointer hover:border-brand hover:text-brand';
    });
    const a = document.getElementById(`ri-amt-${mode}`);
    a.className = 'ri-amt-btn text-[11.5px] font-semibold px-3 py-1 rounded-lg border border-brand bg-brand text-white transition-all cursor-pointer';
    document.getElementById('ri-shared-wrap').classList.toggle('hidden', mode!=='shared');
    document.getElementById('ri-custom-wrap').classList.toggle('hidden', mode!=='custom');
    if (mode==='custom') riBuildCustomInputs();
    riHidePreview();
  };

  function riBuildCustomInputs() {
    const selected = [...document.querySelectorAll('.ri-dir-chk:checked')].map(el=>({sys_id:el.value,name:el.dataset.name}));
    const container = document.getElementById('ri-custom-inputs');
    if (!selected.length) { container.innerHTML='<div class="text-[12px] text-navy/40">Select directors above first.</div>'; return; }
    container.innerHTML = selected.map(d=>`<div class="flex items-center gap-2"><div class="w-7 h-7 rounded-lg bg-navy flex items-center justify-center text-white text-[11px] font-bold flex-shrink-0">${d.name[0]}</div><label class="text-[12.5px] font-medium text-navy flex-1 truncate">${d.name}</label><input type="number" min="1" step="any" data-dir="${d.sys_id}" placeholder="Amount" class="ri-custom-amt w-28 border border-[#e8eaf0] rounded-lg px-2 py-1.5 text-[12.5px] text-navy outline-none focus:border-brand transition-colors" /></div>`).join('');
  }

  window.toggleAllReinvest = function() {
    const chks = [...document.querySelectorAll('.ri-dir-chk')];
    const all  = chks.every(c=>c.checked);
    chks.forEach(c => { c.checked=!all; riUpdateCard(c); });
    if (_riAmt==='custom') riBuildCustomInputs();
  };

  function riUpdateCard(chk) {
    const card = chk.closest('.ri-dir-card');
    if (!card) return;
    card.style.borderColor = chk.checked?'#50BC81':'#e8eaf0';
    card.style.background  = chk.checked?'rgba(80,188,129,0.06)':'';
  }

  window.loadReinvestData = async function() {
    try {
      const dirs = S.dirs.length ? S.dirs : await api(API.directors.getAll);
      const grid = document.getElementById('ri-dir-grid');
      const active = dirs.filter(d=>d.status==='active'||d.status==='1');
      if (!active.length) { grid.innerHTML='<div class="text-navy/35 text-[13px] col-span-4">No active directors.</div>'; }
      else {
        grid.innerHTML = active.map(d=>`<label class="ri-dir-card flex items-center gap-2 border border-[#e8eaf0] rounded-xl px-3 py-2.5 cursor-pointer transition-all"><input type="checkbox" class="ri-dir-chk w-4 h-4 cursor-pointer flex-shrink-0" style="accent-color:#50BC81" value="${d.sys_id}" data-name="${d.name}" onchange="(function(el){var c=el.closest('.ri-dir-card');c.style.borderColor=el.checked?'#50BC81':'#e8eaf0';c.style.background=el.checked?'rgba(80,188,129,0.06)':'';if(window._riAmtMode==='custom')document.querySelectorAll('.ri-dir-chk:checked').length&&void 0;})(this)" /><div class="text-[12.5px] font-semibold text-navy truncate">${d.name}</div></label>`).join('');
      }
    } catch(e) {}
    try {
      const history = await api(API.div.history);
      const sel = document.getElementById('ri-dividend-ref');
      history.forEach(h => { const o=document.createElement('option');o.value=h.sys_id;o.textContent=`${dateStr(h.created_at)} — ${fmt(h.total_distributed)}`;sel.appendChild(o); });
    } catch(e) {}
    loadReinvestHistory();
  };

  window.loadReinvestHistory = async function() {
    const src   = document.getElementById('ri-hist-filter')?.value||'all';
    const tbody = document.getElementById('ri-hist-tbody');
    tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-navy/35"><div class="flex items-center justify-center gap-2"><div class="w-4 h-4 border-2 border-brand/30 border-t-brand rounded-full animate-spin"></div> Loading…</div></td></tr>`;
    try {
      const raw     = await api(API.reinvest.history+(src!=='all'?`?source=${src}`:''));
      const records = Array.isArray(raw) ? raw : (Array.isArray(raw?.reinvestments) ? raw.reinvestments : Object.values(raw?.reinvestments||{}));
      const totalAmt = records.reduce((s,r)=>s+Number(r.amount),0);
      riSetEl('ri-total-amt',   fmt(totalAmt));
      riSetEl('ri-div-count',   records.filter(r=>r.note&&r.note.includes('dividend')).length);
      riSetEl('ri-manual-count',records.filter(r=>!r.note||!r.note.includes('dividend')).length);
      if (!records.length) { tbody.innerHTML=`<tr><td colspan="7" class="text-center py-8 text-navy/35 text-[13px]">No reinvestment records.</td></tr>`; return; }
      tbody.innerHTML = records.map(r => {
        const isDiv = r.note&&r.note.toLowerCase().includes('dividend');
        const badge = isDiv ? `<span class="bg-brand/10 text-brand text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Dividend</span>` : `<span class="bg-blue-50 text-blue-600 text-[10.5px] font-semibold px-2 py-0.5 rounded-full">Manual</span>`;
        return `<tr class="border-b border-[#f0f2f7] hover:bg-[#fafafa] transition-colors">
          <td class="px-4 py-3 text-navy/60">${dateStr(r.created_at)}</td>
          <td class="px-4 py-3 font-medium text-navy">${r.director_name||r.director_sys_id}</td>
          <td class="px-4 py-3 text-right font-bold text-brand">${fmt(r.amount)}</td>
          <td class="px-4 py-3 text-center">${badge}</td>
          <td class="px-4 py-3 text-right text-navy/70">${r.current_total_investment?fmt(r.current_total_investment):'—'}</td>
          <td class="px-4 py-3 text-right text-navy/70">${r.current_ownership_percent?pct(r.current_ownership_percent):'—'}</td>
          <td class="px-4 py-3 text-navy/50">${r.note||'—'}</td>
        </tr>`;
      }).join('');
    } catch(e) { tbody.innerHTML=`<tr><td colspan="7" class="text-center py-4 text-red-400">Failed to load.</td></tr>`; }
  };

  window.previewReinvest = function() {
    const payload = riBuildPayload(); if (!payload) return;
    const preview = document.getElementById('ri-preview');
    const rows    = document.getElementById('ri-preview-rows');
    const totalEl = document.getElementById('ri-preview-total');
    const totalAmt = payload.directors.reduce((s,d)=>s+d.amount,0);
    rows.innerHTML = payload.directors.map(d=>`<div class="flex justify-between items-center text-[12.5px]"><span class="text-navy/70">${d.name||d.director_sys_id}</span><span class="font-semibold text-navy">${fmt(d.amount)}</span></div>`).join('');
    totalEl.textContent = fmt(totalAmt);
    preview.classList.remove('hidden');
  };

  window.submitReinvest = async function() {
    const payload = riBuildPayload(); if (!payload) return;
    const errEl = document.getElementById('ri-err'); errEl.style.display='none';
    try {
      await api(API.reinvest.submit,'POST',payload);
      toast('Reinvestment recorded!','success');
      document.querySelectorAll('.ri-dir-chk').forEach(el=>{ el.checked=false; const c=el.closest('.ri-dir-card'); if(c){c.style.borderColor='#e8eaf0';c.style.background='';} });
      document.getElementById('ri-shared-amt').value='';
      document.getElementById('ri-note').value='';
      riHidePreview();
      loadReinvestHistory();
    } catch(e) { errEl.textContent=e.message; errEl.style.display='block'; }
  };

  function riBuildPayload() {
    const errEl = document.getElementById('ri-err'); errEl.style.display='none';
    const selected = [...document.querySelectorAll('.ri-dir-chk:checked')];
    if (!selected.length) { errEl.textContent='Select at least one director.'; errEl.style.display='block'; return null; }
    let directors = [];
    if (_riAmt==='shared') {
      const total = parseFloat(document.getElementById('ri-shared-amt').value);
      if (!total||total<=0) { errEl.textContent='Enter a valid amount.'; errEl.style.display='block'; return null; }
      const each = +(total/selected.length).toFixed(2);
      directors = selected.map(el=>({director_sys_id:el.value,name:el.dataset.name,amount:each}));
    } else {
      const inputs = [...document.querySelectorAll('.ri-custom-amt')];
      for (const inp of inputs) {
        const amt = parseFloat(inp.value);
        if (!amt||amt<=0) { errEl.textContent='Enter amounts for all selected directors.'; errEl.style.display='block'; return null; }
        directors.push({director_sys_id:inp.dataset.dir,amount:amt});
      }
      selected.forEach(el => { const ex=directors.find(d=>d.director_sys_id===el.value); if(ex) ex.name=el.dataset.name; });
    }
    const payload = {source:_riSrc, directors, note:document.getElementById('ri-note').value.trim()};
    if (_riSrc==='dividend') { const ref=document.getElementById('ri-dividend-ref').value; if(ref) payload.dividend_sys_id=ref; }
    else {
      const bankId=document.getElementById('ri-bank-id').value; const bankName=document.getElementById('ri-bank-name').value.trim();
      if(!bankId)   { errEl.textContent='Select a bank account.'; errEl.style.display='block'; return null; }
      if(!bankName) { errEl.textContent='Enter a bank name.'; errEl.style.display='block'; return null; }
      payload.bank_account_id=bankId; payload.bank_name=bankName;
    }
    return payload;
  }

  function riHidePreview() { document.getElementById('ri-preview').classList.add('hidden'); }
  function riSetEl(id,val) { const el=document.getElementById(id); if(el) el.textContent=val; }

})();

// ═══════════════════════════════════════════════════
//  INIT
// Mobile burger button
if (window.innerWidth <= 768) document.getElementById('burger').style.display = 'block';

// Boot dashboard
renderDashboard();
loadBankAccounts();
loadChargeRates();
refreshClearingBadge();
</script>
</body>
</html>