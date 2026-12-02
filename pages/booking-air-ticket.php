<?php
/**
 * FILE PATH: /pages/booking-air-ticket.php
 *
 * "Download Booking Copy" — a live, web-rendered E-Ticket / Booking
 * Confirmation document for one Air Ticket booking (at_bookings entry).
 *
 * Two viewers share this exact URL:
 *   booking-air-ticket.php?id={booking_sys_id}&token={share_token}
 *
 *   1. PUBLIC / unauthenticated viewer — reached by scanning the QR code
 *      or opening a shared link. Sees ONLY the document. No edit
 *      controls, no pricing-toggle control, no nav/sidebar chrome.
 *   2. AUTHENTICATED internal viewer — logged in to TMSS
 *      ($_SESSION['user_email'] set). Gets everything the public viewer
 *      gets PLUS inline-editable fields, the pricing show/hide toggle,
 *      editable Important Notices, and a Share/QR controls panel.
 *
 * IMPORTANT — the token gate applies to BOTH viewers equally. Being
 * logged in does NOT bypass the booking_sys_id + share_token check;
 * it only unlocks the extra edit/toggle controls once the token check
 * has already passed. This mirrors the confirmed architecture:
 * "$_SESSION['user_email'] শুধু চেক (redirect ছাড়া) করবো" — the session
 * check is ADDITIONAL to the token gate, never a substitute for it.
 * We deliberately do NOT include authenticate.php here, because that
 * file hard-redirects to the login page when no session exists, which
 * would break the public viewer entirely.
 *
 * TODO (nav/sidebar chrome): task-air.php — the existing page this
 * feature's inline-edit pattern is modeled on — is ALSO a bare
 * standalone page with no nav/sidebar include. There is no existing
 * "wrap this document page in the app's nav+sidebar" partial in this
 * codebase to replicate (grepped task-air.php — none found). So this
 * page renders bare for authenticated users too, consistent with how
 * task-air.php already works. If TMSS later adds a shared chrome
 * partial, wrap the authenticated branch's <body> content with it here.
 *
 * TODO (share-link endpoint ownership check): action=get_booking_share_link
 * on endpoints.php currently has no check that the caller actually owns
 * /ought to see this specific booking beyond requiring task_sys_id or
 * work_sys_id in the POST body — i.e. any authenticated TMSS user who
 * already knows (or guesses) a booking_sys_id + its task/work_sys_id
 * could mint a share link for a booking that isn't theirs. This is a
 * narrower risk than the public viewer problem (still requires a valid
 * internal session), but worth hardening later with a proper
 * permission/ownership check on that action.
 */

session_start();
date_default_timezone_set('Asia/Dhaka');

// This page's HTML embeds the live TICKET_DATA + renderer JS inline, so
// a cached copy of the page is a cached copy of stale booking data AND
// stale JS (e.g. a browser serving an old cached response on a plain
// reload would make a just-deployed fix look like it never shipped, and
// would make Save-then-reload show the old pricing/fields again). Force
// every request for this page to be revalidated, never served from a
// local/shared cache.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Internal viewer = logged in to TMSS. This does NOT skip the token
// check below — it only decides which extra controls render later.
$isAuthenticated = isset($_SESSION['user_email']);

// Same base-URL pattern used elsewhere in this codebase for public
// pages that need an absolute API URL (see umrah-group-public.php /
// task-air.php) — an ippath.txt file holds the server's own
// IP:port so server-side cURL calls work regardless of domain/proxy.
$ip_port = @file_get_contents('../ippath.txt');
if (empty($ip_port)) {
    $ip_port = 'http://103.104.219.3:898';
}
$ip_port = rtrim($ip_port, '/') . '/';

$bookingSysId = $_GET['id']    ?? '';
$shareToken   = $_GET['token'] ?? '';
// booking_sys_id is generated LOCALLY within each air_tickets row's own
// at_bookings array (see _localId() in endpoints.php) — it is NOT
// globally unique across the whole system. Two different tasks/works
// can each have their own "B-002". get_booking_share_link embeds the
// owning row's task_sys_id (t) or work_sys_id (w) in the link for
// exactly this reason — without it, the backend would have to guess
// which row's booking is meant and can guess wrong (this was a real
// bug, found and fixed after a user report).
$pubTaskSysId = $_GET['t'] ?? '';
$pubWorkSysId = $_GET['w'] ?? '';

function h($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

// ── No id/token/w in the URL ─────────────────────────────────
// This is the entry point when someone reaches this page directly
// (e.g. the future sidebar "Booking Copy" menu item) rather than via
// a specific share link/QR code. An authenticated internal user gets
// a Work → Booking picker, wrapped in the app's real nav/sidebar
// chrome, so they can drill down to the exact booking they want to
// view. A public/unauthenticated visitor with no valid link still
// just gets the plain "invalid link" page — there is nothing useful
// to pick from without a session.
if (!$bookingSysId || !$shareToken || (!$pubTaskSysId && !$pubWorkSysId)) {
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
            <p class="text-gray-600">Invalid or missing booking link.</p>
          </div>
        </body></html>
        <?php
        exit;
    }

    // Authenticated, no params → render the Work → Booking picker
    // inside the real app chrome (header.php/aside.php). This needs
    // $initialName, same as every other authenticated page — computed
    // here rather than including authenticate.php (which hard-redirects
    // on no session; we've already confirmed a session exists above).
    $authUser    = $_SESSION['user_name'] ?? '';
    $authUserId  = $_SESSION['user_id']   ?? '';
    $initialName = '';
    foreach (array_filter(explode(' ', trim($authUser))) as $i => $w) {
        if ($i > 1) break;
        $initialName .= strtoupper($w[0]);
    }
    $listWorksApi = $ip_port . 'api/air-tickets/endpoints.php?action=list_bookable_works';
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Copy — TravHub</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    </head>
    <body class="bg-gray-50 font-sans">
    <?php include '../elements/header.php'; ?>
    <?php include '../elements/aside.php'; ?>
    <?php
    // "Add Booking" (below) is a fully INDEPENDENT flow — it does not
    // load, mount, or call into the ww-air-tickets module (Mind
    // Board/Quotation/Booking/Confirmation tabs, GDS Commands panel,
    // Travelers panel) at all. It has its own upload box, its own
    // extracted-field inputs, and its own save call straight to
    // endpoints.php — no shared JS module, per instruction.
    $workTravelersApi = $ip_port . 'api/works/travelers.php';
    ?>
    <main id="mainContent" class="pt-16 pl-64 mt-16 transition-all duration-300">
      <div class="p-6 max-w-[1600px] mx-auto">
        <div class="flex items-start justify-between gap-3 mb-1">
          <div>
            <h1 class="text-2xl font-bold text-gray-800 mb-1"><i class="fas fa-ticket mr-2 text-indigo-500"></i>Booking Copy</h1>
            <p class="text-sm text-gray-500 mb-5">Select a work, then select the booking you want to open.</p>
          </div>
          <button type="button" onclick="atOpenAddBooking()"
                  class="shrink-0 flex items-center gap-1.5 px-3.5 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg text-sm font-semibold transition">
            <i class="fas fa-plus text-xs"></i>Add Booking
          </button>
        </div>

        <!-- Step 1: Work list -->
        <div id="workListPane">
          <!-- Toolbar: search (matches work name / work sys id / client
               name at once), client filter, created-date range filter,
               list/grid view toggle — confirmed requirement. -->
          <div class="bg-white border border-gray-200 rounded-xl p-3 mb-4 flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-[200px]">
              <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 text-sm"></i>
              <input type="text" id="workSearchInput" placeholder="Search work name, work ID, or client…"
                     class="w-full pl-9 pr-3 py-2 text-sm border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-200 focus:border-indigo-300">
            </div>
            <select id="workClientFilter" class="text-sm border border-gray-200 rounded-lg py-2 px-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-200">
              <option value="">All clients</option>
            </select>
            <input type="date" id="workDateFrom" title="From date"
                   class="text-sm border border-gray-200 rounded-lg py-2 px-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            <span class="text-gray-300 text-xs">–</span>
            <input type="date" id="workDateTo" title="To date"
                   class="text-sm border border-gray-200 rounded-lg py-2 px-2.5 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            <button type="button" id="workFilterClearBtn" onclick="atClearWorkFilters()"
                    class="text-xs text-gray-400 hover:text-gray-600 px-1" title="Clear filters">
              <i class="fas fa-xmark"></i>
            </button>
            <div class="flex items-center gap-1 bg-gray-100 rounded-lg p-1 ml-auto">
              <button type="button" id="workViewListBtn" onclick="atSetWorkView('list')"
                      class="px-2.5 py-1.5 rounded-md text-sm" title="List view">
                <i class="fas fa-list"></i>
              </button>
              <button type="button" id="workViewGridBtn" onclick="atSetWorkView('grid')"
                      class="px-2.5 py-1.5 rounded-md text-sm" title="Grid view">
                <i class="fas fa-table-cells-large"></i>
              </button>
            </div>
          </div>

          <div id="workListStatus" class="text-sm text-gray-400 py-6 text-center">Loading works…</div>
          <div id="workListItems" class="space-y-2"></div>
        </div>

        <!-- Step 2: Booking list for the selected work (hidden until a work is picked) -->
        <div id="bookingListPane" class="hidden">
          <button type="button" onclick="atBackToWorks()" class="text-sm text-indigo-600 hover:text-indigo-800 mb-3">
            <i class="fas fa-arrow-left mr-1"></i>Back to work list
          </button>
          <div id="bookingListStatus" class="text-sm text-gray-400 py-6 text-center"></div>
          <div id="bookingListItems" class="space-y-2"></div>
        </div>

        <!-- Add Booking — standalone flow, in the user's own confirmed order:
             FULLY INDEPENDENT — no ww-air-tickets module, no Quotation/
             Booking tab relation at all:
             (1) Upload / paste / drag-drop a Booking Copy — extracted
                 immediately (preview_extract_booking_file, no Work needed).
             (2) Extracted data fills THIS page's own input fields (type,
                 PNR, airline, commission, fares, etc.) — plain inputs,
                 nothing borrowed from booking.js/quotation.js.
             (3) Click "Save Booking" → THEN it asks which Client, then
                 Existing Work or New Work (a small modal, not a section
                 sitting on the page from the start).
             (4) Once Work is resolved, save_booking is called directly
                 with this form's own field values. Nothing touches the
                 server before this point. -->
        <div id="addBookingPane" class="hidden">
          <button type="button" onclick="atCloseAddBooking()" class="text-sm text-indigo-600 hover:text-indigo-800 mb-4">
            <i class="fas fa-arrow-left mr-1"></i>Cancel
          </button>

          <!-- Form card + right-side "Suggested Clients / Suggested Work"
               sidebar, using the width freed up by the wider page
               container. The sidebar is own content, not part of the
               form card itself. -->
          <div class="grid grid-cols-1 xl:grid-cols-[1fr_260px] gap-5 items-start">
          <div class="bg-white border border-gray-200 rounded-xl p-5">
            <!-- Upload zones side by side on wider screens, instead of
                 stacked, now that the form has real width to use. -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
              <!-- Upload / paste / drag-drop zone -->
              <div>
                <div id="abDropZone"
                     class="border-2 border-dashed border-gray-200 rounded-xl p-6 text-center cursor-pointer transition hover:border-indigo-300 hover:bg-indigo-50/40"
                     onclick="document.getElementById('abFileInput').click()">
                  <input type="file" id="abFileInput" class="hidden" accept="image/*,application/pdf" onchange="atAbFileChosen(this.files[0])">
                  <i class="fas fa-cloud-arrow-up text-3xl text-gray-300 mb-2 block"></i>
                  <p class="text-sm text-gray-500">Booking Copy এখানে <b>drag &amp; drop</b> করুন, <b>paste</b> (Ctrl+V) করুন, অথবা <b>ক্লিক করে</b> বেছে নিন</p>
                  <p class="text-xs text-gray-300 mt-1">Image বা PDF</p>
                </div>
                <div id="abUploadStatus" class="hidden mt-2 text-xs text-indigo-500"><i class="fas fa-spinner fa-spin mr-1"></i>আপলোড ও এক্সট্র্যাক্ট হচ্ছে…</div>
                <div id="abUploadedFile" class="hidden mt-2 flex items-center gap-2 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2 text-xs">
                  <i class="fas fa-file-pdf text-gray-400"></i>
                  <span id="abUploadedFileName" class="flex-1 truncate text-gray-600"></span>
                  <a id="abUploadedFilePreviewLink" href="#" target="_blank" class="text-indigo-400 hover:text-indigo-600 mr-1" title="Preview"><i class="fas fa-eye"></i></a>
                  <button type="button" onclick="atAbClearFile()" class="text-red-300 hover:text-red-500"><i class="fas fa-times"></i></button>
                </div>
                <div id="abUploadedFilePreviewImg" class="hidden mt-2"><img class="max-h-48 rounded-lg border border-gray-100"></div>
              </div>

              <!-- Client Copy VERIFICATION — upload anything the client sent
                   back (voice note, screenshot, image, PDF) to cross-check
                   against the extracted booking data. Independent of the
                   Booking Copy upload above. -->
              <div>
                <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Client Copy Verification</label>
                <div id="abClientCopyZone"
                     class="border-2 border-dashed border-gray-200 rounded-xl p-4 text-center cursor-pointer transition hover:border-indigo-300 hover:bg-indigo-50/40"
                     onclick="document.getElementById('abClientCopyInput').click()">
                  <input type="file" id="abClientCopyInput" class="hidden" accept="image/*,application/pdf,audio/*" onchange="atAbClientCopyChosen(this.files[0])">
                  <i class="fas fa-file-circle-check text-xl text-gray-300 mb-1 block"></i>
                  <p class="text-xs text-gray-400">ক্লায়েন্ট যা পাঠিয়েছে (ভয়েস/স্ক্রিনশট/ইমেজ/পিডিএফ) — ক্লিক বা ড্র্যাগ-ড্রপ করে দিন, মিলিয়ে দেখার জন্য</p>
                </div>
                <div id="abClientCopyStatus" class="hidden mt-2 text-xs text-indigo-500"><i class="fas fa-spinner fa-spin mr-1"></i>আপলোড হচ্ছে…</div>
                <div id="abClientCopyFile" class="hidden mt-2 flex items-center gap-2 bg-gray-50 border border-gray-100 rounded-lg px-3 py-2 text-xs">
                  <i class="fas fa-file-pdf text-gray-400"></i>
                  <span id="abClientCopyFileName" class="flex-1 truncate text-gray-600"></span>
                  <a id="abClientCopyPreviewLink" href="#" target="_blank" class="text-indigo-400 hover:text-indigo-600 mr-1" title="Preview"><i class="fas fa-eye"></i></a>
                  <button type="button" onclick="atAbVerifyClientCopy()" class="text-emerald-500 hover:text-emerald-700 mr-1" title="Verify"><i class="fas fa-check-double"></i></button>
                  <button type="button" onclick="atAbClearClientCopy()" class="text-red-300 hover:text-red-500"><i class="fas fa-times"></i></button>
                </div>
                <div id="abClientCopyPreviewImg" class="hidden mt-2"><img class="max-h-48 rounded-lg border border-gray-100"></div>
                <div id="abClientCopyVerifyStatus" class="hidden mt-2 text-xs text-indigo-500"><i class="fas fa-spinner fa-spin mr-1"></i>ভেরিফাই করা হচ্ছে…</div>
                <div id="abClientCopyVerifyResult" class="hidden mt-2 text-xs font-semibold px-3 py-2 rounded-lg"></div>
              </div>
            </div>

            <!-- Extracted / manual-entry fields — this page's own, not
                 borrowed from any other tab. -->
            <div class="mt-5 pt-5 border-t border-gray-100">
              <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-3">
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Type</label>
                  <select id="abType" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                    <option value="gds">GDS</option>
                    <option value="soto">SOTO</option>
                  </select>
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">PNR / Ref No</label>
                  <input id="abPnr" placeholder="e.g. ABC123" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Airline</label>
                  <input id="abAirline" placeholder="e.g. Biman" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Aircraft</label>
                  <input id="abAircraft" placeholder="e.g. Boeing 777" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Departure Terminal</label>
                  <input id="abDepTerm" placeholder="e.g. T1" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Arrival Terminal</label>
                  <input id="abArrTerm" placeholder="e.g. T3" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
              </div>
              
              <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-3">
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Cabin / Class</label>
                  <input id="abCabin" placeholder="e.g. Economy" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Seat</label>
                  <input id="abSeat" placeholder="e.g. 14A" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Meal</label>
                  <input id="abMeal" placeholder="e.g. AVML" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Baggage Pieces</label>
                  <input id="abBaggagePieces" type="number" min="0" placeholder="0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Baggage KG</label>
                  <input id="abBaggageKg" type="number" min="0" step="any" placeholder="0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Duration</label>
                  <input id="abDuration" placeholder="e.g. 6h 40m" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
              </div>

              <!-- Flight Segments (Outbound/Inbound) -->
              <div class="mb-4">
                <div class="flex items-center justify-between mb-2">
                  <label class="text-xs font-bold text-gray-500 uppercase">Flight Segments</label>
                  <button type="button" onclick="atAbAddSegmentRow(); atAbRenderClientPreview();" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-plus mr-1"></i>Add Segment</button>
                </div>
                <div class="overflow-x-auto">
                  <table class="w-full text-xs">
                    <thead>
                      <tr class="text-gray-400 uppercase text-[10px]">
                        <th class="text-left py-1 pr-2">Tag</th>
                        <th class="text-left py-1 pr-2">Flight</th>
                        <th class="text-left py-1 pr-2">Class</th>
                        <th class="text-left py-1 pr-2">Date</th>
                        <th class="text-left py-1 pr-2">Route</th>
                        <th class="text-left py-1 pr-2">Dep</th>
                        <th class="text-left py-1 pr-2">Arr</th>
                        <th></th>
                      </tr>
                    </thead>
                    <tbody id="abSegmentsBody"></tbody>
                  </table>
                  <p id="abSegmentsEmpty" class="text-xs text-gray-300 text-center py-3">কোনো সেগমেন্ট নেই — Booking Copy আপলোড করলে অটো আসবে, অথবা ম্যানুয়ালি যোগ করুন।</p>
                </div>
              </div>

              <!-- Passengers — names from the Booking Copy, matched against
                   the existing Travelers pool. -->
              <div class="mb-4">
                <div class="flex items-center justify-between mb-2">
                  <label class="text-xs font-bold text-gray-500 uppercase">Passengers</label>
                  <div class="flex items-center gap-3">
                    <button type="button" onclick="window.open('create-multiple-travelers.php', '_blank')" class="text-xs text-emerald-600 hover:text-emerald-800 font-semibold"><i class="fas fa-users mr-1"></i>Create Multiple Travelers</button>
                    <button type="button" onclick="atAbRecheckTravelers()" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-rotate mr-1"></i>Recheck</button>
                  </div>
                </div>
                <div class="overflow-x-auto">
                  <table class="w-full text-xs">
                    <thead>
                      <tr class="text-gray-400 uppercase text-[10px]">
                        <th class="text-left py-1 pr-2">Name (Booking Copy)</th>
                        <th class="text-left py-1 pr-2">Passport No</th>
                        <th class="text-left py-1 pr-2">System-এ আছে কি?</th>
                        <th></th>
                      </tr>
                    </thead>
                    <tbody id="abPassengersBody"></tbody>
                  </table>
                  <p id="abPassengersEmpty" class="text-xs text-gray-300 text-center py-3">কোনো প্যাসেঞ্জার পাওয়া যায়নি — Booking Copy আপলোড করলে অটো আসবে।</p>
                </div>
              </div>

              <!-- Commission / Govt Tax / Markup — moved above Client Copy
                   Preview and Fares on purpose: these now drive the Net
                   Fare / Payable calculation (atAbCalculateFares()), so
                   they read naturally as "set the rates, then see the
                   computed preview and fares below". -->
              <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-4">
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Commission %</label>
                  <input id="abCommission" type="number" step="any" value="7" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Govt Tax %</label>
                  <input id="abGovt" type="number" step="any" value="0.3" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
                <div>
                  <label class="text-xs font-bold text-gray-500 uppercase block mb-1">Markup %</label>
                  <input id="abMarkup" type="number" step="any" value="0" class="w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:border-indigo-400">
                </div>
              </div>

              <!-- Client Copy PREVIEW — the actual message/text template to
                   send the client, auto-generated from the extracted
                   booking data (not an uploaded file). -->
              <div class="mb-4">
                <div class="flex items-center justify-between mb-2">
                  <label class="text-xs font-bold text-gray-500 uppercase">Client Copy Preview</label>
                  <button type="button" onclick="atAbCopyClientPreview()" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-copy mr-1"></i>Copy</button>
                </div>
                <pre id="abClientPreviewBox" class="bg-gray-900 text-gray-100 text-xs leading-relaxed rounded-xl p-4 whitespace-pre-wrap max-h-64 overflow-y-auto font-mono"></pre>
                <p id="abClientPreviewEmpty" class="text-xs text-gray-300 text-center py-3">Booking Copy আপলোড করলে, অথবা ফিল্ডগুলো ভরলে, এখানে প্রিভিউ অটো তৈরি হবে।</p>
              </div>

              <!-- Fares -->
              <div class="mb-4">
                <div class="flex items-center justify-between mb-2">
                  <label class="text-xs font-bold text-gray-500 uppercase">Fares</label>
                  <button type="button" onclick="atAbAddFareRow(); atAbCalculateFares(); atAbRenderClientPreview();" class="text-xs text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-plus mr-1"></i>Add Fare</button>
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
                        <th class="text-left py-1 pr-2">Payable</th>
                        <th class="text-left py-1 pr-2">Total</th>
                        <th></th>
                      </tr>
                    </thead>
                    <tbody id="abFaresBody"></tbody>
                  </table>
                </div>
              </div>

              <button type="button" onclick="atAbOpenSaveModal()" id="abSaveBtn"
                      class="w-full px-3 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold transition">
                <i class="fas fa-floppy-disk mr-1.5"></i>Save Booking
              </button>
            </div>
          </div>

          <!-- Suggested Clients / Suggested Work — uses the space freed
               up on wider screens. Clicking a client pre-selects it in
               the Save modal (skips the search step); clicking a work
               attaches this booking directly to that work, skipping the
               modal entirely, per the confirmed requirement. -->
          <div class="hidden xl:block space-y-4">
            <div class="bg-white border border-gray-200 rounded-xl p-4">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2"><i class="fas fa-star mr-1 text-amber-400"></i>Suggested Clients</label>
              <div id="abSuggestedClients" class="space-y-1.5">
                <p class="text-xs text-gray-300 text-center py-2">লোড হচ্ছে…</p>
              </div>
            </div>
            <div class="bg-white border border-gray-200 rounded-xl p-4">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2"><i class="fas fa-clock-rotate-left mr-1 text-indigo-400"></i>Suggested Work</label>
              <div id="abSuggestedWorks" class="space-y-1.5">
                <p class="text-xs text-gray-300 text-center py-2">লোড হচ্ছে…</p>
              </div>
            </div>
          </div>
          </div>
        </div>

        <!-- Save-time modal: asks Client, then Existing/New Work — only
             shown when "Save Booking" is clicked, not a section sitting
             on the page from the start. -->
        <div id="abSaveModalOverlay" class="hidden fixed inset-0 bg-black/40 z-[200] flex items-center justify-center p-4">
          <div class="bg-white rounded-xl p-5 w-full max-w-xl max-h-[85vh] overflow-y-auto">
            <div class="flex items-center justify-between mb-4">
              <h3 class="text-sm font-bold text-gray-700">এই বুকিং কোন ক্লায়েন্টের জন্য?</h3>
              <div class="flex items-center gap-1.5">
                <button type="button" onclick="atAbOpenCreateClient()" title="নতুন Client তৈরি করুন" class="w-7 h-7 flex items-center justify-center rounded-lg text-indigo-600 hover:bg-indigo-50"><i class="fas fa-plus text-xs"></i></button>
                <button type="button" onclick="atAbRefreshClients()" title="Refresh" class="w-7 h-7 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600"><i class="fas fa-rotate text-xs"></i></button>
              </div>
            </div>
            <div class="mb-1">
              <input type="text" id="abClientSearch" placeholder="Client নাম লিখে খুঁজুন…" autocomplete="off"
                     oninput="atAbFilterClients()"
                     class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-200 focus:border-indigo-300">
              <!-- NOT absolutely-positioned on purpose: an absolute child
                   doesn't add to its parent's layout height, which is why
                   this box previously refused to grow no matter how tall
                   the dropdown's own content was. As a normal-flow block it
                   pushes the modal (which has its own max-h-[85vh] +
                   overflow-y-auto) taller, up to that cap, then scrolls. -->
              <div id="abClientDropdown" class="hidden mt-1 w-full max-h-80 overflow-y-auto bg-white border border-gray-200 rounded-lg shadow-lg"></div>
            </div>
            <div id="abSelectedClient" class="hidden mt-3 flex items-center justify-between bg-indigo-50 border border-indigo-100 rounded-lg px-3 py-2">
              <span class="text-sm font-semibold text-indigo-700"><i class="fas fa-user mr-1.5"></i><span id="abSelectedClientName"></span></span>
              <button type="button" onclick="atAbClearClient()" class="text-indigo-400 hover:text-indigo-600 text-xs"><i class="fas fa-xmark"></i></button>
            </div>

            <div id="abStepWorkChoice" class="hidden mt-5 pt-5 border-t border-gray-100">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2">কোথায় রাখবেন এই বুকিং?</label>
              <div class="flex gap-2">
                <button type="button" onclick="atAbChooseExisting()"
                        class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg text-sm font-semibold text-gray-600 hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700 transition"
                        id="abChooseExistingBtn">Existing Work</button>
                <button type="button" onclick="atAbChooseNew()"
                        class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg text-sm font-semibold text-gray-600 hover:border-indigo-300 hover:bg-indigo-50 hover:text-indigo-700 transition"
                        id="abChooseNewBtn">New Work</button>
              </div>
            </div>

            <div id="abExistingWorkBox" class="hidden mt-4">
              <div id="abExistingWorkStatus" class="text-xs text-gray-400 py-3 text-center">Loading works…</div>
              <div id="abExistingWorkList" class="space-y-1.5 max-h-96 overflow-y-auto"></div>
            </div>

            <div id="abNewWorkBox" class="hidden mt-4">
              <label class="text-xs font-bold text-gray-500 uppercase block mb-2">Work Title</label>
              <div id="abTitleSuggestions" class="hidden flex flex-wrap gap-1.5 mb-2"></div>
              <div id="abTitleSuggestLoading" class="hidden text-xs text-gray-400 mb-2"><i class="fas fa-spinner fa-spin mr-1"></i>নাম সাজেস্ট করা হচ্ছে…</div>
              <input type="text" id="abNewWorkTitle" placeholder="Work title লিখুন…"
                     class="w-full px-3 py-2.5 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-200 focus:border-indigo-300">
              <p id="abNewWorkError" class="hidden text-xs text-red-500 mt-2"></p>
            </div>

            <div class="flex gap-2 mt-5">
              <button type="button" onclick="atAbCloseSaveModal()" class="flex-1 px-3 py-2.5 border border-gray-200 rounded-lg text-sm font-semibold text-gray-500 hover:bg-gray-50 transition">Cancel</button>
              <button type="button" onclick="atAbConfirmAndSave()" id="abConfirmBtn" disabled
                      class="flex-1 px-3 py-2.5 bg-green-600 hover:bg-green-700 disabled:opacity-40 disabled:cursor-not-allowed text-white rounded-lg text-sm font-semibold transition">
                Confirm &amp; Save
              </button>
            </div>
          </div>
        </div>
      </div>
    </main>
    <script src="../assets/js/script.js?time=<?php echo time(); ?>"></script>
    <script>
    const LIST_WORKS_API = <?php echo json_encode($listWorksApi); ?>;
    const GET_API         = <?php echo json_encode($ip_port . 'api/air-tickets/endpoints.php?action=get'); ?>;
    const SHARE_LINK_API  = <?php echo json_encode($ip_port . 'api/air-tickets/endpoints.php'); ?>;
    // "Add Booking" standalone flow
    const ALL_CLIENTS_API   = <?php echo json_encode($ip_port . 'api/clients/all-clients.php'); ?>;
    const ALL_WORKS_API     = <?php echo json_encode($ip_port . 'api/works/all-works.php'); ?>;
    const CREATE_WORK_API   = <?php echo json_encode($ip_port . 'api/works/store.php'); ?>;
    const AIR_TICKETS_API   = <?php echo json_encode($ip_port . 'api/air-tickets/endpoints.php'); ?>;
    const WORK_TRAVELERS_API= <?php echo json_encode($workTravelersApi); ?>;
    const SHOW_WORK_PAGE    = 'show-works.php';

    // All works fetched once; search/filter/view-mode operate on this
    // in-memory list rather than re-fetching, per the confirmed
    // requirement (search matches work name/ID/client at once, plus a
    // client dropdown and a created-date range, combinable; list/grid
    // is just a render-mode toggle over the same filtered set).
    let ALL_WORKS = [];
    let WORK_VIEW_MODE = localStorage.getItem('at_work_view_mode') || 'list';

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    async function atLoadWorks() {
        const statusEl = document.getElementById('workListStatus');
        try {
            const res  = await fetch(LIST_WORKS_API, { credentials: 'include' });
            const json = await res.json();
            if (json.status !== 'success') { statusEl.textContent = json.message || 'Could not load works.'; return; }
            ALL_WORKS = json.works || [];
            if (!ALL_WORKS.length) { statusEl.textContent = 'No works with bookings found yet.'; return; }
            statusEl.classList.add('hidden');
            atPopulateClientFilter();
            atSetWorkView(WORK_VIEW_MODE); // sets the toggle's active state + does the first render
        } catch (e) {
            console.error(e);
            statusEl.textContent = 'Network error while loading works.';
        }
    }

    function atPopulateClientFilter() {
        var sel = document.getElementById('workClientFilter');
        var seen = {};
        var names = [];
        ALL_WORKS.forEach(function (w) {
            var name = w.client_name || '';
            if (name && !seen[name]) { seen[name] = true; names.push(name); }
        });
        names.sort(function (a, b) { return a.localeCompare(b); });
        sel.innerHTML = '<option value="">All clients</option>' +
            names.map(function (n) { return '<option value="' + esc(n) + '">' + esc(n) + '</option>'; }).join('');
    }

    function atFilteredWorks() {
        var q = (document.getElementById('workSearchInput').value || '').trim().toLowerCase();
        var clientFilter = document.getElementById('workClientFilter').value;
        var dateFrom = document.getElementById('workDateFrom').value; // 'YYYY-MM-DD' or ''
        var dateTo   = document.getElementById('workDateTo').value;
        return ALL_WORKS.filter(function (w) {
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

    function atRenderWorkList() {
        var itemsEl = document.getElementById('workListItems');
        var statusEl = document.getElementById('workListStatus');
        var works = atFilteredWorks();
        if (!works.length) {
            itemsEl.innerHTML = '';
            statusEl.textContent = 'No works match your search/filters.';
            statusEl.classList.remove('hidden');
            return;
        }
        statusEl.classList.add('hidden');
        if (WORK_VIEW_MODE === 'grid') {
            itemsEl.className = 'grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3';
            itemsEl.innerHTML = works.map(atWorkCardHtml).join('');
        } else {
            itemsEl.className = 'space-y-2';
            itemsEl.innerHTML = works.map(atWorkRowHtml).join('');
        }
    }

    // Shared card body: big work title | work sys id on top, small
    // "Client Name | Client Sys ID" underneath — confirmed layout.
    function atWorkCardBody(w) {
        var title = w.work_name || w.work_sys_id;
        return '' +
            '<div class="font-semibold text-gray-800 text-base truncate">' +
              esc(title) + ' <span class="text-gray-300 font-normal">|</span> ' +
              '<span class="text-gray-400 font-normal text-sm">' + esc(w.work_sys_id) + '</span>' +
            '</div>' +
            '<div class="text-xs text-gray-400 mt-1 truncate">' +
              esc(w.client_name || '—') + ' <span class="text-gray-300">|</span> ' + esc(w.client_sys_id || '—') +
            '</div>';
    }

    function atWorkRowHtml(w) {
        return '' +
            '<button type="button" onclick="atPickWork(\'' + w.work_sys_id + '\',\'' + (w.task_sys_id || '') + '\')" ' +
                    'class="w-full text-left bg-white border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50 rounded-xl p-4 flex items-center justify-between gap-3 transition">' +
              '<div class="min-w-0">' + atWorkCardBody(w) + '</div>' +
              '<span class="shrink-0 text-xs bg-indigo-100 text-indigo-700 rounded-full px-2.5 py-1 font-semibold">' +
                w.booking_count + ' booking' + (w.booking_count === 1 ? '' : 's') +
              '</span>' +
            '</button>';
    }

    function atWorkCardHtml(w) {
        return '' +
            '<button type="button" onclick="atPickWork(\'' + w.work_sys_id + '\',\'' + (w.task_sys_id || '') + '\')" ' +
                    'class="w-full text-left bg-white border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50 rounded-xl p-4 flex flex-col gap-2 transition">' +
              atWorkCardBody(w) +
              '<span class="self-start text-xs bg-indigo-100 text-indigo-700 rounded-full px-2.5 py-1 font-semibold">' +
                w.booking_count + ' booking' + (w.booking_count === 1 ? '' : 's') +
              '</span>' +
            '</button>';
    }

    function atSetWorkView(mode) {
        WORK_VIEW_MODE = mode;
        localStorage.setItem('at_work_view_mode', mode);
        var listBtn = document.getElementById('workViewListBtn');
        var gridBtn = document.getElementById('workViewGridBtn');
        var active = 'bg-white shadow-sm text-indigo-600';
        var inactive = 'text-gray-400 hover:text-gray-600';
        listBtn.className = 'px-2.5 py-1.5 rounded-md text-sm ' + (mode === 'list' ? active : inactive);
        gridBtn.className = 'px-2.5 py-1.5 rounded-md text-sm ' + (mode === 'grid' ? active : inactive);
        if (ALL_WORKS.length) atRenderWorkList();
    }

    function atClearWorkFilters() {
        document.getElementById('workSearchInput').value = '';
        document.getElementById('workClientFilter').value = '';
        document.getElementById('workDateFrom').value = '';
        document.getElementById('workDateTo').value = '';
        atRenderWorkList();
    }

    (function () {
        ['workSearchInput', 'workClientFilter', 'workDateFrom', 'workDateTo'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('input', atRenderWorkList);
        });
    })();

    async function atPickWork(workSysId, taskSysId) {
        document.getElementById('workListPane').classList.add('hidden');
        document.getElementById('bookingListPane').classList.remove('hidden');
        const statusEl = document.getElementById('bookingListStatus');
        const itemsEl  = document.getElementById('bookingListItems');
        statusEl.textContent = 'Loading bookings…';
        itemsEl.innerHTML = '';
        try {
            const res  = await fetch(`${GET_API}&work_sys_id=${encodeURIComponent(workSysId)}`, { credentials: 'include' });
            const json = await res.json();
            const bookings = json?.data?.at_bookings || [];
            if (!bookings.length) { statusEl.textContent = 'No bookings found for this work.'; return; }
            statusEl.classList.add('hidden');
            itemsEl.innerHTML = bookings.map(b => `
                <button type="button" onclick="atOpenBooking('${workSysId}','${b.sys_id}')"
                        class="w-full text-left bg-white border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50 rounded-xl p-4 flex items-center justify-between transition">
                    <div>
                        <div class="font-semibold text-gray-800">${b.pnr || b.sys_id}</div>
                        <div class="text-xs text-gray-400 mt-0.5">${b.sys_id} · ${(b.airline || '')}</div>
                    </div>
                    <i class="fas fa-chevron-right text-gray-300"></i>
                </button>
            `).join('');
        } catch (e) {
            console.error(e);
            statusEl.textContent = 'Network error while loading bookings.';
        }
    }

    function atBackToWorks() {
        document.getElementById('bookingListPane').classList.add('hidden');
        document.getElementById('workListPane').classList.remove('hidden');
    }

    async function atOpenBooking(workSysId, bookingSysId) {
        try {
            const res  = await fetch(SHARE_LINK_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_booking_share_link', booking_sys_id: bookingSysId, work_sys_id: workSysId }),
            });
            const json = await res.json();
            if (json.status === 'success' && json.share_url) {
                window.location.href = json.share_url;
            } else {
                alert(json.message || 'Could not open this booking.');
            }
        } catch (e) {
            console.error(e);
            alert('Network error while opening booking.');
        }
    }

    // ═══════════════════════════════════════════════════════════════
    // ADD BOOKING — fully independent flow, no relation to Quotation,
    // Booking tab, or the ww-air-tickets module whatsoever:
    //   1. Upload/paste/drag-drop a Booking Copy → extract (this page's
    //      own call to preview_extract_booking_file — no Work needed).
    //   2. Extracted data fills THIS page's own plain input fields.
    //   3. Click "Save Booking" → a small modal asks which Client, then
    //      Existing Work or New Work.
    //   4. Once Work is resolved, save_booking is called directly with
    //      this form's own current field values. Nothing is written to
    //      the server before this point.
    // ═══════════════════════════════════════════════════════════════
    let AB_ALL_CLIENTS     = null;  // loaded once, cached
    let AB_ALL_WORKS       = null;  // loaded once per Add-Booking open, cached
    let AB_SELECTED_CLIENT = null;  // { sys_id, name }
    let AB_SELECTED_WORK   = null;  // existing-work sys_id, or null when "New Work" chosen
    let AB_PENDING_FILE      = null; // { temp_token, name, mime_type, previewUrl } — booking copy, from preview_extract_booking_file
    let AB_PENDING_CLIENT_COPY = null; // { temp_token, name, mime_type, previewUrl } — client copy/verification (no extraction call, just upload+preview)
    let AB_FARE_SEQ        = 0;     // row-id counter for #abFaresBody rows
    let AB_SEG_SEQ         = 0;     // row-id counter for #abSegmentsBody rows
    let AB_PASSENGERS      = [];    // [{ name, passport_no, exists, traveler_sys_id, traveler_name }]

    function atOpenAddBooking() {
        document.getElementById('workListPane').classList.add('hidden');
        document.getElementById('bookingListPane').classList.add('hidden');
        document.getElementById('addBookingPane').classList.remove('hidden');
        atAbResetForm();
        atAbResetModalState();
        atAbSetupDropZone();
        atAbSetupClientCopyDropZone();
        atAbLoadSuggestions();
    }

    // ── Suggested Clients / Suggested Work sidebar ──────────────────
    let AB_SUGGESTED_CLIENTS = null;
    let AB_SUGGESTED_WORKS   = null;

    async function atAbLoadSuggestions() {
        const clientsEl = document.getElementById('abSuggestedClients');
        const worksEl   = document.getElementById('abSuggestedWorks');
        if (!clientsEl || !worksEl) return; // hidden below xl breakpoint
        try {
            const res  = await fetch(AIR_TICKETS_API + '?action=suggest_clients_works', { credentials: 'include' });
            const json = await res.json();
            if (json.status !== 'success') throw new Error(json.message || 'load failed');
            AB_SUGGESTED_CLIENTS = Array.isArray(json.clients) ? json.clients : [];
            AB_SUGGESTED_WORKS   = Array.isArray(json.works) ? json.works : [];
        } catch (e) {
            console.error(e);
            AB_SUGGESTED_CLIENTS = [];
            AB_SUGGESTED_WORKS   = [];
        }
        atAbRenderSuggestions();
    }

    function atAbRenderSuggestions() {
        const clientsEl = document.getElementById('abSuggestedClients');
        const worksEl   = document.getElementById('abSuggestedWorks');
        if (!clientsEl || !worksEl) return;

        if (!AB_SUGGESTED_CLIENTS || !AB_SUGGESTED_CLIENTS.length) {
            clientsEl.innerHTML = '<p class="text-xs text-gray-300 text-center py-2">কোনো ক্লায়েন্ট পাওয়া যায়নি।</p>';
        } else {
            clientsEl.innerHTML = AB_SUGGESTED_CLIENTS.map(function (c) {
                return '<button type="button" onclick=\'atAbUseSuggestedClient(' + JSON.stringify({ sys_id: c.sys_id, name: c.name }) + ')\' ' +
                       'class="w-full text-left px-2.5 py-2 rounded-lg bg-gray-50 hover:bg-indigo-50 border border-gray-100 hover:border-indigo-200 transition flex items-center justify-between">' +
                       '<span class="text-xs font-medium text-gray-700 truncate">' + esc(c.name || '(no name)') + '</span>' +
                       '<span class="text-[10px] text-gray-400 shrink-0 ml-2">' + (c.count || 0) + ' work' + ((c.count || 0) === 1 ? '' : 's') + '</span>' +
                       '</button>';
            }).join('');
        }

        if (!AB_SUGGESTED_WORKS || !AB_SUGGESTED_WORKS.length) {
            worksEl.innerHTML = '<p class="text-xs text-gray-300 text-center py-2">কোনো Work পাওয়া যায়নি।</p>';
        } else {
            worksEl.innerHTML = AB_SUGGESTED_WORKS.map(function (w) {
                var title = w.work_name || w.work_sys_id;
                return '<button type="button" onclick=\'atAbUseSuggestedWork(' + JSON.stringify(w) + ')\' ' +
                       'class="w-full text-left px-2.5 py-2 rounded-lg bg-gray-50 hover:bg-indigo-50 border border-gray-100 hover:border-indigo-200 transition">' +
                       '<div class="text-xs font-medium text-gray-700 truncate">' + esc(title) + '</div>' +
                       (w.client_name ? '<div class="text-[10px] text-gray-400 truncate">' + esc(w.client_name) + '</div>' : '') +
                       '</button>';
            }).join('');
        }
    }

    // Suggested Client clicked — opens the Save modal with that client
    // already selected, skipping the search step entirely (user still
    // picks Existing/New Work and confirms, as usual).
    function atAbUseSuggestedClient(c) {
        atAbOpenSaveModal();
        atAbPickClient(c);
    }

    // Suggested Work clicked — resolves straight to that work (and its
    // client) and saves immediately, skipping the Save modal entirely,
    // per the confirmed requirement.
    async function atAbUseSuggestedWork(w) {
        if (!w || !w.work_sys_id) return;
        atAbResetModalState();
        AB_SELECTED_CLIENT = { sys_id: w.client_sys_id || '', name: w.client_name || '' };
        AB_SELECTED_WORK   = w.work_sys_id;
        await atAbConfirmAndSave();
    }

    function atCloseAddBooking() {
        document.getElementById('addBookingPane').classList.add('hidden');
        document.getElementById('workListPane').classList.remove('hidden');
    }

    // ── Form reset (upload + extracted fields) ─────────────────────
    function atAbResetForm() {
        AB_PENDING_FILE = null;
        document.getElementById('abFileInput').value = '';
        document.getElementById('abUploadedFile').classList.add('hidden');
        document.getElementById('abUploadStatus').classList.add('hidden');
        document.getElementById('abUploadedFilePreviewImg').classList.add('hidden');
        atAbClearClientCopy();
        ['abType','abPnr','abAirline','abCabin','abSeat','abMeal','abAircraft','abDuration',
         'abBaggagePieces','abBaggageKg','abDepTerm','abArrTerm'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.value = id === 'abType' ? 'gds' : '';
        });
        document.getElementById('abCommission').value = 7;
        document.getElementById('abGovt').value = 0.3;
        document.getElementById('abMarkup').value = 0;
        document.getElementById('abFaresBody').innerHTML = '';
        AB_FARE_SEQ = 0;
        atAbAddFareRow(); // start with one empty row
        document.getElementById('abSegmentsBody').innerHTML = '';
        AB_SEG_SEQ = 0;
        atAbRenderSegmentsEmpty();
        AB_PASSENGERS = [];
        atAbRenderPassengers();
        atAbRenderClientPreview();
    }

    // ── Flight Segments (plain, independent — not GDS-panel's) ─────
    function atAbRenderSegmentsEmpty() {
        const empty = document.getElementById('abSegmentsEmpty');
        if (empty) empty.style.display = document.querySelectorAll('#abSegmentsBody tr').length ? 'none' : '';
    }

    function atAbAddSegmentRow(s) {
        s = s || {};
        const id = 'abs' + (AB_SEG_SEQ++);
        const tr = document.createElement('tr');
        tr.id = id;
        tr.innerHTML = `
            <td class="pr-2 py-1"><select class="ab-seg-tag w-16 px-1.5 py-1 border border-gray-200 rounded text-xs">
                <option value="O"${(s.tag||'O')==='O'?' selected':''}>Outbound</option>
                <option value="I"${s.tag==='I'?' selected':''}>Inbound</option>
            </select></td>
            <td class="pr-2 py-1"><input class="ab-seg-flight w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="MU 5819" value="${esc(s.flight||'')}"></td>
            <td class="pr-2 py-1"><input class="ab-seg-cls w-14 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="Y" value="${esc(s.cls||'')}"></td>
            <td class="pr-2 py-1"><input class="ab-seg-date w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="19NOV" value="${esc(s.date||'')}"></td>
            <td class="pr-2 py-1"><input class="ab-seg-route w-24 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="DAC-DXB" value="${esc(s.route||'')}"></td>
            <td class="pr-2 py-1"><input class="ab-seg-dep w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="2200" value="${esc(s.departure||'')}"></td>
            <td class="pr-2 py-1"><input class="ab-seg-arr w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" placeholder="0100" value="${esc(s.arrival||'')}"></td>
            <td class="py-1"><button type="button" onclick="document.getElementById('${id}').remove(); atAbRenderSegmentsEmpty(); atAbRenderClientPreview();" class="text-red-300 hover:text-red-500"><i class="fas fa-times text-xs"></i></button></td>
        `;
        document.getElementById('abSegmentsBody').appendChild(tr);
        atAbRenderSegmentsEmpty();
    }

    function atAbReadSegments() {
        return Array.from(document.querySelectorAll('#abSegmentsBody tr')).map(function (tr) {
            const v = function (cls) { return tr.querySelector('.' + cls)?.value || ''; };
            return {
                tag: v('ab-seg-tag'), flight: v('ab-seg-flight'), cls: v('ab-seg-cls'),
                date: v('ab-seg-date'), route: v('ab-seg-route'),
                departure: v('ab-seg-dep'), arrival: v('ab-seg-arr'),
            };
        });
    }

    // ── Passengers / Traveler pool match ────────────────────────────
    function atAbRenderPassengers() {
        const body  = document.getElementById('abPassengersBody');
        const empty = document.getElementById('abPassengersEmpty');
        if (!AB_PASSENGERS.length) {
            body.innerHTML = '';
            empty.style.display = '';
            return;
        }
        empty.style.display = 'none';
        body.innerHTML = AB_PASSENGERS.map(function (p, i) {
            const statusHtml = p.checked
                ? (p.exists
                    ? `<span class="inline-flex items-center gap-1 text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded text-[11px] font-semibold"><i class="fas fa-check"></i>${esc(p.traveler_name||'')}</span>`
                    : `<span class="inline-flex items-center gap-1 text-amber-600 bg-amber-50 px-2 py-0.5 rounded text-[11px] font-semibold"><i class="fas fa-triangle-exclamation"></i>নতুন ট্রাভেলার</span>`)
                : `<span class="text-gray-300 text-[11px]">চেক করা হয়নি</span>`;
            const actionHtml = (p.checked && !p.exists)
                ? `<button type="button" onclick="atAbCreateTravelerFor(${i})" class="text-[11px] text-indigo-600 hover:text-indigo-800 font-semibold"><i class="fas fa-user-plus mr-1"></i>Create Traveler</button>`
                : '';
            return `<tr>
                <td class="pr-2 py-1.5">${esc(p.name||'')}</td>
                <td class="pr-2 py-1.5 text-gray-400">${esc(p.passport_no||'—')}</td>
                <td class="pr-2 py-1.5">${statusHtml}</td>
                <td class="py-1.5">${actionHtml}</td>
            </tr>`;
        }).join('');
    }

    async function atAbRecheckTravelers() {
        if (!AB_PASSENGERS.length) return;
        try {
            const res  = await fetch(AIR_TICKETS_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'match_booking_travelers_pool',
                    passengers: AB_PASSENGERS.map(function (p) { return { name: p.name, passport_no: p.passport_no }; }),
                }),
            });
            const json = await res.json();
            if (json.status !== 'success' || !Array.isArray(json.results)) { alert(json.message || 'চেক করা যায়নি।'); return; }
            AB_PASSENGERS = json.results.map(function (r) {
                return {
                    name: r.extracted?.name || '', passport_no: r.extracted?.passport_no || '',
                    checked: true, exists: !!r.exists,
                    traveler_sys_id: r.traveler_sys_id || null, traveler_name: r.traveler_name || null,
                };
            });
            atAbRenderPassengers();
            atAbRenderClientPreview();
        } catch (e) {
            console.error(e);
            alert('নেটওয়ার্ক এরর — চেক করা যায়নি।');
        }
    }

    function atAbCreateTravelerFor(idx) {
        // create-traveler.php has no query-param prefill support — open it
        // in a new tab so this in-progress form isn't lost, then use
        // "Recheck" (atAbRecheckTravelers) once the traveler is created.
        window.open('create-traveler.php', '_blank');
    }

    // ── Fare rows (plain, independent — not GDS-panel's) ───────────
    function atAbAddFareRow(f) {
        f = f || {};
        const id = 'abf' + (AB_FARE_SEQ++);
        const tr = document.createElement('tr');
        tr.id = id;
        tr.innerHTML = `
            <td class="pr-2 py-1"><select class="ab-fare-type w-full px-1.5 py-1 border border-gray-200 rounded text-xs">
                <option value="ADT"${(f.type||'ADT')==='ADT'?' selected':''}>ADT</option>
                <option value="CHD"${f.type==='CHD'?' selected':''}>CHD</option>
                <option value="INF"${f.type==='INF'?' selected':''}>INF</option>
            </select></td>
            <td class="pr-2 py-1"><input type="number" min="0" class="ab-fare-pax w-16 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.pax ?? 1}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="ab-fare-base w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.base_fare ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="ab-fare-taxes w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.taxes ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="ab-fare-gross w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.gross_fare ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" readonly class="ab-fare-comm w-20 px-1.5 py-1 border border-gray-200 rounded text-xs bg-gray-50 text-gray-500" value="${f.commission_a ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" readonly class="ab-fare-govt w-20 px-1.5 py-1 border border-gray-200 rounded text-xs bg-gray-50 text-gray-500" value="${f.govt_tax_b ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="ab-fare-iata w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.iata_charge ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="ab-fare-net w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.net_fare ?? 0}"></td>
            <td class="pr-2 py-1"><input type="number" step="any" class="ab-fare-payable w-20 px-1.5 py-1 border border-gray-200 rounded text-xs" value="${f.payable ?? 0}"></td>
            <td class="pr-2 py-1 whitespace-nowrap text-gray-600 ab-fare-total">BDT 0/-</td>
            <td class="py-1"><button type="button" onclick="document.getElementById('${id}').remove(); atAbCalculateFares(); atAbRenderClientPreview();" class="text-red-300 hover:text-red-500"><i class="fas fa-times text-xs"></i></button></td>
        `;
        document.getElementById('abFaresBody').appendChild(tr);
    }

    function atAbReadFares() {
        return Array.from(document.querySelectorAll('#abFaresBody tr')).map(function (tr) {
            const v = function (cls) { return +(tr.querySelector('.' + cls)?.value || 0); };
            return {
                type: tr.querySelector('.ab-fare-type')?.value || 'ADT',
                pax: v('ab-fare-pax'), base_fare: v('ab-fare-base'), taxes: v('ab-fare-taxes'),
                gross_fare: v('ab-fare-gross'),
                commission_a: v('ab-fare-comm'), govt_tax_b: v('ab-fare-govt'), iata_charge: v('ab-fare-iata'),
                net_fare: v('ab-fare-net'), payable: v('ab-fare-payable'),
            };
        });
    }

    // ── Fare calculation — Commission % / Govt Tax % / Markup % drive
    // Net Fare and Payable per row, same formula as the existing Work
    // Booking tab's air-ticket-price-calculation.php (calculateFare()),
    // ported here verbatim, A(Comm)/B(Govt)/IATA included as their own
    // visible columns (same structure as that page):
    //   A(Comm) = commission_a = round(base_fare  * commissionRate)
    //   B(Govt) = govt_tax_b   = round(gross_fare * govtTaxRate)
    //   IATA    = iata_charge  — a plain editable amount, no rate behind it
    //   net_fare = max(0, round(gross_fare - commission_a + govt_tax_b + iata_charge))
    //   payable  = max(0, round((gross_fare + net_fare) / 2))
    //   total    = payable * pax
    // Markup % has no precedent in that file (it only has Commission +
    // Govt Tax + IATA), so it's kept here as a straightforward markup
    // amount on top of the computed payable: markup_amount = round(gross
    // * markupRate), payable += markup_amount. Runs on every relevant
    // input (base/taxes/gross/iata/commission/govtTax/markup) and always
    // overwrites A(Comm)/B(Govt)/Net Fare/Payable/Total — no manual-edit
    // override, since the whole point of this is the numbers should
    // never go stale.
    function atAbCalculateFares() {
        const commissionRate = (+(document.getElementById('abCommission').value || 0)) / 100;
        const govtTaxRate    = (+(document.getElementById('abGovt').value || 0)) / 100;
        const markupRate     = (+(document.getElementById('abMarkup').value || 0)) / 100;

        document.querySelectorAll('#abFaresBody tr').forEach(function (tr) {
            const base  = +(tr.querySelector('.ab-fare-base')?.value || 0);
            const gross = +(tr.querySelector('.ab-fare-gross')?.value || 0);
            const pax   = +(tr.querySelector('.ab-fare-pax')?.value || 1);
            const iata  = +(tr.querySelector('.ab-fare-iata')?.value || 0);

            const commissionAmt = Math.round(base * commissionRate);
            const govtTaxAmt    = Math.round(gross * govtTaxRate);
            const markupAmt     = Math.round(gross * markupRate);

            const netFare = Math.max(0, Math.round(gross - commissionAmt + govtTaxAmt + iata));
            const payable = Math.max(0, Math.round((gross + netFare) / 2) + markupAmt);
            const total   = payable * pax;

            const commEl  = tr.querySelector('.ab-fare-comm');
            const govtEl  = tr.querySelector('.ab-fare-govt');
            const netEl   = tr.querySelector('.ab-fare-net');
            const payEl   = tr.querySelector('.ab-fare-payable');
            const totalEl = tr.querySelector('.ab-fare-total');
            if (commEl)  commEl.value  = commissionAmt;
            if (govtEl)  govtEl.value  = govtTaxAmt;
            if (netEl)   netEl.value   = netFare;
            if (payEl)   payEl.value   = payable;
            if (totalEl) totalEl.textContent = 'BDT ' + total.toLocaleString('en-US') + '/-';
        });
    }

    // ── Client Copy Preview — the message to actually SEND the client,
    // auto-built from this form's own current fields/segments/fares.
    // Not a file, not an upload — just a generated text template.
    const AB_FARE_TYPE_LABEL = { ADT: 'Adult', CHD: 'Child', INF: 'Infant' };

    function atAbBuildClientPreviewText() {
        const segments = atAbReadSegments();
        const fares     = atAbReadFares();
        const pnr       = (document.getElementById('abPnr').value || '').trim();
        const airline   = (document.getElementById('abAirline').value || '').trim();

        if (!segments.length && !AB_PASSENGERS.length && !fares.length) return '';

        const lines = [];

        // Trip type + route summary from segments (unique routes, in order)
        const uniqRoutes = [];
        segments.forEach(function (s) { if (s.route && uniqRoutes.indexOf(s.route) === -1) uniqRoutes.push(s.route); });
        const hasReturn = segments.some(function (s) { return s.tag === 'I'; }) && segments.some(function (s) { return s.tag === 'O'; });
        lines.push('*' + (hasReturn ? 'Round Trip Ticket' : 'One Way Ticket') + '*');
        if (uniqRoutes.length) {
            // Show as single overall route (first origin -> last destination) to match the example format
            const firstLeg = uniqRoutes[0].split('-');
            const lastLeg  = uniqRoutes[uniqRoutes.length - 1].split('-');
            const from = (firstLeg[0] || '').trim();
            const to   = (lastLeg[1] || lastLeg[0] || '').trim();
            lines.push('Route: ' + from + ' -> ' + to);
        }
        lines.push((AB_PASSENGERS.length || 1) + ' Passenger' + ((AB_PASSENGERS.length > 1) ? 's' : ''));
        lines.push('');

        if (AB_PASSENGERS.length) {
            lines.push('*Passenger Details:*');
            AB_PASSENGERS.forEach(function (p, i) {
                const nameParts = (p.name || '').trim().split(/\s+/);
                lines.push((i + 1) + ' | ' + nameParts.join(' | ') + (p.passport_no ? ' | ' + p.passport_no : ''));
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
                const label = AB_FARE_TYPE_LABEL[f.type] || f.type;
                if (f.gross_fare) lines.push('- ' + label + ': Gross BDT ' + Number(f.gross_fare).toLocaleString('en-US') + ' per person');
                if (f.payable) lines.push('*Payable: BDT ' + Number(f.payable).toLocaleString('en-US') + '/- per person.*');
                totalPayable += (f.payable || 0) * (f.pax || 1);
            });
            if (totalPayable) lines.push('*Total payable: ' + Number(totalPayable).toLocaleString('en-US') + '/-*');
        }

        if (pnr) lines.push('', 'PNR: ' + pnr);

        return lines.join('\n');
    }

    function atAbRenderClientPreview() {
        const box   = document.getElementById('abClientPreviewBox');
        const empty = document.getElementById('abClientPreviewEmpty');
        const text  = atAbBuildClientPreviewText();
        if (!text) {
            box.classList.add('hidden');
            empty.style.display = '';
            return;
        }
        box.textContent = text;
        box.classList.remove('hidden');
        empty.style.display = 'none';
    }

    function atAbCopyClientPreview() {
        const box = document.getElementById('abClientPreviewBox');
        const text = box ? box.textContent : '';
        if (!text) return;
        navigator.clipboard.writeText(text).then(function () {
            const btn = document.querySelector('[onclick="atAbCopyClientPreview()"]');
            if (btn) {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check mr-1"></i>Copied';
                setTimeout(function () { btn.innerHTML = orig; }, 1500);
            }
        }).catch(function (e) { console.error(e); alert('কপি করা যায়নি।'); });
    }

    // ── Upload box: click / drag-drop / paste ──────────────────────
    function atAbSetupDropZone() {
        const zone = document.getElementById('abDropZone');
        if (zone.dataset.wired) return; // only wire listeners once
        zone.dataset.wired = '1';
        zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('border-indigo-300','bg-indigo-50/40'); });
        zone.addEventListener('dragleave', function () { zone.classList.remove('border-indigo-300','bg-indigo-50/40'); });
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('border-indigo-300','bg-indigo-50/40');
            const f = e.dataTransfer.files && e.dataTransfer.files[0];
            if (f) atAbFileChosen(f);
        });
        document.addEventListener('paste', function (e) {
            if (document.getElementById('addBookingPane').classList.contains('hidden')) return; // only while this flow is open
            const items = e.clipboardData && e.clipboardData.items;
            if (!items) return;
            for (const item of items) {
                if (item.kind === 'file') {
                    const f = item.getAsFile();
                    if (f) { atAbFileChosen(f); break; }
                }
            }
        });
    }

    function atAbClearFile() {
        AB_PENDING_FILE = null;
        document.getElementById('abFileInput').value = '';
        document.getElementById('abUploadedFile').classList.add('hidden');
    }

    async function atAbFileChosen(file) {
        if (!file) return;
        const statusEl = document.getElementById('abUploadStatus');
        statusEl.classList.remove('hidden');
        document.getElementById('abUploadedFile').classList.add('hidden');
        try {
            const fd = new FormData();
            fd.append('action', 'preview_extract_booking_file'); // matches booking.js's own atBUploadNewFile() call pattern
            fd.append('file', file);
            fd.append('kind', 'booking_copy');
            const res  = await fetch(AIR_TICKETS_API, {
                method: 'POST', credentials: 'include', body: fd,
            });
            const json = await res.json();
            statusEl.classList.add('hidden');
            if (json.status !== 'success') { alert(json.message || 'আপলোড/এক্সট্র্যাক্ট করা যায়নি।'); return; }

            AB_PENDING_FILE = {
                temp_token: json.temp_token, name: json.file_name, mime_type: json.mime_type,
                previewUrl: URL.createObjectURL(file),
            };
            document.getElementById('abUploadedFileName').textContent = json.file_name || file.name;
            document.getElementById('abUploadedFile').classList.remove('hidden');

            const linkEl = document.getElementById('abUploadedFilePreviewLink');
            const imgEl  = document.getElementById('abUploadedFilePreviewImg');
            if (linkEl) linkEl.href = AB_PENDING_FILE.previewUrl;
            if (imgEl) {
                if ((json.mime_type || file.type || '').indexOf('image/') === 0) {
                    imgEl.classList.remove('hidden');
                    const img = imgEl.querySelector('img');
                    if (img) img.src = AB_PENDING_FILE.previewUrl;
                } else {
                    imgEl.classList.add('hidden');
                }
            }

            if (json.extracted && json.extracted_data) atAbFillExtracted(json.extracted_data);
        } catch (e) {
            console.error(e);
            statusEl.classList.add('hidden');
            alert('নেটওয়ার্ক এরর — আপলোড করা যায়নি।');
        }
    }

    function atAbFillExtracted(d) {
        const set = function (id, v) { const el = document.getElementById(id); if (el && v !== undefined && v !== null && v !== '') el.value = v; };
        set('abPnr', d.pnr);
        set('abAirline', d.airline);
        set('abCabin', d.cabin);
        set('abSeat', d.seat);
        set('abMeal', d.meal);
        set('abAircraft', d.aircraft);
        set('abDuration', d.duration);
        set('abBaggagePieces', d.baggage_pieces);
        set('abBaggageKg', d.baggage_kg);
        set('abDepTerm', d.departure_terminal);
        set('abArrTerm', d.arrival_terminal);

        if (Array.isArray(d.fares) && d.fares.length) {
            document.getElementById('abFaresBody').innerHTML = '';
            d.fares.forEach(atAbAddFareRow);
            atAbCalculateFares();
        }

        if (Array.isArray(d.segments) && d.segments.length) {
            document.getElementById('abSegmentsBody').innerHTML = '';
            AB_SEG_SEQ = 0;
            d.segments.forEach(atAbAddSegmentRow);
            atAbRenderSegmentsEmpty();
        }

        if (Array.isArray(d.passengers) && d.passengers.length) {
            AB_PASSENGERS = d.passengers.map(function (p) {
                return { name: p.name || '', passport_no: p.passport_no || '', checked: false, exists: false, traveler_sys_id: null, traveler_name: null };
            });
            atAbRenderPassengers();
            atAbRecheckTravelers(); // auto-verify against the traveler pool
        }

        atAbRenderClientPreview();
    }

    // ── Client Copy / Verification upload (upload + preview only — no
    // extraction call; this is just the copy to be sent to the client) ──
    function atAbSetupClientCopyDropZone() {
        const zone = document.getElementById('abClientCopyZone');
        if (!zone || zone.dataset.wired) return;
        zone.dataset.wired = '1';
        zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('border-indigo-300','bg-indigo-50/40'); });
        zone.addEventListener('dragleave', function () { zone.classList.remove('border-indigo-300','bg-indigo-50/40'); });
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('border-indigo-300','bg-indigo-50/40');
            const f = e.dataTransfer.files && e.dataTransfer.files[0];
            if (f) atAbClientCopyChosen(f);
        });
    }

    async function atAbClientCopyChosen(file) {
        if (!file) return;
        const statusEl = document.getElementById('abClientCopyStatus');
        statusEl.classList.remove('hidden');
        document.getElementById('abClientCopyFile').classList.add('hidden');
        document.getElementById('abClientCopyVerifyResult').classList.add('hidden');
        try {
            const fd = new FormData();
            fd.append('action', 'preview_extract_booking_file');
            fd.append('file', file);
            fd.append('kind', 'client_conversation');
            fd.append('pending_booking_data', JSON.stringify(atAbCurrentBookingDataForVerify()));
            const res  = await fetch(AIR_TICKETS_API, { method: 'POST', credentials: 'include', body: fd });
            const json = await res.json();
            statusEl.classList.add('hidden');
            if (json.status !== 'success') { alert(json.message || 'আপলোড করা যায়নি।'); return; }

            const previewUrl = URL.createObjectURL(file);
            AB_PENDING_CLIENT_COPY = { temp_token: json.temp_token, name: json.file_name || file.name, mime_type: json.mime_type || file.type, previewUrl: previewUrl };

            document.getElementById('abClientCopyFileName').textContent = AB_PENDING_CLIENT_COPY.name;
            document.getElementById('abClientCopyPreviewLink').href = previewUrl;
            document.getElementById('abClientCopyFile').classList.remove('hidden');

            const imgEl = document.getElementById('abClientCopyPreviewImg');
            if ((AB_PENDING_CLIENT_COPY.mime_type || '').indexOf('image/') === 0) {
                imgEl.classList.remove('hidden');
                const img = imgEl.querySelector('img');
                if (img) img.src = previewUrl;
            } else {
                imgEl.classList.add('hidden');
            }

            // Upload already ran the AI comparison (kind=client_conversation
            // + pending_booking_data) — show its verdict immediately instead
            // of making the user press Verify separately right after upload.
            if (json.extracted && json.extracted_data) atAbRenderVerifyResult(json.extracted_data);
        } catch (e) {
            console.error(e);
            statusEl.classList.add('hidden');
            alert('নেটওয়ার্ক এরর — আপলোড করা যায়নি।');
        }
    }

    function atAbClearClientCopy() {
        AB_PENDING_CLIENT_COPY = null;
        const input = document.getElementById('abClientCopyInput');
        if (input) input.value = '';
        const fileBox = document.getElementById('abClientCopyFile');
        if (fileBox) fileBox.classList.add('hidden');
        const imgEl = document.getElementById('abClientCopyPreviewImg');
        if (imgEl) imgEl.classList.add('hidden');
        const resultEl = document.getElementById('abClientCopyVerifyResult');
        if (resultEl) resultEl.classList.add('hidden');
    }

    // Snapshot of this form's own current data, in the shape
    // preview_extract_booking_file's client_conversation branch expects
    // for comparison (pnr/airline/segments/total_payable).
    function atAbCurrentBookingDataForVerify() {
        const fares = atAbReadFares();
        const totalPayable = fares.reduce(function (s, f) { return s + (f.payable || 0) * (f.pax || 1); }, 0);
        return {
            pnr: document.getElementById('abPnr').value || '',
            airline: document.getElementById('abAirline').value || '',
            segments: atAbReadSegments(),
            total_payable: totalPayable,
        };
    }

    function atAbRenderVerifyResult(d) {
        const el = document.getElementById('abClientCopyVerifyResult');
        if (!el) return;
        el.classList.remove('hidden');
        if (d.matches_booking === true) {
            el.className = 'mt-2 text-xs font-semibold px-3 py-2 rounded-lg bg-emerald-50 text-emerald-700';
            el.innerHTML = '<i class="fas fa-circle-check mr-1"></i>Client Copy Verified';
        } else if (d.matches_booking === false) {
            const list = Array.isArray(d.discrepancies) && d.discrepancies.length
                ? '<ul class="list-disc list-inside mt-1 font-normal">' + d.discrepancies.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>'
                : '';
            el.className = 'mt-2 text-xs font-semibold px-3 py-2 rounded-lg bg-amber-50 text-amber-700';
            el.innerHTML = '<i class="fas fa-triangle-exclamation mr-1"></i>মিলছে না' + list;
        } else {
            // No comparison data was available (e.g. form was still empty
            // at upload time) — just the transcript was read.
            el.className = 'mt-2 text-xs font-semibold px-3 py-2 rounded-lg bg-gray-50 text-gray-500';
            el.innerHTML = '<i class="fas fa-circle-info mr-1"></i>আগে বুকিং-এর ডাটা পূরণ করুন, তারপর Verify চাপুন।';
        }
    }

    async function atAbVerifyClientCopy() {
        if (!AB_PENDING_CLIENT_COPY) { alert('আগে একটা ফাইল আপলোড করুন।'); return; }
        const statusEl = document.getElementById('abClientCopyVerifyStatus');
        const resultEl = document.getElementById('abClientCopyVerifyResult');
        statusEl.classList.remove('hidden');
        resultEl.classList.add('hidden');
        try {
            const res  = await fetch(AIR_TICKETS_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'verify_client_copy',
                    temp_token: AB_PENDING_CLIENT_COPY.temp_token,
                    mime_type: AB_PENDING_CLIENT_COPY.mime_type,
                    pending_booking_data: atAbCurrentBookingDataForVerify(),
                }),
            });
            const json = await res.json();
            statusEl.classList.add('hidden');
            if (json.status !== 'success') { alert(json.message || 'ভেরিফাই করা যায়নি।'); return; }
            atAbRenderVerifyResult(json.result || {});
        } catch (e) {
            console.error(e);
            statusEl.classList.add('hidden');
            alert('নেটওয়ার্ক এরর — ভেরিফাই করা যায়নি।');
        }
    }

    // ── Step 2: Save-time modal (Client → Existing/New Work) ───────
    function atAbOpenSaveModal() {
        atAbResetModalState();
        document.getElementById('abSaveModalOverlay').classList.remove('hidden');
    }

    function atAbCloseSaveModal() {
        document.getElementById('abSaveModalOverlay').classList.add('hidden');
    }

    function atAbResetModalState() {
        AB_SELECTED_CLIENT = null;
        AB_SELECTED_WORK   = null;
        document.getElementById('abClientSearch').value = '';
        document.getElementById('abClientSearch').disabled = false;
        document.getElementById('abClientDropdown').classList.add('hidden');
        document.getElementById('abSelectedClient').classList.add('hidden');
        document.getElementById('abStepWorkChoice').classList.add('hidden');
        document.getElementById('abExistingWorkBox').classList.add('hidden');
        document.getElementById('abNewWorkBox').classList.add('hidden');
        document.getElementById('abNewWorkTitle').value = '';
        atAbUpdateConfirmBtn();
    }

    function atAbUpdateConfirmBtn() {
        const ready = !!AB_SELECTED_CLIENT && (
            !!AB_SELECTED_WORK ||
            (document.getElementById('abNewWorkBox').classList.contains('hidden') === false &&
             (document.getElementById('abNewWorkTitle').value || '').trim() !== '')
        );
        document.getElementById('abConfirmBtn').disabled = !ready;
    }

    async function atAbFilterClients() {
        const q = (document.getElementById('abClientSearch').value || '').trim().toLowerCase();
        const dd = document.getElementById('abClientDropdown');
        if (!q) { dd.classList.add('hidden'); dd.innerHTML = ''; return; }

        if (AB_ALL_CLIENTS === null) {
            try {
                const res  = await fetch(ALL_CLIENTS_API, { credentials: 'include' });
                const json = await res.json();
                AB_ALL_CLIENTS = (json.success && Array.isArray(json.clients)) ? json.clients : [];
            } catch (e) { console.error(e); AB_ALL_CLIENTS = []; }
        }

        // Client row shape comes straight from `SELECT * FROM clients` —
        // go by common column names rather than assuming one exact schema.
        // clients.phone is itself a JSON blob {"primary_no":"...","secondary_no":[...]}
        // (see create-client.php's own write logic), so it must be parsed,
        // never displayed as a raw string.
        const phoneOf = function (c) {
            const raw = c.phone || c.mobile || '';
            if (!raw) return '';
            if (typeof raw === 'object') return raw.primary_no || (Array.isArray(raw.secondary_no) ? raw.secondary_no[0] : '') || '';
            try {
                const parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') return parsed.primary_no || (Array.isArray(parsed.secondary_no) ? parsed.secondary_no[0] : '') || '';
            } catch (e) { /* not JSON — a plain phone string, use as-is */ }
            return raw;
        };

        const matches = AB_ALL_CLIENTS.filter(function (c) {
            const name  = c.name || c.client_name || '';
            const phone = phoneOf(c);
            return (name + ' ' + phone).toLowerCase().indexOf(q) !== -1;
        }).slice(0, 20);

        // "+ নতুন Client তৈরি করুন" / Refresh now live as compact icon
        // buttons at the top, next to the modal heading — not repeated
        // in the dropdown footer anymore.
        if (!matches.length) {
            dd.innerHTML = '<div class="px-3 py-2 text-xs text-gray-400">No client matched.</div>';
            dd.classList.remove('hidden');
            return;
        }
        dd.innerHTML = matches.map(function (c) {
            const name  = c.name || c.client_name || '(no name)';
            const sysId = c.sys_id || c.client_sys_id || '';
            const phone = phoneOf(c);
            return '<button type="button" onclick=\'atAbPickClient(' + JSON.stringify({ sys_id: sysId, name: name }) + ')\' ' +
                   'class="w-full text-left px-3 py-2 text-sm hover:bg-indigo-50 flex items-center justify-between">' +
                   '<span class="font-medium text-gray-700">' + esc(name) + '</span>' +
                   (phone ? '<span class="text-xs text-gray-400">' + esc(phone) + '</span>' : '') +
                   '</button>';
        }).join('');
        dd.classList.remove('hidden');
    }

    // Opens Client creation in a new tab, keeping this in-progress booking
    // form intact (same pattern as atAbCreateTravelerFor). The new client
    // then just needs a Refresh + re-search here to show up.
    function atAbOpenCreateClient() {
        window.open('create-client.php', '_blank');
    }

    async function atAbRefreshClients() {
        AB_ALL_CLIENTS = null; // force a fresh fetch on next filter
        await atAbFilterClients();
    }

    function atAbPickClient(c) {
        AB_SELECTED_CLIENT = c;
        AB_SELECTED_WORK = null;
        document.getElementById('abClientDropdown').classList.add('hidden');
        document.getElementById('abClientSearch').disabled = true;
        document.getElementById('abSelectedClientName').textContent = c.name;
        document.getElementById('abSelectedClient').classList.remove('hidden');
        document.getElementById('abStepWorkChoice').classList.remove('hidden');
        AB_ALL_WORKS = null; // re-filter fresh for this client next time Existing is opened
        document.getElementById('abExistingWorkBox').classList.add('hidden');
        document.getElementById('abNewWorkBox').classList.add('hidden');
        atAbUpdateConfirmBtn();
    }

    function atAbClearClient() {
        atAbResetModalState();
    }

    function atAbChooseExisting() {
        document.getElementById('abChooseExistingBtn').classList.add('bg-indigo-50', 'border-indigo-300', 'text-indigo-700');
        document.getElementById('abChooseNewBtn').classList.remove('bg-indigo-50', 'border-indigo-300', 'text-indigo-700');
        document.getElementById('abNewWorkBox').classList.add('hidden');
        document.getElementById('abExistingWorkBox').classList.remove('hidden');
        AB_SELECTED_WORK = null;
        atAbUpdateConfirmBtn();
        atAbLoadExistingWorks();
    }

    function atAbChooseNew() {
        document.getElementById('abChooseNewBtn').classList.add('bg-indigo-50', 'border-indigo-300', 'text-indigo-700');
        document.getElementById('abChooseExistingBtn').classList.remove('bg-indigo-50', 'border-indigo-300', 'text-indigo-700');
        document.getElementById('abExistingWorkBox').classList.add('hidden');
        document.getElementById('abNewWorkBox').classList.remove('hidden');
        AB_SELECTED_WORK = null;
        atAbUpdateConfirmBtn();
        document.getElementById('abNewWorkTitle').focus();
        atAbFetchTitleSuggestions();
    }

    async function atAbFetchTitleSuggestions() {
        const wrap    = document.getElementById('abTitleSuggestions');
        const loading = document.getElementById('abTitleSuggestLoading');
        if (!wrap) return;
        wrap.classList.add('hidden');
        wrap.innerHTML = '';
        if (loading) loading.classList.remove('hidden');
        try {
            const res  = await fetch(AIR_TICKETS_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'suggest_work_titles',
                    client_name: AB_SELECTED_CLIENT ? AB_SELECTED_CLIENT.name : '',
                    airline: document.getElementById('abAirline').value,
                    pnr: document.getElementById('abPnr').value,
                    segments: atAbReadSegments(),
                }),
            });
            const json = await res.json();
            if (loading) loading.classList.add('hidden');
            if (json.status !== 'success' || !Array.isArray(json.titles) || !json.titles.length) return;
            wrap.innerHTML = json.titles.map(function (t) {
                return '<button type="button" onclick=\'atAbPickTitleSuggestion(' + JSON.stringify(t) + ')\' ' +
                       'class="text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-700 px-2.5 py-1 rounded-full border border-indigo-100 transition">' + esc(t) + '</button>';
            }).join('');
            wrap.classList.remove('hidden');
        } catch (e) {
            console.error(e);
            if (loading) loading.classList.add('hidden');
        }
    }

    function atAbPickTitleSuggestion(title) {
        const input = document.getElementById('abNewWorkTitle');
        input.value = title; // still freely editable afterward
        atAbUpdateConfirmBtn();
    }

    async function atAbLoadExistingWorks() {
        const statusEl = document.getElementById('abExistingWorkStatus');
        const listEl   = document.getElementById('abExistingWorkList');
        statusEl.textContent = 'Loading works…';
        statusEl.classList.remove('hidden');
        listEl.innerHTML = '';
        try {
            if (AB_ALL_WORKS === null) {
                const res  = await fetch(ALL_WORKS_API, { credentials: 'include' });
                const json = await res.json();
                AB_ALL_WORKS = (json.status === 'success' && Array.isArray(json.works)) ? json.works : [];
            }
            // Only this client's works, and only ones that already carry
            // the air_ticket service.
            const mine = AB_ALL_WORKS.filter(function (w) {
                const ci  = w.client_info || {};
                const svc = Array.isArray(w.service_type) ? w.service_type : [];
                const sameClient = (ci.sys_id && ci.sys_id === AB_SELECTED_CLIENT.sys_id) || (ci.name === AB_SELECTED_CLIENT.name);
                return sameClient && svc.indexOf('air_ticket') !== -1;
            });
            if (!mine.length) {
                statusEl.textContent = 'এই ক্লায়েন্টের কোনো Air Ticket Work পাওয়া যায়নি — New Work বেছে নিন।';
                return;
            }
            statusEl.classList.add('hidden');
            listEl.innerHTML = mine.map(function (w) {
                // work_name can be blank for a work created via the plain
                // "walk-in" store.php path (it only sets instruction.text,
                // not work_name) — fall back to that.
                var title = w.work_name || (w.instruction && w.instruction.text) || w.sys_id;
                return '<button type="button" onclick=\'atAbPickExistingWork(' + JSON.stringify(w.sys_id) + ')\' ' +
                       'class="at-ab-work-row w-full text-left bg-gray-50 hover:bg-indigo-50 border border-gray-200 hover:border-indigo-300 rounded-lg px-3 py-2.5 transition" data-sys-id="' + esc(w.sys_id) + '">' +
                       '<div class="text-sm font-semibold text-gray-700">' + esc(title) + '</div>' +
                       '<div class="text-xs text-gray-400">' + esc(w.sys_id) + '</div>' +
                       '</button>';
            }).join('');
        } catch (e) {
            console.error(e);
            statusEl.textContent = 'Network error while loading works.';
        }
    }

    function atAbPickExistingWork(workSysId) {
        AB_SELECTED_WORK = workSysId;
        document.querySelectorAll('.at-ab-work-row').forEach(function (el) {
            el.classList.toggle('border-indigo-400', el.dataset.sysId === workSysId);
            el.classList.toggle('bg-indigo-50', el.dataset.sysId === workSysId);
        });
        atAbUpdateConfirmBtn();
    }

    document.addEventListener('input', function (e) {
        if (e.target && e.target.id === 'abNewWorkTitle') atAbUpdateConfirmBtn();
        // Any edit inside the Add Booking pane's own fields/segments/fares
        // keeps the Client Copy Preview text in sync. Fare calculation
        // (Commission/Govt Tax/Markup -> Net/Payable) runs first so the
        // preview always reflects the freshly-computed numbers.
        if (e.target && e.target.closest && e.target.closest('#addBookingPane') && !document.getElementById('addBookingPane').classList.contains('hidden')) {
            atAbCalculateFares();
            atAbRenderClientPreview();
        }
    });

    // ── Step 4: Confirm & Save ──────────────────────────────────────
    // Resolves the real Work (create if "New Work" was chosen, otherwise
    // use the picked existing one), inits the air_tickets row for it,
    // then calls save_booking DIRECTLY with THIS form's own current
    // field values — no atSaveQ, no ww-air-tickets module involved at
    // all. This is the only point anything gets written to the server.
    async function atAbConfirmAndSave() {
        const btn = document.getElementById('abConfirmBtn');
        if (btn.disabled) return;
        btn.disabled = true;
        const origLabel = btn.textContent;
        btn.textContent = 'Saving…';

        try {
            let workSysId = AB_SELECTED_WORK;

            if (!workSysId) {
                const title = (document.getElementById('abNewWorkTitle').value || '').trim();
                const res  = await fetch(CREATE_WORK_API, {
                    method: 'POST', credentials: 'include',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        client_sys_id: AB_SELECTED_CLIENT.sys_id,
                        client_name:   AB_SELECTED_CLIENT.name,
                        services:      ['air_ticket'],
                        instruction:   title, // store.php has no work_name column write — see note where CREATE_WORK_API is used elsewhere
                    }),
                });
                const json = await res.json();
                if (json.status !== 'success' || !json.work_sys_id) {
                    throw new Error(json.message || 'Work তৈরি করা যায়নি।');
                }
                workSysId = json.work_sys_id;
            }

            // air_tickets row must exist before save_booking will accept
            // anything (see endpoints.php's save_booking: "Air ticket
            // record not found. Call init first.") — same as a normal
            // Work's Booking tab does once on first mount.
            const initRes = await fetch(AIR_TICKETS_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'init', work_sys_id: workSysId }),
            });
            const initJson = await initRes.json();
            if (initJson.status !== 'success') throw new Error(initJson.message || 'Could not initialize booking record.');

            const fares = atAbReadFares();
            const grossFare    = fares.reduce((s,f) => s + (f.gross_fare||0) * (f.pax||1), 0);
            const netFare      = fares.reduce((s,f) => s + (f.net_fare||0)   * (f.pax||1), 0);
            const totalPayable = fares.reduce((s,f) => s + (f.payable||0), 0);

            const body = {
                action: 'save_booking',
                work_sys_id: workSysId,
                type: document.getElementById('abType').value,
                pnr: document.getElementById('abPnr').value,
                airline: document.getElementById('abAirline').value,
                cabin: document.getElementById('abCabin').value,
                seat: document.getElementById('abSeat').value,
                meal: document.getElementById('abMeal').value,
                aircraft: document.getElementById('abAircraft').value,
                duration: document.getElementById('abDuration').value,
                baggage_pieces: +(document.getElementById('abBaggagePieces').value || 0),
                baggage_kg: +(document.getElementById('abBaggageKg').value || 0),
                departure_terminal: document.getElementById('abDepTerm').value,
                arrival_terminal: document.getElementById('abArrTerm').value,
                pricing_json: fares,
                segments_json: atAbReadSegments(),
                gross_fare: grossFare,
                net_fare: netFare,
                total_payable: totalPayable,
                form_data: {
                    commission_pct: +(document.getElementById('abCommission').value || 0),
                    govt_pct: +(document.getElementById('abGovt').value || 0),
                    markup_pct: +(document.getElementById('abMarkup').value || 0),
                },
            };
            const pendingAttachments = [];
            if (AB_PENDING_FILE) {
                pendingAttachments.push({
                    temp_token: AB_PENDING_FILE.temp_token,
                    kind: 'booking_copy',
                    name: AB_PENDING_FILE.name,
                    mime_type: AB_PENDING_FILE.mime_type,
                });
            }
            if (AB_PENDING_CLIENT_COPY) {
                pendingAttachments.push({
                    temp_token: AB_PENDING_CLIENT_COPY.temp_token,
                    kind: 'client_conversation',
                    name: AB_PENDING_CLIENT_COPY.name,
                    mime_type: AB_PENDING_CLIENT_COPY.mime_type,
                });
            }
            if (pendingAttachments.length) body.pending_attachments = pendingAttachments;

            const saveRes  = await fetch(AIR_TICKETS_API, {
                method: 'POST', credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body),
            });
            const saveJson = await saveRes.json();
            if (saveJson.status !== 'success') throw new Error(saveJson.message || 'Booking সেভ করা যায়নি।');

            window.location.href = SHOW_WORK_PAGE + '?id=' + encodeURIComponent(workSysId);
        } catch (e) {
            console.error(e);
            alert(e.message || 'Save করা যায়নি।');
            btn.disabled = false;
            btn.textContent = origLabel;
        }
    }

    document.addEventListener('click', function (e) {
        const dd = document.getElementById('abClientDropdown');
        const box = document.getElementById('abClientSearch');
        if (dd && box && !dd.contains(e.target) && e.target !== box) dd.classList.add('hidden');
    });

    atLoadWorks();
    </script>
    </body>
    </html>
    <?php
    exit;
}

// ── Fetch the booking server-side via the existing public lookup
//    action — so the full document renders on first load (no spinner,
//    important for someone who just scanned a QR code). This performs
//    the same token check that protects the public viewer; it is run
//    for BOTH viewer types (see header note above).
$lookupUrl = $ip_port . 'api/air-tickets/endpoints.php?action=get_booking_public'
           . '&id=' . urlencode($bookingSysId) . '&token=' . urlencode($shareToken)
           . ($pubWorkSysId ? '&w=' . urlencode($pubWorkSysId) : '&t=' . urlencode($pubTaskSysId));

$ch = curl_init($lookupUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$lookup = ($response !== false) ? json_decode($response, true) : null;

if ($httpCode !== 200 || !$lookup || ($lookup['status'] ?? '') !== 'success' || empty($lookup['booking'])) {
    http_response_code($httpCode === 403 ? 403 : 400);
    $msg = $lookup['message'] ?? 'This link is invalid or has expired.';
    ?>
    <!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Not Found — TravHub</title>
    <script src="https://cdn.tailwindcss.com"></script></head>
    <body class="bg-gray-50 min-h-screen flex items-center justify-center p-6">
      <div class="text-center max-w-sm">
        <i class="fas fa-circle-exclamation text-4xl text-rose-400 mb-3"></i>
        <p class="text-gray-600"><?php echo h($msg); ?></p>
        <p class="text-xs text-gray-400 mt-3">If you believe this link is incorrect, please contact us directly.</p>
      </div>
    </body></html>
    <?php
    exit;
}

$booking         = $lookup['booking'];
$taskSysId       = $lookup['task_sys_id'] ?? null;
$workSysId       = $lookup['work_sys_id'] ?? null;
$linkedTravelers = $lookup['linked_travelers'] ?? [];

// Important Notices — defaults copied verbatim from the reference
// template's DEFAULT_NOTES, used whenever the booking hasn't customized
// them yet. Editable (by authenticated users only) going forward.
$DEFAULT_NOTES = [
    "Report at the airport at least 3 hours before departure. Check-in closes 60 minutes before departure.",
    "Carry a valid passport (minimum 6 months validity), visa, and a printed or digital copy of this e-ticket.",
    "Names on the ticket must exactly match the passport. Name changes are not permitted after issue.",
    "Flights must be used in order. A missed flight may cancel all onward and return flights.",
    "Changes and refunds are subject to airline fare rules and penalties, plus TravHub service charges.",
    "Please reconfirm flight timings 24 hours before departure; schedules may change at the airline's discretion.",
];
$importantNotices = (!empty($booking['important_notices']) && is_array($booking['important_notices']))
    ? $booking['important_notices']
    : $DEFAULT_NOTES;

// Pricing-summary visibility — default to visible (true) when the key
// is absent (i.e. a booking saved before this feature existed).
$pricingVisible = array_key_exists('pricing_visible', $booking) ? (bool)$booking['pricing_visible'] : true;

/**
 * ── Map the real TravHub booking object into the shape the reference
 *    TravHubTicket.render() engine expects (booking / trip / passengers
 *    / journeys / fare / qr_text). See endpoints.php's at_bookings
 *    schema for the source fields.
 *
 *    NOTES / BEST-GUESS DECISIONS (review before shipping):
 *    - TravHub's booking data model does not split a booking into
 *      multiple "journeys" with per-journey layovers — it just has one
 *      flat `segments_json` array. We treat the WHOLE segments list as
 *      a single journey here. If a booking is later extended to tag
 *      segments with an explicit journey/leg grouping (e.g. outbound vs
 *      return), this function is the one place to extend.
 *    - cabin / aircraft / baggage / duration / departure_terminal /
 *      arrival_terminal / meal / seat are BOOKING-LEVEL fields in this
 *      data model (confirmed requirement) — applied to EVERY segment
 *      here, not derived per-segment.
 *    - airline is also booking-level (segments_json has no per-segment
 *      airline field in this schema) — used for every segment's airline.
 *    - Passenger names/passport numbers are not stored directly on the
 *      booking object in this data model (TravHub links travelers via a
 *      separate travelers table/relationship, not inline on booking
 *      JSON) — $booking['pax'] here typically holds fare-bucket data
 *      (ADT/CHD/INF counts), not named passengers. We render whatever
 *      is actually available and fall back to an empty passengers
 *      section rather than fabricating names. A human should revisit
 *      this once real traveler-linking data is available to wire in
 *      actual passenger rows (name / ticket_no / passport).
 */
// Baggage allowance display (confirmed requirement): the booking stores
// piece count and weight-in-KG as two separate numeric fields, because a
// Booking Copy may print either one alone or both together. Combine them
// here, at render time, into one line: pieces alone → "2 Pieces", KG
// alone → "30 KG", both → "2 Pieces (30 KG)", neither → "" (renderer
// already falls back to the usual placeholder for an empty value).
function _formatBaggage($pieces, $kg): string {
    $pieces = (int)($pieces ?? 0);
    $kg     = (float)($kg ?? 0);
    $pieceStr = $pieces > 0 ? $pieces . ' ' . ($pieces === 1 ? 'Piece' : 'Pieces') : '';
    $kgStr    = $kg > 0 ? (rtrim(rtrim((string)$kg, '0'), '.') . ' KG') : '';
    if ($pieceStr !== '' && $kgStr !== '') return $pieceStr . ' (' . $kgStr . ')';
    return $pieceStr !== '' ? $pieceStr : $kgStr;
}

function mapBookingToTicketData(array $booking, array $importantNotices, bool $pricingVisible, array $linkedTravelers = []): array {
    $pnr = $booking['pnr'] ?? '';

    // ── booking ──
    $statusMap = [
        'tentative' => 'HOLD',
        'confirmed' => 'CONFIRMED',
        'cancelled' => 'CANCELLED',
    ];
    $statusKey = strtolower($booking['status'] ?? 'tentative');

    // "Issued By" must NEVER show the staff member's real name to a
    // client (confirmed requirement) — always "TravHub" plus a short
    // code: the last 3-4 digits of the creating employee's user_id.
    // created_by_id was only just added to new bookings going forward;
    // an older booking saved before this change has no id to show, so
    // it falls back to plain "TravHub" rather than guessing a code.
    // The field is now also directly in-place editable on the rendered
    // document (confirmed requirement), so an explicitly saved override
    // (booking['issued_by']) takes priority over the derived code.
    $createdById = (string)($booking['created_by_id'] ?? '');
    $issuedBy = 'TravHub';
    if ($createdById !== '') {
        $issuedBy = 'TravHub-' . substr($createdById, -4);
    }
    if (!empty($booking['issued_by'])) {
        $issuedBy = $booking['issued_by'];
    }

    $ticketBooking = [
        'pnr'         => $pnr,
        'airline_ref' => !empty($booking['airline_ref']) ? $booking['airline_ref'] : $pnr,
        'issue_date'  => $booking['created_at'] ?? '',
        'issued_by'   => $issuedBy,
        // 'status' stays the raw HOLD/CONFIRMED/CANCELLED key so the
        // JS pill keeps its existing colour logic (pillClass() matches
        // on this word) — but the TEXT shown inside the pill is always
        // "Booking" at this stage (confirmed requirement: the stage
        // pill should read "Booking", not "Hold"/"Confirmed").
        'status'       => $statusMap[$statusKey] ?? strtoupper($statusKey),
        'status_label' => 'Booking',
    ];

    // ── trip ──
    $typeLabel = ($booking['type'] ?? 'gds') === 'soto' ? 'SOTO' : 'GDS';
    $ticketTrip = ['type' => $typeLabel];

    // ── segments → journeys, grouped by leg tag ──
    // Each segment is tagged by the user in the Flight Segments editor
    // (Leg column) as Outbound ("O"/"D"...) or Inbound/Return
    // ("I"/"R"...) — a real per-segment choice the user makes, not an
    // auto-detected guess (booking-copy extraction has no reliable way
    // to know direction). Consecutive segments sharing the same O/I
    // group are ONE journey, with the stop between them shown as a
    // "Transit in X" layover — e.g. Dhaka→Kunming + Kunming→Shanghai,
    // both tagged O, become one "Outbound" journey with Kunming as
    // transit. The boundary between the LAST segment of one group and
    // the FIRST segment of the next group is a journey change, not a
    // transit (e.g. the last Outbound leg's arrival and the first
    // Inbound leg's departure, even when they're the same city like
    // Shanghai→Shanghai, never get a transit pill between them).
    // A booking with no tag at all (older bookings, or the SOTO flow,
    // which has no tag) has every segment share group key '' and simply
    // falls into one journey exactly as before — fully backward
    // compatible.
    $segments = is_array($booking['segments_json'] ?? null) ? $booking['segments_json'] : [];
    $legGroups = []; // ordered list of ['key' => 'O'|'I'|'', 'segs' => [raw seg, ...]]
    foreach ($segments as $seg) {
        $tag = strtoupper((string)($seg['tag'] ?? ''));
        $firstChar = $tag !== '' ? $tag[0] : '';
        // Normalize: O/D (outbound/departure-leg conventions) → 'O',
        // I/R (inbound/return-leg conventions) → 'I', anything else/blank → ''.
        if ($firstChar === 'O' || $firstChar === 'D') {
            $legKey = 'O';
        } elseif ($firstChar === 'I' || $firstChar === 'R') {
            $legKey = 'I';
        } else {
            $legKey = '';
        }
        $last = count($legGroups) - 1;
        if ($last >= 0 && $legGroups[$last]['key'] === $legKey) {
            $legGroups[$last]['segs'][] = $seg;
        } else {
            $legGroups[] = ['key' => $legKey, 'segs' => [$seg]];
        }
    }

    $ticketJourneys = [];
    foreach ($legGroups as $gi => $group) {
        $mappedSegments = [];
        foreach ($group['segs'] as $seg) {
        // route is stored as "FROM-TO" (IATA codes, or city names as a
        // fallback when extraction couldn't resolve a code).
        $routeParts = explode('-', (string)($seg['route'] ?? ''), 2);
        $fromCode = trim($routeParts[0] ?? '');
        $toCode   = trim($routeParts[1] ?? '');

        // date is DDMMM (e.g. "21AUG"); departure/arrival are 24h HHMM.
        $segDate = $seg['date'] ?? '';
        $fmtTime = function ($hhmm) {
            $hhmm = preg_replace('/\D/', '', (string)$hhmm);
            if (strlen($hhmm) !== 4) return $hhmm;
            return substr($hhmm, 0, 2) . ':' . substr($hhmm, 2, 2);
        };

        $mappedSegments[] = [
            'airline'  => $booking['airline'] ?? '',
            // flight number IS directly in-place editable on the rendered
            // document (route codes and dates are not — confirmed
            // requirement) — update_booking's 'segments' handler writes
            // straight back into this same seg['flight'] key, so no
            // separate override field is needed here.
            'flight_no' => $seg['flight'] ?? '',
            // ?? first (older bookings saved before these fields existed
            // won't have the key at all — undefined-array-key warning
            // otherwise), then ?: for the "present but empty string" case.
            'cabin'    => ($booking['cabin']    ?? '') ?: ($seg['cls'] ?? ''),   // booking-level, falls back to segment cls if extraction only found that
            'aircraft' => ($booking['aircraft'] ?? '') ?: '',
            'from'     => [
                'code' => $fromCode, 'city' => $fromCode, 'terminal' => $booking['departure_terminal'] ?? '',
                'time' => $fmtTime($seg['departure'] ?? ''), 'date' => $segDate,
            ],
            'to'       => [
                'code' => $toCode, 'city' => $toCode, 'terminal' => $booking['arrival_terminal'] ?? '',
                'time' => $fmtTime($seg['arrival'] ?? ''), 'date' => $segDate,
            ],
            'duration' => ($booking['duration'] ?? '') ?: '',
            'baggage'  => _formatBaggage($booking['baggage_pieces'] ?? 0, $booking['baggage_kg'] ?? 0),
            'seats'    => ($booking['seat']     ?? '') ?: 'N/A',   // explicit N/A when no seat assigned (confirmed requirement)
            'meal'     => ($booking['meal']     ?? '') ?: 'No Meal',
        ];
        }

        if (!$mappedSegments) continue;

        // Layover between segment k-1 and k WITHIN this one journey: the
        // arrival city of the previous segment is always the departure
        // city of the next one here (that's what makes them one group),
        // so the "layover" is simply a note naming that stop — matches
        // the confirmed requirement that Kunming shows as a transit
        // point, not as the end of one journey and the start of another.
        $layovers = [];
        for ($k = 1; $k < count($mappedSegments); $k++) {
            $stopCode = $mappedSegments[$k]['from']['code'] ?? '';
            $layovers[] = $stopCode !== '' ? "Transit in {$stopCode}" : "Transit";
        }

        // Label: when tags exist, "O" is Outbound and "I" is Return —
        // this is the user's own per-segment Outbound/Inbound choice
        // from the Flight Segments editor, not a guess. No tag (older
        // bookings, or SOTO) → generic "Itinerary" label, unchanged.
        $legLabelMap = ['O' => 'Outbound', 'I' => 'Return'];
        if (count($legGroups) > 1 && isset($legLabelMap[$group['key']])) {
            $journeyLabel = $legLabelMap[$group['key']];
        } elseif ($typeLabel === 'SOTO') {
            $journeyLabel = $booking['title'] ?? 'Itinerary';
        } else {
            $journeyLabel = 'Itinerary';
        }

        $ticketJourneys[] = [
            'label'          => $journeyLabel,
            'date'           => $mappedSegments[0]['from']['date'] ?? '',
            'total_duration' => ($booking['duration'] ?? '') ?: '',
            'segments'       => $mappedSegments,
            'layovers'       => $layovers,
        ];
    }

    // ── passengers ──
    // See function docblock — no named-passenger data is reliably
    // available on the booking object in this data model yet. We only
    // emit rows when something usable exists in $booking['pax'];
    // otherwise an empty array (the template section will simply show
    // no rows rather than crash — validate() below still requires at
    // least one entry, so we synthesize a summary row from the fare
    // pax-type breakdown as a readable placeholder instead of leaving
    // this blank and failing validation).
    $ticketPassengers = [];

    // Priority 1: REAL travelers actually linked to this booking's work
    // (works.traveler_sys_ids, passed in from get_booking_public) — show
    // their real name + passport number instead of a placeholder when a
    // traveler genuinely is linked (confirmed bug: the old code never
    // checked this at all, so it always fell through to the placeholder
    // even when a traveler like আরিক মনসুর was already linked).
    if ($linkedTravelers) {
        foreach ($linkedTravelers as $t) {
            $ticketPassengers[] = [
                'name'      => $t['name'] ?? '(traveler not yet linked)',
                'type'      => 'Adult',
                'ticket_no' => $booking['ticket_nos'] ?? [] ? implode(', ', $booking['ticket_nos']) : '–',
                'passport'  => $t['passport_no'] ?? '',
                'status'    => 'Booking',
            ];
        }
    }

    if (!$ticketPassengers && is_array($booking['pax'] ?? null)) {
        foreach ($booking['pax'] as $p) {
            if (!empty($p['name'])) {
                $ticketPassengers[] = [
                    'name'      => $p['name'],
                    'type'      => $p['type'] ?? 'Adult',
                    'ticket_no' => $p['ticket_no'] ?: '–',
                    'passport'  => $p['passport'] ?? '',
                    'status'    => 'Booking',
                ];
            }
        }
    }
    if (!$ticketPassengers && is_array($booking['pricing_json'] ?? null)) {
        // Fallback: synthesize one summary row per fare-type bucket
        // (e.g. "2 x Adult") so the document still renders meaningfully
        // when no named travelers are linked yet.
        $typeLabels = ['ADT' => 'Adult', 'CHD' => 'Child', 'INF' => 'Infant'];
        foreach ($booking['pricing_json'] as $fare) {
            $count = (int)($fare['pax'] ?? 1);
            $type  = $typeLabels[$fare['type'] ?? 'ADT'] ?? ($fare['type'] ?? 'Adult');
            for ($i = 0; $i < max(1, $count); $i++) {
                $ticketPassengers[] = [
                    'name' => '(traveler not yet linked)', 'type' => $type,
                    'ticket_no' => $booking['ticket_nos'] ?? [] ? implode(', ', $booking['ticket_nos']) : '–',
                    'passport' => '', 'status' => 'Booking',
                ];
            }
        }
    }
    if (!$ticketPassengers) {
        // Absolute fallback so validate() never fails on an empty
        // booking with no fare/pax data at all yet.
        $ticketPassengers[] = ['name' => '(traveler not yet linked)', 'type' => 'Adult', 'ticket_no' => '–', 'passport' => '', 'status' => 'Booking'];
    }

    // ── fare ──
    // Full breakdown (confirmed requirement): Base Fare → Taxes → Gross
    // Fare → Commission(A) → Govt Tax(B) → IATA Charge → Net Fare →
    // Payable, calculated once across every pax-type row in
    // pricing_json (each fare row's amounts are PER-PAX — the editor's
    // "Pax" column — so every amount here is multiplied by that row's
    // pax count before summing, matching the editor's own Total column).
    $currency = $booking['currency'] ?? 'BDT';
    $fareLines = [];
    $typeLabels = ['ADT' => 'Adult', 'CHD' => 'Child', 'INF' => 'Infant'];
    $breakdown = [
        'base_fare'    => 0.0, 'taxes'      => 0.0, 'gross_fare' => 0.0,
        'commission_a' => 0.0, 'govt_tax_b' => 0.0, 'iata_charge' => 0.0,
        'net_fare'     => 0.0, 'payable'    => 0.0,
    ];
    if (is_array($booking['pricing_json'] ?? null) && $booking['pricing_json']) {
        foreach ($booking['pricing_json'] as $fare) {
            $type  = $typeLabels[$fare['type'] ?? 'ADT'] ?? ($fare['type'] ?? 'Adult');
            $pax   = max(1, (int)($fare['pax'] ?? 1));
            $amt   = (float)($fare['payable'] ?? $fare['net_fare'] ?? 0) * $pax;
            $fareLines[] = ['label' => "{$type} x {$pax}", 'amount' => $amt];
            foreach ($breakdown as $key => $val) {
                $breakdown[$key] += (float)($fare[$key] ?? 0) * $pax;
            }
        }
    } else {
        $fareLines[] = ['label' => 'Total Payable', 'amount' => (float)($booking['total_payable'] ?? 0)];
        $breakdown['payable'] = (float)($booking['total_payable'] ?? 0);
    }

    $ticketFare = [
        'currency'  => $currency,
        'lines'     => $fareLines,
        'breakdown' => $breakdown,
        'total'     => (float)($booking['total_payable'] ?? 0) ?: null,
        'note'      => 'Payable amount as recorded by TravHub for this booking.',
    ];
    if ($ticketFare['total'] === null) unset($ticketFare['total']);

    $ticketData = [
        'booking'    => $ticketBooking,
        'trip'       => $ticketTrip,
        'passengers' => $ticketPassengers,
        'journeys'   => $ticketJourneys,
        'fare'       => $ticketFare,
        'notes'      => $importantNotices,
    ];

    // Pricing visibility is enforced server-side here (not just a JS
    // toggle) — when hidden, the fare key is removed entirely from the
    // data sent to the browser, so a public viewer can never reveal it
    // via devtools. The template's validate() requires fare.lines[], so
    // when hiding we keep an empty-but-valid shape instead of omitting
    // the key outright.
    if (!$pricingVisible) {
        $ticketData['fare'] = ['currency' => $currency, 'lines' => [], 'note' => ''];
        $ticketData['fare_hidden'] = true; // flag the renderer can check to skip the section
    }

    return $ticketData;
}

// The QR code INSIDE the rendered document must encode the exact same
// URL as the QR in the outer controls panel (confirmed requirement —
// "এই ভেতরের কিউআর কোড আর বাইরে যে কিউআর কোড আছে দুইটা সেম হবে") rather
// than the renderer's own default "PNR {pnr} | {website}" text. This
// page's own current URL (already built from id/token/t|w, exactly as
// get_booking_share_link mints it) IS that share URL — no need to wait
// on the async fetchShareLink() call, and this also makes the QR correct
// for the PUBLIC viewer, who never calls fetchShareLink() at all.
$scheme        = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$selfShareUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '') . $_SERVER['REQUEST_URI'];

$ticketData = mapBookingToTicketData($booking, $importantNotices, $pricingVisible, $linkedTravelers);
$ticketData['qr_text'] = $selfShareUrl;

// Reference code printed under the document subtitle (confirmed
// requirement): work_sys_id looks like "THR-A26-WK-000D" — PREFIX
// (TravHub record type) - YEAR-CODE (letter + 2-digit year) - "WK" -
// 4-char base-36 sequence. Drop the fixed PREFIX and "WK" segments and
// keep just the year-code + sequence (the 2 parts that actually vary
// per booking), joined with the booking's own display id
// ($bookingSysId, e.g. "B-003") — e.g. "A26-000D · B-003". Built
// defensively: if work_sys_id doesn't match the expected 4-segment
// shape (older data, a different id scheme), fall back to showing it
// in full rather than mangling it.
$workSysIdParts = explode('-', (string)($workSysId ?? ''));
if (count($workSysIdParts) === 4) {
    $refCode = $workSysIdParts[1] . '-' . $workSysIdParts[3];
} else {
    $refCode = (string)($workSysId ?? '');
}
$ticketData['ref_code'] = trim($refCode . ($bookingSysId ? ' · ' . $bookingSysId : ''));

// API base URL for client-side fetch() calls (save, toggle, share-link) —
// same pattern as umrah-group-public.php's ${API} constant.
$apiBase = $ip_port . 'api/air-tickets/endpoints.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>E-Ticket · <?php echo h($booking['pnr'] ?? $bookingSysId); ?> — TravHub</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<!-- Client-side HTML→PDF for the Share button (Web Share API needs an
     actual PDF File, and this document is built entirely by client-side
     JS, so there's no server-side HTML template to hand to mPDF the way
     print-invoice.php does — see html2pdf() call in atShareBookingCopy() below). -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

<!-- Tailwind CDN + the reference design's custom theme colors, so the
     TW class map below (ported essentially verbatim from the reference
     template) resolves to the exact same visual design WITHOUT shipping
     its ~17KB compiled-CSS blob.

     IMPORTANT — order matters here: the CDN script must load FIRST,
     because it's what defines the global `tailwind` object; setting
     `tailwind.config` before that script has run throws
     "ReferenceError: tailwind is not defined" (confirmed in the
     browser console) and the whole inline <script> block below it
     aborts, so the custom theme colors above never get applied. This
     was silently breaking Tailwind's JIT entirely on this page. -->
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

<!-- The only rules that genuinely can't be expressed as Tailwind
     utility classes (A4 print sizing + the th-page print break-after
     behavior + the screen-only zoom custom property) — copied from the
     reference template's compiled CSS, kept to the minimum needed. -->
<style>
  @page { size: A4 portrait; margin: 0; }
  @media screen { .th-page { zoom: var(--th-zoom, 1); } }
  /* Without this, Chrome/most browsers default to NOT printing background
     colors at all (a user-controllable "Background graphics" checkbox
     most people never notice) — the navy header/footer bands and green
     accent would print as plain white even though every color here is
     set deliberately, not decorative. Forcing print-color-adjust makes
     the printed/PDF output always match what's on screen, with no
     "Background graphics" checkbox for the user to remember to tick. */
  html, body, .th-page, .th-page * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
  }
  @media print {
    .th-noprint { display: none !important; }
    .th-page { zoom: 1; break-after: page; page-break-after: always; box-shadow: none !important; }
    .th-page:last-child { break-after: auto; page-break-after: auto; }
    /* The document-column grid still has a 2nd grid-template-column
       reserved for the now-hidden controls panel (share box/QR/buttons);
       without this the printed page would keep a blank right-hand gutter
       where that column used to be. */
    .lg\:grid-cols-\[1fr_280px\] { grid-template-columns: 1fr !important; }
  }

  /* Hard fallback for the custom th-* color utilities used throughout
     the ticket (navy header/footer bands, green accents, status pills).
     The Tailwind CDN's JIT engine is supposed to pick these up from the
     tailwind.config extend above, but on this document the header/footer
     bands and pills were rendering with NO background at all (reported:
     navy band showing as blank white, text invisible) — most likely the
     CDN runtime not (re-)scanning classes assigned via el().className on
     elements injected well after initial parse. Declaring the same colors
     here as plain CSS classes guarantees they always apply, independent
     of whether the JIT utility-generation kicks in for dynamic content. */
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

  /* Hard fallback for the A4 page-box sizing/overflow classes (same root
     cause as the color fallback above): paginate() measures
     body.scrollHeight vs body.clientHeight to decide when to start a new
     page, but .th-page's fixed "h-[297mm]" height and .th-page__body's
     "overflow-hidden"/"min-h-0"/"flex" sizing are Tailwind CDN JIT
     *arbitrary-value* utilities — the JIT re-scans and injects their
     actual CSS rule asynchronously after paginate() appends each new
     page to the DOM. If that injection hasn't landed yet at the moment
     overflowing() runs, .th-page__body has NO real fixed height at all
     (falls back to auto/shrink-to-fit), so clientHeight always equals
     scrollHeight and overflowing() can never return true — the whole
     booking silently renders as one single never-paginated page, with
     everything past the visual fold (Fare Summary, Important
     Information) simply invisible with no scrollbar and no page-jump
     buttons. Declaring the real pixel equivalents here as plain CSS
     guarantees .th-page/.th-page__body always have their real fixed
     size at the exact moment paginate() measures them, independent of
     whatever the JIT has or hasn't generated yet. 297mm/210mm are fixed
     px-equivalents at 96dpi (1mm = 96/25.4px) so this never depends on
     the JIT's own mm-unit arbitrary-value output either. */
  .th-page { width: 793.7px !important; height: 1122.5px !important; overflow: hidden !important; }
  .th-page__body { overflow: hidden !important; min-height: 0 !important; flex: 1 1 auto !important; padding: 26.5px 52.9px 7.6px !important; }

  /* Same JIT-timing root cause, for the header/footer bands: their
     fixed heights (h-[33.5mm]/h-[19mm]/h-[20.5mm]) are also Tailwind
     arbitrary-value utilities. .th-page__body's real available height
     is "whatever's left after the header and footer" via flexbox — if
     THEIR heights haven't landed yet either, the body's computed
     height is wrong in the opposite direction (too tall, since
     flex-none header/footer would collapse to their content's natural
     height instead of the real fixed one), which was silently forcing
     place() to treat nearly every block as overflowing and start a
     fresh page for it — the one-block-per-page symptom. Fixed px
     equivalents, same 96dpi conversion as above. */
  .th-head      { height: 126.6px !important; padding-left: 52.9px !important; padding-right: 52.9px !important; }
  .th-head-cont { height: 71.8px  !important; padding-left: 52.9px !important; padding-right: 52.9px !important; }
  .th-foot      { height: 77.5px  !important; padding-left: 52.9px !important; padding-right: 52.9px !important; }

  /* Authenticated-view fields are made [contenteditable] (class
     .ef-field) with no dedicated styling anywhere in this file, so
     they fell back to the browser's own default contenteditable box
     model — which can add its own line-height/display quirks on top
     of whatever inline classes were already there. That is real,
     confirmed extra height (not a JIT-timing artifact): the public,
     non-editable viewer renders the same data in noticeably fewer
     pages than the authenticated one. Pin editable fields to behave
     exactly like their plain-text counterparts: no extra box, no
     native focus ring (focus is still visible via the existing
     Tailwind ring/border utilities already on these elements).
     display:inline keeps a <span> from gaining block-level height. */
  .ef-field { display: inline; outline: none; min-height: 0; line-height: inherit; }
  [contenteditable] { -webkit-user-modify: read-write-plaintext-only; }
</style>
</head>
<body class="bg-th-desk print:bg-white font-sans text-th-ink">

<?php if ($isAuthenticated): ?>
<!-- ══════════════════════════════════════════════════════════════
     NO nav/sidebar chrome here — this page's URL is shared with the
     PUBLIC (QR code / share link), so it must render identically for
     both viewer types; the app's real header.php/aside.php require an
     authenticated session and would error out for a public visitor.
     (That nav/sidebar DOES still make sense on the Work→Booking picker
     above, which only ever renders for an authenticated session with
     no booking params in the URL — this file's public-facing single-
     booking view is the one that must stay bare.)
     Instead: a small Home icon, link depends on auth state.
     ══════════════════════════════════════════════════════════════ -->
<!-- ══════════════════════════════════════════════════════════════
     AUTHENTICATED-ONLY toolbar: pricing toggle on the left; Share /
     Print / Save on the right, in that order (confirmed layout).
     Never rendered for a public viewer — this entire block is absent
     from the HTML they receive, not just CSS-hidden.
     ══════════════════════════════════════════════════════════════ -->
<div class="th-noprint sticky top-0 z-20 bg-th-navy text-white shadow-md">
  <div class="max-w-[1200px] mx-auto px-4 py-2.5 flex flex-wrap items-center gap-3 text-[13px]">
    <a href="index.php" class="text-white/80 hover:text-white" title="Home">
      <i class="fas fa-home"></i>
    </a>
    <div class="font-semibold mr-auto">Trav<span class="text-th-green">Hub</span> · Booking Copy</div>

    <label class="flex items-center gap-2 cursor-pointer select-none">
      <span>Show pricing to client</span>
      <input type="checkbox" id="pricingToggle" <?php echo $pricingVisible ? 'checked' : ''; ?>
             class="w-4 h-4 accent-emerald-500 cursor-pointer">
    </label>

    <div class="flex items-center gap-2 ml-auto">
      <button type="button" onclick="atShareBookingCopy()" id="shareBookingBtn"
              class="rounded-md bg-white/10 px-3 py-1.5 font-medium text-white hover:bg-white/20">
        <i class="fas fa-share-alt mr-1"></i>Share
      </button>
      <button type="button" onclick="atPrintBookingCopy()"
              class="rounded-md bg-white/10 px-3 py-1.5 font-medium text-white hover:bg-white/20">
        <i class="fas fa-print mr-1"></i>Print
      </button>
      <button type="button" onclick="saveBookingEdits()" id="saveChangesBtn"
              class="rounded-md bg-th-green px-3 py-1.5 font-medium text-white hover:brightness-105">
        <i class="fas fa-floppy-disk mr-1"></i>Save Changes
      </button>
    </div>
  </div>
</div>

<div class="max-w-[1200px] mx-auto px-4 pt-4 grid grid-cols-1 lg:grid-cols-[1fr_280px] gap-4 items-start">
  <!-- Document column: the actual paginated ticket renders here, as the
       grid's main (left) column — a true sibling of the controls panel,
       not a separate full-width block below it. NOT th-noprint: this is
       the actual document that must survive to the print output — only
       the controls panel beside it (share box, QR, buttons) is print-hidden. -->
  <main id="ticket" aria-label="E-ticket"></main>

  <!-- Controls panel: share link + QR, sits beside the document (right
       column on desktop, stacks below only on small screens via
       grid-cols-1 at the lg: breakpoint) — never literally "below" the
       document on a normal screen, per the confirmed layout requirement. -->
  <div class="th-noprint bg-white rounded-xl shadow-sm border border-gray-100 p-4 space-y-4 lg:sticky lg:top-20" id="controlsPanel">
    <div>
      <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Share this booking</div>
      <div id="shareLinkBox" class="text-xs text-gray-400">Loading share link…</div>
      <button type="button" onclick="copyShareLink()"
              class="mt-2 w-full text-xs bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-lg py-2 font-semibold">
        <i class="fas fa-link mr-1"></i>Copy Share Link
      </button>
    </div>
    <!-- Page-jump buttons — shown only once the document has actually
         paginated into more than one A4 page (setupPageJumpButtons()
         below fills this in after render() finishes; stays hidden for a
         normal single-page booking). Clicking a number scrolls that
         page into view, per the confirmed requirement. -->
    <div id="pageJumpBox" class="hidden">
      <div class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Pages</div>
      <div id="pageJumpBtns" class="flex flex-wrap gap-1.5"></div>
    </div>
    <div class="text-center">
      <img id="shareQrImg" src="" alt="Scan to view booking" class="w-32 h-32 mx-auto border border-gray-100 rounded-lg hidden">
      <p class="text-[11px] text-gray-400 mt-1">Scan to open this page</p>
    </div>
  </div>
</div>

<div id="saveToast" class="th-noprint fixed bottom-4 right-4 z-30 hidden px-4 py-2.5 rounded-lg text-sm font-medium shadow-lg"></div>
<?php else: ?>
<!-- Public viewer: no toolbar, no nav/sidebar, no controls panel — just
     the document, plus a small Home icon pointing to the public TravHub
     website (not index.php, which requires an authenticated session and
     would error out for this visitor). Confirmed requirement: BOTH
     viewer types get a Home icon, each pointing somewhere appropriate
     for that viewer. -->
<div class="th-noprint max-w-[1200px] mx-auto px-4 pt-3">
  <a href="https://travhub.com.bd" target="_blank" rel="noopener"
     class="inline-flex items-center gap-1.5 text-xs text-th-muted hover:text-th-navy" title="TravHub Home">
    <i class="fas fa-home"></i> TravHub Home
  </a>
</div>
<main id="ticket" aria-label="E-ticket"></main>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════════════
     TICKET_DATA — the real booking, mapped server-side. Replaces the
     reference template's TICKET_SAMPLES/demo-dropdown entirely: there
     is exactly one booking per page load, no sample picker.
     ══════════════════════════════════════════════════════════════ -->
<script>
window.TICKET_DATA = <?php echo json_encode(
    $ticketData,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
); ?>;
window.PRICING_VISIBLE   = <?php echo $pricingVisible ? 'true' : 'false'; ?>;
window.BOOKING_SYS_ID    = <?php echo json_encode($bookingSysId); ?>;
window.TASK_SYS_ID       = <?php echo json_encode($taskSysId); ?>;
window.WORK_SYS_ID       = <?php echo json_encode($workSysId); ?>;
window.IS_AUTHENTICATED  = <?php echo $isAuthenticated ? 'true' : 'false'; ?>;
// True in-place editing lives inside the rendered A4 document itself
// (editableSpan() below) rather than a separate panel — gated on the
// same authenticated flag, since only staff can edit a booking.
window.IS_EDITABLE       = <?php echo $isAuthenticated ? 'true' : 'false'; ?>;
window.API_BASE          = <?php echo json_encode($apiBase); ?>;
window.PUBLIC_SHARE_URL  = null; // filled in by fetchShareLink() for authenticated users only
</script>

<script>
/* ==========================================================================
   TravHubTicket renderer — ported from the reference standalone template.
   Visual design (TW class map, block builders, pagination engine) kept
   as close to verbatim as this JS context allows; only the sample-data
   dropdown, the on-screen dev toolbar, and the bundled QR SVG library
   were removed per the confirmed requirements (QR now uses the
   qrserver.com image API, matching print-invoice.php/pay-invoice.php
   elsewhere in this codebase).
   ========================================================================== */
(function (global) {
  "use strict";

  var BRAND = {
    name:        "TravHub Global Limited",
    wordmark:    "TravHub Global Limited",
    tagline:     "Unfold the Map of Your Dreams",
    logoUrl:     "../assets/images/logo/round-logo.png",
    address:     "House 1, Road 6, Sector 3, Uttara, Dhaka 1230, Bangladesh",
    phones:      ["+880 1611-482773", "+880 1687-867603"],
    website:     "travhub.com.bd",
    civilAviationNo: "XXXX/XXXX",
    regNo:       "C-196691/2024",
    docTitle:    "E-Ticket & Booking Confirmation",
    docSubtitle: "International Air Travel Itinerary Receipt"
  };

  var DEFAULT_NOTES = [
    "Report at the airport at least 3 hours before departure. Check-in closes 60 minutes before departure.",
    "Carry a valid passport (minimum 6 months validity), visa, and a printed or digital copy of this e-ticket.",
    "Names on the ticket must exactly match the passport. Name changes are not permitted after issue.",
    "Flights must be used in order. A missed flight may cancel all onward and return flights.",
    "Changes and refunds are subject to airline fare rules and penalties, plus TravHub service charges.",
    "Please reconfirm flight timings 24 hours before departure; schedules may change at the airline's discretion."
  ];

  /* ---------- Tailwind class map (ported verbatim from the reference) ---------- */
  var TW = {
    root:        "th-root font-sans text-th-ink text-[8.5pt] leading-[1.35] flex flex-col items-center gap-6 pt-6 pb-12 print:block print:p-0",

    page:        "th-page w-[210mm] h-[297mm] bg-white flex flex-col overflow-hidden relative shadow-[0_4px_24px_rgba(26,32,57,0.18)]",
    head:        "th-head flex-none bg-th-navy text-white border-b-[1.05mm] border-th-green h-[33.5mm] px-[14mm] flex items-center justify-between",
    headCont:    "th-head-cont flex-none bg-th-navy text-white border-b-[1.05mm] border-th-green h-[19mm] px-[14mm] flex items-center justify-between",
    logo:        "flex flex-col",
    logoRow:     "flex items-center gap-[2.5mm]",
    logoImg:     "block h-[16mm] w-auto rounded-full border border-white",
    logoImgSm:   "block h-[7mm] w-auto rounded-full border border-white",
    logoWord:    "font-bold text-[20pt] leading-none tracking-[-0.2pt]",
    logoWordSm:  "font-bold text-[15pt] leading-none tracking-[-0.2pt]",
    logoDot:     "inline-block w-[2.3mm] h-[2.3mm] rounded-full bg-th-green align-top mt-[1.2mm] ml-[0.6mm]",
    logoDotSm:   "inline-block w-[1.6mm] h-[1.6mm] rounded-full bg-th-green align-top mt-[0.8mm] ml-[0.5mm]",
    logoSub:     "font-medium text-[7pt] tracking-[0.8pt] text-th-onnavy-dim mt-[1.6mm]",
    headRight:   "text-right",
    headTitle:   "font-semibold text-[13pt]",
    headTitleSm: "font-medium text-[9pt]",
    headSub:     "font-light text-[8.5pt] text-th-onnavy mt-[1mm]",
    headRef:     "font-medium text-[7pt] tracking-[0.3pt] text-th-onnavy-dim mt-[0.8mm]",
    body:        "th-page__body flex-[1_1_auto] min-h-0 overflow-hidden pt-[7mm] px-[14mm] pb-[2mm]",
    foot:        "th-foot flex-none h-[20.5mm] bg-th-soft border-t-[0.55mm] border-th-green px-[14mm] flex items-center justify-between text-[7.5pt] text-th-muted",
    footCol:     "space-y-[0.9mm]",
    footColR:    "space-y-[0.9mm] text-right",
    footName:    "font-semibold text-[9pt] text-th-navy",
    footSmall:   "text-[6.8pt]",
    footPageNo:  "th-foot__pageno text-[6.8pt]",
    footPhone:   "font-medium text-[8.5pt] text-th-ink",
    footWeb:     "font-medium text-[8.5pt] text-th-green",

    blk:         "flow-root pb-[3.5mm]",
    blkTight:    "flow-root",
    gap:         "h-[3.5mm]",
    label:       "font-medium text-[6.5pt] tracking-[0.3pt] uppercase text-th-muted",
    sec:         "flex items-center justify-between pt-[1mm] pb-[2.2mm]",
    secTitle:    "flex items-center gap-[2.2mm] font-semibold text-[8.5pt] uppercase tracking-[0.2pt] text-th-navy before:content-[''] before:w-[1.05mm] before:h-[3.5mm] before:bg-th-green",
    secAside:    "font-medium text-[8pt] text-th-ink",

    booking:     "grid grid-cols-[repeat(4,1fr)_auto] items-end gap-[3mm] pb-[3.5mm] border-b-[0.25mm] border-th-line",
    bVal:        "font-medium text-[10.5pt] text-th-ink mt-[1mm] whitespace-nowrap overflow-hidden text-ellipsis",
    bValStrong:  "font-semibold text-[10.5pt] text-th-ink mt-[1mm] whitespace-nowrap overflow-hidden text-ellipsis",
    bValPnr:     "font-bold text-[13pt] text-th-navy tracking-[0.3pt] mt-[1mm] whitespace-nowrap",
    pillConfirmed: "inline-flex items-center gap-[2mm] h-[8.5mm] pl-[3.8mm] pr-[4.5mm] rounded-full font-semibold text-[8.5pt] tracking-[0.3pt] bg-th-green-soft text-th-green-dark before:content-[''] before:w-[2.4mm] before:h-[2.4mm] before:rounded-full before:bg-th-green",
    pillHold:      "inline-flex items-center gap-[2mm] h-[8.5mm] pl-[3.8mm] pr-[4.5mm] rounded-full font-semibold text-[8.5pt] tracking-[0.3pt] bg-th-hold-soft text-th-hold before:content-[''] before:w-[2.4mm] before:h-[2.4mm] before:rounded-full before:bg-th-hold",
    pillCancel:    "inline-flex items-center gap-[2mm] h-[8.5mm] pl-[3.8mm] pr-[4.5mm] rounded-full font-semibold text-[8.5pt] tracking-[0.3pt] bg-th-cancel-soft text-th-cancel before:content-[''] before:w-[2.4mm] before:h-[2.4mm] before:rounded-full before:bg-th-cancel",
    trip:        "mt-[3mm] bg-th-soft rounded-[1.4mm] h-[9mm] px-[3.5mm] flex items-center gap-[3mm]",
    tripVal:     "font-semibold text-[8.5pt] text-th-navy mr-[5mm]",
    tripEnd:     "ml-auto font-medium text-[8pt]",

    route:       "inline-flex items-center gap-[1.4mm] font-semibold whitespace-nowrap",
    routeTrip:   "inline-flex items-center gap-[1.4mm] font-semibold whitespace-nowrap text-[8.5pt] text-th-navy mr-[5mm]",
    routeJourney:"inline-flex items-center gap-[1.4mm] font-semibold whitespace-nowrap text-[10pt] flex-none",
    arrow:       "w-[3.6mm] h-[2mm] flex-none",

    paxHead:     "grid grid-cols-[5mm_1fr_17mm_34mm_30mm_13mm] items-center gap-x-[2mm] px-[2mm] h-[6.3mm] bg-th-soft [&>:last-child]:text-right",
    paxRow:      "grid grid-cols-[5mm_1fr_17mm_34mm_30mm_13mm] items-center gap-x-[2mm] px-[2mm] h-[6.7mm] border-b-[0.25mm] border-th-line [&>:last-child]:text-right",
    paxNo:       "text-[8pt] text-th-muted",
    paxName:     "font-medium text-[9pt] text-th-navy whitespace-nowrap overflow-hidden text-ellipsis",
    paxOk:       "font-semibold text-th-green",
    paxWarn:     "font-semibold text-th-hold",

    journey:     "bg-th-navy text-white rounded-[1.4mm] h-[9.8mm] pl-[2.8mm] pr-[3.5mm] flex items-center gap-[3.5mm] mb-[2.2mm]",
    jChip:       "bg-th-green rounded-[1mm] px-[2.4mm] py-[0.9mm] font-semibold text-[6.5pt] tracking-[0.3pt] whitespace-nowrap",
    jLabel:      "flex-[1_1_auto] min-w-0 text-[8pt] text-th-onnavy whitespace-nowrap overflow-hidden text-ellipsis",
    jMeta:       "flex-none font-medium text-[8pt] whitespace-nowrap",

    seg:         "border-[0.28mm] border-th-line rounded-[2mm] bg-white px-[4.2mm] mb-[2.5mm]",
    segTop:      "flex justify-between items-center h-[8.2mm] border-b-[0.25mm] border-th-line",
    segAir:      "font-semibold text-[9pt] text-th-navy",
    segCls:      "text-[8pt] text-th-muted",
    segMain:     "grid grid-cols-[1fr_52mm] gap-x-[4.5mm] pt-[3mm] pb-[3.2mm]",
    segRoute:    "grid grid-cols-[auto_auto_1fr_auto_auto] items-center gap-x-[2.8mm]",
    segCode:     "font-bold text-[22pt] leading-none tracking-[-0.3pt] text-th-navy",
    segTime:     "font-semibold text-[11.5pt] leading-[1.1] text-th-ink",
    segDate:     "text-[7.3pt] text-th-muted whitespace-nowrap",
    segEnd:      "text-right",
    segMid:      "flex flex-col items-center gap-[0.8mm] min-w-[10mm]",
    segDur:      "font-medium text-[7.3pt] text-th-ink whitespace-nowrap",
    segLine:     "block relative w-full border-t-[0.3mm] border-dashed border-th-dash before:content-[''] before:absolute before:-top-[0.85mm] before:left-0 before:w-[1.4mm] before:h-[1.4mm] before:rounded-full before:bg-th-green after:content-[''] after:absolute after:-top-[0.85mm] after:right-0 after:w-[1.4mm] after:h-[1.4mm] after:rounded-full after:bg-th-green",
    segStop:     "text-[6.5pt] text-th-muted",
    segPlaces:   "flex justify-between mt-[1.6mm] text-[7.3pt] text-th-muted",
    segInfo:     "border-l-[0.25mm] border-th-line pl-[4.5mm] flex flex-col justify-center gap-[1.6mm]",
    segInfoRow:  "flex justify-between items-baseline gap-[2mm]",
    segInfoVal:  "font-medium text-[7.6pt] leading-[1.3] text-th-ink text-right [overflow-wrap:anywhere]",

    layover:     "flex justify-center py-[1.8mm]",
    layoverPill: "bg-th-soft rounded-full py-[1mm] px-[6mm] font-medium text-[7.3pt] text-th-navy",

    fare:        "grid grid-cols-[1fr_42mm] gap-x-[8mm] items-start",
    fareRow:     "flex justify-between py-[1.5mm] border-b-[0.25mm] border-th-line text-[8.5pt]",
    fareAmt:     "font-medium",
    fareTotal:   "mt-[2mm] bg-th-navy text-white rounded-[1.4mm] h-[8.5mm] px-[3.5mm] flex justify-between items-center",
    fareTotalL:  "font-semibold text-[9pt] tracking-[0.3pt]",
    fareTotalR:  "font-bold text-[12pt]",
    fareNote:    "mt-[2mm] text-[7pt] text-th-muted",
    qr:          "border-[0.28mm] border-th-line rounded-[2mm] pt-[4mm] px-[4mm] pb-[2.5mm] text-center",
    qrCode:      "w-[28mm] h-[28mm] mx-auto",
    qrImg:       "w-full h-full object-contain",
    qrEmpty:     "w-[28mm] h-[28mm] mx-auto bg-th-soft",
    qrCap:       "mt-[2mm] text-[6.5pt] text-th-muted",

    notes:       "list-none",
    note:        "relative pl-[4mm] text-[7.8pt] leading-[1.55] before:content-[''] before:absolute before:left-[0.4mm] before:top-[1.7mm] before:w-[1.15mm] before:h-[1.15mm] before:rounded-full before:bg-th-green"
  };

  function el(tag, cls) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    for (var i = 2; i < arguments.length; i++) append(node, arguments[i]);
    return node;
  }
  function append(node, child) {
    if (child === null || child === undefined || child === false) return;
    if (Array.isArray(child)) { child.forEach(function (c) { append(node, c); }); return; }
    node.appendChild(child instanceof Node ? child : document.createTextNode(String(child)));
  }
  // True in-place editing — plain contenteditable spans directly inside
  // the rendered A4 document, same pattern as task-air.php's existing
  // passenger-row editing (no separate edit-mode toggle, no below-
  // document form: the ticket IS the input). Only rendered editable when
  // IS_EDITABLE (authenticated) — a public viewer gets plain read-only
  // spans, identical markup otherwise.
  function editableSpan(cls, val) {
    var span = el("span", cls, val == null || val === "" ? "" : val);
    if (global.IS_EDITABLE) {
      span.setAttribute("contenteditable", "true");
      span.classList.add("ef-field");
    }
    return span;
  }
  function svgArrow() {
    var ns = "http://www.w3.org/2000/svg";
    var s = document.createElementNS(ns, "svg");
    s.setAttribute("viewBox", "0 0 14 8"); s.setAttribute("class", TW.arrow); s.setAttribute("aria-hidden", "true");
    var p = document.createElementNS(ns, "path");
    p.setAttribute("d", "M1 4H12.5M9.5 1L12.8 4L9.5 7");
    p.setAttribute("fill", "none"); p.setAttribute("stroke", "currentColor"); p.setAttribute("stroke-width", "1.1");
    p.setAttribute("stroke-linecap", "round"); p.setAttribute("stroke-linejoin", "round");
    s.appendChild(p);
    return s;
  }
  function route(codes, cls) {
    var r = el("span", cls || TW.route);
    codes.forEach(function (c, i) { if (i) r.appendChild(svgArrow()); r.appendChild(document.createTextNode(c)); });
    r.setAttribute("aria-label", codes.join(" to "));
    return r;
  }
  function money(n) {
    if (typeof n === "string") return n;
    return new Intl.NumberFormat("en-IN", { maximumFractionDigits: 2 }).format(n);
  }
  function plural(n, one, many) { return n + " " + (n === 1 ? one : (many || one + "s")); }

  function paxSummary(pax) {
    var c = { Adult: 0, Child: 0, Infant: 0 };
    pax.forEach(function (p) { if (c[p.type] !== undefined) c[p.type]++; });
    var parts = [plural(pax.length, "passenger")];
    if (c.Adult)  parts.push(plural(c.Adult, "Adult"));
    if (c.Child)  parts.push(plural(c.Child, "Child", "Children"));
    if (c.Infant) parts.push(plural(c.Infant, "Infant"));
    return parts.join("  ·  ");
  }
  function tripRoute(d) {
    if (d.trip && d.trip.route) return d.trip.route;
    var r = [];
    d.journeys.forEach(function (j) {
      var first = j.segments[0].from.code, last = j.segments[j.segments.length - 1].to.code;
      if (r[r.length - 1] !== first) r.push(first);
      r.push(last);
    });
    return r;
  }
  function pillClass(s) {
    s = String(s || "").toUpperCase();
    if (s.indexOf("CANCEL") > -1) return TW.pillCancel;
    if (s.indexOf("HOLD") > -1 || s.indexOf("PENDING") > -1) return TW.pillHold;
    return TW.pillConfirmed;
  }

  function logo(small) {
    var box = el("div", TW.logo);
    var wordBox = el("div", null,
      el("div", small ? TW.logoWordSm : TW.logoWord, BRAND.wordmark,
        el("span", small ? TW.logoDotSm : TW.logoDot)));
    if (!small) wordBox.appendChild(el("div", TW.logoSub, BRAND.tagline));
    if (BRAND.logoUrl) {
      // Mark image beside the TravHub wordmark/tagline, not replacing it —
      // matches the confirmed requirement to show the logo NEXT TO the
      // "TravHub Global Limited" text, same as print-invoice.php /
      // generate-id-card.php already do with round-logo.png elsewhere.
      var img = el("img", small ? TW.logoImgSm : TW.logoImg);
      img.src = BRAND.logoUrl; img.alt = BRAND.name;
      var row = el("div", TW.logoRow, img, wordBox);
      box.appendChild(row);
    } else {
      box.appendChild(wordBox);
    }
    return box;
  }
  function header(first, d) {
    if (first) {
      // Reference code (confirmed requirement) — e.g. "A26-000D · B-003"
      // — derived server-side from this booking's own work_sys_id +
      // booking_sys_id, so it's different per booking/work automatically.
      // Shown under the subtitle on the first page, and ALSO repeated
      // on every continuation-page header below (confirmed follow-up
      // requirement), appended after "... · continued".
      return el("header", TW.head, logo(false),
        el("div", TW.headRight,
          el("div", TW.headTitle, BRAND.docTitle),
          el("div", TW.headSub, BRAND.docSubtitle),
          d.ref_code ? el("div", TW.headRef, d.ref_code) : null));
    }
    return el("header", TW.headCont, logo(true),
      el("div", TW.headRight, el("div", TW.headTitleSm,
        "E-Ticket  ·  PNR " + d.booking.pnr + "  ·  continued" + (d.ref_code ? "  ·  " + d.ref_code : ""))));
  }
  function footer() {
    return el("footer", TW.foot,
      el("div", TW.footCol,
        el("div", TW.footName, BRAND.name),
        el("div", null, BRAND.address),
        el("div", TW.footSmall, "Civil Aviation Licence No: " + BRAND.civilAviationNo + "  ·  Reg. No. " + BRAND.regNo)),
      el("div", TW.footColR,
        el("div", TW.footPhone, BRAND.phones.join("  ·  ")),
        el("div", TW.footWeb, BRAND.website),
        el("div", TW.footPageNo, "")));
  }

  function section(title, aside) {
    return el("div", TW.sec, el("div", TW.secTitle, title), aside ? el("div", TW.secAside, aside) : null);
  }

  function bookingBlock(d) {
    var b = d.booking;
    var nJ = d.journeys.length, nS = d.journeys.reduce(function (a, j) { return a + j.segments.length; }, 0);
    var col = function (label, val, cls) { return el("div", "min-w-0", el("div", TW.label, label), el("div", cls, val)); };
    var colEdit = function (label, val, cls, editCls) {
      var span = editableSpan(cls, val);
      if (global.IS_EDITABLE) span.classList.add(editCls);
      return el("div", "min-w-0", el("div", TW.label, label), span);
    };
    return el("div", TW.blk,
      el("div", TW.booking,
        colEdit("Booking Ref (PNR)", b.pnr, TW.bValPnr, "ef-pnr"),
        colEdit("Airline Ref", b.airline_ref, TW.bValStrong, "ef-airline_ref"),
        col("Issue Date", b.issue_date, TW.bVal),
        colEdit("Issued By", b.issued_by || "TravHub", TW.bVal, "ef-issued_by"),
        el("div", "min-w-0 flex items-end",
          el("span", pillClass(b.status), (b.status_label || b.status || "Booking")))),
      el("div", TW.trip,
        el("span", TW.label, "Trip Type"), el("span", TW.tripVal, (d.trip && d.trip.type) || ""),
        el("span", TW.label, "Route"), route(tripRoute(d), TW.routeTrip),
        el("span", TW.tripEnd, plural(nJ, "journey") + "  ·  " + plural(nS, "flight"))));
  }

  function paxHead() {
    return el("div", TW.paxHead,
      el("span", TW.label, "#"), el("span", TW.label, "Passenger Name"), el("span", TW.label, "Type"),
      el("span", TW.label, "E-Ticket Number"), el("span", TW.label, "Passport No."), el("span", TW.label, "Status"));
  }
  function paxRow(p, i) {
    var stRaw = p.status || "Booking";
    var stUpper = stRaw.toUpperCase();
    var isOk = stUpper === "OK" || stUpper === "BOOKING";
    // name/passport come from the real traveler-linking record when
    // p.editable === false (a genuinely linked traveler, sourced from
    // works.traveler_sys_ids) — editing them here would fork a second,
    // disconnected copy of that data, so those two cells render as plain
    // text in that case. type/ticket_no always stay editable; they're
    // booking-level fields either way.
    var canEditNamePassport = p.editable !== false;
    var mk = function (editable, cls, val) { return editable ? editableSpan(cls, val) : el("span", cls, val); };
    var nameSpan     = mk(canEditNamePassport, TW.paxName, p.name);
    var typeSpan     = editableSpan(null, p.type);
    var ticketSpan   = editableSpan(null, p.ticket_no);
    var passportSpan = mk(canEditNamePassport, null, p.passport);
    if (global.IS_EDITABLE) {
      if (canEditNamePassport) nameSpan.classList.add("ef-pax-name");
      typeSpan.classList.add("ef-pax-type");
      ticketSpan.classList.add("ef-pax-ticket_no");
      if (canEditNamePassport) passportSpan.classList.add("ef-pax-passport");
      [nameSpan, typeSpan, ticketSpan, passportSpan].forEach(function (c) { c.setAttribute("data-pax-index", i); });
    }
    return el("div", TW.blkTight,
      el("div", TW.paxRow,
        el("span", TW.paxNo, i + 1),
        nameSpan, typeSpan, ticketSpan, passportSpan,
        el("span", isOk ? TW.paxOk : TW.paxWarn, stRaw)));
  }

  function journeyHead(j, n, total, continued) {
    var codes = [j.segments[0].from.code].concat(j.segments.map(function (s) { return s.to.code; }));
    var stops = j.segments.length - 1;
    return el("div", TW.journey,
      el("span", TW.jChip, "JOURNEY " + n + " OF " + total),
      route(codes, TW.routeJourney),
      el("span", TW.jLabel, (j.label || "") + (continued ? "  ·  continued" : "")),
      el("span", TW.jMeta,
        [j.date, stops === 0 ? "Non-stop" : plural(stops, "stop"), j.total_duration ? "Total " + j.total_duration : null]
          .filter(Boolean).join("  ·  ")));
  }

  function segmentCard(s, segIndex) {
    // segIndex ties these editable cells back to the right entry in the
    // flat segments_json array server-side (see collectSegmentEdits()) —
    // route codes are NOT editable here (confirmed: route must never be
    // changeable). Flight number, departure/arrival time, AND the flight
    // date are editable (date added per confirmed follow-up requirement:
    // a flight's date can genuinely change and must be correctable).
    var info = function (k, v, editCls) {
      var valSpan = editCls ? editableSpan(TW.segInfoVal, v || (global.IS_EDITABLE ? "" : "—")) : el("b", TW.segInfoVal, v || "—");
      if (editCls && global.IS_EDITABLE) { valSpan.classList.add(editCls); valSpan.setAttribute("data-seg-index", segIndex); }
      return el("div", TW.segInfoRow, el("span", TW.label, k), valSpan);
    };
    var place = function (p) { return [p.city, p.terminal].filter(Boolean).join("  ·  "); };
    var cabinSpan = editableSpan(null, s.cabin);
    var aircraftSpan = editableSpan(null, s.aircraft);
    var flightNoSpan = editableSpan(null, s.flight_no);
    var fromTimeSpan = editableSpan(TW.segTime, s.from.time);
    var toTimeSpan   = editableSpan(TW.segTime, s.to.time);
    // One shared date per segment (this schema stores a single seg.date
    // for both legs — see mapBookingToTicketData() server-side), so both
    // date spans are tagged the same ef-seg-date/data-seg-index and
    // collectSegmentEdits() just reads whichever one was last edited.
    var fromDateSpan = editableSpan(TW.segDate, s.from.date);
    var toDateSpan   = editableSpan(TW.segDate, s.to.date);
    if (global.IS_EDITABLE) {
      cabinSpan.classList.add("ef-cabin");
      aircraftSpan.classList.add("ef-aircraft");
      flightNoSpan.classList.add("ef-seg-flight_no");
      fromTimeSpan.classList.add("ef-seg-dep_time");
      toTimeSpan.classList.add("ef-seg-arr_time");
      fromDateSpan.classList.add("ef-seg-date");
      toDateSpan.classList.add("ef-seg-date");
      [flightNoSpan, fromTimeSpan, toTimeSpan, fromDateSpan, toDateSpan].forEach(function (n) { n.setAttribute("data-seg-index", segIndex); });
    }
    var clsLine = el("span", TW.segCls, cabinSpan, " · ", aircraftSpan);
    return el("div", TW.seg,
      el("div", TW.segTop,
        el("span", TW.segAir, s.airline + "  ·  ", flightNoSpan),
        clsLine),
      el("div", TW.segMain,
        el("div", null,
          el("div", TW.segRoute,
            el("span", TW.segCode, s.from.code),
            el("div", "flex flex-col", fromTimeSpan, fromDateSpan),
            el("div", TW.segMid, el("span", TW.segDur, s.duration || ""), el("span", TW.segLine),
               el("span", TW.segStop, s.stop_note || "Non-stop")),
            el("div", TW.segEnd + " flex flex-col items-end", toTimeSpan, toDateSpan),
            el("span", TW.segCode, s.to.code)),
          el("div", TW.segPlaces, el("span", null, place(s.from)), el("span", null, place(s.to)))),
        el("div", TW.segInfo,
          info("Baggage", s.baggage, "ef-baggage"), info("Seats", s.seats, "ef-seat"), info("Meal", s.meal, "ef-meal"))));
  }

  function layover(l) {
    var t = typeof l === "string" ? l
      : ["Layover in " + l.city + (l.code ? " (" + l.code + ")" : ""), l.duration, l.note].filter(Boolean).join("  ·  ");
    return el("div", TW.layover, el("span", TW.layoverPill, t));
  }

  function fareBlock(d) {
    var f = d.fare, cur = f.currency || "BDT";
    var sum = f.lines.reduce(function (a, l) { return a + (typeof l.amount === "number" ? l.amount : 0); }, 0);
    var total = f.total !== undefined ? f.total : sum;
    // Full breakdown (confirmed requirement): Base Fare → Taxes → Gross
    // Fare → Commission(A) → Govt Tax(B) → IATA Charge → Net Fare, each
    // as its own row, ending in the TOTAL PAID (Payable) band — not just
    // a single per-passenger-type payable line as before. b.breakdown is
    // guarded with || {} for any cached TICKET_DATA saved before this
    // field existed.
    var b = f.breakdown || {};
    var breakdownRows = [
      ["Base Fare", b.base_fare], ["Taxes", b.taxes], ["Gross Fare", b.gross_fare],
      ["Commission", b.commission_a], ["Govt Tax", b.govt_tax_b], ["IATA Charge", b.iata_charge],
      ["Net Fare", b.net_fare],
    ].filter(function (r) { return typeof r[1] === "number"; });
    var left = el("div", null,
      breakdownRows.length
        ? breakdownRows.map(function (r) { return el("div", TW.fareRow, el("span", null, r[0]), el("b", TW.fareAmt, money(r[1]))); })
        : f.lines.map(function (l) { return el("div", TW.fareRow, el("span", null, l.label), el("b", TW.fareAmt, money(l.amount))); }),
      el("div", TW.fareTotal, el("span", TW.fareTotalL, "TOTAL PAYABLE"), el("b", TW.fareTotalR, cur + " " + money(total))),
      f.note ? el("div", TW.fareNote, f.note) : null);
    return el("div", TW.blk,
      section("Fare Summary (" + cur + ")"),
      left);
  }

  // Hint shown above Important Information when pricing is hidden from
  // the client — the fare section being absent shouldn't leave staff
  // wondering if pricing is broken. d.fare_hidden is only ever true when
  // pricing_visible was false server-side at page load.
  function fareHiddenHint(d) {
    return (global.IS_EDITABLE && d.fare_hidden)
      ? el("div", "th-noprint text-[7.5pt] text-th-hold mb-[2mm]",
          "Pricing is currently hidden from the client. Check “Show pricing to client” above and click Save Changes to reveal it.")
      : null;
  }

  // QR now rendered via the qrserver.com image API (same approach as
  // print-invoice.php / pay-invoice.php elsewhere in this codebase) —
  // the bundled QR-SVG JS library from the reference template was not
  // ported, to avoid shipping ~1200 lines of generic utility code for
  // one icon-sized image.
  function qrBox(d) {
    var text = d.qr_text || ("PNR " + d.booking.pnr + " | " + BRAND.website);
    var img = el("img", TW.qrImg);
    img.src = "https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=" + encodeURIComponent(text);
    img.alt = "Scan to verify booking";
    var code = el("div", TW.qrCode, img);
    return el("div", TW.qr, code, el("div", TW.qrCap, "Scan to verify booking"));
  }

  function notesToolbar() {
    var mk = function (icon, cmd, arg) {
      var b = el("button", "th-noprint inline-flex items-center justify-center w-6 h-6 rounded border border-gray-200 bg-white hover:bg-gray-50 text-gray-600 text-[10px] mr-1");
      b.type = "button";
      b.innerHTML = '<i class="fas ' + icon + '"></i>';
      b.onmousedown = function (e) { e.preventDefault(); }; // keep the notes list focused/selected
      b.onclick = function () { document.execCommand(cmd, false, arg || null); };
      return b;
    };
    return el("div", "th-noprint mb-[1.5mm]",
      mk("fa-bold", "bold"), mk("fa-list-ul", "insertUnorderedList"), mk("fa-list-ol", "insertOrderedList"));
  }
  function notesBlock(d) {
    var notes = d.notes && d.notes.length ? d.notes : DEFAULT_NOTES;
    // The whole <ul> (not each <li>) is made contenteditable, so native
    // browser list/Enter/bullet behavior keeps working for the user —
    // matches the rich-text requirement (bold / bullet / numbered list)
    // for this section specifically.
    var list = el("ul", TW.notes, notes.map(function (n) { return el("li", TW.note, n); }));
    if (global.IS_EDITABLE) {
      list.id = "ef-notices";
      list.setAttribute("contenteditable", "true");
      list.classList.add("ef-field");
    }
    // Scan-to-verify QR now sits beside Important Information (confirmed
    // requirement — moved out of the Fare Summary block, where it used
    // to live, so it still always appears even when pricing/Fare Summary
    // is hidden from the client).
    return el("div", TW.blk,
      fareHiddenHint(d),
      section("Important Information"),
      el("div", TW.fare,
        el("div", null, global.IS_EDITABLE ? notesToolbar() : null, list),
        qrBox(d)));
  }

  function buildBlocks(d) {
    var blocks = [];
    blocks.push({ el: bookingBlock(d) });

    blocks.push({ el: el("div", TW.blkTight, section("Passenger Details", paxSummary(d.passengers)), paxHead()), keepWithNext: true });
    d.passengers.forEach(function (p, i) {
      blocks.push({ el: paxRow(p, i), onNewPage: function () {
        return [el("div", TW.blkTight, section("Passenger Details (continued)"), paxHead())];
      }});
    });
    blocks.push({ el: el("div", TW.gap) });

    blocks.push({ el: el("div", TW.blkTight, section("Flight Itinerary")), keepWithNext: true });
    var flatSegIndex = 0; // flat position across ALL journeys — matches the server's flat segments_json array
    d.journeys.forEach(function (j, n) {
      var layovers = j.layovers || [];
      var whole = el("div", TW.blk, journeyHead(j, n + 1, d.journeys.length));
      var chunks = [];
      j.segments.forEach(function (s, k) {
        var segIndex = flatSegIndex++;
        var nodes = [];
        if (k > 0 && layovers[k - 1]) nodes.push(layover(layovers[k - 1]));
        nodes.push(segmentCard(s, segIndex));
        nodes.forEach(function (nd) { whole.appendChild(nd); });
        var c = el("div", TW.blkTight);
        if (k === 0) c.appendChild(journeyHead(j, n + 1, d.journeys.length));
        nodes.forEach(function (nd) { c.appendChild(nd.cloneNode(true)); });
        chunks.push({ el: c, onNewPage: k === 0 ? null : function () {
          return [el("div", TW.blkTight, journeyHead(j, n + 1, d.journeys.length, true))];
        }});
      });
      blocks.push({ el: whole, chunks: chunks });
    });

    // Fare/pricing section — server already stripped fare.lines to []
    // and set fare_hidden when pricing_visible is false. The QR code no
    // longer lives inside this block (moved to sit beside Important
    // Information instead — confirmed requirement), so when pricing is
    // hidden the Fare Summary block is simply skipped outright; the QR
    // still always appears via notesBlock(d) below either way.
    if (!d.fare_hidden) {
      blocks.push({ el: fareBlock(d) });
    }
    blocks.push({ el: notesBlock(d) });
    return blocks;
  }

  function paginate(d, mount) {
    mount.innerHTML = "";
    mount.className = TW.root;
    var pages = [], body = null;

    function newPage() {
      var page = el("section", TW.page);
      page.setAttribute("aria-label", "Page " + (pages.length + 1));
      body = el("div", TW.body);
      page.appendChild(header(pages.length === 0, d));
      page.appendChild(body);
      page.appendChild(footer());
      mount.appendChild(page);
      pages.push(page);
    }
    function overflowing() {
      return body.scrollHeight > body.clientHeight + 1;
    }

    // Would `elToTest` alone overflow a single, otherwise-empty page body?
    // Measured on a throwaway clone of the page/body shell appended
    // off-screen, so it never disturbs whatever's already placed on the
    // current real page. Used to decide, before even trying, whether a
    // journey's combined `whole` block is worth attempting as one piece
    // or should go straight to its per-segment chunks instead.
    function wouldOverflowAlone(elToTest) {
      var probePage = el("section", TW.page);
      probePage.style.position = "absolute";
      probePage.style.visibility = "hidden";
      probePage.style.pointerEvents = "none";
      probePage.style.left = "-9999px";
      probePage.style.top = "0";
      var probeBody = el("div", TW.body);
      probePage.appendChild(header(true, d));
      probePage.appendChild(probeBody);
      probePage.appendChild(footer());
      mount.appendChild(probePage);
      probeBody.appendChild(elToTest.cloneNode(true));
      var ov = probeBody.scrollHeight > probeBody.clientHeight + 1;
      mount.removeChild(probePage);
      return ov;
    }

    function place(blk) {
      body.appendChild(blk.el);
      if (!overflowing()) return true;
      body.removeChild(blk.el);

      var carry = [];
      var last = body.lastElementChild;
      if (last && last.__keepWithNext) { body.removeChild(last); carry.push(last); }
      if (!body.children.length && !carry.length) return false;

      newPage();
      if (blk.onNewPage && !carry.length) blk.onNewPage().forEach(function (n) { body.appendChild(n); });
      carry.forEach(function (n) { body.appendChild(n); });
      body.appendChild(blk.el);
      if (!overflowing()) return true;
      body.removeChild(blk.el);
      return false;
    }

    // Last-resort placement: used only when place() has already given up
    // (returned false) on both the normal path AND — for a chunked
    // journey block — every individual chunk. place() only gives up when
    // the block still doesn't fit even alone on a brand-new empty page,
    // which should be rare (a single block taller than a whole A4 page),
    // but giving up must never mean silently appending to whatever page
    // `body` currently happens to point to — that page may already be
    // full, and with .th-page__body's overflow-hidden the appended
    // content would then be invisibly clipped (THE BUG: this is exactly
    // how "Important Information"/"Fare Summary" disappeared — the old
    // code did body.appendChild(blk.el) right here with no newPage()
    // call first). Force a fresh page first, every time, so an
    // oversized block is at worst clipped on a page of its own — visible
    // and debuggable — never silently lost on top of other content.
    function forcePlace(elToPlace) {
      if (body.children.length) newPage();
      body.appendChild(elToPlace);
      if (global.console) console.warn("[TravHubTicket] A block is taller than one page and was clipped.", elToPlace);
    }

    newPage();
    buildBlocks(d).forEach(function (blk) {
      // A journey block carries both `whole` (header + every segment
      // combined, for the common case where it fits as-is) and `chunks`
      // (one chunk per segment, used when it doesn't). Trying `whole`
      // first used to cost a wasted blank-ish page every time it didn't
      // fit: place() would force a brand-new page for `whole`, fail
      // again there too, THEN fall through to chunks on what was by
      // then already a second fresh page. Checking size up front avoids
      // that: if `whole` is taller than one empty page's worth of room,
      // skip straight to placing it chunk-by-chunk (segment-by-segment),
      // which packs tightly and only breaks the journey across pages
      // when a single segment genuinely doesn't fit — never before that.
      blk.el.__keepWithNext = !!blk.keepWithNext;
      if (blk.chunks && wouldOverflowAlone(blk.el)) {
        blk.chunks.forEach(function (c) { if (!place(c)) forcePlace(c.el); });
        return;
      }
      if (place(blk)) return;
      if (blk.chunks) {
        blk.chunks.forEach(function (c) { if (!place(c)) forcePlace(c.el); });
        return;
      }
      forcePlace(blk.el);
    });

    pages.forEach(function (p, i) {
      p.querySelector(".th-foot__pageno").textContent = "Page " + (i + 1) + " of " + pages.length;
    });
    return pages;
  }

  function fitToScreen() {
    var pageW = 210 * 96 / 25.4;
    var z = Math.min(1, (window.innerWidth - 16) / pageW);
    document.documentElement.style.setProperty("--th-zoom", z.toFixed(3));
  }

  function validate(d) {
    var miss = [];
    if (!d || !d.booking || !d.booking.pnr) miss.push("booking.pnr");
    if (!d || !Array.isArray(d.passengers) || !d.passengers.length) miss.push("passengers[]");
    if (!d || !Array.isArray(d.journeys) || !d.journeys.length) miss.push("journeys[]");
    if (!d || !d.fare || !Array.isArray(d.fare.lines)) miss.push("fare.lines[]");
    if (miss.length) throw new Error("[TravHubTicket] Missing required data: " + miss.join(", "));
  }

  // Wait two animation frames (standard "double rAF" trick): the first
  // rAF fires after the current paint, the second after the browser has
  // actually recalculated style/layout for whatever was just added to
  // the DOM. Used before paginate() so Tailwind CDN's JIT (which reacts
  // to DOM mutations asynchronously, and governs every arbitrary-value
  // class used for page/header/footer sizing here) has had a real
  // chance to finish injecting its CSS before paginate() starts
  // measuring scrollHeight/clientHeight — belt-and-braces alongside the
  // plain-CSS fallback rules declared in <head>, since relying on either
  // one alone already proved fragile (plain CSS had no effect: the
  // one-block-per-page symptom persisted even with hard-coded px
  // fallbacks for .th-page/.th-page__body/.th-head/.th-foot — something
  // about this document's timing defeats a same-tick CSS fix, so this
  // adds an actual wait as well rather than relying on CSS alone).
  function nextFrame() {
    return new Promise(function (resolve) {
      requestAnimationFrame(function () { requestAnimationFrame(resolve); });
    });
  }

  function render(data, mount) {
    validate(data);
    mount = mount || document.getElementById("ticket");
    document.title = BRAND.wordmark + " E-Ticket · " + data.booking.pnr;

    // Poppins is loaded via Google Fonts with &display=swap, which shows
    // a fallback font immediately and swaps in Poppins once it's ready —
    // but the browser only actually REQUESTS a given weight once text
    // using it is painted on the page. Since this whole document is
    // built by JS, some weights (e.g. the Fare Summary's bold amounts)
    // may not get requested until paginate() creates that element,
    // mid-measurement. document.fonts.ready alone only waits for fonts
    // already in-flight at the moment it's checked — if a weight hasn't
    // been requested yet, it resolves immediately without waiting for
    // it. That let a font swap happen DURING pagination on at least one
    // documented run (a block briefly measured ~30% taller than normal,
    // then measured normal again on a static re-check afterwards) —
    // consistent with a transient fallback-font line-height during the
    // single tick it was measured. Explicitly loading every weight this
    // design uses, up front, closes that gap: by the time paginate()
    // runs, every weight is already resolved, so document.fonts.ready
    // has something real to wait for and swapping can't happen mid-run.
    var weights = ["300", "400", "500", "600", "700"];
    var fontLoads = (document.fonts && document.fonts.load)
      ? Promise.all(weights.map(function (w) {
          return document.fonts.load(w + ' 12px "Poppins"').catch(function () {});
        }))
      : Promise.resolve();
    var fontsReady = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();

    return fontLoads.then(function () { return fontsReady; }).then(nextFrame).then(function () {
      document.documentElement.style.setProperty("--th-zoom", "1");
      return nextFrame();
    }).then(function () {
      // Belt-and-braces against any other one-off rendering hiccup
      // (a late web-font swap, a slow-loading QR image, anything that
      // could make one measurement pass transiently wrong): paginate
      // once, wait another two frames, then paginate again from
      // scratch. If the page count changed, something shifted between
      // the two passes — keep re-running (capped, so a genuinely
      // unstable layout can't loop forever) until two consecutive
      // passes agree, and use that result. When nothing is actually
      // shifting this costs only one extra, cheap re-run.
      var attempts = 0;
      function paginateStable(prevCount) {
        attempts++;
        var pages = paginate(data, mount);
        if (attempts >= 4 || prevCount === pages.length) return pages;
        return nextFrame().then(nextFrame).then(function () { return paginateStable(pages.length); });
      }
      return paginateStable(-1);
    }).then(function (pages) {
      fitToScreen();
      // Page-jump buttons (defined in the page's own script, further
      // down) must reflect the FINAL settled page count, not whatever
      // paginateStable()'s in-between retry passes briefly produced —
      // calling it here, once this promise actually resolves, is the
      // one point that's guaranteed to be the final DOM state. A
      // separate DOM-poller used to call it as soon as the first
      // ".th-page" appeared, which could be mid-retry (e.g. a
      // transient 5-page pass before settling to the real 2 pages),
      // producing extra stale page-jump buttons.
      if (typeof global.__thOnPaginated === "function") global.__thOnPaginated(pages);
      return pages;
    });
  }

  var resizeT;
  window.addEventListener("resize", function () { clearTimeout(resizeT); resizeT = setTimeout(fitToScreen, 120); });
  window.addEventListener("beforeprint", function () { document.documentElement.style.setProperty("--th-zoom", "1"); });
  window.addEventListener("afterprint", fitToScreen);

  global.TravHubTicket = { render: render, BRAND: BRAND, TW: TW, DEFAULT_NOTES: DEFAULT_NOTES, version: "1.0-tailwind-tmss" };

  document.addEventListener("DOMContentLoaded", function () {
    if (global.TICKET_DATA) {
      render(global.TICKET_DATA, document.getElementById("ticket")).catch(function (e) { console.error(e); });
    }
  });

})(window);
</script>

<?php if ($isAuthenticated): ?>
<script>
/* ==========================================================================
   Authenticated-only behavior: Save Changes, pricing-toggle save-timing
   asymmetry, and the Share/QR controls panel. None of this ships to a
   public viewer — the whole <script> block is absent from their HTML.
   ========================================================================== */

function showToast(message, ok) {
  var t = document.getElementById('saveToast');
  if (!t) return;
  t.textContent = message;
  t.className = 'th-noprint fixed bottom-4 right-4 z-30 px-4 py-2.5 rounded-lg text-sm font-medium shadow-lg '
    + (ok ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white');
  t.classList.remove('hidden');
  setTimeout(function () { t.classList.add('hidden'); }, 2500);
}

// Reads the FIRST matching editable element's text by class — booking-
// level fields (PNR, airline ref, baggage, cabin, aircraft, meal, seat)
// each occur once per document, tagged with their own ef-* class by the
// renderer above (editableSpan()/bookingBlock()/segmentCard()).
function getByClass(cls) {
  var node = document.querySelector('.' + cls + '.ef-field') || document.querySelector('.' + cls);
  return node ? node.innerText.trim() : '';
}

// Passenger rows repeat per-passenger, so each editable cell carries a
// data-pax-index attribute (set in paxRow() above) — group cells back
// into an ordered array of {name, type, ticket_no, passport} objects.
function collectPassengerEdits() {
  var byIndex = {};
  document.querySelectorAll('[data-pax-index]').forEach(function (cell) {
    var idx = cell.getAttribute('data-pax-index');
    byIndex[idx] = byIndex[idx] || {};
    ['name', 'type', 'ticket_no', 'passport'].forEach(function (f) {
      if (cell.classList.contains('ef-pax-' + f)) byIndex[idx][f] = cell.innerText.trim();
    });
  });
  return Object.keys(byIndex).sort(function (a, b) { return a - b; }).map(function (k) { return byIndex[k]; });
}

// Flight segments repeat per-journey, so each editable cell carries a
// data-seg-index attribute (a FLAT index across all journeys, set in
// segmentCard()/buildBlocks() above) — group into an ordered array of
// {flight_no, dep_time, arr_time, date}. Route CODES stay fixed
// (confirmed requirement), but the flight date is editable (confirmed
// follow-up: a flight's date can genuinely change). Two date spans exist
// per segment (departure column + arrival column, both tagged ef-seg-
// date) since this schema stores one shared date per segment — the
// LAST one edited simply wins when both get read here.
function collectSegmentEdits() {
  var byIndex = {};
  document.querySelectorAll('[data-seg-index]').forEach(function (cell) {
    var idx = cell.getAttribute('data-seg-index');
    byIndex[idx] = byIndex[idx] || {};
    ['flight_no', 'dep_time', 'arr_time', 'date'].forEach(function (f) {
      if (cell.classList.contains('ef-seg-' + f)) byIndex[idx][f] = cell.innerText.trim();
    });
  });
  return Object.keys(byIndex).sort(function (a, b) { return a - b; }).map(function (k) { return byIndex[k]; });
}

// Important Notices now lives as rich-text <li> markup inside #ef-notices
// (see notesBlock() above) — read each item's innerHTML (not innerText)
// so bold/list formatting survives the round trip.
function collectNotices() {
  var list = document.getElementById('ef-notices');
  if (!list) return null;
  return Array.from(list.querySelectorAll('li')).map(function (li) { return li.innerHTML.trim(); }).filter(Boolean);
}

// task_sys_id / work_sys_id: whichever one the public lookup returned
// as non-null for this booking's parent air_tickets row — required by
// every write action on endpoints.php.
function contextIds() {
  var ctx = {};
  if (window.TASK_SYS_ID) ctx.task_sys_id = window.TASK_SYS_ID;
  if (window.WORK_SYS_ID) ctx.work_sys_id = window.WORK_SYS_ID;
  return ctx;
}

/**
 * Collects every edited field directly from the live A4 document (true
 * in-place editing — no separate form) and POSTs them to the existing
 * update_booking action. The pricing-visibility toggle now saves and
 * reloads itself the instant it's flipped (see its own change handler
 * below) — this function only re-sends pricing_visible defensively, in
 * case the toggle's checked state was changed without firing its change
 * event (e.g. programmatically), so a Save Changes click never silently
 * reverts a pricing choice the toggle already persisted.
 */
async function saveBookingEdits() {
  var payload = Object.assign({
    action: 'update_booking',
    booking_sys_id: window.BOOKING_SYS_ID,
    pnr: getByClass('ef-pnr'),
    airline_ref: getByClass('ef-airline_ref'),
    issued_by: getByClass('ef-issued_by'),
    baggage: getByClass('ef-baggage'),
    cabin: getByClass('ef-cabin'),
    aircraft: getByClass('ef-aircraft'),
    meal: getByClass('ef-meal'),
    seat: getByClass('ef-seat'),
    passengers: collectPassengerEdits(),
    segments: collectSegmentEdits(),
  }, contextIds());
  var notices = collectNotices();
  if (notices !== null) payload.important_notices = notices;

  // If the pricing toggle is checked, this Save also persists
  // pricing_visible:true — the one case where turning it ON is allowed
  // to take effect (see the toggle's own handler for the OFF case,
  // which saves immediately on its own and never waits for this button).
  var toggle = document.getElementById('pricingToggle');
  if (toggle && toggle.checked) payload.pricing_visible = true;

  try {
    var res = await fetch(window.API_BASE, {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload)
    });
    var json = await res.json();
    if (json.status !== 'success') throw new Error(json.message || 'Save failed');
    showToast('Saved!', true);
    // BUG FIX: the page's TICKET_DATA (including fare.lines) was baked in
    // server-side at initial page load, from whatever pricing_visible was
    // THEN. Saving a pricing_visible:true change persists it to the DB,
    // but the already-rendered document in the browser still has no fare
    // numbers in it at all (the server had already stripped them out
    // before this page ever loaded) — so "pricing still doesn't show
    // after Save" was really just a stale in-memory render, not a
    // missing feature. Reload so the page re-fetches with the real fare
    // data now that it's visible server-side.
    if (payload.pricing_visible === true) {
      // Reload with a cache-busting query param appended, rather than a
      // plain reload() — some hosting setups (reverse proxy, CDN, even
      // some browser extensions) cache a GET response regardless of the
      // page's own Cache-Control headers, and a bare reload() can still
      // serve that cached copy. Appending a changing param forces a
      // genuinely new request every time, no matter what's caching.
      setTimeout(function () {
        var url = new URL(window.location.href);
        url.searchParams.set('_r', Date.now().toString());
        window.location.href = url.toString();
      }, 900);
    }
  } catch (e) {
    showToast('Save failed: ' + e.message, false);
    console.error(e);
  }
}

// Pricing toggle — fully automatic both ways (confirmed requirement,
// superseding the earlier ON-needs-Save design): flipping the checkbox
// either direction persists pricing_visible immediately AND reloads the
// page right away, with no Save Changes click needed. The page reload
// is required (not optional) even for turning pricing OFF, because the
// in-memory TICKET_DATA was baked in server-side at initial load from
// whatever pricing_visible was THEN — only a real reload re-fetches the
// document with fare numbers genuinely present or genuinely stripped.
(function () {
  var toggle = document.getElementById('pricingToggle');
  if (!toggle) return;
  toggle.addEventListener('change', async function () {
    var wantVisible = toggle.checked;
    toggle.disabled = true; // prevent double-flips while the save+reload is in flight
    try {
      var res = await fetch(window.API_BASE, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign({
          action: 'update_booking', booking_sys_id: window.BOOKING_SYS_ID, pricing_visible: wantVisible,
        }, contextIds()))
      });
      var json = await res.json();
      if (json.status !== 'success') throw new Error(json.message || 'Failed to update pricing visibility');
      showToast(wantVisible ? 'Pricing shown to client — reloading…' : 'Pricing hidden from client — reloading…', true);
      // Cache-busting query param, same approach as saveBookingEdits()'s
      // reload below — a plain reload() can still be served from a
      // proxy/CDN/extension cache regardless of this page's own
      // Cache-Control headers.
      setTimeout(function () {
        var url = new URL(window.location.href);
        url.searchParams.set('_r', Date.now().toString());
        window.location.href = url.toString();
      }, 500);
    } catch (e) {
      showToast('Could not update pricing visibility: ' + e.message, false);
      console.error(e);
      toggle.checked = !wantVisible; // revert the UI since the save failed
      toggle.disabled = false;
    }
  });
})();

// Share link + QR — generated/fetched once on load via the existing
// get_booking_share_link action (creates a share_token on first use,
// reuses it afterwards).
async function fetchShareLink() {
  try {
    var res = await fetch(window.API_BASE, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(Object.assign({ action: 'get_booking_share_link', booking_sys_id: window.BOOKING_SYS_ID }, contextIds()))
    });
    var json = await res.json();
    if (json.status !== 'success') throw new Error(json.message || 'Could not get share link');
    window.PUBLIC_SHARE_URL = json.share_url;
    var linkBox = document.getElementById('shareLinkBox');
    linkBox.innerHTML = '';
    var a = document.createElement('a');
    a.href = json.share_url; a.target = '_blank';
    a.className = 'text-indigo-600 underline break-all';
    a.textContent = json.share_url; // textContent, not innerHTML — never trust a URL string into markup
    linkBox.appendChild(a);
    var qrImg = document.getElementById('shareQrImg');
    qrImg.src = json.qr_code_url;
    qrImg.classList.remove('hidden');
  } catch (e) {
    document.getElementById('shareLinkBox').textContent = 'Could not load share link.';
    console.error(e);
  }
}
function copyShareLink() {
  if (!window.PUBLIC_SHARE_URL) { showToast('Share link not ready yet.', false); return; }
  navigator.clipboard.writeText(window.PUBLIC_SHARE_URL).then(function () {
    showToast('Link copied!', true);
  }).catch(function () {
    showToast('Could not copy — copy it manually.', false);
  });
}

// Share button — renders the ticket document to a PDF client-side
// (html2pdf, since this document has no server-side HTML template to
// hand to mPDF) and hands that PDF to the OS share sheet via the Web
// Share API, same pattern as mindboard.js's atShareFile(): build a
// File, try navigator.share({files:[file]}), fall back to a plain
// download when the device/browser can't share files.
async function atShareBookingCopy() {
  var btn = document.getElementById('shareBookingBtn');
  var ticketEl = document.getElementById('ticket');
  if (!ticketEl) return;
  var original = btn ? btn.innerHTML : '';
  if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Preparing…'; }
  try {
    var fileName = 'Booking-' + (window.BOOKING_SYS_ID || 'Copy') + '.pdf';
    var blob = await html2pdf().set({
      margin: 0,
      filename: fileName,
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: { scale: 2, useCORS: true },
      jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
    }).from(ticketEl).outputPdf('blob');

    var file = new File([blob], fileName, { type: 'application/pdf' });
    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      await navigator.share({ files: [file], title: fileName });
    } else {
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = fileName;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      URL.revokeObjectURL(a.href);
      showToast('Downloaded! (Share isn\'t supported on this browser)', true);
    }
  } catch (e) {
    if (e.name !== 'AbortError') {
      showToast('Share failed: ' + e.message, false);
      console.error(e);
    }
  } finally {
    if (btn) { btn.disabled = false; btn.innerHTML = original; }
  }
}

fetchShareLink();

// Page-jump buttons — only meaningful once the document has actually
// FINISHED paginating into its final set of ".th-page" sections.
// TravHubTicket.render() (DOMContentLoaded, in the renderer script
// above) self-corrects via paginateStable(), re-running paginate() a
// few times until two consecutive passes agree on the page count — so
// the DOM can briefly show a wrong, larger page count mid-render. This
// used to be driven by a DOM-poller that fired as soon as the FIRST
// ".th-page" appeared, which could catch one of those in-between
// passes and leave stale extra buttons. Instead, render()'s own
// promise calls window.__thOnPaginated(pages) once it has fully
// settled (see the "fitToScreen(); if (typeof global.__thOnPaginated
// ..." line in the renderer script) — that's the single point
// guaranteed to reflect the real, final page count.
function setupPageJumpButtons(pages) {
  pages = pages || document.querySelectorAll('#ticket .th-page');
  var box = document.getElementById('pageJumpBox');
  var btns = document.getElementById('pageJumpBtns');
  if (!box || !btns) return;
  btns.innerHTML = '';
  if (pages.length <= 1) { box.classList.add('hidden'); return; }
  pages.forEach(function (page, i) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = String(i + 1);
    b.className = 'w-7 h-7 rounded-md border border-gray-200 bg-white hover:bg-indigo-50 hover:border-indigo-200 text-xs font-semibold text-gray-600 hover:text-indigo-700';
    b.onclick = function () { page.scrollIntoView({ behavior: 'smooth', block: 'start' }); };
    btns.appendChild(b);
  });
  box.classList.remove('hidden');
}
window.__thOnPaginated = setupPageJumpButtons;

// Print — the on-screen document already IS a true A4-paginated layout:
// TravHubTicket.render()/paginate() builds one ".th-page" section per
// physical A4 sheet, each exactly 210mm×297mm with its own "Page N of M"
// footer, and the @page / .th-page print CSS (in <head>) already forces
// one sheet per page and hides every .th-noprint element. So printing
// correctly just means handing this off to the browser's native print
// dialog at full (unzoomed) scale instead of the on-screen --th-zoom
// factor used to fit the page to the viewport — window.print() already
// triggers the existing beforeprint/afterprint listeners (reset zoom to
// 1, then restore fitToScreen()), so this function only needs to call it.
function atPrintBookingCopy() {
  if (!document.querySelector('#ticket .th-page')) {
    showToast('Document is still rendering — try again in a moment.', false);
    return;
  }
  window.print();
}
</script>
<?php endif; ?>

</body>
</html>
