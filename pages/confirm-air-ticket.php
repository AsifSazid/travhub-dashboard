<?php
/**
 * FILE PATH: /pages/confirm-air-ticket.php
 *
 * "Confirmed Ticket" document — a live, web-rendered ticket page for one
 * Air Ticket CONFIRMATION (at_confirmations entry), independent sibling of
 * booking-air-ticket.php (which does the same job for at_bookings).
 *
 * Two viewers share this exact URL:
 *   confirm-air-ticket.php?id={conf_sys_id}&token={share_token}&(t=|w=)...
 *
 *   1. PUBLIC / unauthenticated viewer — reached via QR code / shared link.
 *      Sees ONLY the ticket document.
 *   2. AUTHENTICATED internal viewer — logged in to TMSS
 *      ($_SESSION['user_email'] set). Gets the same document (this first
 *      draft does not add inline-edit controls — see "Flag for review" in
 *      the draft-report notes); the token gate still applies equally.
 *
 * MODE GATE (same pattern as booking-air-ticket.php, independent code):
 *   - id + token + (t OR w) all present  → Mode B: render one Confirmed
 *     Ticket (public/authenticated — same URL, same token check).
 *   - otherwise                           → Mode A: standalone page with
 *     an "existing confirmed tickets" list + an "Add Confirmed Ticket" form
 *     that creates Work + Quotation + Booking + Confirmation in one go.
 *
 * NOTE ON BACKEND DEPENDENCIES:
 *   - get_confirmation_public, get_confirmation_share_link, extract_conf_tickets,
 *     add_to_confirmation, update_confirmation, save_booking, init,
 *     update_booking_status, and api/works/store.php ALL ALREADY EXIST and
 *     are used as-is below.
 *   - Mode A's "existing confirmed tickets" list calls 'list_confirmed_tickets'
 *     (GET, session-required) — newly added to endpoints.php, right after
 *     list_bookable_works.
 *   - Mode A's upload/extract STEP 1 calls 'preview_extract_confirmed_ticket_file'
 *     (multipart POST) — newly added to endpoints.php, right after
 *     preview_extract_booking_file. Mirrors that action's shape but uses its
 *     OWN prompt (_confirmedTicketCopyPrompt), since _bookingCopyPrompt() is
 *     written for pre-ticketing Booking Copy documents and explicitly
 *     refuses to extract ticket numbers. A Confirmed Ticket upload is an
 *     already-ISSUED document that DOES carry ticket numbers (and sometimes
 *     seats) — the new prompt is the same booking-level schema plus
 *     passengers[].ticket_number/seat.
 *   - Mode A's "Save" step DOES NOT call any new single action — it composes
 *     the existing save_booking/update_booking_status/add_to_confirmation/
 *     update_confirmation chain client-side (see cfConfirmAndSave below),
 *     same shape as booking-air-ticket.php's own atAbConfirmAndSave already
 *     does for New Work. save_booking already auto-creates the mirror
 *     Quotation (status 'moved_to_booking') — no need to duplicate that
 *     logic in a new server action.
 *   - Save is now a popup modal (Client -> Existing/New Work), structurally
 *     identical to booking-air-ticket.php's own abSaveModalOverlay, plus a
 *     Suggested Clients / Suggested Work sidebar reusing the existing
 *     suggest_clients_works action — not an inline box, per binding
 *     decision. The Fares table is also the full 10-column breakdown
 *     (Base/Taxes/Gross/A(Comm)/B(Govt)/IATA/Net/Total Net/Payable/Total
 *     Payable) driven by Commission %/Govt Tax %/Markup %, copied from
 *     booking-air-ticket.php's atAbCalculateFares() formula verbatim.
 */

session_start();
date_default_timezone_set('Asia/Dhaka');

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$isAuthenticated = isset($_SESSION['user_email']);

$ip_port = @file_get_contents('../ippath.txt');
if (empty($ip_port)) {
    $ip_port = 'http://103.104.219.3:898';
}
$ip_port = rtrim($ip_port, '/') . '/';

$confSysId  = $_GET['id']    ?? '';
$shareToken = $_GET['token'] ?? '';
// conf_sys_id (C-001, C-002...) is generated LOCALLY per air_tickets row
// (see _localId() in endpoints.php) — NOT globally unique across the
// system, exactly like booking_sys_id. t/w pin down the exact row, same
// reasoning as booking-air-ticket.php.
$pubTaskSysId = $_GET['t'] ?? '';
$pubWorkSysId = $_GET['w'] ?? '';

function cfEsc($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

// ═══════════════════════════════════════════════════════════════════════
// MODE A — no id/token/(t|w) in the URL: standalone "Confirmed Tickets"
// list + "Add Confirmed Ticket" form. Independent HTML shell (own
// <html>, own Tailwind CDN tag) — NOT wrapped in header.php/aside.php,
// matching booking-air-ticket.php's own Mode A chrome decision.
// ═══════════════════════════════════════════════════════════════════════
if (!$confSysId || !$shareToken || (!$pubTaskSysId && !$pubWorkSysId)) {

    if (!$isAuthenticated) {
        http_response_code(400);
        ?>
        <!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Invalid Link — TravHub</title>
        <script src="https://cdn.tailwindcss.com"></script></head>
        <body class="bg-gray-50 min-h-screen flex items-center justify-center p-6">
          <div class="text-center">
            <i class="fas fa-triangle-exclamation text-4xl text-amber-400 mb-3"></i>
            <p class="text-gray-600">Invalid or missing confirmed-ticket link.</p>
          </div>
        </body></html>
        <?php
        exit;
    }

    // header.php (included below) needs $initialName, same as every
    // other authenticated page — computed here rather than including
    // authenticate.php (which hard-redirects on no session; we've
    // already confirmed a session exists above). Same pattern as
    // booking-air-ticket.php's own Mode A.
    $authUser    = $_SESSION['user_name'] ?? '';
    $authUserId  = $_SESSION['user_id']   ?? '';
    $initialName = '';
    foreach (array_filter(explode(' ', trim($authUser))) as $i => $w) {
        if ($i > 1) break;
        $initialName .= strtoupper($w[0]);
    }

    $cfListApi      = $ip_port . 'api/air-tickets/endpoints.php?action=list_confirmed_tickets';
    $cfAirApi       = $ip_port . 'api/air-tickets/endpoints.php';
    $cfAllClients   = $ip_port . 'api/clients/all-clients.php';
    $cfAllWorks     = $ip_port . 'api/works/all-works.php';
    $cfCreateWork   = $ip_port . 'api/works/store.php';
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmed Tickets — TravHub</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    </head>
    <body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>
    <main id="mainContent" class="pt-16 pl-64 mt-16 transition-all duration-300">
      <div class="max-w-[1600px] mx-auto p-6">
        <div class="flex items-start justify-between gap-3 mb-5">
          <div>
            <h1 class="text-2xl font-bold text-gray-800 mb-1"><i class="fas fa-ticket-alt mr-2 text-emerald-500"></i>Confirmed Tickets</h1>
            <p class="text-sm text-gray-500">সব Confirmed Ticket এক জায়গায়, অথবা নতুন একটা তৈরি করুন।</p>
          </div>
          <button type="button" id="cfAddBtn" onclick="cfOpenAddPane()"
                  class="shrink-0 flex items-center gap-1.5 px-3.5 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg text-sm font-semibold transition">
            <i class="fas fa-plus text-xs"></i>Add Confirmed Ticket
          </button>
        </div>

        <!-- Step 1: Work list — one row per Work that has at least one
             Confirmed Ticket, same drill-down shape as
             booking-air-ticket.php's own workListPane/bookingListPane
             (Work list -> pick a Work -> that Work's own tickets),
             per explicit user correction: this must show Works first,
             NOT a flat list of every individual Confirmation. -->
        <div id="cfWorkListPane">
          <!-- Toolbar: search (matches work name / work sys id / client
               name at once), client filter, created-date range filter,
               list/grid view toggle — exact structural copy of
               booking-air-ticket.php's own workListPane toolbar (own ids,
               independent code). -->
          <div class="bg-white border border-gray-200 rounded-xl p-3 mb-4 flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[200px]">
              <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 text-sm"></i>
              <input type="text" id="cfWorkSearchInput" placeholder="Search work name, work ID, or client…"
                     class="w-full pl-9 pr-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-200 focus:border-emerald-300">
            </div>
            <select id="cfWorkClientFilter" class="text-sm border border-gray-200 rounded-lg py-2 px-2.5 focus:outline-none focus:ring-2 focus:ring-emerald-200">
              <option value="">All clients</option>
            </select>
            <input type="date" id="cfWorkDateFrom" title="From date"
                   class="text-sm border border-gray-200 rounded-lg py-2 px-2.5 focus:outline-none focus:ring-2 focus:ring-emerald-200">
            <span class="text-gray-300 text-xs">–</span>
            <input type="date" id="cfWorkDateTo" title="To date"
                   class="text-sm border border-gray-200 rounded-lg py-2 px-2.5 focus:outline-none focus:ring-2 focus:ring-emerald-200">
            <button type="button" id="cfWorkFilterClearBtn" onclick="cfClearWorkFilters()"
                    class="text-xs text-gray-400 hover:text-gray-600 px-1" title="Clear filters">
              <i class="fas fa-xmark"></i>
            </button>
            <div class="flex items-center gap-1 bg-gray-100 rounded-lg p-1 ml-auto">
              <button type="button" id="cfWorkViewListBtn" onclick="cfSetWorkView('list')"
                      class="px-2.5 py-1.5 rounded-md text-sm" title="List view">
                <i class="fas fa-list"></i>
              </button>
              <button type="button" id="cfWorkViewGridBtn" onclick="cfSetWorkView('grid')"
                      class="px-2.5 py-1.5 rounded-md text-sm" title="Grid view">
                <i class="fas fa-table-cells-large"></i>
              </button>
            </div>
          </div>
          <div id="cfWorkListStatus" class="text-sm text-gray-400 py-6 text-center">Loading works…</div>
          <div id="cfWorkListItems" class="space-y-2"></div>
        </div>

        <!-- Step 2: Confirmed Tickets for the selected Work (hidden until
             a Work is picked) -->
        <div id="cfConfListPane" class="hidden">
          <button type="button" onclick="cfBackToWorks()" class="text-sm text-emerald-600 hover:text-emerald-800 mb-3">
            <i class="fas fa-arrow-left mr-1"></i>Back to work list
          </button>
          <div id="cfConfListStatus" class="text-sm text-gray-400 py-6 text-center"></div>
          <div id="cfConfListItems" class="space-y-2"></div>
        </div>

        <!-- Add Confirmed Ticket — REWORKED per binding user decision:
             full extraction flow (upload -> AI extract -> editable review
             -> save), NOT a blank manual passenger form. Independent code,
             but follows the same two-step UX shape as booking-air-ticket.php's
             own Mode A add-booking flow (atAbFileChosen -> atAbFillExtracted
             -> atAbOpenSaveModal -> atAbConfirmAndSave), plus the Existing
             Work / New Work toggle copied from that same flow's save modal. -->
        <div id="cfAddPane" class="hidden">
          <button type="button" onclick="cfCloseAddPane()" class="text-sm text-emerald-600 hover:text-emerald-800 mb-4">
            <i class="fas fa-arrow-left mr-1"></i>Cancel
          </button>

          <!-- Form column + right-side "Suggested Clients / Suggested Work"
               sidebar, same two-column grid pattern as booking-air-ticket.php's
               own addBookingPane (the sidebar is a normal grid sibling, not
               position:fixed, so the form column actually narrows to make
               room for it instead of the sidebar floating over full-width
               form content). -->
          <div class="grid grid-cols-1 xl:grid-cols-[1fr_260px] gap-5 items-start">
          <div>
          <!-- STEP 1 — Upload. Mirrors booking-air-ticket.php's abDropZone
               styling/markup shape (own ids, independent code). Nothing is
               written to the server until Save at the very end. -->
          <div id="cfUploadStep" class="bg-white border border-gray-200 rounded-xl p-5">
            <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Confirm / Ticket ডকুমেন্ট আপলোড করুন</label>
            <div id="cfDropZone"
                 class="border-2 border-dashed border-gray-200 rounded-xl p-8 text-center cursor-pointer transition hover:border-emerald-300 hover:bg-emerald-50/40"
                 onclick="document.getElementById('cfFileInput').click()">
              <input type="file" id="cfFileInput" class="hidden" accept="image/*,application/pdf" onchange="cfFileChosen(this.files[0])">
              <i class="fas fa-cloud-arrow-up text-3xl text-gray-300 mb-2 block"></i>
              <p class="text-sm text-gray-500">Ticket/Confirm কপি এখানে <b>drag &amp; drop</b> করুন, <b>paste</b> (Ctrl+V) করুন, অথবা <b>ক্লিক করে</b> বেছে নিন</p>
              <p class="text-xs text-gray-300 mt-1">Image বা PDF</p>
            </div>
            <div id="cfUploadStatus" class="hidden mt-2 text-xs text-emerald-500"><i class="fas fa-spinner fa-spin mr-1"></i>আপলোড ও এক্সট্র্যাক্ট হচ্ছে…</div>
            <div id="cfUploadedFile" class="hidden mt-2 flex items-center gap-2 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2 text-xs">
              <i class="fas fa-file-pdf text-gray-400"></i>
              <span id="cfUploadedFileName" class="flex-1 truncate text-gray-600"></span>
              <a id="cfUploadedFilePreviewLink" href="#" target="_blank" class="text-emerald-400 hover:text-emerald-600 mr-1" title="Preview"><i class="fas fa-eye"></i></a>
              <button type="button" onclick="cfClearFile()" class="text-red-300 hover:text-red-500"><i class="fas fa-times"></i></button>
            </div>
            <div id="cfUploadedFilePreviewImg" class="hidden mt-2"><img class="max-h-48 rounded-lg border border-gray-100"></div>
            <p id="cfUploadError" class="hidden text-xs text-red-500 mt-2"></p>
          </div>

          <!-- STEP 2 — Editable form (segments, fares, passengers incl.
               name/passport/ticket_number/seat). Always visible, same as
               booking-air-ticket.php's own Add Booking form — uploading a
               document in STEP 1 just fills these already-visible fields,
               it does not reveal a hidden section. -->
          <div id="cfReviewStep" class="bg-white border border-gray-200 rounded-xl p-5 mt-4">
            <div class="flex items-center justify-between mb-4">
              <label class="text-xs font-bold text-gray-500 uppercase">টিকেট তথ্য — প্রয়োজনে এডিট করুন</label>
            </div>

            <!-- Booking-equivalent fields -->
            <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-3">
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Type</label>
                <select id="cfType" onchange="cfToggleCommMarkup()" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
                  <option value="gds">GDS</option>
                  <option value="soto">SOTO</option>
                </select>
              </div>
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">PNR / Ref No</label>
                <input id="cfPnr" placeholder="e.g. ABC123" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
              </div>
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Airline</label>
                <input id="cfAirline" placeholder="e.g. Biman" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
              </div>
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Cabin / Class</label>
                <input id="cfCabin" placeholder="e.g. Economy" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
              </div>
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Departure Terminal</label>
                <input id="cfDepTerm" placeholder="e.g. T1" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
              </div>
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Arrival Terminal</label>
                <input id="cfArrTerm" placeholder="e.g. T3" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
              </div>
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Currency</label>
                <!-- Group 2 — Domestic flag: when checked, locked to BDT
                     (disabled) via cfToggleDomestic() below. -->
                <select id="cfCurrency" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
                  <option value="BDT">BDT</option>
                  <option value="USD">USD</option>
                  <option value="EUR">EUR</option>
                  <option value="GBP">GBP</option>
                  <option value="SAR">SAR</option>
                  <option value="AED">AED</option>
                </select>
              </div>
              <div class="flex items-end pb-2">
                <!-- Group 2 — Domestic ticket flag: independent of Type
                     (GDS/SOTO) — combinable with either. When checked:
                     (1) Passport No column hidden in Passengers table,
                     (2) Currency locked to BDT. -->
                <label class="flex items-center gap-2 cursor-pointer select-none text-sm text-gray-600">
                  <input type="checkbox" id="cfDomestic" onchange="cfToggleDomestic()" class="w-4 h-4 accent-emerald-500 cursor-pointer">
                  <span>Domestic</span>
                </label>
              </div>
            </div>

            <!-- Flight Segments — pre-filled from extraction, still editable/addable -->
            <div class="mb-4">
              <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-bold text-gray-500 uppercase">Flight Segments</label>
                <button type="button" onclick="cfAddSegmentRow(); cfRenderClientPreview();" class="text-xs text-emerald-600 hover:text-emerald-800 font-semibold"><i class="fas fa-plus mr-1"></i>Add Segment</button>
              </div>
              <div class="overflow-x-auto">
                <table class="w-full text-xs">
                  <thead>
                    <tr class="text-gray-400 uppercase text-[10px]">
                      <th class="text-left py-1 pr-2">Tag</th>
                      <th class="text-left py-1 pr-2">Flight</th>
                      <th class="text-left py-1 pr-2">Date</th>
                      <th class="text-left py-1 pr-2">Route</th>
                      <th class="text-left py-1 pr-2">Dep</th>
                      <th class="text-left py-1 pr-2">Arr</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody id="cfSegmentsBody"></tbody>
                </table>
                <p id="cfSegmentsEmpty" class="text-xs text-gray-300 text-center py-3">কোনো সেগমেন্ট নেই — আপলোড করলে অটো আসবে, অথবা ম্যানুয়ালি যোগ করুন।</p>
              </div>
            </div>

            <!-- Commission / Govt Tax / Markup — exact copy of
                 booking-air-ticket.php's atAbCalculateFares() inputs/formula,
                 per binding decision. Drives the fare table below. -->
            <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-4">
              <div id="cfCommGovtGroup" class="contents">
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Commission %</label>
                  <input id="cfCommission" type="number" step="any" value="0" oninput="cfToggleCommMarkup()" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Govt Tax %</label>
                  <input id="cfGovt" type="number" step="any" value="0" oninput="cfToggleCommMarkup()" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
                </div>
              </div>
              <div id="cfMarkupGroup">
                <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Markup %</label>
                <input id="cfMarkup" type="number" step="any" value="0" oninput="cfToggleCommMarkup()" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-emerald-400">
              </div>
            </div>

            <!-- Client Copy Preview — task #77, new to confirm-air-ticket.php
                 (booking-air-ticket.php already had this; confirm never did).
                 Exact copy of booking's auto-generated message-text pattern
                 (atAbBuildClientPreviewText()/atAbRenderClientPreview()),
                 independent code per the established per-file pattern — see
                 cfBuildClientPreviewText()/cfRenderClientPreview() below. -->
            <div class="mb-4">
              <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-bold text-gray-500 uppercase">Client Copy Preview</label>
                <button type="button" onclick="cfCopyClientPreview()" class="text-xs text-emerald-600 hover:text-emerald-800 font-semibold"><i class="fas fa-copy mr-1"></i>Copy</button>
              </div>
              <pre id="cfClientPreviewBox" class="bg-gray-900 text-gray-100 text-xs leading-relaxed rounded-xl p-4 whitespace-pre-wrap max-h-64 overflow-y-auto font-mono"></pre>
              <p id="cfClientPreviewEmpty" class="text-xs text-gray-300 text-center py-3">ফিল্ডগুলো ভরলে, এখানে প্রিভিউ অটো তৈরি হবে।</p>
            </div>

            <!-- Fares — pre-filled from extraction, still editable/addable.
                 Full 10-column breakdown copied from booking-air-ticket.php
                 (Base/Taxes/Gross/A(Comm)/B(Govt)/IATA/Net/Total Net/
                 Payable/Total Payable), per binding decision — NOT just
                 Net/Payable as before. -->
            <div class="mb-4">
              <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-bold text-gray-500 uppercase">Fares</label>
                <button type="button" onclick="cfAddFareRow(); cfCalculateFares(); cfRenderClientPreview();" class="text-xs text-emerald-600 hover:text-emerald-800 font-semibold"><i class="fas fa-plus mr-1"></i>Add Fare</button>
              </div>
              <div class="overflow-x-auto">
                <table class="w-full text-xs">
                  <thead>
                    <tr class="text-gray-400 uppercase text-[10px]">
                      <th class="text-left py-1 pr-2">Type</th>
                      <th class="text-left py-1 pr-2">Pax</th>
                      <th class="text-left py-1 pr-2">Base</th>
                      <th class="text-left py-1 pr-2">Taxes</th>
                      <th class="text-left py-1 pr-2">Gross</th>
                      <th class="text-left py-1 pr-2">A(Comm)</th>
                      <th class="text-left py-1 pr-2">B(Govt)</th>
                      <th class="text-left py-1 pr-2">IATA</th>
                      <th class="text-left py-1 pr-2">Net</th>
                      <th class="text-left py-1 pr-2">Total Net</th>
                      <th class="text-left py-1 pr-2">Payable</th>
                      <th class="text-left py-1 pr-2">Total Payable</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody id="cfFaresBody"></tbody>
                </table>
              </div>
            </div>

            <!-- Passengers — pre-filled from extraction: name, passport,
                 ticket_number, seat, all editable. Seat isn't always given
                 (confirmed: "seat isn't always given") so it's never
                 required. No traveler-pool linking step (confirmed: this
                 flow has none), unlike booking-air-ticket.php's own
                 Passengers block which does check the traveler pool. -->
            <div class="mb-4">
              <div class="flex items-center justify-between mb-2">
                <label class="text-xs font-bold text-gray-500 uppercase">Passengers — Name / Passport / Ticket No. / Seat</label>
                <div class="flex items-center gap-3">
                  <button type="button" onclick="window.open('create-multiple-travelers.php', '_blank')" class="text-xs text-emerald-600 hover:text-emerald-800 font-semibold"><i class="fas fa-users mr-1"></i>Create Multiple Travelers</button>
                  <button type="button" onclick="cfCheckTravelers()" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-rotate mr-1"></i>Check Travelers</button>
                  <button type="button" onclick="cfAddPaxRow(); cfRenderClientPreview();" class="text-xs text-emerald-600 hover:text-emerald-800 font-semibold"><i class="fas fa-plus mr-1"></i>Add Passenger</button>
                </div>
              </div>
              <div class="overflow-x-auto">
                <table class="w-full text-xs">
                  <thead>
                    <tr class="text-gray-400 uppercase text-[10px]">
                      <th class="text-left py-1 pr-2">Name</th>
                      <th id="cfPassportColHead" class="text-left py-1 pr-2">Passport No</th>
                      <th class="text-left py-1 pr-2">Ticket Number</th>
                      <th class="text-left py-1 pr-2">Seat</th>
                      <th class="text-left py-1 pr-2">Traveler</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody id="cfPaxBody"></tbody>
                </table>
                <p id="cfPaxEmpty" class="text-xs text-gray-300 text-center py-3">কোনো প্যাসেঞ্জার নেই — আপলোড করলে অটো আসবে, অথবা যোগ করুন।</p>
              </div>
            </div>

            <button type="button" onclick="cfOpenSaveModal()" id="cfSaveBtn"
                    class="w-full px-3 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed text-white rounded-lg text-sm font-semibold transition">
              <i class="fas fa-floppy-disk mr-1.5"></i>Save Confirmed Ticket
            </button>
            <p id="cfSaveError" class="hidden text-xs text-red-500 mt-2"></p>
          </div>
          </div>

          <!-- Suggested Clients / Suggested Work — same xl-only sidebar
               pattern as booking-air-ticket.php's own abSuggestedClients/
               abSuggestedWorks, reusing the existing suggest_clients_works
               action. Nested INSIDE cfAddPane itself (not a sibling) so
               its visibility is governed purely by cfAddPane's own
               hidden/visible state — it can never bleed through onto the
               Work List or Confirmed-Tickets-for-a-Work panes, whatever
               navigation path is used to leave this pane. Now a normal
               grid-column sibling (not position:fixed) so the form column
               actually narrows for it, same layout as booking-air-ticket.php's
               own addBookingPane two-column grid. -->
          <div id="cfSuggestSidebar" class="hidden xl:block space-y-4">
            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2"><i class="fas fa-star mr-1 text-amber-400"></i>Suggested Clients</label>
              <div id="cfSuggestedClients" class="space-y-1.5">
                <p class="text-xs text-gray-300 text-center py-2">লোড হচ্ছে…</p>
              </div>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2"><i class="fas fa-clock-rotate-left mr-1 text-emerald-400"></i>Suggested Work</label>
              <div id="cfSuggestedWorks" class="space-y-1.5">
                <p class="text-xs text-gray-300 text-center py-2">লোড হচ্ছে…</p>
              </div>
            </div>
          </div>
          </div>
        </div>

        <!-- Save-time modal: asks Client, then Existing/New Work — exact
             structural copy of booking-air-ticket.php's abSaveModalOverlay
             (own ids, independent code), per binding decision: this is a
             real popup overlay, not an inline box. Only shown when "Save
             Confirmed Ticket" is clicked. -->
        <div id="cfSaveModalOverlay" class="hidden fixed inset-0 bg-black/40 z-[200] flex items-center justify-center p-4">
          <div class="bg-white rounded-xl p-5 w-full max-w-xl max-h-[85vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
              <h3 class="text-sm font-bold text-gray-700">এই Confirmed Ticket কোন ক্লায়েন্টের জন্য?</h3>
              <div class="flex items-center gap-1.5">
                <button type="button" onclick="cfOpenCreateClient()" title="নতুন Client তৈরি করুন" class="w-7 h-7 flex items-center justify-center rounded-lg text-emerald-600 hover:bg-emerald-50"><i class="fas fa-plus text-xs"></i></button>
                <button type="button" onclick="cfRefreshClients()" title="Refresh" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600"><i class="fas fa-rotate text-xs"></i></button>
              </div>
            </div>
            <div class="mb-1">
              <input type="text" id="cfModalClientSearch" placeholder="Client নাম লিখে খুঁজুন…" autocomplete="off"
                     oninput="cfFilterClients()"
                     class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-emerald-200 focus:border-emerald-300">
              <div id="cfClientDropdown" class="hidden mt-1 w-full max-h-80 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg"></div>
            </div>
            <div id="cfSelectedClient" class="hidden mt-3 flex items-center justify-between bg-emerald-50 border border-emerald-100 rounded-lg px-3 py-2">
              <span class="text-sm font-semibold text-emerald-700"><i class="fas fa-user mr-1.5"></i><span id="cfSelectedClientName"></span></span>
              <button type="button" onclick="cfClearClient()" class="text-emerald-400 hover:text-emerald-600 text-xs"><i class="fas fa-xmark"></i></button>
            </div>

            <div id="cfStepWorkChoice" class="hidden mt-5 pt-5 border-t border-gray-100">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2">কোথায় রাখবেন এই Confirmed Ticket?</label>
              <div class="flex gap-2">
                <button type="button" onclick="cfChooseExisting()"
                        class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg text-sm font-semibold text-gray-600 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700 transition"
                        id="cfChooseExistingBtn">Existing Work</button>
                <button type="button" onclick="cfChooseNew()"
                        class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg text-sm font-semibold text-gray-600 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700 transition"
                        id="cfChooseNewBtn">New Work</button>
              </div>
            </div>

            <div id="cfExistingWorkBox" class="hidden mt-4">
              <div id="cfExistingWorkStatus" class="text-xs text-gray-400 py-3 text-center">Loading works…</div>
              <div id="cfExistingWorkList" class="space-y-1.5 max-h-96 overflow-y-auto"></div>
            </div>

            <div id="cfNewWorkBox" class="hidden mt-4">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Work Title</label>
              <div id="cfTitleSuggestions" class="hidden flex flex-wrap gap-1.5 mb-2"></div>
              <div id="cfTitleSuggestLoading" class="hidden text-xs text-gray-400 mb-2"><i class="fas fa-spinner fa-spin mr-1"></i>নাম সাজেস্ট করা হচ্ছে…</div>
              <input type="text" id="cfWorkTitle" placeholder="Work title লিখুন…"
                     class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-emerald-200 focus:border-emerald-300">
              <p id="cfNewWorkError" class="hidden text-xs text-red-500 mt-2"></p>
            </div>

            <div class="flex gap-2 mt-5">
              <button type="button" onclick="cfCloseSaveModal()" class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg text-sm font-semibold text-gray-500 hover:bg-gray-50 transition">Cancel</button>
              <button type="button" onclick="cfConfirmAndSave()" id="cfConfirmBtn" disabled
                      class="flex-1 px-3 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 disabled:cursor-not-allowed text-white rounded-lg text-sm font-semibold transition">
                Confirm &amp; Save
              </button>
            </div>
          </div>
        </div>
      </div>
    </main>
    <script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>
    <script>
    const CF_LIST_API    = <?php echo json_encode($cfListApi); ?>;
    const CF_AIR_API     = <?php echo json_encode($cfAirApi); ?>;
    const CF_CLIENTS_API = <?php echo json_encode($cfAllClients); ?>;
    const CF_WORKS_API   = <?php echo json_encode($cfAllWorks); ?>;
    const CF_CREATE_WORK_API = <?php echo json_encode($cfCreateWork); ?>;
    const CF_SHOW_WORK_PAGE  = 'show-works.php';

    function cfx(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    let CF_ALL_WORKS     = [];   // Step 1 — one entry per Work with >=1 Confirmed Ticket
    let CF_OPEN_WORK_SYS_ID = null; // the Work currently drilled into (Step 2), or null
    let CF_ALL_CLIENTS   = null;
    let CF_SELECTED_CLIENT = null; // { sys_id, name }
    let CF_SEG_SEQ  = 0;
    let CF_FARE_SEQ = 0;
    let CF_PAX_SEQ  = 0;
    // Traveler-link status per Passengers row, keyed by the row's DOM id
    // (task #73 — confirm-air-ticket.php had no traveler-pool linking at
    // all; booking-air-ticket.php's match_booking_travelers_pool check is
    // reused as-is, it's already generic on name/passport_no). Values:
    // { checked, exists, traveler_sys_id, traveler_name }.
    let CF_PAX_LINK = {};

    // ── Step 1: Work list (one row per Work with >=1 Confirmed Ticket) ──
    // Same drill-down shape as booking-air-ticket.php's own
    // workListPane -> atPickWork -> bookingListPane: picking a Work here
    // does NOT open a ticket directly — it shows that Work's own Confirmed
    // Tickets (Step 2, cfPickWork below). Per explicit user correction:
    // "আগে ওয়ার্কের নামগুলা দেখাবে, ওয়ার্কের ভিতরে ঢুকলে তখন কনফার্মেশন
    // টিকিট গুলা দেখাবে" (show Work names first; going INTO a Work shows
    // its Confirmed Tickets) — the earlier version wrongly flattened every
    // Confirmation into one list with no Work grouping at all.
    let CF_WORK_VIEW_MODE = localStorage.getItem('cf_work_view_mode') || 'list';

    async function cfLoadList() {
        // Defensive: ensure the Add-pane's Suggested Clients/Suggested
        // Work sidebar (position:fixed) never shows on the Work List
        // page, on fresh load or a browser-back navigation.
        document.getElementById('cfSuggestSidebar').classList.add('hidden');
        const statusEl = document.getElementById('cfWorkListStatus');
        try {
            const res  = await fetch(CF_LIST_API, { credentials: 'include' });
            const json = await res.json();
            if (json.status !== 'success') { statusEl.textContent = json.message || 'Could not load works.'; return; }
            CF_ALL_WORKS = json.works || [];
            if (!CF_ALL_WORKS.length) { statusEl.textContent = 'No confirmed tickets found yet.'; return; }
            statusEl.classList.add('hidden');
            cfPopulateClientFilter();
            cfSetWorkView(CF_WORK_VIEW_MODE); // sets the toggle's active state + does the first render
        } catch (e) {
            console.error(e);
            statusEl.textContent = 'Network error while loading works.';
        }
    }

    function cfPopulateClientFilter() {
        var sel = document.getElementById('cfWorkClientFilter');
        var seen = {};
        var names = [];
        CF_ALL_WORKS.forEach(function (w) {
            var name = w.client_name || '';
            if (name && !seen[name]) { seen[name] = true; names.push(name); }
        });
        names.sort(function (a, b) { return a.localeCompare(b); });
        sel.innerHTML = '<option value="">All clients</option>' +
            names.map(function (n) { return '<option value="' + cfx(n) + '">' + cfx(n) + '</option>'; }).join('');
    }

    function cfFilteredWorks() {
        var q = (document.getElementById('cfWorkSearchInput').value || '').trim().toLowerCase();
        var clientFilter = document.getElementById('cfWorkClientFilter').value;
        var dateFrom = document.getElementById('cfWorkDateFrom').value; // 'YYYY-MM-DD' or ''
        var dateTo   = document.getElementById('cfWorkDateTo').value;
        return CF_ALL_WORKS.filter(function (w) {
            if (q) {
                var hay = ((w.work_name || '') + ' ' + (w.work_sys_id || '') + ' ' + (w.client_name || '')).toLowerCase();
                if (hay.indexOf(q) === -1) return false;
            }
            if (clientFilter && w.client_name !== clientFilter) return false;
            if ((dateFrom || dateTo) && w.created_date) {
                if (dateFrom && w.created_date < dateFrom) return false;
                if (dateTo && w.created_date > dateTo) return false;
            } else if (dateFrom || dateTo) {
                return false; // no created_date on this row — exclude when a date range is actively applied
            }
            return true;
        });
    }

    function cfRenderWorkList() {
        var itemsEl  = document.getElementById('cfWorkListItems');
        var statusEl = document.getElementById('cfWorkListStatus');
        var works = cfFilteredWorks();
        if (!works.length) {
            itemsEl.innerHTML = '';
            statusEl.textContent = 'No works match your search/filters.';
            statusEl.classList.remove('hidden');
            return;
        }
        statusEl.classList.add('hidden');
        if (CF_WORK_VIEW_MODE === 'grid') {
            itemsEl.className = 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3';
            itemsEl.innerHTML = works.map(cfWorkCardHtml).join('');
        } else {
            itemsEl.className = 'space-y-2';
            itemsEl.innerHTML = works.map(cfWorkRowHtml).join('');
        }
    }

    // Shared card body: big work title | work sys id on top, small
    // "Client Name" underneath — same layout as booking-air-ticket.php's
    // own atWorkCardBody. Work name and Work sys id are never the same
    // text, so no duplication risk here (the earlier bug was specific to
    // the flat Confirmation list falling back to conf_sys_id for two
    // different displayed fields at once).
    function cfWorkCardBody(w) {
        var title = w.work_name || w.work_sys_id;
        return '' +
            '<div class="font-semibold text-gray-800 text-base truncate">' +
              cfx(title) + ' <span class="text-gray-300 font-normal">|</span> ' +
              '<span class="text-gray-400 font-normal text-sm">' + cfx(w.work_sys_id) + '</span>' +
            '</div>' +
            '<div class="text-xs text-gray-400 mt-1 truncate">' + cfx(w.client_name || '—') + '</div>';
    }

    function cfWorkRowHtml(w) {
        return '' +
            '<button type="button" onclick="cfPickWork(\'' + w.work_sys_id + '\',\'' + (w.task_sys_id || '') + '\')" ' +
                    'class="w-full text-left bg-white border border-gray-200 hover:border-emerald-300 hover:bg-emerald-50 rounded-xl p-4 flex items-center justify-between gap-3 transition">' +
              '<div class="min-w-0">' + cfWorkCardBody(w) + '</div>' +
              '<span class="shrink-0 text-xs bg-emerald-100 text-emerald-700 rounded-full px-2.5 py-1 font-semibold">' +
                w.confirmation_count + ' ticket' + (w.confirmation_count === 1 ? '' : 's') +
              '</span>' +
            '</button>';
    }

    function cfWorkCardHtml(w) {
        return '' +
            '<button type="button" onclick="cfPickWork(\'' + w.work_sys_id + '\',\'' + (w.task_sys_id || '') + '\')" ' +
                    'class="w-full text-left bg-white border border-gray-200 hover:border-emerald-300 hover:bg-emerald-50 rounded-xl p-4 flex flex-col gap-2 transition">' +
              cfWorkCardBody(w) +
              '<span class="self-start text-xs bg-emerald-100 text-emerald-700 rounded-full px-2.5 py-1 font-semibold">' +
                w.confirmation_count + ' ticket' + (w.confirmation_count === 1 ? '' : 's') +
              '</span>' +
            '</button>';
    }

    function cfSetWorkView(mode) {
        CF_WORK_VIEW_MODE = mode;
        localStorage.setItem('cf_work_view_mode', mode);
        var listBtn = document.getElementById('cfWorkViewListBtn');
        var gridBtn = document.getElementById('cfWorkViewGridBtn');
        var active = 'bg-white shadow-sm text-emerald-600';
        var inactive = 'text-gray-400 hover:text-gray-600';
        listBtn.className = 'px-2.5 py-1.5 rounded-md text-sm ' + (mode === 'list' ? active : inactive);
        gridBtn.className = 'px-2.5 py-1.5 rounded-md text-sm ' + (mode === 'grid' ? active : inactive);
        if (CF_ALL_WORKS.length) cfRenderWorkList();
    }

    function cfClearWorkFilters() {
        document.getElementById('cfWorkSearchInput').value = '';
        document.getElementById('cfWorkClientFilter').value = '';
        document.getElementById('cfWorkDateFrom').value = '';
        document.getElementById('cfWorkDateTo').value = '';
        cfRenderWorkList();
    }

    (function () {
        ['cfWorkSearchInput', 'cfWorkClientFilter', 'cfWorkDateFrom', 'cfWorkDateTo'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('input', cfRenderWorkList);
        });
    })();

    // ── Step 2: Confirmed Tickets for the picked Work ────────────────
    // Reuses the EXISTING 'get' action (GET ?action=get&work_sys_id=...) —
    // same one booking-air-ticket.php's own atPickWork already calls for
    // that Work's bookings — which already returns the full air_tickets
    // row including at_confirmations and at_bookings. No new action was
    // needed for this step.
    async function cfPickWork(workSysId, taskSysId) {
        CF_OPEN_WORK_SYS_ID = workSysId;
        document.getElementById('cfWorkListPane').classList.add('hidden');
        document.getElementById('cfConfListPane').classList.remove('hidden');
        const statusEl = document.getElementById('cfConfListStatus');
        const itemsEl  = document.getElementById('cfConfListItems');
        statusEl.textContent = 'Loading confirmed tickets…';
        statusEl.classList.remove('hidden');
        itemsEl.innerHTML = '';
        try {
            const res  = await fetch(CF_AIR_API + '?action=get&work_sys_id=' + encodeURIComponent(workSysId), { credentials: 'include' });
            const json = await res.json();
            const confirmations = json?.data?.at_confirmations || [];
            const bookings      = json?.data?.at_bookings || [];
            const bookingsBySysId = {};
            bookings.forEach(function (b) { bookingsBySysId[b.sys_id] = b; });
            if (!confirmations.length) { statusEl.textContent = 'No confirmed tickets found for this work.'; return; }
            statusEl.classList.add('hidden');
            itemsEl.innerHTML = confirmations.map(function (c) {
                const b = bookingsBySysId[c.booking_sys_id] || {};
                const titleParts = [b.pnr, b.airline].filter(Boolean);
                const title = titleParts.length ? titleParts.join(' — ') : 'No PNR yet';
                return '<button type="button" onclick="cfOpenTicket(\'' + c.sys_id + '\',\'' + workSysId + '\')" ' +
                    'class="w-full text-left bg-white border border-gray-200 hover:border-emerald-300 hover:bg-emerald-50 rounded-xl p-4 flex items-center justify-between transition">' +
                      '<div>' +
                        '<div class="font-semibold text-gray-800">' + cfx(title) + '</div>' +
                        '<div class="text-xs text-gray-400 mt-0.5">' + cfx(c.sys_id) + '</div>' +
                      '</div>' +
                      '<span class="shrink-0 text-xs bg-emerald-100 text-emerald-700 rounded-full px-2.5 py-1 font-semibold mr-2">' + cfx(c.status || 'pending') + '</span>' +
                      '<i class="fas fa-chevron-right text-gray-300"></i>' +
                    '</button>';
            }).join('');
        } catch (e) {
            console.error(e);
            statusEl.textContent = 'Network error while loading confirmed tickets.';
        }
    }

    function cfBackToWorks() {
        document.getElementById('cfConfListPane').classList.add('hidden');
        document.getElementById('cfWorkListPane').classList.remove('hidden');
        // Suggested Clients/Suggested Work sidebar is position:fixed, so
        // it stays on screen over whichever pane is visible underneath
        // unless explicitly hidden here too — it must only ever show
        // while cfAddPane itself is open.
        document.getElementById('cfSuggestSidebar').classList.add('hidden');
        CF_OPEN_WORK_SYS_ID = null;
    }

    async function cfOpenTicket(confSysId, workSysId) {
        try {
            const res  = await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_confirmation_share_link', conf_sys_id: confSysId, work_sys_id: workSysId }),
            });
            const json = await res.json();
            if (json.status === 'success' && json.share_url) {
                window.location.href = json.share_url;
            } else {
                alert(json.message || 'Could not open this confirmed ticket.');
            }
        } catch (e) {
            console.error(e);
            alert('Network error while opening confirmed ticket.');
        }
    }

    // ── Add Confirmed Ticket pane ────────────────────────────────
    function cfOpenAddPane() {
        document.getElementById('cfAddBtn').classList.add('hidden');
        document.getElementById('cfWorkListPane').classList.add('hidden');
        document.getElementById('cfConfListPane').classList.add('hidden');
        document.getElementById('cfAddPane').classList.remove('hidden');
        document.getElementById('cfSuggestSidebar').classList.remove('hidden');
        cfResetForm();
        cfLoadSuggestions();
    }
    function cfCloseAddPane() {
        document.getElementById('cfAddBtn').classList.remove('hidden');
        document.getElementById('cfAddPane').classList.add('hidden');
        document.getElementById('cfSuggestSidebar').classList.add('hidden');
        if (CF_OPEN_WORK_SYS_ID) {
            document.getElementById('cfConfListPane').classList.remove('hidden');
        } else {
            document.getElementById('cfWorkListPane').classList.remove('hidden');
        }
    }

    function cfResetForm() {
        document.getElementById('cfType').value = 'gds';
        document.getElementById('cfPnr').value = '';
        document.getElementById('cfAirline').value = '';
        document.getElementById('cfCabin').value = '';
        document.getElementById('cfDepTerm').value = '';
        document.getElementById('cfArrTerm').value = '';
        // Confirm Air Ticket default = 0/0/0: a freshly-extracted ticket's
        // own Gross is the real, final fare already paid, so Net/Payable
        // must start pinned to it (Net=Gross, Payable=Net) rather than
        // inheriting booking-air-ticket.php's quote-stage 7%/0.3% defaults.
        document.getElementById('cfCommission').value = 0;
        document.getElementById('cfGovt').value = 0;
        document.getElementById('cfMarkup').value = 0;
        cfToggleCommMarkup();
        const cfDomesticCb = document.getElementById('cfDomestic');
        if (cfDomesticCb) cfDomesticCb.checked = false;
        const cfCurrencyEl = document.getElementById('cfCurrency');
        if (cfCurrencyEl) { cfCurrencyEl.value = 'BDT'; cfCurrencyEl.disabled = false; }
        cfToggleDomestic();
        document.getElementById('cfSegmentsBody').innerHTML = '';
        document.getElementById('cfFaresBody').innerHTML = '';
        document.getElementById('cfPaxBody').innerHTML = '';
        CF_PAX_LINK = {};
        cfRenderSegmentsEmpty();
        cfRenderPaxEmpty();
        cfRenderClientPreview();
        cfClearFile();
        document.getElementById('cfUploadError').classList.add('hidden');
    }

    // ── Suggested Clients / Suggested Work sidebar — same shape as
    //    booking-air-ticket.php's atAbLoadSuggestions/atAbRenderSuggestions,
    //    reusing the existing suggest_clients_works action. Clicking a
    //    suggested client opens the Save modal pre-selected with that
    //    client; clicking a suggested work attaches directly to it. -->
    let CF_SUGGESTED_CLIENTS = null;
    let CF_SUGGESTED_WORKS   = null;

    async function cfLoadSuggestions() {
        const clientsEl = document.getElementById('cfSuggestedClients');
        const worksEl   = document.getElementById('cfSuggestedWorks');
        if (!clientsEl || !worksEl) return;
        try {
            const res  = await fetch(CF_AIR_API + '?action=suggest_clients_works', { credentials: 'include' });
            const json = await res.json();
            if (json.status !== 'success') throw new Error(json.message || 'load failed');
            CF_SUGGESTED_CLIENTS = Array.isArray(json.clients) ? json.clients : [];
            CF_SUGGESTED_WORKS   = Array.isArray(json.works) ? json.works : [];
        } catch (e) {
            console.error(e);
            CF_SUGGESTED_CLIENTS = [];
            CF_SUGGESTED_WORKS   = [];
        }
        cfRenderSuggestions();
    }

    function cfRenderSuggestions() {
        const clientsEl = document.getElementById('cfSuggestedClients');
        const worksEl   = document.getElementById('cfSuggestedWorks');
        if (clientsEl) {
            if (!CF_SUGGESTED_CLIENTS || !CF_SUGGESTED_CLIENTS.length) {
                clientsEl.innerHTML = '<p class="text-xs text-gray-300 text-center py-2">কোনো সাজেশন নেই।</p>';
            } else {
                clientsEl.innerHTML = CF_SUGGESTED_CLIENTS.map(function (c) {
                    return '<button type="button" onclick=\'cfSuggestedClientClicked(' + JSON.stringify({ sys_id: c.sys_id, name: c.name }) + ')\' ' +
                           'class="w-full text-left px-2.5 py-2 rounded-lg border border-gray-100 hover:border-emerald-300 hover:bg-emerald-50 text-sm text-gray-700 transition truncate">' + cfx(c.name) + '</button>';
                }).join('');
            }
        }
        if (worksEl) {
            if (!CF_SUGGESTED_WORKS || !CF_SUGGESTED_WORKS.length) {
                worksEl.innerHTML = '<p class="text-xs text-gray-300 text-center py-2">কোনো সাজেশন নেই।</p>';
            } else {
                worksEl.innerHTML = CF_SUGGESTED_WORKS.map(function (w) {
                    var title = w.work_name || w.work_sys_id;
                    return '<button type="button" onclick=\'cfSuggestedWorkClicked(' + JSON.stringify(w.work_sys_id) + ',' + JSON.stringify({ sys_id: w.client_sys_id, name: w.client_name }) + ')\' ' +
                           'class="w-full text-left px-2.5 py-2 rounded-lg border border-gray-100 hover:border-emerald-300 hover:bg-emerald-50 text-sm text-gray-700 transition truncate">' + cfx(title) + '</button>';
                }).join('');
            }
        }
    }

    // Suggested Client clicked — opens the Save modal with that client
    // pre-selected (skips the search step).
    function cfSuggestedClientClicked(c) {
        cfOpenSaveModal();
        cfPickClientDirect(c);
    }

    // Suggested Work clicked — attaches this Confirmed Ticket directly to
    // that work (and its client), skipping the modal's work-choice step
    // entirely, same as booking-air-ticket.php's own atAbSuggestedWorkClicked.
    function cfSuggestedWorkClicked(workSysId, clientInfo) {
        cfOpenSaveModal();
        cfPickClientDirect({ sys_id: clientInfo.sys_id || '', name: clientInfo.name || '' });
        CF_SELECTED_WORK = workSysId;
        document.getElementById('cfStepWorkChoice').classList.remove('hidden');
        cfChooseExisting();
        // cfChooseExisting() clears CF_SELECTED_WORK and (re)loads the
        // list — restore the pick once that list is in so it's shown as
        // selected, same approach atAbSuggestedWorkClicked relies on.
        setTimeout(function () {
            CF_SELECTED_WORK = workSysId;
            document.querySelectorAll('.cf-work-row').forEach(function (elx) {
                elx.classList.toggle('border-emerald-400', elx.dataset.sysId === workSysId);
                elx.classList.toggle('bg-emerald-50', elx.dataset.sysId === workSysId);
            });
            cfUpdateConfirmBtn();
        }, 300);
    }

    function cfRenderSegmentsEmpty() {
        const empty = document.getElementById('cfSegmentsEmpty');
        empty.classList.toggle('hidden', document.getElementById('cfSegmentsBody').children.length > 0);
    }
    function cfAddSegmentRow() {
        const id = 'cfSeg' + (CF_SEG_SEQ++);
        const tr = document.createElement('tr');
        tr.id = id;
        tr.innerHTML =
            '<td class="pr-2 py-1"><input class="cf-seg-tag w-14 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="O/I"></td>' +
            '<td class="pr-2 py-1"><input class="cf-seg-flight w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="BG147"></td>' +
            '<td class="pr-2 py-1"><input class="cf-seg-date w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="21AUG"></td>' +
            '<td class="pr-2 py-1"><input class="cf-seg-route w-24 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="DAC-DXB"></td>' +
            '<td class="pr-2 py-1"><input class="cf-seg-dep w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="1200"></td>' +
            '<td class="pr-2 py-1"><input class="cf-seg-arr w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="1600"></td>' +
            '<td><button type="button" onclick="document.getElementById(\'' + id + '\').remove();cfRenderSegmentsEmpty();cfRenderClientPreview();" class="text-red-300 hover:text-red-500"><i class="fas fa-times"></i></button></td>';
        document.getElementById('cfSegmentsBody').appendChild(tr);
        cfRenderSegmentsEmpty();
    }
    function cfReadSegments() {
        return Array.from(document.getElementById('cfSegmentsBody').children).map(function (tr) {
            return {
                tag: tr.querySelector('.cf-seg-tag').value,
                flight: tr.querySelector('.cf-seg-flight').value,
                date: tr.querySelector('.cf-seg-date').value,
                route: tr.querySelector('.cf-seg-route').value,
                departure: tr.querySelector('.cf-seg-dep').value,
                arrival: tr.querySelector('.cf-seg-arr').value,
            };
        });
    }

    // Full 10-column fare row — exact structural copy of
    // booking-air-ticket.php's atAbAddFareRow (own ids/classes,
    // independent code), per binding decision.
    function cfAddFareRow(f) {
        f = f || {};
        const id = 'cfFare' + (CF_FARE_SEQ++);
        const tr = document.createElement('tr');
        tr.id = id;
        tr.innerHTML = `
            <td class="pr-2 py-1"><select class="cf-fare-type w-full px-1.5 py-1 border border-gray-200 rounded text-xs">
                <option value="ADT"${(f.type||'ADT')==='ADT'?' selected':''}>ADT</option>
                <option value="CHD"${f.type==='CHD'?' selected':''}>CHD</option>
                <option value="INF"${f.type==='INF'?' selected':''}>INF</option>
            </select></td>
            <td class="pr-2 py-1"><input type="number" min="0" class="cf-fare-pax w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.pax ?? 1}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="cf-fare-base w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.base_fare ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="cf-fare-taxes w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.taxes ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="cf-fare-gross w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.gross_fare ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" readonly class="cf-fare-comm w-20 px-1.5 py-1 border border-gray-200 rounded text-xs bg-gray-50 text-gray-500" value="${f.commission_a ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" readonly class="cf-fare-govt w-20 px-1.5 py-1 border border-gray-200 rounded text-xs bg-gray-50 text-gray-500" value="${f.govt_tax_b ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="cf-fare-iata w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.iata_charge ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="cf-fare-net w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.net_fare ?? 0}"></td>
            <td class="pr-2 py-1 whitespace-nowrap text-gray-600 cf-fare-total-net">0</td>
            <td class="pr-2 py-1"><input type="number" step="any" class="cf-fare-payable w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.payable ?? 0}"></td>
            <td class="pr-2 py-1 whitespace-nowrap text-gray-700 font-semibold cf-fare-total-payable">BDT 0/-</td>
            <td class="py-1"><button type="button" onclick="document.getElementById('${id}').remove(); cfCalculateFares(); cfRenderClientPreview();" class="text-red-300 hover:text-red-500"><i class="fas fa-times text-xs"></i></button></td>
        `;
        document.getElementById('cfFaresBody').appendChild(tr);
    }
    function cfReadFares() {
        return Array.from(document.querySelectorAll('#cfFaresBody tr')).map(function (tr) {
            const v   = function (cls) { return +(tr.querySelector('.' + cls)?.value || 0); };
            const pax = v('cf-fare-pax') || 1;
            const net_fare = v('cf-fare-net');
            const payable  = v('cf-fare-payable');
            return {
                type: tr.querySelector('.cf-fare-type')?.value || 'ADT',
                pax: pax, base_fare: v('cf-fare-base'), taxes: v('cf-fare-taxes'),
                gross_fare: v('cf-fare-gross'),
                commission_a: v('cf-fare-comm'), govt_tax_b: v('cf-fare-govt'), iata_charge: v('cf-fare-iata'),
                net_fare: net_fare, payable: payable,
                total_net: net_fare * pax, total_payable: payable * pax,
            };
        });
    }

    // Group 2 — Domestic ticket flag, exact copy of booking-air-ticket.php's
    // own atAbToggleDomestic() logic: independent of Type (GDS/SOTO),
    // combinable with either. When checked: (1) Passport No column in the
    // Passengers table is hidden, (2) Currency is locked to BDT.
    function cfToggleDomestic() {
        const cb = document.getElementById('cfDomestic');
        const passportHead = document.getElementById('cfPassportColHead');
        const currencyEl = document.getElementById('cfCurrency');
        if (!cb) return;
        const isDomestic = cb.checked;

        if (passportHead) passportHead.style.display = isDomestic ? 'none' : '';
        document.querySelectorAll('.cf-passport-col').forEach(function (td) {
            td.style.display = isDomestic ? 'none' : '';
        });

        if (currencyEl) {
            if (isDomestic) {
                currencyEl.value = 'BDT';
                currencyEl.disabled = true;
            } else {
                currencyEl.disabled = false;
            }
        }

        // Domestic forces the same Markup-only mode as SOTO — re-evaluate
        // Commission/Govt/Markup visibility now that the flag changed.
        if (typeof cfToggleCommMarkup === 'function') cfToggleCommMarkup();
    }

    // Task #76 + Group 2 (SOTO/Domestic) — Commission%/Govt Tax% vs
    // Markup% are mutually exclusive, exact copy of booking-air-ticket.php's
    // own atAbToggleCommMarkup() logic: SOTO or Domestic forces Markup-only
    // (Commission/Govt hidden+disabled+zeroed, Markup stays usable);
    // GDS + not Domestic uses the normal typed-first toggle.
    function cfToggleCommMarkup() {
        const typeEl = document.getElementById('cfType');
        const domesticEl = document.getElementById('cfDomestic');
        const commGroup   = document.getElementById('cfCommGovtGroup');
        const markupGroup = document.getElementById('cfMarkupGroup');
        if (!commGroup || !markupGroup) return;

        const isSoto     = typeEl && typeEl.value !== 'gds';
        const isDomestic = !!(domesticEl && domesticEl.checked);

        if (isSoto || isDomestic) {
            // Markup-only mode: Commission/Govt hidden+disabled+zeroed,
            // Markup stays visible/enabled (whatever was already typed
            // into it is kept).
            commGroup.style.display = 'none';
            markupGroup.style.display = '';
            document.getElementById('cfCommission').value = 0;
            document.getElementById('cfGovt').value = 0;
            document.getElementById('cfCommission').disabled = true;
            document.getElementById('cfGovt').disabled = true;
            document.getElementById('cfMarkup').disabled = false;
            if (typeof cfCalculateFares === 'function') cfCalculateFares();
            return;
        }

        const commissionTyped = +(document.getElementById('cfCommission').value || 0);
        const govtTyped       = +(document.getElementById('cfGovt').value || 0);
        const markupTyped     = +(document.getElementById('cfMarkup').value || 0);

        const commGroupActive   = commissionTyped !== 0 || govtTyped !== 0;
        const markupGroupActive = markupTyped !== 0;

        if (markupGroupActive && !commGroupActive) {
            commGroup.style.display = 'none';
            markupGroup.style.display = '';
            document.getElementById('cfCommission').disabled = true;
            document.getElementById('cfGovt').disabled = true;
            document.getElementById('cfMarkup').disabled = false;
        } else if (commGroupActive && !markupGroupActive) {
            commGroup.style.display = '';
            markupGroup.style.display = 'none';
            document.getElementById('cfCommission').disabled = false;
            document.getElementById('cfGovt').disabled = false;
            document.getElementById('cfMarkup').disabled = true;
        } else {
            commGroup.style.display = '';
            markupGroup.style.display = '';
            document.getElementById('cfCommission').disabled = false;
            document.getElementById('cfGovt').disabled = false;
            document.getElementById('cfMarkup').disabled = false;
        }
    }

    // ── Fare calculation — exact copy of booking-air-ticket.php's own
    //    atAbCalculateFares() formula (Commission %/Govt Tax %/Markup % ->
    //    per-pax A(Comm)/B(Govt)/Net/Payable -> Total Net/Total Payable via
    //    Pax), independent code, per binding decision #2. -->
    function cfCalculateFares() {
        const commissionRate = (+(document.getElementById('cfCommission').value || 0)) / 100;
        const govtTaxRate    = (+(document.getElementById('cfGovt').value || 0)) / 100;
        const markupRate     = (+(document.getElementById('cfMarkup').value || 0)) / 100;

        document.querySelectorAll('#cfFaresBody tr').forEach(function (tr) {
            const base  = +(tr.querySelector('.cf-fare-base')?.value || 0);
            const gross = +(tr.querySelector('.cf-fare-gross')?.value || 0);
            const pax   = +(tr.querySelector('.cf-fare-pax')?.value || 1);
            const iata  = +(tr.querySelector('.cf-fare-iata')?.value || 0);

            // Confirm Air Ticket is an ALREADY-ISSUED ticket's real fare, so
            // Commission/Govt-Tax/IATA and Markup are two MUTUALLY EXCLUSIVE
            // modes, never combined (per explicit clarification), plus a
            // third mode for the untouched/fresh-extraction state:
            //   Mode A — user has typed a non-zero Commission%/Govt%/IATA
            //     (agency's own margin breakdown on a ticket already fully
            //     priced): Payable stays pinned to the document's real Gross
            //     fare always; Net is a back-calculated/internal figure using
            //     the TYPED rates: Net = Gross - Commission + GovtTax + IATA.
            //     Markup is NOT used in this mode.
            //   Mode B — no Commission/Govt/IATA typed at all (all 0), but a
            //     non-zero Markup% IS typed (a simple top-up over the real
            //     fare, no margin breakdown): Net = Gross;
            //     Payable = Net + Markup = Gross + Markup. Commission/Govt/
            //     IATA are NOT used in this mode.
            //   Mode C — everything left at 0 (fresh extraction, nothing
            //     typed yet): same back-calculation shape as Mode A, but
            //     using FIXED STANDARD rates (Commission 7%, Govt Tax 0.3%)
            //     regardless of what the input boxes show — Payable still
            //     stays pinned to Gross. The input boxes are left at 0 so the
            //     user can see/override the real document's own breakdown,
            //     but Net is never literally shown as equal to Gross.
            const commissionTyped = +(document.getElementById('cfCommission').value || 0);
            const govtTaxTyped    = +(document.getElementById('cfGovt').value || 0);
            const iataTyped       = iata;
            const isUntouched     = commissionTyped === 0 && govtTaxTyped === 0 && iataTyped === 0;

            const effCommissionRate = isUntouched ? 0.07  : commissionRate;
            const effGovtTaxRate    = isUntouched ? 0.003 : govtTaxRate;

            const commissionAmt = Math.round(base * effCommissionRate);
            const govtTaxAmt    = Math.round(gross * effGovtTaxRate);
            const markupAmt     = Math.round(gross * markupRate);

            let netFare, payable;
            if (isUntouched) {
                // Mode C — fixed 7%/0.3% back-calculation, Payable = Gross.
                netFare = Math.max(0, Math.round(gross - commissionAmt + govtTaxAmt + iata));
                payable = Math.max(0, Math.round(gross));
            } else if (commissionTyped !== 0 || govtTaxTyped !== 0 || iataTyped !== 0) {
                // Mode A — typed Commission/Govt/IATA, Payable = Gross.
                netFare = Math.max(0, Math.round(gross - commissionAmt + govtTaxAmt + iata));
                payable = Math.max(0, Math.round(gross));
            } else {
                // Mode B — only Markup typed, Net = Gross, Payable = Net+Markup.
                netFare = Math.max(0, Math.round(gross));
                payable = Math.max(0, netFare + markupAmt);
            }
            const totalNet     = netFare * pax;
            const totalPayable = payable * pax;

            const commEl       = tr.querySelector('.cf-fare-comm');
            const govtEl       = tr.querySelector('.cf-fare-govt');
            const netEl        = tr.querySelector('.cf-fare-net');
            const totalNetEl   = tr.querySelector('.cf-fare-total-net');
            const payEl        = tr.querySelector('.cf-fare-payable');
            const totalPayEl   = tr.querySelector('.cf-fare-total-payable');
            if (commEl)     commEl.value   = commissionAmt;
            if (govtEl)     govtEl.value   = govtTaxAmt;
            if (netEl)      netEl.value    = netFare;
            if (totalNetEl) totalNetEl.textContent = totalNet.toLocaleString('en-US');
            if (payEl)      payEl.value    = payable;
            if (totalPayEl) totalPayEl.textContent = 'BDT ' + totalPayable.toLocaleString('en-US') + '/-';
        });
    }
    document.addEventListener('input', function (e) {
        if (e.target && e.target.closest && e.target.closest('#cfAddPane') && !document.getElementById('cfAddPane').classList.contains('hidden')) {
            cfCalculateFares();
            // Task #77 — same global catch-all hook as cfCalculateFares()
            // above: any keystroke anywhere in the form (PNR/airline/
            // segments/fares/passengers) refreshes the Client Copy Preview
            // text too, same as booking-air-ticket.php's own wiring.
            cfRenderClientPreview();
        }
    });

    // Task #77 — Client Copy Preview, exact structural copy of
    // booking-air-ticket.php's atAbBuildClientPreviewText()/
    // atAbRenderClientPreview()/atAbCopyClientPreview() (own ids/
    // field-reader calls — cfReadSegments()/cfReadFares()/cfReadPassengers()
    // — independent code), per binding decision. CF_FARE_TYPE_LABEL is a
    // separate constant from booking's AB_FARE_TYPE_LABEL on purpose (two
    // independent files, per the established pattern in this codebase).
    const CF_FARE_TYPE_LABEL = { ADT: 'Adult', CHD: 'Child', INF: 'Infant' };

    function cfBuildClientPreviewText() {
        const segments = cfReadSegments();
        const fares    = cfReadFares();
        const passengers = cfReadPassengers();
        const pnr     = (document.getElementById('cfPnr').value || '').trim();
        const airline = (document.getElementById('cfAirline').value || '').trim();

        if (!segments.length && !passengers.length && !fares.length) return '';

        const lines = [];

        const uniqRoutes = [];
        segments.forEach(function (s) { if (s.route && uniqRoutes.indexOf(s.route) === -1) uniqRoutes.push(s.route); });
        const hasReturn = segments.some(function (s) { return s.tag === 'I'; }) && segments.some(function (s) { return s.tag === 'O'; });
        lines.push('*' + (hasReturn ? 'Round Trip Ticket' : 'One Way Ticket') + '*');
        if (uniqRoutes.length) {
            const firstLeg = uniqRoutes[0].split('-');
            const lastLeg  = uniqRoutes[uniqRoutes.length - 1].split('-');
            const from = (firstLeg[0] || '').trim();
            const to   = (lastLeg[1] || lastLeg[0] || '').trim();
            lines.push('Route: ' + from + ' -> ' + to);
        }
        lines.push((passengers.length || 1) + ' Passenger' + ((passengers.length > 1) ? 's' : ''));
        lines.push('');

        if (passengers.length) {
            lines.push('*Passenger Details:*');
            passengers.forEach(function (p, i) {
                const nameParts = (p.name || '').trim().split(/\s+/);
                lines.push((i + 1) + ' | ' + nameParts.join(' | ') + (p.ticket_number ? ' | ' + p.ticket_number : ''));
            });
            lines.push('');
        }

        if (segments.length) {
            lines.push('*Flight Info:*');
            segments.forEach(function (s) {
                lines.push('*' + (s.tag === 'I' ? 'Return' : 'Depart') + (airline ? ' | ' + airline : '') + '*');
                lines.push('*' + (s.date || '') + '* | ' + (s.flight || ''));
                const route = (s.route || '').split('-');
                const from = (route[0] || '').trim();
                const to   = (route[1] || '').trim();
                lines.push(from + ' ' + (s.departure || '') + ' - ' + to + ' ' + (s.arrival || ''));
            });
            lines.push('');
        }

        if (fares.length) {
            lines.push('*Price:*');
            let totalPayable = 0;
            fares.forEach(function (f) {
                const label = CF_FARE_TYPE_LABEL[f.type] || f.type;
                if (f.gross_fare) lines.push('- ' + label + ': Gross BDT ' + Number(f.gross_fare).toLocaleString('en-US') + ' per person');
                if (f.payable) lines.push('*Payable: BDT ' + Number(f.payable).toLocaleString('en-US') + '/- per person.*');
                totalPayable += (f.payable || 0) * (f.pax || 1);
            });
            if (totalPayable) lines.push('*Total payable: ' + Number(totalPayable).toLocaleString('en-US') + '/-*');
        }

        if (pnr) lines.push('', 'PNR: ' + pnr);

        return lines.join('\n');
    }

    function cfRenderClientPreview() {
        const box   = document.getElementById('cfClientPreviewBox');
        const empty = document.getElementById('cfClientPreviewEmpty');
        if (!box || !empty) return;
        const text = cfBuildClientPreviewText();
        if (!text) {
            box.classList.add('hidden');
            empty.style.display = '';
            return;
        }
        box.textContent = text;
        box.classList.remove('hidden');
        empty.style.display = 'none';
    }

    function cfCopyClientPreview() {
        const box = document.getElementById('cfClientPreviewBox');
        const text = box ? box.textContent : '';
        if (!text) return;
        navigator.clipboard.writeText(text).then(function () {
            const btn = document.querySelector('[onclick="cfCopyClientPreview()"]');
            if (btn) {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check mr-1"></i>Copied';
                setTimeout(function () { btn.innerHTML = orig; }, 1500);
            }
        });
    }

    function cfRenderPaxEmpty() {
        const empty = document.getElementById('cfPaxEmpty');
        empty.classList.toggle('hidden', document.getElementById('cfPaxBody').children.length > 0);
    }
    // name/passport_no/ticket_number/seat — passport_no added per the
    // binding requirement (extracted passports are valuable even with no
    // Traveler-linking step; seat stays optional since "seat isn't always
    // given"). Accepts a prefill object so cfFillExtracted() can seed rows.
    function cfAddPaxRow(prefill) {
        prefill = prefill || {};
        const id = 'cfPax' + (CF_PAX_SEQ++);
        const tr = document.createElement('tr');
        tr.id = id;
        tr.innerHTML =
            '<td class="pr-2 py-1"><input class="cf-pax-name w-40 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="Full name" value="' + cfx(prefill.name || '') + '"></td>' +
            '<td class="pr-2 py-1 cf-passport-col"><input class="cf-pax-passport w-28 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="AB1234567" value="' + cfx(prefill.passport_no || '') + '"></td>' +
            '<td class="pr-2 py-1"><input class="cf-pax-ticket w-32 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="123-4567890" value="' + cfx(prefill.ticket_number || '') + '"></td>' +
            '<td class="pr-2 py-1"><input class="cf-pax-seat w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="12A (optional)" value="' + cfx(prefill.seat || '') + '"></td>' +
            '<td class="pr-2 py-1 cf-pax-link-cell"><span class="text-gray-300 text-[11px]">চেক করা হয়নি</span></td>' +
            '<td><button type="button" onclick="document.getElementById(\'' + id + '\').remove();delete CF_PAX_LINK[\'' + id + '\'];cfRenderPaxEmpty();cfRenderClientPreview();" class="text-red-300 hover:text-red-500"><i class="fas fa-times"></i></button></td>';
        document.getElementById('cfPaxBody').appendChild(tr);
        cfRenderPaxEmpty();
    }

    // ── Traveler pool link (task #73 — reuses booking-air-ticket.php's
    // match_booking_travelers_pool action, which is already generic: no
    // work_sys_id needed, just name/passport_no in, match/no-match out).
    // Unlike booking-air-ticket.php's AB_PASSENGERS (a server-driven,
    // read-only-except-ticket list), confirm-air-ticket.php's Passengers
    // rows stay fully freeform/editable text inputs — CF_PAX_LINK only
    // tracks the link STATUS per row (keyed by row id) alongside them,
    // it never replaces or regenerates the rows themselves.
    async function cfCheckTravelers() {
        const rows = Array.from(document.getElementById('cfPaxBody').children);
        const passengers = rows.map(function (tr) {
            return { name: tr.querySelector('.cf-pax-name').value.trim(), passport_no: tr.querySelector('.cf-pax-passport').value.trim() };
        });
        if (!passengers.some(function (p) { return p.name; })) { alert('আগে প্যাসেঞ্জারের নাম দিন।'); return; }
        try {
            const res  = await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'match_booking_travelers_pool', passengers: passengers }),
            });
            const json = await res.json();
            if (json.status !== 'success' || !Array.isArray(json.results)) { alert(json.message || 'চেক করা যায়নি।'); return; }
            rows.forEach(function (tr, i) {
                const r = json.results[i];
                if (!r) return;
                CF_PAX_LINK[tr.id] = { checked: true, exists: !!r.exists, traveler_sys_id: r.traveler_sys_id || null, traveler_name: r.traveler_name || null };
            });
            cfRenderPaxLinkCells();
        } catch (e) {
            console.error(e);
            alert('নেটওয়ার্ক এরর — চেক করা যায়নি।');
        }
    }

    function cfRenderPaxLinkCells() {
        Array.from(document.getElementById('cfPaxBody').children).forEach(function (tr) {
            const cell = tr.querySelector('.cf-pax-link-cell');
            if (!cell) return;
            const link = CF_PAX_LINK[tr.id];
            if (!link || !link.checked) { cell.innerHTML = '<span class="text-gray-300 text-[11px]">চেক করা হয়নি</span>'; return; }
            cell.innerHTML = link.exists
                ? '<span class="inline-flex items-center gap-1 text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded text-[11px] font-semibold"><i class="fas fa-check"></i>' + cfx(link.traveler_name || '') + '</span>'
                : '<span class="inline-flex items-center gap-1 text-amber-600 bg-amber-50 px-2 py-0.5 rounded text-[11px] font-semibold"><i class="fas fa-triangle-exclamation"></i>নতুন ট্রাভেলার</span>' +
                  '<button type="button" onclick="window.open(\'create-traveler.php\', \'_blank\')" class="block mt-0.5 text-[11px] text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-user-plus mr-1"></i>Create Traveler</button>';
        });
    }

    function cfReadPassengers() {
        return Array.from(document.getElementById('cfPaxBody').children).map(function (tr) {
            const link = CF_PAX_LINK[tr.id] || {};
            return {
                name: tr.querySelector('.cf-pax-name').value.trim(),
                passport_no: tr.querySelector('.cf-pax-passport').value.trim(),
                ticket_number: tr.querySelector('.cf-pax-ticket').value.trim(),
                seat: tr.querySelector('.cf-pax-seat').value.trim(),
                traveler_sys_id: link.traveler_sys_id || null,
                traveler_name: link.traveler_name || null,
            };
        }).filter(function (p) { return p.name; });
    }

    // ── STEP 1 — Upload & extract ────────────────────────────────
    // Calls the NEW 'preview_extract_confirmed_ticket_file' action (see
    // /tmp/confirmed_ticket_action_addendum.php — not yet wired into
    // endpoints.php). Mirrors booking-air-ticket.php's atAbFileChosen /
    // preview_extract_booking_file call shape exactly (same multipart
    // fields: action + file), but reuses _bookingCopyPrompt()'s full
    // schema server-side (segments/fares/passengers incl. passport_no)
    // since that's exactly the Quotation+Booking+Confirmation field set
    // this flow needs to split across three records — independent code,
    // same extraction prompt.
    let CF_PENDING_FILE = null; // { temp_token, name, mime_type, previewUrl }

    function cfClearFile() {
        CF_PENDING_FILE = null;
        const input = document.getElementById('cfFileInput');
        if (input) input.value = '';
        const fileBox = document.getElementById('cfUploadedFile');
        if (fileBox) fileBox.classList.add('hidden');
        const imgEl = document.getElementById('cfUploadedFilePreviewImg');
        if (imgEl) imgEl.classList.add('hidden');
    }

    async function cfFileChosen(file) {
        if (!file) return;
        const statusEl = document.getElementById('cfUploadStatus');
        const errEl = document.getElementById('cfUploadError');
        errEl.classList.add('hidden');
        statusEl.classList.remove('hidden');
        document.getElementById('cfUploadedFile').classList.add('hidden');
        try {
            const fd = new FormData();
            fd.append('action', 'preview_extract_confirmed_ticket_file');
            fd.append('file', file);
            const res  = await fetch(CF_AIR_API, { method: 'POST', credentials: 'include', body: fd });
            const json = await res.json();
            statusEl.classList.add('hidden');
            if (json.status !== 'success') { errEl.textContent = json.message || 'আপলোড/এক্সট্র্যাক্ট করা যায়নি।'; errEl.classList.remove('hidden'); return; }

            CF_PENDING_FILE = {
                temp_token: json.temp_token, name: json.file_name, mime_type: json.mime_type,
                previewUrl: URL.createObjectURL(file),
            };
            document.getElementById('cfUploadedFileName').textContent = json.file_name || file.name;
            document.getElementById('cfUploadedFile').classList.remove('hidden');
            const linkEl = document.getElementById('cfUploadedFilePreviewLink');
            const imgEl  = document.getElementById('cfUploadedFilePreviewImg');
            if (linkEl) linkEl.href = CF_PENDING_FILE.previewUrl;
            if (imgEl) {
                if ((json.mime_type || file.type || '').indexOf('image/') === 0) {
                    imgEl.classList.remove('hidden');
                    const img = imgEl.querySelector('img');
                    if (img) img.src = CF_PENDING_FILE.previewUrl;
                } else {
                    imgEl.classList.add('hidden');
                }
            }

            cfFillExtracted(json.extracted_data || {});
        } catch (e) {
            console.error(e);
            statusEl.classList.add('hidden');
            errEl.textContent = 'নেটওয়ার্ক এরর — আপলোড করা যায়নি।';
            errEl.classList.remove('hidden');
        }
    }

    // Fills the STEP 2 review fields from the extracted data — same shape
    // _bookingCopyPrompt() returns (pnr/airline/cabin/segments/fares/
    // passengers with passport_no), independent of atAbFillExtracted()
    // but following the same "set if present" pattern.
    function cfFillExtracted(d) {
        const set = function (id, v) { const el = document.getElementById(id); if (el && v !== undefined && v !== null && v !== '') el.value = v; };
        set('cfPnr', d.pnr);
        set('cfAirline', d.airline);
        set('cfCabin', d.cabin);
        set('cfDepTerm', d.departure_terminal);
        set('cfArrTerm', d.arrival_terminal);

        document.getElementById('cfSegmentsBody').innerHTML = '';
        CF_SEG_SEQ = 0;
        if (Array.isArray(d.segments) && d.segments.length) d.segments.forEach(cfAddSegmentRowFromExtract);
        cfRenderSegmentsEmpty();

        document.getElementById('cfFaresBody').innerHTML = '';
        CF_FARE_SEQ = 0;
        if (Array.isArray(d.fares) && d.fares.length) {
            d.fares.forEach(function (f) {
                cfAddFareRow({
                    type: f.type || 'ADT',
                    pax: f.pax || 1,
                    base_fare: f.base_fare || f.gross_fare || 0,
                    taxes: f.taxes || 0,
                    gross_fare: f.gross_fare || 0,
                    iata_charge: f.iata_charge || 0,
                    net_fare: f.net_fare || f.gross_fare || 0,
                    payable: f.payable || f.gross_fare || 0,
                });
            });
        }
        cfCalculateFares();

        document.getElementById('cfPaxBody').innerHTML = '';
        CF_PAX_SEQ = 0;
        CF_PAX_LINK = {};
        if (Array.isArray(d.passengers) && d.passengers.length) {
            d.passengers.forEach(function (p) {
                cfAddPaxRow({
                    name: p.name || [p.given_name, p.surname].filter(Boolean).join(' ') || '',
                    passport_no: p.passport_no || '',
                    // _confirmedTicketCopyPrompt() (the ISSUED-ticket prompt
                    // preview_extract_confirmed_ticket_file uses — distinct
                    // from the pre-ticketing _bookingCopyPrompt()) DOES ask
                    // for per-passenger ticket_number/seat, so these come
                    // through pre-filled here; still editable before Save.
                    ticket_number: p.ticket_number || '',
                    seat: p.seat || '',
                });
            });
            cfCheckTravelers(); // auto-verify against the traveler pool, same as booking-air-ticket.php does post-extraction
        }
        cfRenderPaxEmpty();
        cfRenderClientPreview();
    }

    // Segment row with pre-filled values, reusing cfAddSegmentRow's markup
    // by adding the row then setting values (keeps one row-building path).
    function cfAddSegmentRowFromExtract(s) {
        cfAddSegmentRow();
        const tr = document.getElementById('cfSegmentsBody').lastElementChild;
        if (!tr) return;
        tr.querySelector('.cf-seg-tag').value = s.tag || '';
        tr.querySelector('.cf-seg-flight').value = s.flight || '';
        tr.querySelector('.cf-seg-date').value = s.date || '';
        tr.querySelector('.cf-seg-route').value = s.route || '';
        tr.querySelector('.cf-seg-dep').value = s.departure || '';
        tr.querySelector('.cf-seg-arr').value = s.arrival || '';
    }

    // ── Save-time modal (Client → Existing/New Work) — exact structural
    //    copy of booking-air-ticket.php's atAbOpenSaveModal/
    //    atAbCloseSaveModal/atAbResetModalState/atAbUpdateConfirmBtn/
    //    atAbFilterClients/atAbPickClient/atAbClearClient/
    //    atAbChooseExisting/atAbChooseNew/atAbFetchTitleSuggestions/
    //    atAbLoadExistingWorks/atAbPickExistingWork (own ids/state,
    //    independent code), per binding decision #1: a real popup overlay,
    //    not an inline box. ───────────────────────────────────────────
    let CF_SELECTED_WORK   = null; // existing-work sys_id, or null when "New Work" chosen
    let CF_ALL_WORKS_PICKER = null; // cache for the Existing-Work picker inside the modal

    function cfOpenSaveModal() {
        cfResetModalState();
        document.getElementById('cfSaveModalOverlay').classList.remove('hidden');
    }
    function cfCloseSaveModal() {
        document.getElementById('cfSaveModalOverlay').classList.add('hidden');
    }
    function cfResetModalState() {
        CF_SELECTED_CLIENT = null;
        CF_SELECTED_WORK   = null;
        document.getElementById('cfModalClientSearch').value = '';
        document.getElementById('cfModalClientSearch').disabled = false;
        document.getElementById('cfClientDropdown').classList.add('hidden');
        document.getElementById('cfSelectedClient').classList.add('hidden');
        document.getElementById('cfStepWorkChoice').classList.add('hidden');
        document.getElementById('cfExistingWorkBox').classList.add('hidden');
        document.getElementById('cfNewWorkBox').classList.add('hidden');
        document.getElementById('cfChooseExistingBtn').classList.remove('bg-emerald-50', 'border-emerald-300', 'text-emerald-700');
        document.getElementById('cfChooseNewBtn').classList.remove('bg-emerald-50', 'border-emerald-300', 'text-emerald-700');
        document.getElementById('cfWorkTitle').value = '';
        cfUpdateConfirmBtn();
    }
    function cfUpdateConfirmBtn() {
        const ready = !!CF_SELECTED_CLIENT && (
            !!CF_SELECTED_WORK ||
            (document.getElementById('cfNewWorkBox').classList.contains('hidden') === false &&
             (document.getElementById('cfWorkTitle').value || '').trim() !== '')
        );
        document.getElementById('cfConfirmBtn').disabled = !ready;
    }

    async function cfLoadClientsIfNeeded() {
        if (CF_ALL_CLIENTS) return;
        try {
            const res  = await fetch(CF_CLIENTS_API, { credentials: 'include' });
            const json = await res.json();
            CF_ALL_CLIENTS = json.clients || json.data || [];
        } catch (e) { console.error(e); CF_ALL_CLIENTS = []; }
    }
    async function cfFilterClients() {
        await cfLoadClientsIfNeeded();
        const q = (document.getElementById('cfModalClientSearch').value || '').trim().toLowerCase();
        const dd = document.getElementById('cfClientDropdown');
        if (!q) { dd.classList.add('hidden'); dd.innerHTML = ''; return; }
        const matches = (CF_ALL_CLIENTS || []).filter(function (c) {
            return (c.name || c.client_name || '').toLowerCase().indexOf(q) !== -1;
        }).slice(0, 20);
        if (!matches.length) { dd.innerHTML = '<div class="px-3 py-2 text-xs text-gray-300">No matches</div>'; dd.classList.remove('hidden'); return; }
        dd.innerHTML = matches.map(function (c, i) {
            return '<button type="button" onclick="cfPickClient(' + i + ')" data-idx="' + i + '" class="w-full text-left px-3 py-2 text-sm hover:bg-emerald-50">' + cfx(c.name || c.client_name) + '</button>';
        }).join('');
        dd.dataset.matches = JSON.stringify(matches.map(function (c) { return { sys_id: c.sys_id || c.client_sys_id, name: c.name || c.client_name }; }));
        dd.classList.remove('hidden');
    }
    function cfPickClient(idx) {
        const dd = document.getElementById('cfClientDropdown');
        const matches = JSON.parse(dd.dataset.matches || '[]');
        const c = matches[idx];
        if (!c) return;
        cfPickClientDirect(c);
    }
    // Shared by the search dropdown AND the Suggested Clients / Suggested
    // Work sidebar buttons (cfSuggestedClientClicked/cfSuggestedWorkClicked).
    function cfPickClientDirect(c) {
        CF_SELECTED_CLIENT = c;
        CF_SELECTED_WORK = null;
        document.getElementById('cfClientDropdown').classList.add('hidden');
        document.getElementById('cfModalClientSearch').disabled = true;
        document.getElementById('cfSelectedClientName').textContent = c.name;
        document.getElementById('cfSelectedClient').classList.remove('hidden');
        document.getElementById('cfStepWorkChoice').classList.remove('hidden');
        CF_ALL_WORKS_PICKER = null; // re-filter fresh for this client next time Existing is opened
        document.getElementById('cfExistingWorkBox').classList.add('hidden');
        document.getElementById('cfNewWorkBox').classList.add('hidden');
        cfUpdateConfirmBtn();
    }
    function cfClearClient() {
        cfResetModalState();
    }
    function cfOpenCreateClient() {
        window.open('create-client.php', '_blank');
    }
    async function cfRefreshClients() {
        CF_ALL_CLIENTS = null;
        await cfFilterClients();
    }
    document.addEventListener('click', function (e) {
        const dd = document.getElementById('cfClientDropdown');
        const box = document.getElementById('cfModalClientSearch');
        if (dd && box && !dd.contains(e.target) && e.target !== box) dd.classList.add('hidden');
    });

    function cfChooseExisting() {
        document.getElementById('cfChooseExistingBtn').classList.add('bg-emerald-50', 'border-emerald-300', 'text-emerald-700');
        document.getElementById('cfChooseNewBtn').classList.remove('bg-emerald-50', 'border-emerald-300', 'text-emerald-700');
        document.getElementById('cfNewWorkBox').classList.add('hidden');
        document.getElementById('cfExistingWorkBox').classList.remove('hidden');
        CF_SELECTED_WORK = null;
        cfUpdateConfirmBtn();
        cfLoadExistingWorks();
    }

    function cfChooseNew() {
        document.getElementById('cfChooseNewBtn').classList.add('bg-emerald-50', 'border-emerald-300', 'text-emerald-700');
        document.getElementById('cfChooseExistingBtn').classList.remove('bg-emerald-50', 'border-emerald-300', 'text-emerald-700');
        document.getElementById('cfExistingWorkBox').classList.add('hidden');
        document.getElementById('cfNewWorkBox').classList.remove('hidden');
        CF_SELECTED_WORK = null;
        cfUpdateConfirmBtn();
        document.getElementById('cfWorkTitle').focus();
        cfFetchTitleSuggestions();
    }

    async function cfFetchTitleSuggestions() {
        const wrap    = document.getElementById('cfTitleSuggestions');
        const loading = document.getElementById('cfTitleSuggestLoading');
        if (!wrap) return;
        wrap.classList.add('hidden');
        wrap.innerHTML = '';
        if (loading) loading.classList.remove('hidden');
        try {
            const res  = await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'suggest_work_titles',
                    client_name: CF_SELECTED_CLIENT ? CF_SELECTED_CLIENT.name : '',
                    airline: document.getElementById('cfAirline').value,
                    pnr: document.getElementById('cfPnr').value,
                    segments: cfReadSegments(),
                }),
            });
            const json = await res.json();
            if (loading) loading.classList.add('hidden');
            if (json.status !== 'success' || !Array.isArray(json.titles) || !json.titles.length) return;
            wrap.innerHTML = json.titles.map(function (t) {
                return '<button type="button" onclick=\'cfPickTitleSuggestion(' + JSON.stringify(t) + ')\' ' +
                       'class="text-xs bg-emerald-50 hover:bg-emerald-100 text-emerald-700 px-2.5 py-1 rounded-full border border-emerald-100 transition">' + cfx(t) + '</button>';
            }).join('');
            wrap.classList.remove('hidden');
        } catch (e) {
            console.error(e);
            if (loading) loading.classList.add('hidden');
        }
    }
    function cfPickTitleSuggestion(title) {
        const input = document.getElementById('cfWorkTitle');
        input.value = title;
        cfUpdateConfirmBtn();
    }

    async function cfLoadExistingWorks() {
        const statusEl = document.getElementById('cfExistingWorkStatus');
        const listEl   = document.getElementById('cfExistingWorkList');
        statusEl.textContent = 'Loading works…';
        statusEl.classList.remove('hidden');
        listEl.innerHTML = '';
        try {
            if (CF_ALL_WORKS_PICKER === null) {
                const res  = await fetch(CF_WORKS_API, { credentials: 'include' });
                const json = await res.json();
                CF_ALL_WORKS_PICKER = (json.status === 'success' && Array.isArray(json.works)) ? json.works : [];
            }
            const mine = CF_ALL_WORKS_PICKER.filter(function (w) {
                const ci  = w.client_info || {};
                const svc = Array.isArray(w.service_type) ? w.service_type : [];
                const sameClient = (ci.sys_id && CF_SELECTED_CLIENT && ci.sys_id === CF_SELECTED_CLIENT.sys_id) || (CF_SELECTED_CLIENT && ci.name === CF_SELECTED_CLIENT.name);
                return sameClient && svc.indexOf('air_ticket') !== -1;
            });
            if (!mine.length) {
                statusEl.textContent = 'এই ক্লায়েন্টের কোনো Air Ticket Work পাওয়া যায়নি — New Work বেছে নিন।';
                return;
            }
            statusEl.classList.add('hidden');
            listEl.innerHTML = mine.map(function (w) {
                var title = w.work_name || (w.instruction && w.instruction.text) || w.sys_id;
                return '<button type="button" onclick=\'cfPickExistingWork(' + JSON.stringify(w.sys_id) + ')\' ' +
                       'class="cf-work-row w-full text-left bg-gray-50 hover:bg-emerald-50 border border-gray-200 hover:border-emerald-300 rounded-lg px-3 py-2.5 transition" data-sys-id="' + cfx(w.sys_id) + '">' +
                       '<div class="text-sm font-semibold text-gray-700">' + cfx(title) + '</div>' +
                       '<div class="text-xs text-gray-400">' + cfx(w.sys_id) + '</div>' +
                       '</button>';
            }).join('');
        } catch (e) {
            console.error(e);
            statusEl.textContent = 'Network error while loading works.';
        }
    }

    function cfPickExistingWork(workSysId) {
        CF_SELECTED_WORK = workSysId;
        document.querySelectorAll('.cf-work-row').forEach(function (elx) {
            elx.classList.toggle('border-emerald-400', elx.dataset.sysId === workSysId);
            elx.classList.toggle('bg-emerald-50', elx.dataset.sysId === workSysId);
        });
        cfUpdateConfirmBtn();
    }

    document.addEventListener('input', function (e) {
        if (e.target && e.target.id === 'cfWorkTitle') cfUpdateConfirmBtn();
    });

    // ── Save: composes the EXISTING action chain instead of one new
    //    monolithic action — this is the same sequence
    //    booking-air-ticket.php's own atAbConfirmAndSave already uses for
    //    "New Work" (see CREATE_WORK_API there), extended by two more
    //    steps that already exist too (update_booking_status,
    //    add_to_confirmation, update_confirmation). No new server action
    //    was needed for any of this — save_booking already auto-creates
    //    the mirror Quotation (status 'moved_to_booking') exactly as
    //    required, so duplicating that logic in a new action would only
    //    diverge from it over time. Sequence:
    //      1. (New Work only) api/works/store.php -> work_sys_id
    //      2. action=init                          -> air_tickets row ready
    //      3. action=save_booking (status defaults to 'tentative')
    //                                               -> booking_sys_id (+ auto
    //                                                  mirror Quotation)
    //      4. action=update_booking_status, status:'confirmed'
    //                                               -> flips Booking to
    //                                                  confirmed (deliberate:
    //                                                  this flow has no
    //                                                  separate review stage)
    //      5. action=add_to_confirmation            -> conf_sys_id (seeds
    //                                                  passengers[] from any
    //                                                  linked Work travelers,
    //                                                  normally empty here)
    //      6. action=update_confirmation            -> overwrites
    //                                                  passengers[] with the
    //                                                  reviewed ticket_number
    //                                                  /seat per passenger
    //    passport_no rides on Booking.extracted_passengers[] (set via
    //    save_booking's own existing field), matching booking.js's
    //    _applyExtractedToBookingForm storage shape — there's no
    //    Traveler-linking step in this flow to put it on a real Traveler
    //    record instead. ────────────────────────────────────────────────
    async function cfConfirmAndSave() {
        const btn = document.getElementById('cfConfirmBtn');
        const errEl = document.getElementById('cfSaveError');
        errEl.classList.add('hidden');
        if (btn.disabled) return;
        btn.disabled = true;
        const origLabel = btn.textContent;
        btn.textContent = 'Saving…';

        try {
            // Same per-pax -> totals reduction as booking-air-ticket.php's
            // own atAbConfirmAndSave: gross/net use (base-equivalent) net
            // per-row * pax; total_payable uses the already-computed
            // payable*pax field cfReadFares() returns per row.
            const fares = cfReadFares();
            const grossFare     = fares.reduce(function (s, f) { return s + (f.gross_fare || 0) * (f.pax || 1); }, 0);
            const netFare       = fares.reduce(function (s, f) { return s + (f.net_fare   || 0) * (f.pax || 1); }, 0);
            const totalPayable  = fares.reduce(function (s, f) { return s + (f.total_payable || 0); }, 0);
            const passengers = cfReadPassengers();
            if (!passengers.length) throw new Error('অন্তত একজন Passenger লাগবে।');

            // ── Step 1: resolve the Work (create if New Work) ──────────
            let workSysId = CF_SELECTED_WORK;
            if (!workSysId) {
                const title = (document.getElementById('cfWorkTitle').value || '').trim();
                const wRes  = await fetch(CF_CREATE_WORK_API, {
                    method: 'POST', credentials: 'include',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        client_sys_id: CF_SELECTED_CLIENT.sys_id,
                        client_name:   CF_SELECTED_CLIENT.name,
                        services:      ['air_ticket'],
                        // work_name sent explicitly (not just under
                        // "instruction") so the Work's display title is
                        // never left to store.php's instruction-fallback
                        // alone — store.php's own code does already fall
                        // back to instruction when work_name is omitted,
                        // but sending both removes any doubt.
                        work_name:     title || (document.getElementById('cfPnr').value || 'Confirmed Ticket'),
                        instruction:   title || (document.getElementById('cfPnr').value || 'Confirmed Ticket'),
                    }),
                });
                const wJson = await wRes.json();
                if (wJson.status !== 'success' || !wJson.work_sys_id) {
                    throw new Error(wJson.message || 'Work তৈরি করা যায়নি।');
                }
                workSysId = wJson.work_sys_id;
            }

            // ── Step 2: init the air_tickets row (no-op if it already
            //    exists — same guard init itself already has) ──────────
            const initRes  = await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'init', work_sys_id: workSysId }),
            });
            const initJson = await initRes.json();
            if (initJson.status !== 'success') throw new Error(initJson.message || 'Could not initialize record.');

            // ── Step 3: save_booking — booking-level + quotation-level
            //    fields together; save_booking auto-creates the mirror
            //    Quotation (status 'moved_to_booking') when quotation_sys_id
            //    is omitted, exactly as required. extracted_passengers[]
            //    carries name+passport_no (no ticket_number/seat here — those
            //    are Confirmation-only, added in Step 6). ─────────────────
            const extractedPassengersForBooking = passengers.map(function (p) {
                return { name: p.name, passport_no: p.passport_no || '' };
            });
            const ticketNos = passengers.map(function (p) { return p.ticket_number; }).filter(Boolean);
            const saveBody = {
                action: 'save_booking',
                work_sys_id: workSysId,
                type: document.getElementById('cfType').value,
                pnr: document.getElementById('cfPnr').value,
                airline: document.getElementById('cfAirline').value,
                cabin: document.getElementById('cfCabin').value,
                departure_terminal: document.getElementById('cfDepTerm').value,
                arrival_terminal: document.getElementById('cfArrTerm').value,
                // Group 2 — Domestic ticket flag + Currency.
                currency: document.getElementById('cfCurrency').value,
                is_domestic: !!(document.getElementById('cfDomestic') || {}).checked,
                segments_json: cfReadSegments(),
                pricing_json: fares,
                gross_fare: grossFare,
                net_fare: netFare,
                total_payable: totalPayable,
                ticket_nos: ticketNos,
                extracted_passengers: extractedPassengersForBooking,
            };
            const bRes  = await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(saveBody),
            });
            const bJson = await bRes.json();
            if (bJson.status !== 'success' || !bJson.booking_sys_id) {
                throw new Error(bJson.message || 'Booking সেভ করা যায়নি।');
            }
            const bookingSysId = bJson.booking_sys_id;

            // ── Step 4: flip the auto-created Booking straight to
            //    'confirmed' — this flow has no separate review stage, so
            //    it should never sit as 'tentative'. ─────────────────────
            await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'update_booking_status', work_sys_id: workSysId, booking_sys_id: bookingSysId, status: 'confirmed' }),
            });

            // ── Step 5: add_to_confirmation — creates the Confirmation
            //    (seeds passengers[] from any linked Work travelers; empty
            //    here since this flow skips traveler-linking entirely). ──
            const cRes  = await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'add_to_confirmation', work_sys_id: workSysId, booking_sys_id: bookingSysId }),
            });
            const cJson = await cRes.json();
            if (cJson.status !== 'success' || !cJson.conf_sys_id) {
                throw new Error(cJson.message || 'Confirmation তৈরি করা যায়নি।');
            }
            const confSysId = cJson.conf_sys_id;

            // ── Step 6: update_confirmation — overwrite passengers[] with
            //    the reviewed ticket_number/seat per passenger (name kept
            //    for display; passport_no deliberately NOT duplicated here,
            //    it already lives on Booking.extracted_passengers[]).
            //    traveler_sys_id now comes from the Traveler-pool link
            //    (task #73 — cfCheckTravelers()/CF_PAX_LINK), instead of
            //    always being null as before (this flow previously had
            //    no traveler-linking step at all). ──────────────────────
            const confPassengers = passengers.map(function (p) {
                return { traveler_sys_id: p.traveler_sys_id || null, name: p.name, ticket_number: p.ticket_number || '', seat: p.seat || '' };
            });
            await fetch(CF_AIR_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'update_confirmation', work_sys_id: workSysId, conf_sys_id: confSysId,
                    ticket_nos: ticketNos, passengers: confPassengers,
                    // Task #77 — same auto-generated Client Copy Preview
                    // text shown in the box above, saved here so the
                    // rendered #ticket view's Share button can later send
                    // it alongside the PDF (endpoints.php's update_confirmation
                    // already stores this as confirmation['copy_text']).
                    copy_text: (document.getElementById('cfClientPreviewBox') || {}).textContent || '',
                }),
            });

            window.location.href = CF_SHOW_WORK_PAGE + '?id=' + encodeURIComponent(workSysId);
        } catch (e) {
            console.error(e);
            errEl.textContent = e.message || 'Save করা যায়নি।';
            errEl.classList.remove('hidden');
            btn.disabled = false;
            btn.textContent = origLabel;
        }
    }

    cfLoadList();
    </script>
    </body>
    </html>
    <?php
    exit;
}

// ═══════════════════════════════════════════════════════════════════════
// MODE B — id + token + (t|w) present: render one Confirmed Ticket.
// Server-side cURL to the EXISTING get_confirmation_public action, same
// hash_equals/error-handling pattern as booking-air-ticket.php's Mode B,
// independent variable names / independent mapping function below.
// ═══════════════════════════════════════════════════════════════════════
$cfLookupUrl = $ip_port . 'api/air-tickets/endpoints.php?action=get_confirmation_public'
             . '&id=' . urlencode($confSysId) . '&token=' . urlencode($shareToken)
             . ($pubWorkSysId ? '&w=' . urlencode($pubWorkSysId) : '&t=' . urlencode($pubTaskSysId));

$cfCh = curl_init($cfLookupUrl);
curl_setopt($cfCh, CURLOPT_RETURNTRANSFER, true);
curl_setopt($cfCh, CURLOPT_TIMEOUT, 15);
$cfResponse = curl_exec($cfCh);
$cfHttpCode = curl_getinfo($cfCh, CURLINFO_HTTP_CODE);
curl_close($cfCh);

$cfLookup = ($cfResponse !== false) ? json_decode($cfResponse, true) : null;

if ($cfHttpCode !== 200 || !$cfLookup || ($cfLookup['status'] ?? '') !== 'success' || empty($cfLookup['confirmation'])) {
    http_response_code($cfHttpCode === 403 ? 403 : 400);
    $cfMsg = $cfLookup['message'] ?? 'This link is invalid or has expired.';
    ?>
    <!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmed Ticket Not Found — TravHub</title>
    <script src="https://cdn.tailwindcss.com"></script></head>
    <body class="bg-gray-50 min-h-screen flex items-center justify-center p-6">
      <div class="text-center max-w-sm">
        <i class="fas fa-circle-exclamation text-4xl text-rose-400 mb-3"></i>
        <p class="text-gray-600"><?php echo cfEsc($cfMsg); ?></p>
        <p class="text-xs text-gray-400 mt-3">If you believe this link is incorrect, please contact us directly.</p>
      </div>
    </body></html>
    <?php
    exit;
}

$confirmation    = $cfLookup['confirmation'];
$cfBooking       = $cfLookup['booking'] ?? [];
$cfTaskSysId     = $cfLookup['task_sys_id'] ?? null;
$cfWorkSysId     = $cfLookup['work_sys_id'] ?? null;
$cfLinkedTravelers = $cfLookup['linked_travelers'] ?? [];

/**
 * ── Independent mapping: Confirmation (+ its linked Booking) → the shape
 *    the TravHubTicket.render() engine expects. Follows the SAME PATTERN
 *    as booking-air-ticket.php's mapBookingToTicketData() (booking/trip/
 *    passengers/journeys/fare/qr_text), but is its own function with its
 *    own logic, per the explicit requirement that this page stay
 *    independent code, not a copy.
 *
 *    Task #70 requirement folded in here: each passenger row shows
 *    name + ticket_number + seat, sourced from confirmation.passengers[]
 *    first (Priority 1 — the actual per-traveler data entered/extracted
 *    on the Confirmation itself), falling back to linked_travelers
 *    (Priority 2 — real Work travelers, no per-traveler ticket/seat),
 *    then to the booking's own extracted_passengers (Priority 3 — names
 *    only, from the uploaded Booking Copy), mirroring the spirit of
 *    booking-air-ticket.php's own Priority 1/2/3 chain without reusing
 *    its code.
 */
function _cfFormatBaggage($pieces, $kg): string {
    $pieces = (int)($pieces ?? 0);
    $kg     = (float)($kg ?? 0);
    $pieceStr = $pieces > 0 ? $pieces . ' ' . ($pieces === 1 ? 'Piece' : 'Pieces') : '';
    $kgStr    = $kg > 0 ? (rtrim(rtrim((string)$kg, '0'), '.') . ' KG') : '';
    if ($pieceStr !== '' && $kgStr !== '') return $pieceStr . ' (' . $kgStr . ')';
    return $pieceStr !== '' ? $pieceStr : $kgStr;
}

function mapConfirmationToTicketData(array $confirmation, array $booking, array $linkedTravelers = [], array $importantNotices = [], bool $pricingVisible = true): array {
    $pnr = $booking['pnr'] ?? '';

    $statusMap = ['pending' => 'HOLD', 'confirmed' => 'CONFIRMED', 'failed' => 'CANCELLED', 'cancelled' => 'CANCELLED'];
    $statusKey = strtolower($confirmation['status'] ?? 'pending');

    $cfTicketBooking = [
        'pnr'          => $pnr,
        'airline_ref'  => !empty($booking['airline_ref']) ? $booking['airline_ref'] : $pnr,
        'issue_date'   => $confirmation['added_at'] ?? ($booking['created_at'] ?? ''),
        // "Confirmed By" never shows a real staff name to a client — same
        // confirmed requirement as booking-air-ticket.php's "Issued By".
        'issued_by'    => 'TravHub',
        'status'       => $statusMap[$statusKey] ?? strtoupper($statusKey),
        'status_label' => 'Confirmed Ticket',
    ];

    $typeLabel = ($booking['type'] ?? 'gds') === 'soto' ? 'SOTO' : 'GDS';
    $cfTicketTrip = ['type' => $typeLabel];

    // Segments → one flat journey (same simplifying assumption as the
    // Booking renderer: this data model has no multi-journey grouping on
    // the confirmation object itself — segments live on the linked
    // Booking's own segments_json).
    $segments = is_array($booking['segments_json'] ?? null) ? $booking['segments_json'] : [];
    $cfMappedSegments = [];
    $fmtTime = function ($hhmm) {
        $hhmm = preg_replace('/\D/', '', (string)$hhmm);
        if (strlen($hhmm) !== 4) return $hhmm;
        return substr($hhmm, 0, 2) . ':' . substr($hhmm, 2, 2);
    };
    foreach ($segments as $seg) {
        $routeParts = explode('-', (string)($seg['route'] ?? ''), 2);
        $fromCode = trim($routeParts[0] ?? '');
        $toCode   = trim($routeParts[1] ?? '');
        $segDate  = $seg['date'] ?? '';

        $cfMappedSegments[] = [
            'airline'   => $booking['airline'] ?? '',
            'flight_no' => $seg['flight'] ?? '',
            'cabin'     => ($booking['cabin'] ?? '') ?: ($seg['cls'] ?? ''),
            'aircraft'  => $booking['aircraft'] ?? '',
            'from'      => ['code' => $fromCode, 'city' => $fromCode, 'terminal' => $booking['departure_terminal'] ?? '', 'time' => $fmtTime($seg['departure'] ?? ''), 'date' => $segDate],
            'to'        => ['code' => $toCode, 'city' => $toCode, 'terminal' => $booking['arrival_terminal'] ?? '', 'time' => $fmtTime($seg['arrival'] ?? ''), 'date' => $segDate],
            'duration'  => $booking['duration'] ?? '',
            'baggage'   => _cfFormatBaggage($booking['baggage_pieces'] ?? 0, $booking['baggage_kg'] ?? 0),
            'seats'     => ($booking['seat'] ?? '') ?: 'N/A',
            'meal'      => ($booking['meal'] ?? '') ?: 'No Meal',
        ];
    }
    $cfTicketJourneys = [];
    if ($cfMappedSegments) {
        $cfTicketJourneys[] = [
            'label'          => 'Itinerary',
            'date'           => $cfMappedSegments[0]['from']['date'] ?? '',
            'total_duration' => $booking['duration'] ?? '',
            'segments'       => $cfMappedSegments,
            'layovers'       => [],
        ];
    }

    // ── passengers — ticket_no/seat-aware Priority chain (task #70) ──
    $cfTicketNosJoined = !empty($confirmation['ticket_nos']) ? implode(', ', $confirmation['ticket_nos']) : '–';
    $cfTicketPassengers = [];

    // Priority 1: the Confirmation's own per-traveler passengers[] —
    // the actual ticket_number/seat data entered or extracted on THIS
    // confirmation (confirmation.js's atSaveConfPassengers/atConfExtractTickets).
    $confPax = is_array($confirmation['passengers'] ?? null) ? $confirmation['passengers'] : [];
    foreach ($confPax as $p) {
        if (empty($p['name'])) continue;
        $cfTicketPassengers[] = [
            'name'      => $p['name'],
            'type'      => 'Adult',
            'ticket_no' => !empty($p['ticket_number']) ? $p['ticket_number'] : $cfTicketNosJoined,
            'passport'  => '',
            'status'    => 'Confirmed',
        ];
    }

    // Priority 2: real linked Work travelers (no per-traveler ticket/seat
    // of their own here — reuse the confirmation's flat ticket_nos list).
    if (!$cfTicketPassengers && $linkedTravelers) {
        foreach ($linkedTravelers as $t) {
            $cfTicketPassengers[] = [
                'name'      => $t['name'] ?? '(traveler not yet linked)',
                'type'      => 'Adult',
                'ticket_no' => $cfTicketNosJoined,
                'passport'  => $t['passport_no'] ?? '',
                'status'    => 'Confirmed',
            ];
        }
    }

    // Priority 3: names extracted from the Booking Copy document itself
    // (booking.extracted_passengers) — names only, no ticket/seat.
    if (!$cfTicketPassengers && is_array($booking['extracted_passengers'] ?? null)) {
        foreach ($booking['extracted_passengers'] as $p) {
            if (empty($p['name'])) continue;
            $cfTicketPassengers[] = [
                'name'      => $p['name'],
                'type'      => 'Adult',
                'ticket_no' => $cfTicketNosJoined,
                'passport'  => $p['passport_no'] ?? '',
                'status'    => 'Confirmed',
            ];
        }
    }

    if (!$cfTicketPassengers) {
        $cfTicketPassengers[] = ['name' => '(traveler not yet linked)', 'type' => 'Adult', 'ticket_no' => $cfTicketNosJoined, 'passport' => '', 'status' => 'Confirmed'];
    }

    // ── fare — reuse the linked Booking's pricing_json, same style as
    //    the Booking renderer's breakdown, kept independent here. ────
    $currency = $booking['currency'] ?? 'BDT';
    $fareLines = [];
    $typeLabels = ['ADT' => 'Adult', 'CHD' => 'Child', 'INF' => 'Infant'];
    if (is_array($booking['pricing_json'] ?? null) && $booking['pricing_json']) {
        foreach ($booking['pricing_json'] as $fare) {
            $type = $typeLabels[$fare['type'] ?? 'ADT'] ?? ($fare['type'] ?? 'Adult');
            $pax  = max(1, (int)($fare['pax'] ?? 1));
            $amt  = (float)($fare['payable'] ?? $fare['net_fare'] ?? 0) * $pax;
            $fareLines[] = ['label' => "{$type} x {$pax}", 'amount' => $amt];
        }
    } else {
        $fareLines[] = ['label' => 'Total Payable', 'amount' => (float)($booking['total_payable'] ?? 0)];
    }
    $cfTicketFare = [
        'currency' => $currency,
        'lines'    => $fareLines,
        'total'    => (float)($booking['total_payable'] ?? 0) ?: null,
        'note'     => 'Payable amount as recorded by TravHub for this confirmed ticket.',
    ];
    if ($cfTicketFare['total'] === null) unset($cfTicketFare['total']);

    $cfTicketDataOut = [
        'booking'    => $cfTicketBooking,
        'trip'       => $cfTicketTrip,
        'passengers' => $cfTicketPassengers,
        'journeys'   => $cfTicketJourneys,
        'fare'       => $cfTicketFare,
        'notes'      => $importantNotices,
    ];

    // Pricing-summary visibility (task #75 parity) — same server-side
    // enforcement as mapBookingToTicketData(): a public viewer never
    // receives the fare data at all when hidden, not just CSS-hidden.
    if (!$pricingVisible) {
        $cfTicketDataOut['fare'] = ['currency' => $currency, 'lines' => [], 'note' => ''];
        $cfTicketDataOut['fare_hidden'] = true;
    }

    return $cfTicketDataOut;
}

// Important Notices + pricing visibility (task #75 parity) — same
// defaults/shape as booking-air-ticket.php's own DEFAULT_NOTES/
// pricing_visible, but stored on the CONFIRMATION object (not the
// Booking), since this is the Confirm Copy's own document, editable
// independently of the linked Booking's own Booking Copy.
$CF_DEFAULT_NOTES = [
    "Report at the airport at least 3 hours before departure. Check-in closes 60 minutes before departure.",
    "Carry a valid passport (minimum 6 months validity), visa, and a printed or digital copy of this e-ticket.",
    "Names on the ticket must exactly match the passport. Name changes are not permitted after issue.",
    "Flights must be used in order. A missed flight may cancel all onward and return flights.",
    "Changes and refunds are subject to airline fare rules and penalties, plus TravHub service charges.",
    "Please reconfirm flight timings 24 hours before departure; schedules may change at the airline's discretion.",
];
$cfImportantNotices = (!empty($confirmation['important_notices']) && is_array($confirmation['important_notices']))
    ? $confirmation['important_notices']
    : $CF_DEFAULT_NOTES;
$cfPricingVisible = array_key_exists('pricing_visible', $confirmation) ? (bool)$confirmation['pricing_visible'] : true;

$scheme       = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$cfSelfShareUrl = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '') . $_SERVER['REQUEST_URI'];

$cfTicketData = mapConfirmationToTicketData($confirmation, $cfBooking, $cfLinkedTravelers, $cfImportantNotices, $cfPricingVisible);
$cfTicketData['qr_text'] = $cfSelfShareUrl;
// Task #77 — Client Copy Preview text, saved on the CONFIRMATION record
// (confirmation['copy_text'], via cfConfirmAndSave()'s copy_text field /
// the controls-panel save, both task #77 frontend changes). Same pattern
// as booking-air-ticket.php's own client_copy_text key — not part of the
// renderer's TICKET_DATA shape, only used by this page's own controls
// panel (below the outer QR code).
$cfTicketData['client_copy_text'] = (string)($confirmation['copy_text'] ?? '');

$cfWorkSysIdParts = explode('-', (string)($cfWorkSysId ?? ''));
if (count($cfWorkSysIdParts) === 4) {
    $cfRefCode = $cfWorkSysIdParts[1] . '-' . $cfWorkSysIdParts[3];
} else {
    $cfRefCode = (string)($cfWorkSysId ?? '');
}
$cfTicketData['ref_code'] = trim($cfRefCode . ($confSysId ? ' · ' . $confSysId : ''));

$cfApiBase = $ip_port . 'api/air-tickets/endpoints.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Confirmed Ticket · <?php echo cfEsc($cfBooking['pnr'] ?? $confSysId); ?> — TravHub</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: { extend: { colors: {
      'th-navy': '#1a2039', 'th-green': '#50bc81', 'th-green-dark': '#2e8b57',
      'th-green-soft': '#e8f6ef', 'th-ink': '#2b3045', 'th-muted': '#7a8093',
      'th-line': '#e3e6ec', 'th-dash': '#c7ccd6', 'th-soft': '#f5f7fa',
      'th-desk': '#d9dde5', 'th-onnavy': '#c9cedb', 'th-onnavy-dim': '#aeb4c6',
      'th-hold': '#b7791f', 'th-hold-soft': '#fdf3e1', 'th-cancel': '#c53030', 'th-cancel-soft': '#fdecec',
    } } }
  };
</script>
<style>
  @page { size: A4 portrait; margin: 0; }
  @media screen { .th-page { zoom: var(--th-zoom, 1); } }
  html, body, .th-page, .th-page * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
  @media print {
    .th-noprint { display: none !important; }
    .th-page { zoom: 1; break-after: page; page-break-after: always; box-shadow: none !important; }
    .th-page:last-child { break-after: auto; page-break-after: auto; }
    .lg\:grid-cols-\[1fr_280px\] { grid-template-columns: 1fr !important; }
  }
  .bg-th-navy       { background-color: #1a2039 !important; }
  .bg-th-green      { background-color: #50bc81 !important; }
  .bg-th-green-soft { background-color: #e8f6ef !important; }
  .bg-th-desk       { background-color: #d9dde5 !important; }
  .bg-th-soft       { background-color: #f5f7fa !important; }
  .bg-th-hold-soft  { background-color: #fdf3e1 !important; }
  .bg-th-cancel-soft{ background-color: #fdecec !important; }
  .text-white       { color: #fff !important; }
  .text-th-navy     { color: #1a2039 !important; }
  .text-th-green    { color: #50bc81 !important; }
  .text-th-green-dark{ color: #2e8b57 !important; }
  .text-th-ink      { color: #2b3045 !important; }
  .text-th-muted    { color: #7a8093 !important; }
  .text-th-onnavy   { color: #c9cedb !important; }
  .text-th-onnavy-dim{ color: #aeb4c6 !important; }
  .text-th-hold     { color: #b7791f !important; }
  .text-th-cancel   { color: #c53030 !important; }
  .border-th-green  { border-color: #50bc81 !important; }
  .border-th-dash   { border-color: #c7ccd6 !important; }
  .before\:bg-th-green::before { background-color: #50bc81 !important; }
  .th-page { width: 793.7px !important; height: 1122.5px !important; overflow: hidden !important; }
  .th-page__body { overflow: hidden !important; min-height: 0 !important; flex: 1 1 auto !important; padding: 26.5px 52.9px 7.6px !important; }
  .th-head      { height: 126.6px !important; padding-left: 52.9px !important; padding-right: 52.9px !important; }
  .th-head-cont { height: 71.8px  !important; padding-left: 52.9px !important; padding-right: 52.9px !important; }
  .th-foot      { height: 77.5px  !important; padding-left: 52.9px !important; padding-right: 52.9px !important; }

  /* Same box-model fix as booking-air-ticket.php's own .ef-field — keeps
     a contenteditable span visually identical to its plain-text form. */
  .ef-field { display: inline; outline: none; min-height: 0; line-height: inherit; }
  [contenteditable] { -webkit-user-modify: read-write-plaintext-only; }
</style>
</head>
<body class="bg-th-desk print:bg-white font-sans text-th-ink">

<?php if ($isAuthenticated): ?>
<div class="th-noprint sticky top-0 z-20 bg-th-navy text-white shadow-md">
  <div class="max-w-[1200px] mx-auto px-4 py-2.5 flex flex-wrap items-center gap-3 text-[13px]">
    <a href="index.php" class="text-white/80 hover:text-white" title="Home"><i class="fas fa-home"></i></a>
    <div class="font-semibold mr-auto">Trav<span class="text-th-green">Hub</span> · Confirm Copy</div>

    <label class="flex items-center gap-2 cursor-pointer select-none">
      <span>Show pricing to client</span>
      <input type="checkbox" id="cfPricingToggle" <?php echo $cfPricingVisible ? 'checked' : ''; ?>
             class="w-4 h-4 accent-emerald-500 cursor-pointer">
    </label>

    <div class="flex items-center gap-2 ml-auto">
      <button type="button" onclick="cfShareTicket()" id="cfShareBtn" class="rounded-md bg-white/10 px-3 py-1.5 font-medium text-white hover:bg-white/20">
        <i class="fas fa-share-alt mr-1"></i>Share
      </button>
      <button type="button" onclick="cfPrintTicket()" class="rounded-md bg-white/10 px-3 py-1.5 font-medium text-white hover:bg-white/20">
        <i class="fas fa-print mr-1"></i>Print
      </button>
      <button type="button" onclick="cfSaveConfirmedEdits()" id="cfSaveChangesBtn" class="rounded-md bg-th-green px-3 py-1.5 font-medium text-white hover:brightness-105">
        <i class="fas fa-floppy-disk mr-1"></i>Save Changes
      </button>
    </div>
  </div>
</div>
<div class="max-w-[1200px] mx-auto px-4 pt-4 grid grid-cols-1 lg:grid-cols-[1fr_280px] gap-4 items-start">
  <main id="cfTicket" aria-label="Confirmed e-ticket"></main>
  <div class="th-noprint bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-4 lg:sticky lg:top-20" id="cfControlsPanel">
    <div>
      <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Share this confirmed ticket</div>
      <div id="cfShareLinkBox" class="text-xs text-gray-400 break-all"><?php echo cfEsc($cfSelfShareUrl); ?></div>
      <button type="button" onclick="cfCopyShareLink()" class="mt-2 w-full text-xs bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg py-2 font-semibold">
        <i class="fas fa-link mr-1"></i>Copy Share Link
      </button>
    </div>
    <div class="text-center">
      <img id="cfShareQrImg" src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=<?php echo urlencode($cfSelfShareUrl); ?>" alt="Scan to view" class="w-32 h-32 mx-auto border border-gray-100 rounded-lg">
      <p class="text-[11px] text-gray-400 mt-1">Scan to open this page</p>
    </div>
    <!-- Task #77 — Client Copy Preview text (saved on the confirmation
         as copy_text at confirm-and-save time), shown read-only under the
         QR, same placement/pattern as booking-air-ticket.php. The
         checkbox drives cfShareTicket(): when checked, Share sends this
         text ALONG WITH the PDF via the OS share sheet. -->
    <div id="cfShareClientCopyBox" class="<?php echo trim($cfTicketData['client_copy_text']) === '' ? 'hidden' : ''; ?>">
      <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Client Copy Preview</div>
      <pre id="cfShareClientCopyText" class="bg-gray-900 text-gray-100 text-[11px] leading-relaxed rounded-lg p-3 whitespace-pre-wrap max-h-56 overflow-y-auto font-mono"><?php echo htmlspecialchars($cfTicketData['client_copy_text'], ENT_QUOTES, 'UTF-8'); ?></pre>
      <label class="flex items-center gap-2 mt-2 text-xs text-gray-500 cursor-pointer select-none">
        <input type="checkbox" id="cfShareWithClientCopyToggle" class="w-3.5 h-3.5 accent-emerald-500 cursor-pointer">
        <span>Share-এর সাথে এই মেসেজও পাঠান</span>
      </label>
    </div>
  </div>
</div>
<div id="cfSaveToast" class="th-noprint fixed bottom-4 right-4 z-30 hidden px-4 py-2.5 rounded-lg text-sm font-medium shadow-lg"></div>
<?php else: ?>
<div class="th-noprint max-w-[1200px] mx-auto px-4 pt-3">
  <a href="https://travhub.com.bd" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-xs text-th-muted hover:text-th-navy" title="TravHub Home">
    <i class="fas fa-home"></i> TravHub Home
  </a>
</div>
<main id="cfTicket" aria-label="Confirmed e-ticket"></main>
<?php endif; ?>

<script>
window.CF_TICKET_DATA   = <?php echo json_encode($cfTicketData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
window.CF_CONF_SYS_ID   = <?php echo json_encode($confSysId); ?>;
// Needed by cfSaveConfirmedEdits() (task #74) to save PNR via
// update_booking — PNR lives on the linked Booking, not the Confirmation
// itself, so the Confirmation's own sys_id alone isn't enough.
window.CF_BOOKING_SYS_ID = <?php echo json_encode($cfBooking['sys_id'] ?? null); ?>;
window.CF_TASK_SYS_ID   = <?php echo json_encode($cfTaskSysId); ?>;
window.CF_WORK_SYS_ID   = <?php echo json_encode($cfWorkSysId); ?>;
window.CF_IS_AUTHENTICATED = <?php echo $isAuthenticated ? 'true' : 'false'; ?>;
// True in-place editing (task #74) — same contenteditable-in-the-document
// pattern as booking-air-ticket.php's window.IS_EDITABLE, gated on the
// same authenticated flag since only staff can edit a confirmed ticket.
window.CF_IS_EDITABLE   = <?php echo $isAuthenticated ? 'true' : 'false'; ?>;
window.CF_API_BASE      = <?php echo json_encode($cfApiBase); ?>;
window.CF_SHARE_URL     = <?php echo json_encode($cfSelfShareUrl); ?>;
</script>

<script src="../assets/js/travhub-ticket-renderer.js?v=<?php echo filemtime(__DIR__ . "/../assets/js/travhub-ticket-renderer.js"); ?>"></script>
<script>
/* ==========================================================================
   Task #75 parity rebuild: confirm-air-ticket.php's Confirm Copy now
   renders through the SAME shared TravHubTicket engine booking-air-
   ticket.php's Booking Copy uses (../assets/js/travhub-ticket-renderer.js)
   instead of its own independent, simpler single-pass renderer — true
   pixel-for-pixel parity (multi-page pagination, pricing-visibility-aware
   layout, Important Notices section, editable fields) rather than a
   second copy that drifts from the original over time. CF_TICKET_DATA is
   already shaped exactly like window.TICKET_DATA (see
   mapConfirmationToTicketData() above, mirroring mapBookingToTicketData())
   so no data-shape translation is needed here, only the mount call.
   window.IS_EDITABLE / IS_AUTHENTICATED below are set FROM the CF_*
   flags so the shared renderer's own editableSpan()/collectPassengerEdits()
   gating (which all checks window.IS_EDITABLE, not a CF_-prefixed name)
   works unchanged for this page too.
   ========================================================================== */
window.TICKET_DATA   = window.CF_TICKET_DATA;
window.IS_EDITABLE   = window.CF_IS_EDITABLE;
window.IS_AUTHENTICATED = window.CF_IS_AUTHENTICATED;
window.BOOKING_SYS_ID = window.CF_BOOKING_SYS_ID;
window.TASK_SYS_ID   = window.CF_TASK_SYS_ID;
window.WORK_SYS_ID   = window.CF_WORK_SYS_ID;
window.API_BASE      = window.CF_API_BASE;
document.addEventListener("DOMContentLoaded", function () {
  if (window.TICKET_DATA) {
    TravHubTicket.render(window.TICKET_DATA, document.getElementById("cfTicket")).catch(function (e) { console.error(e); });
  }
});

function cfPrintTicket() { window.print(); }
function cfCopyShareLink() {
  navigator.clipboard.writeText(window.CF_SHARE_URL || "").then(function () {
    alert("Share link copied!");
  });
}
async function cfShareTicket() {
  try {
    var el = document.getElementById("cfTicket");
    var opt = { margin: 0, filename: "confirmed-ticket.pdf", image: { type: "jpeg", quality: 0.98 }, html2canvas: { scale: 2 }, jsPDF: { unit: "mm", format: "a4", orientation: "portrait" } };
    var blob = await html2pdf().set(opt).from(el).outputPdf("blob");
    var file = new File([blob], "confirmed-ticket.pdf", { type: "application/pdf" });

    // Task #77 — when the "Share-এর সাথে এই মেসেজও পাঠান" checkbox is
    // checked, send the Client Copy Preview text ALONG WITH the PDF in
    // the same share-sheet call, same pattern as booking-air-ticket.php's
    // own atShareBookingCopy().
    var msgToggle = document.getElementById('cfShareWithClientCopyToggle');
    var clientMsgEl = document.getElementById('cfShareClientCopyText');
    var shareData = { files: [file], title: "Confirmed Ticket" };
    if (msgToggle && msgToggle.checked && clientMsgEl && clientMsgEl.textContent.trim() !== '') {
      shareData.text = clientMsgEl.textContent;
    }

    if (navigator.canShare && navigator.canShare(shareData)) {
      await navigator.share(shareData);
    } else if (navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({ files: [file], title: "Confirmed Ticket" });
    } else {
      var url = URL.createObjectURL(blob);
      var a = document.createElement("a"); a.href = url; a.download = "confirmed-ticket.pdf"; a.click();
      URL.revokeObjectURL(url);
    }
  } catch (e) { console.error(e); alert("Could not share/download the ticket."); }
}

<?php if ($isAuthenticated): ?>
/* ==========================================================================
   Authenticated-only Save Changes (task #74) — same in-place-edit ->
   collect -> POST pattern as booking-air-ticket.php's saveBookingEdits()
   (task #75 full parity rebuild — previously this only covered pnr +
   per-passenger name/ticket_no; now covers every field the shared
   TravHubTicket renderer makes editable: pnr/airline_ref/issued_by/
   baggage/cabin/aircraft/meal/seat + segments all save via update_booking
   (they live on the linked Booking, not the Confirmation itself) while
   passengers/ticket_nos/Important Notices/pricing_visible save via
   update_confirmation (Confirm Copy's own, independent of the Booking
   Copy's own notices/pricing choice) — same two actions
   booking-air-ticket.php already uses, no new backend action beyond the
   pricing_visible/important_notices support added to update_confirmation
   above (task #75).
   ========================================================================== */
function cfShowToast(message, ok) {
  var t = document.getElementById('cfSaveToast');
  if (!t) return;
  t.textContent = message;
  t.className = 'th-noprint fixed bottom-4 right-4 z-30 px-4 py-2.5 rounded-lg text-sm font-medium shadow-lg '
    + (ok ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white');
  t.classList.remove('hidden');
  setTimeout(function () { t.classList.add('hidden'); }, 2500);
}

function cfGetByClass(cls) {
  var node = document.querySelector('.' + cls + '.ef-field') || document.querySelector('.' + cls);
  return node ? node.innerText.trim() : '';
}

// Passenger rows repeat per-passenger, each editable cell carries a
// data-pax-index (set in the shared renderer's paxRow()) — group back
// into an ordered {name, type, ticket_no, passport} array, same shape
// booking-air-ticket.php's own collectPassengerEdits() returns.
function cfCollectPassengerEdits() {
  var byIndex = {};
  document.querySelectorAll('#cfTicket [data-pax-index]').forEach(function (cell) {
    var idx = cell.getAttribute('data-pax-index');
    byIndex[idx] = byIndex[idx] || {};
    ['name', 'type', 'ticket_no', 'passport'].forEach(function (f) {
      if (cell.classList.contains('ef-pax-' + f)) byIndex[idx][f] = cell.innerText.trim();
    });
  });
  return Object.keys(byIndex).sort(function (a, b) { return a - b; }).map(function (k) { return byIndex[k]; });
}

// Flight segments — same data-seg-index grouping as
// booking-air-ticket.php's own collectSegmentEdits().
function cfCollectSegmentEdits() {
  var byIndex = {};
  document.querySelectorAll('#cfTicket [data-seg-index]').forEach(function (cell) {
    var idx = cell.getAttribute('data-seg-index');
    byIndex[idx] = byIndex[idx] || {};
    ['flight_no', 'dep_time', 'arr_time', 'date'].forEach(function (f) {
      if (cell.classList.contains('ef-seg-' + f)) byIndex[idx][f] = cell.innerText.trim();
    });
  });
  return Object.keys(byIndex).sort(function (a, b) { return a - b; }).map(function (k) { return byIndex[k]; });
}

// Important Notices — same #ef-notices rich-text <li> read-back as
// booking-air-ticket.php's own collectNotices().
function cfCollectNotices() {
  var list = document.getElementById('ef-notices');
  if (!list) return null;
  return Array.from(list.querySelectorAll('li')).map(function (li) { return li.innerHTML.trim(); }).filter(Boolean);
}

function cfContextIds() {
  var ctx = {};
  if (window.CF_TASK_SYS_ID) ctx.task_sys_id = window.CF_TASK_SYS_ID;
  if (window.CF_WORK_SYS_ID) ctx.work_sys_id = window.CF_WORK_SYS_ID;
  return ctx;
}

async function cfSaveConfirmedEdits() {
  var btn = document.getElementById('cfSaveChangesBtn');
  var origLabel = btn ? btn.textContent : '';
  if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }
  try {
    var paxEdits = cfCollectPassengerEdits();
    var ticketNos = paxEdits.map(function (p) { return p.ticket_no; }).filter(Boolean);
    // Normalize to the stored passengers[] shape (ticket_number, not
    // ticket_no — see update_confirmation/_confirmedTicketCopyPrompt's
    // field naming and Add Confirmed Ticket form's own confPassengers).
    var passengersForSave = paxEdits.map(function (p) {
      return { name: p.name, ticket_number: p.ticket_no || '' };
    });
    var notices = cfCollectNotices();

    // ── Booking-level fields + segments — these live on the linked
    //    Booking record (same as booking-air-ticket.php's own save),
    //    not on this Confirmation. ─────────────────────────────────
    var bookingPayload = Object.assign({
      action: 'update_booking',
      booking_sys_id: window.CF_BOOKING_SYS_ID,
      pnr: cfGetByClass('ef-pnr'),
      airline_ref: cfGetByClass('ef-airline_ref'),
      issued_by: cfGetByClass('ef-issued_by'),
      baggage: cfGetByClass('ef-baggage'),
      cabin: cfGetByClass('ef-cabin'),
      aircraft: cfGetByClass('ef-aircraft'),
      meal: cfGetByClass('ef-meal'),
      seat: cfGetByClass('ef-seat'),
      segments: cfCollectSegmentEdits(),
    }, cfContextIds());
    var toggle = document.getElementById('cfPricingToggle');
    // Pricing-visible here is deliberately NOT sent on the Booking —
    // see the Confirmation payload below; the toggle in this page's
    // own toolbar controls the CONFIRMATION's own pricing_visible,
    // independent of the linked Booking's own choice.

    var bookingRes = await fetch(window.CF_API_BASE, {
      method: 'POST', credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(bookingPayload),
    });
    var bookingJson = await bookingRes.json();
    if (bookingJson.status !== 'success') throw new Error(bookingJson.message || 'Booking তথ্য সেভ করা যায়নি।');

    // ── Confirmation-level fields: passengers/ticket_nos, Important
    //    Notices, pricing visibility — this document's own choices. ──
    var confPayload = Object.assign({
      action: 'update_confirmation',
      conf_sys_id: window.CF_CONF_SYS_ID,
      ticket_nos: ticketNos,
      passengers: passengersForSave,
    }, cfContextIds());
    if (notices !== null) confPayload.important_notices = notices;
    if (toggle && toggle.checked) confPayload.pricing_visible = true;

    var confRes = await fetch(window.CF_API_BASE, {
      method: 'POST', credentials: 'include',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(confPayload),
    });
    var confJson = await confRes.json();
    if (confJson.status !== 'success') throw new Error(confJson.message || 'Confirmation তথ্য সেভ করা যায়নি।');

    cfShowToast('Saved!', true);
    if (confPayload.pricing_visible === true) {
      // Same reload-with-cache-bust pattern as booking-air-ticket.php's
      // saveBookingEdits()/pricing toggle — the in-memory CF_TICKET_DATA
      // was baked in server-side at initial load, so turning pricing ON
      // needs a real reload to actually show the now-visible fare data.
      setTimeout(function () {
        var url = new URL(window.location.href);
        url.searchParams.set('_r', Date.now().toString());
        window.location.href = url.toString();
      }, 900);
    }
  } catch (e) {
    console.error(e);
    cfShowToast(e.message || 'Save করা যায়নি।', false);
  } finally {
    if (btn) { btn.disabled = false; btn.textContent = origLabel; }
  }
}

// Pricing toggle — same fully-automatic-both-ways behavior as
// booking-air-ticket.php's own: flipping it immediately persists
// pricing_visible on THIS Confirmation and reloads, no Save click needed.
(function () {
  var toggle = document.getElementById('cfPricingToggle');
  if (!toggle) return;
  toggle.addEventListener('change', async function () {
    var wantVisible = toggle.checked;
    toggle.disabled = true;
    try {
      var res = await fetch(window.CF_API_BASE, {
        method: 'POST', credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign({
          action: 'update_confirmation', conf_sys_id: window.CF_CONF_SYS_ID, pricing_visible: wantVisible,
        }, cfContextIds())),
      });
      var json = await res.json();
      if (json.status !== 'success') throw new Error(json.message || 'Failed to update pricing visibility');
      cfShowToast(wantVisible ? 'Pricing shown to client — reloading…' : 'Pricing hidden from client — reloading…', true);
      setTimeout(function () {
        var url = new URL(window.location.href);
        url.searchParams.set('_r', Date.now().toString());
        window.location.href = url.toString();
      }, 500);
    } catch (e) {
      console.error(e);
      cfShowToast('Failed: ' + e.message, false);
      toggle.checked = !wantVisible;
      toggle.disabled = false;
    }
  });
})();
<?php endif; ?>
</script>
</body>
</html>
