<?php
/**
 * FILE PATH: /api/air-tickets/endpoints.php
 *
 * Air Ticket Module — Single endpoint file, action-based routing
 *
 * GET  actions:
 *   ?action=get&task_sys_id=THR-A26-TK-0001   → full air_tickets record for task
 *
 * POST actions (JSON body):
 *   action=init               → task এ প্রথমবার air_tickets row তৈরি করে
 *   action=save_quotation     → at_quotations array তে add/update
 *   action=update_quotation   → existing quotation update (sys_id দিয়ে)
 *   action=delete_quotation   → at_quotations থেকে remove
 *   action=move_to_booking    → quotation → booking এ copy করে
 *   action=save_booking       → at_bookings array তে add/update
 *   action=update_booking     → existing booking update
 *   action=delete_booking     → at_bookings থেকে remove
 *   action=set_confirmation   → at_confirmation set/update (booking থেকে)
 *   action=update_quotation_status → quotation status change
 *   action=update_booking_status   → booking status change
 *   action=update_confirmation_status → confirmation status change
 */

ob_start();
session_start();
date_default_timezone_set('Asia/Dhaka');

// PHP fatal errors কে JSON এ convert করো
ini_set('display_errors', 0);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    ob_clean();
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>"PHP Error: $errstr in $errfile:$errline"]);
    exit;
});
register_shutdown_function(function() {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        ob_clean();
        http_response_code(500);
        echo json_encode(['status'=>'error','message'=>"Fatal: {$e['message']} in {$e['file']}:{$e['line']}"]);
    }
});

require_once '../../server/api_bootstrap.php';
require_once '../../server/db_connection.php';
require_once '../../server/sys_id_generator_v2.php';
require_once '../../server/generate_meta_data.php';
require_once __DIR__ . '/../../server/ai-gemini.php';

$method   = $_SERVER['REQUEST_METHOD'];
$action   = $_GET['action'] ?? '';
$userName = $_SESSION['user_name'] ?? 'system';
$userId   = $_SESSION['user_id']   ?? '';

// POST body parse
$body = [];
if ($method === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? [];
    $action = $body['action'] ?? $_POST['action'] ?? $action;
}

// ── Helper: fetch air_tickets row by task_sys_id ─────────────
function _fetchRow(PDO $pdo, string $taskSysId): ?array
{
    $s = $pdo->prepare("SELECT * FROM air_tickets WHERE task_sys_id = ? LIMIT 1");
    $s->execute([$taskSysId]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    return _decodeRow($row);
}

// ── Helper: fetch by task or work — whichever is available ───
function _fetchByContext(PDO $pdo, string $taskSysId, string $workSysId): ?array {
    if ($workSysId) return _fetchRowByWork($pdo, $workSysId);
    if ($taskSysId) return _fetchRow($pdo, $taskSysId);
    return null;
}
function _fetchRowByWork(PDO $pdo, string $workSysId): ?array
{
    $s = $pdo->prepare("SELECT * FROM air_tickets WHERE work_sys_id = ? LIMIT 1");
    $s->execute([$workSysId]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    return _decodeRow($row);
}

function _decodeRow(array $row): array
{
    foreach (['at_quotations', 'at_bookings', 'at_confirmations'] as $col) {
        $row[$col] = (isset($row[$col]) && $row[$col]) ? json_decode($row[$col], true) : [];
    }
    // Decode commands
    $row['commands'] = (isset($row['commands']) && $row['commands']) ? json_decode($row['commands'], true) : null;
    // Legacy at_confirmation (single object) → migrate to array
    if (isset($row['at_confirmation']) && $row['at_confirmation']) {
        $single = json_decode($row['at_confirmation'], true);
        if (is_array($single) && !empty($single) && empty($row['at_confirmations'])) {
            $row['at_confirmations'] = [array_merge(['sys_id'=>'C-001','added_at'=>'legacy'], $single)];
        }
    }
    $row['meta_data'] = (isset($row['meta_data']) && $row['meta_data']) ? json_decode($row['meta_data'], true) : [];
    return $row;
}

// Save all JSON columns
function _saveRow(PDO $pdo, string $id, array $quotations, array $bookings, $confirmation, string $existingMeta, string $userName, bool $byWork = false): void
{
    $meta  = buildMetaData($existingMeta, $userName);
    $field = $byWork ? 'work_sys_id' : 'task_sys_id';
    $pdo->prepare("
        UPDATE air_tickets
        SET at_quotations=?, at_bookings=?, at_confirmation=?, meta_data=?
        WHERE {$field}=?
    ")->execute([
        json_encode($quotations, JSON_UNESCAPED_UNICODE),
        json_encode($bookings,   JSON_UNESCAPED_UNICODE),
        $confirmation !== null ? json_encode($confirmation, JSON_UNESCAPED_UNICODE) : null,
        $meta,
        $id,
    ]);
}

// Save including at_confirmations array — supports both task_sys_id and work_sys_id
function _saveRowFull(PDO $pdo, string $id, array $quotations, array $bookings, array $confirmations, string $existingMeta, string $userName, bool $byWork = false): void
{
    $meta  = buildMetaData($existingMeta, $userName);
    $field = $byWork ? 'work_sys_id' : 'task_sys_id';
    $pdo->prepare("
        UPDATE air_tickets
        SET at_quotations=?, at_bookings=?, at_confirmations=?, meta_data=?
        WHERE {$field}=?
    ")->execute([
        json_encode($quotations,    JSON_UNESCAPED_UNICODE),
        json_encode($bookings,      JSON_UNESCAPED_UNICODE),
        json_encode($confirmations, JSON_UNESCAPED_UNICODE),
        $meta,
        $id,
    ]);
}

// ── Phase 6: Auto-create task when confirmation → confirmed ───
function _autoCreateTaskOnConfirmed(PDO $pdo, array $conf, string $workSysId, string $userName): ?string
{
    try {
        // confirmation_sys_id + work_sys_id দুটো দিয়েই check — C-001 সব work এ থাকে
        $checkStmt = $pdo->prepare("SELECT sys_id FROM tasks WHERE confirmation_sys_id = ? AND work_sys_id = ? LIMIT 1");
        $checkStmt->execute([$conf['sys_id'], $workSysId]);
        $existing = $checkStmt->fetchColumn();
        if ($existing) return $existing; // existing task sys_id return করো, null না

        $ws = $pdo->prepare("SELECT client_info FROM works WHERE sys_id = ? LIMIT 1");
        $ws->execute([$workSysId]);
        $work = $ws->fetch(PDO::FETCH_ASSOC);
        if (!$work) return 'NO_WORK';

        $ci          = json_decode($work['client_info'], true) ?? [];
        $clientName  = $ci['name']   ?? 'Unknown';
        $clientSysId = $ci['sys_id'] ?? null;
        $ticketNos   = implode(', ', $conf['ticket_nos'] ?? []);
        $taskName    = 'Air Ticket' . ($ticketNos ? ' — ' . $ticketNos : ' — ' . $conf['sys_id']);

        $sw = $pdo->prepare("SELECT sys_id FROM service_works WHERE work_sys_id = ? AND service_slug = 'air_ticket' LIMIT 1");
        $sw->execute([$workSysId]);
        $swSysId = $sw->fetchColumn() ?: null;

        require_once __DIR__ . '/../../server/sys_id_generator_v2.php';
        require_once __DIR__ . '/../../server/generate_meta_data.php';

        $taskIds  = generateV2IDs($pdo, 'tasks');
        $taskMeta = buildMetaData(null, $userName);

        $pdo->prepare("
            INSERT INTO tasks (uuid, sys_id, service_work_sys_id, work_sys_id, client_sys_id, workname, client_name, status, service_slug, confirmation_sys_id, meta_data)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'open', 'air_ticket', ?, ?)
        ")->execute([
            $taskIds['uuid'], $taskIds['sys_id'],
            $swSysId, $workSysId, $clientSysId,
            $taskName, $clientName,
            $conf['sys_id'], $taskMeta,
        ]);

        return $taskIds['sys_id'];

    } catch (Throwable $e) {
        return 'ERR:' . $e->getMessage();
    }
}

// ── Helper: short local ID generator (Q-001, B-001 etc) ──────
function _localId(array $existing, string $prefix): string
{
    $max = 0;
    foreach ($existing as $item) {
        $id  = $item['sys_id'] ?? '';
        if (strpos($id, $prefix . '-') === 0) {
            $num = (int) substr($id, strlen($prefix) + 1);
            if ($num > $max) $max = $num;
        }
    }
    return $prefix . '-' . str_pad($max + 1, 3, '0', STR_PAD_LEFT);
}

// ── Helper: Booking Copy extraction prompt (Gemini) ───────────
// Deliberately narrower than the Confirmation extraction prompt — a
// Booking never has issued ticket numbers yet (those only exist once the
// airline issues tickets, which is recorded at Confirmation stage), so
// ticket_number is intentionally NOT requested here.
function _bookingCopyPrompt(): string
{
    return <<<PROMPT
Extract airline booking details from this booking confirmation/itinerary document (PDF/image) and return ONLY valid JSON matching this exact schema.

SCHEMA:
{
  "pnr": "",
  "airline": "",
  "airline_code": "",
  "airline_ref": "",
  "segments": [
    {
      "flight": "",
      "cls": "",
      "date": "DDMMM",
      "route": "FROM-TO",
      "departure": "HHMM",
      "arrival": "HHMM",
      "tag": "O"
    }
  ],
  "baggage_pieces": 0,
  "baggage_kg": 0,
  "cabin": "",
  "duration": "",
  "aircraft": "",
  "departure_terminal": "",
  "arrival_terminal": "",
  "meal": "",
  "seat": "",
  "fares": [
    {
      "type": "ADT/CHD/INF",
      "pax": 0,
      "base_fare": 0,
      "taxes": 0,
      "gross_fare": 0,
      "net_fare": 0,
      "payable": 0
    }
  ],
  "passengers": [
    {
      "name": "",
      "given_name": "",
      "surname": "",
      "passport_no": "",
      "dob": "DD-MM-YYYY"
    }
  ],
  "currency": "BDT"
}

EXTRACTION RULES:
- pnr: the booking/reservation reference code (labels: PNR, BOOKING REF, RESERVATION CODE, REC LOC, CONFIRMATION CODE). Do NOT extract ticket numbers — bookings never carry ticket numbers at this stage.
- airline_code: the airline's own alphanumeric designator code (e.g. "BG", "EK", "QR") if shown separately from the airline's full name.
- airline_ref: an airline reference number distinct from the PNR, if the document shows one separately (e.g. "Airline Ref", "Carrier Reference"). Leave "" if there is no such separate field.
- route: "FROM-TO" using IATA airport codes when present, otherwise city names.
- date: DDMMM format (e.g. 21AUG). departure/arrival: 24h HHMM format.
- tag: "O" (Outbound) or "I" (Inbound/Return) — which direction of the overall trip this segment belongs to. Figure this out by looking at the WHOLE trip, not just one segment in isolation:
  - Find the passenger's true origin city (the FROM of the very first segment) and true final destination/home-return city.
  - Follow the chain of segments in document order. A segment is OUTBOUND ("O") as long as the journey is still moving away from the origin toward the destination — this includes every connecting/transit flight of that same outward trip (e.g. Dhaka→Kunming then Kunming→Shanghai are BOTH "O": Kunming is a transit stop mid-journey, not a new direction).
  - Once a segment's FROM city is the destination the outbound journey arrived at (or once the chain of flights visibly turns back toward the origin city), that segment and every segment after it in the same return journey are INBOUND ("I") — including that return journey's own transit/connecting stops (e.g. Shanghai→Kunming then Kunming→Dhaka are BOTH "I").
  - A one-way trip (no return flights at all) — tag every segment "O".
  - Do NOT tag based on segment position/index alone and do NOT treat every stop as a new direction — only the outbound→inbound turnaround point changes the tag, transit stops within the same direction do not.
  - If you genuinely cannot determine direction from the document (e.g. it is clearly a multi-city trip with 3+ distinct, unrelated cities rather than a there-and-back trip), tag every segment "O" and do not guess.
- baggage_pieces, baggage_kg, cabin, duration, aircraft, departure_terminal, arrival_terminal, meal, seat: these are BOOKING-LEVEL fields (one value each per document), not per-segment. Extract them once, representing the overall/primary values shown on the document (if the document lists them per-leg, use the first/primary leg's values).
  - baggage_pieces / baggage_kg: the checked baggage allowance, split into its two possible components — a piece count (e.g. "2 PIECES" → baggage_pieces: 2) and/or a weight in kilograms (e.g. "30KG" → baggage_kg: 30). A document may print either one alone, or both together (e.g. "2 PIECES / 30KG" or "2PC(35KG)") — extract whichever is actually present; leave the other at 0 when the document doesn't state it. Never guess or assume a default allowance — only use what's explicitly printed, and never invent a piece count just because a weight is given (or vice versa).
  - cabin: the cabin/class shown, whether labeled "Class" or "Cabin" (e.g. "Economy", "Business", "Y", "J").
  - duration: total flight duration as printed (e.g. "7h 45m").
  - aircraft: aircraft model/type if shown (e.g. "Airbus A330", "Boeing 777"), separate from the flight number.
  - departure_terminal / arrival_terminal: terminal numbers/labels if shown separately for departure and arrival (e.g. "Terminal 1", "T3").
  - meal: meal plan if indicated (e.g. "Meal", "No Meal", "Snack", a specific meal code). Use "" if not mentioned at all.
  - seat: pre-assigned seat number if shown (e.g. "14C"). Use "" if no seat assignment is visible (the UI will show this as N/A).
- fares: extract whatever fare/price information is visible, even if it is only a single total amount — do NOT return an empty array just because there is no itemized base/tax breakdown.
  - If the document shows a full breakdown per passenger type (ADT/CHD/INF) with separate base fare, taxes, and total — extract one fares[] entry per passenger type with all of those fields filled in.
  - If the document shows only ONE total amount for all passengers (no base/tax split, no per-type split) — still return ONE fares[] entry: type="ADT", pax=the total passenger count, gross_fare=that total amount, base_fare=that same total amount (since it can't be split further), taxes=0, net_fare=0, payable=0. A single total is still a fare — extracting it is more useful than an empty array.
  - If the document shows a total AND a tax/surcharge line separately (even without a full per-type breakdown), put the tax amount in taxes and (total - taxes) in base_fare.
  - Only return an empty fares[] array if there is truly NO price/amount of any kind visible anywhere in the document.
  - type: "ADT" (Adult), "CHD"/"CNN" (Child), "INF" (Infant) — if the document doesn't distinguish passenger types, use "ADT" with pax = total passenger count.
- passengers: list every traveler/passenger named on the document (labels: Passenger, Traveler, Pax Name, Guest). Include passport_no only if actually printed on this document — do NOT guess it. name: full name as printed; also split into given_name/surname when the document shows them separately or the name is clearly "SURNAME/GIVEN" or "GIVEN SURNAME" format. dob: only if printed on this document.
- Populate only fields that are clearly present in the document — use "" for missing strings, 0 for missing numbers, [] for missing arrays. Never fabricate baggage_pieces, baggage_kg, cabin, duration, aircraft, terminal, meal, or seat values — leave "" (or 0 for the baggage numbers) if not explicitly printed.
PROMPT;
}

// Used by preview_extract_confirmed_ticket_file ONLY (confirm-air-ticket.php's
// Mode A upload step) — an already-ISSUED ticket/confirmation document, the
// opposite case from _bookingCopyPrompt()'s pre-ticketing Booking Copy.
// Same booking-level schema as _bookingCopyPrompt(), PLUS per-passenger
// ticket_number/seat (which that prompt explicitly refuses to extract).
function _confirmedTicketCopyPrompt(): string
{
    return <<<PROMPT
Extract airline ticket/confirmation details from this ISSUED ticket or booking confirmation document (PDF/image) and return ONLY valid JSON matching this exact schema.

SCHEMA:
{
  "pnr": "",
  "airline": "",
  "airline_code": "",
  "airline_ref": "",
  "segments": [
    {
      "flight": "",
      "cls": "",
      "date": "DDMMM",
      "route": "FROM-TO",
      "departure": "HHMM",
      "arrival": "HHMM",
      "tag": "O"
    }
  ],
  "baggage_pieces": 0,
  "baggage_kg": 0,
  "cabin": "",
  "duration": "",
  "aircraft": "",
  "departure_terminal": "",
  "arrival_terminal": "",
  "meal": "",
  "fares": [
    {
      "type": "ADT/CHD/INF",
      "pax": 0,
      "base_fare": 0,
      "taxes": 0,
      "gross_fare": 0,
      "net_fare": 0,
      "payable": 0
    }
  ],
  "passengers": [
    {
      "name": "",
      "given_name": "",
      "surname": "",
      "passport_no": "",
      "dob": "DD-MM-YYYY",
      "ticket_number": "",
      "seat": ""
    }
  ],
  "currency": "BDT"
}

EXTRACTION RULES:
- This document is an ALREADY-ISSUED ticket/confirmation, NOT a pre-ticketing booking copy — so, unlike a plain booking copy, it DOES normally carry ticket numbers. Extract them.
- pnr: the booking/reservation reference code (labels: PNR, BOOKING REF, RESERVATION CODE, REC LOC, CONFIRMATION CODE) if shown, separate from any ticket number.
- airline_code: the airline's own alphanumeric designator code (e.g. "BG", "EK", "QR") if shown separately from the airline's full name.
- airline_ref: an airline reference number distinct from the PNR, if shown separately. Leave "" if there is no such separate field.
- route: "FROM-TO" using IATA airport codes when present, otherwise city names.
- date: DDMMM format (e.g. 21AUG). departure/arrival: 24h HHMM format.
- tag: "O" (Outbound) or "I" (Inbound/Return) — same direction-detection logic as a normal booking copy: follow the chain of segments in document order, everything moving away from the true origin toward the destination (including connecting/transit stops) is "O"; once the journey turns back toward the origin it and everything after is "I". A one-way trip (no return flights) — tag every segment "O". If genuinely undeterminable (3+ unrelated cities), tag every segment "O".
- baggage_pieces, baggage_kg, cabin, duration, aircraft, departure_terminal, arrival_terminal, meal: BOOKING-LEVEL fields (one value each per document). Extract once, representing the overall/primary values (first/primary leg's values if listed per-leg).
  - baggage_pieces / baggage_kg: split a combined allowance into its piece-count and/or kg components (e.g. "2 PIECES / 30KG" or "2PC(35KG)") — extract whichever is present, leave the other at 0 if not stated. Never guess a default.
  - cabin: the cabin/class shown ("Economy", "Business", "Y", "J").
  - duration: total flight duration as printed.
  - aircraft: aircraft model/type if shown, separate from the flight number.
  - departure_terminal / arrival_terminal: terminal numbers/labels if shown separately.
  - meal: meal plan if indicated. Use "" if not mentioned.
- fares: extract whatever fare/price information is visible, even if only a single total amount.
  - CRITICAL — base_fare, taxes, and gross_fare must ALWAYS be the amount for a SINGLE ONE passenger of that type, never the combined/multiplied total for all passengers of that type. pax is a separate multiplier field used downstream — do not pre-multiply the fare amounts by it and do not divide pax back out of them. If the document prints a combined total for N passengers of the same type (e.g. "2 Adults ... Total: 9,698" with no per-passenger breakdown shown), divide that total by N first and put the resulting PER-PASSENGER amount in base_fare/taxes/gross_fare, with pax=N.
  - Full breakdown shown per INDIVIDUAL passenger (e.g. each adult's own base/tax/total row, even if two passengers happen to show identical numbers) → one fares[] entry per passenger type, with base_fare/taxes/gross_fare equal to that SINGLE passenger's own amount and pax=count of passengers of that type.
  - Only ONE total for all passengers (no base/tax split, no per-type split) → one fares[] entry: type="ADT", pax=total passenger count, gross_fare=(that total ÷ pax), base_fare=that same per-passenger amount, taxes=0, net_fare=0, payable=0.
  - Total + separate tax/surcharge line (no full per-type breakdown) → compute the PER-PASSENGER tax and PER-PASSENGER (total-tax) amount — i.e. divide both the tax line and the remaining base by the passenger count first — then put those per-passenger amounts in taxes and base_fare.
  - Only return an empty fares[] array if there is truly no price/amount visible anywhere.
  - type: "ADT" (Adult), "CHD"/"CNN" (Child), "INF" (Infant) — if undistinguished, use "ADT" with pax = total passenger count.
- passengers: list every traveler/passenger named on the document (labels: Passenger, Traveler, Pax Name, Guest). name: full name as printed; also split into given_name/surname when shown separately or the name is clearly "SURNAME/GIVEN" or "GIVEN SURNAME" format. passport_no/dob: only if actually printed — do NOT guess.
  - ticket_number: the airline e-ticket number actually printed for THAT passenger (often a long numeric string, sometimes prefixed with the airline's 3-digit ticketing code, e.g. "988-1234567890"). If the document shows only ONE ticket number total and multiple passengers, still list that SAME ticket_number under every passenger (one ticket can cover a group booking). If the document shows a DIFFERENT ticket number for each passenger, match each one to its own passenger exactly as printed — never swap or guess which belongs to whom.
  - seat: seat assignment if printed for that passenger (e.g. "14C"); empty string "" if not shown — seat numbers are often not assigned at ticketing time, that is normal and expected.
  - Do not invent, duplicate, or guess a ticket_number or seat that is not actually printed on the document.
- Populate only fields that are clearly present in the document — use "" for missing strings, 0 for missing numbers, [] for missing arrays. Never fabricate baggage_pieces, baggage_kg, cabin, duration, aircraft, terminal, or meal values — leave "" (or 0 for the baggage numbers) if not explicitly printed.
PROMPT;
}

// ── Helper: parse a combined baggage display string back into its two
// numeric components. The rendered ticket's "Baggage" field is in-place
// editable as ONE text field for a quick on-document fix (e.g. staff
// notice it says "2 Pieces" but the airline actually allows "2 Pieces
// (30 KG)" and retype it right there) — the underlying data model is
// still the two separate baggage_pieces/baggage_kg fields, so a save
// from that field has to be parsed back into them. Accepts the formats
// this page itself produces ("2 Pieces", "30 KG", "2 Pieces (30 KG)")
// as well as reasonable variations (singular "Piece", no space before
// the unit, "KGS"). Falls back to 0 for whichever half isn't found —
// never throws, so a staff member typing something unparseable just
// clears that half rather than erroring out.
function _parseBaggageString(string $s): array {
    $pieces = 0;
    $kg     = 0.0;
    if (preg_match('/(\d+)\s*Piece/i', $s, $m)) $pieces = (int)$m[1];
    if (preg_match('/([\d.]+)\s*KGS?/i', $s, $m)) $kg = (float)$m[1];
    return ['baggage_pieces' => $pieces, 'baggage_kg' => $kg];
}

// ── Helper: field-by-field compare of extracted vs existing booking ──
// Returns a flat list of mismatches the user can resolve one-by-one.
function _compareBookingData(array $extracted, array $existing): array
{
    $mismatches = [];

    $cmpScalar = function($field, $label) use (&$mismatches, $extracted, $existing) {
        $ex = trim((string)($extracted[$field] ?? ''));
        $cu = trim((string)($existing[$field]  ?? ''));
        if ($ex !== '' && $ex !== $cu) {
            $mismatches[] = ['field' => $field, 'label' => $label, 'existing' => $cu, 'extracted' => $ex];
        }
    };
    $cmpScalar('pnr', 'PNR');
    $cmpScalar('airline', 'Airline');
    $cmpScalar('airline_code', 'Airline Code');
    $cmpScalar('airline_ref', 'Airline Reference');
    $cmpScalar('baggage_pieces', 'Baggage (Pieces)');
    $cmpScalar('baggage_kg', 'Baggage (KG)');
    $cmpScalar('cabin', 'Cabin/Class');
    $cmpScalar('duration', 'Duration');
    $cmpScalar('aircraft', 'Aircraft');
    $cmpScalar('departure_terminal', 'Departure Terminal');
    $cmpScalar('arrival_terminal', 'Arrival Terminal');
    $cmpScalar('meal', 'Meal');
    $cmpScalar('seat', 'Seat');

    // Segments — compare as a joined route summary since segment arrays
    // rarely line up 1:1 when a booking copy has more/less detail than
    // what was keyed in manually.
    $routeStr = fn($segs) => implode(' / ', array_map(fn($s) => trim($s['route'] ?? ''), is_array($segs) ? $segs : []));
    $exRoute = $routeStr($extracted['segments'] ?? []);
    $cuRoute = $routeStr($existing['segments_json'] ?? []);
    if ($exRoute !== '' && $exRoute !== $cuRoute) {
        $mismatches[] = ['field' => 'segments', 'label' => 'Flight Segments (route)', 'existing' => $cuRoute, 'extracted' => $exRoute];
    }

    // Fares — only compare if the extraction actually found fare figures
    if (!empty($extracted['fares'])) {
        $sumKey = fn($fares, $key) => array_sum(array_map(fn($f) => (float)($f[$key] ?? 0) * (float)($f['pax'] ?? 1), is_array($fares) ? $fares : []));
        foreach (['net_fare' => 'Net Fare', 'payable' => 'Payable'] as $key => $label) {
            $exVal = round($sumKey($extracted['fares'], $key), 2);
            $cuVal = round($sumKey($existing['pricing_json'] ?? [], $key), 2);
            if ($exVal > 0 && abs($exVal - $cuVal) > 0.01) {
                $mismatches[] = ['field' => $key, 'label' => $label, 'existing' => $cuVal, 'extracted' => $exVal];
            }
        }
    }

    return $mismatches;
}

// ── Helper: Mind Board note-এর meta_data-তে "এই quotation-এ ব্যবহৃত হয়েছে"
// মার্ক করা — note bubble-এ badge দেখানোর জন্য (mindboard.js এই ফিল্ড
// পড়ে "Used in Q-00X" badge বসায়)। note-এ কোনো নতুন column যোগ করিনি,
// existing meta_data JSON-এই একটা key যোগ করা হচ্ছে যাতে schema migration
// লাগে না।
function _markNotesUsedInQuotation(PDO $pdo, array $noteIds, string $qSysId): void
{
    if (empty($noteIds)) return;
    $placeholders = implode(',', array_fill(0, count($noteIds), '?'));
    $stmt = $pdo->prepare("SELECT sys_id, meta_data FROM task_notes WHERE sys_id IN ($placeholders)");
    $stmt->execute($noteIds);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $upd = $pdo->prepare("UPDATE task_notes SET meta_data = ? WHERE sys_id = ?");
    foreach ($rows as $r) {
        $meta = $r['meta_data'] ? (json_decode($r['meta_data'], true) ?: []) : [];
        $used = $meta['used_in_quotations'] ?? [];
        if (!in_array($qSysId, $used, true)) {
            $used[] = $qSysId;
            $meta['used_in_quotations'] = $used;
            $upd->execute([json_encode($meta, JSON_UNESCAPED_UNICODE), $r['sys_id']]);
        }
    }
}

// ─────────────────────────────────────────────────────────────
// ── Task-lock helpers ──────────────────────────────────────────
// Once "Confirm & Create Task" fires for ONE confirmation, only that
// confirmation + its source booking + that booking's source quotation
// are locked — other quotations/bookings/confirmations in the same
// work stay fully editable.

// Does a task already exist for this specific confirmation?
function _atConfirmationLocked(PDO $pdo, string $workSysId, string $confSysId): bool
{
    if (!$workSysId || !$confSysId) return false;
    $s = $pdo->prepare("SELECT sys_id FROM tasks WHERE work_sys_id = ? AND confirmation_sys_id = ? LIMIT 1");
    $s->execute([$workSysId, $confSysId]);
    return (bool)$s->fetchColumn();
}

// Is this quotation locked? — true if ANY confirmation that traces back to
// this quotation (via booking.quotation_sys_id) already has a task.
function _atQuotationLocked(PDO $pdo, array $row, string $workSysId, string $qSysId): bool
{
    $bookings      = is_array($row['at_bookings'] ?? null) ? $row['at_bookings'] : [];
    $confirmations = is_array($row['at_confirmations'] ?? null) ? $row['at_confirmations'] : [];
    $bookingIds    = array_column(array_filter($bookings, fn($b) => ($b['quotation_sys_id'] ?? null) === $qSysId), 'sys_id');
    if (!$bookingIds) return false;
    foreach ($confirmations as $c) {
        if (in_array($c['booking_sys_id'] ?? null, $bookingIds, true) && _atConfirmationLocked($pdo, $workSysId, $c['sys_id'])) {
            return true;
        }
    }
    return false;
}

// Is this booking locked? — true if ANY confirmation built from this booking already has a task.
function _atBookingLocked(PDO $pdo, array $row, string $workSysId, string $bSysId): bool
{
    $confirmations = is_array($row['at_confirmations'] ?? null) ? $row['at_confirmations'] : [];
    foreach ($confirmations as $c) {
        if (($c['booking_sys_id'] ?? null) === $bSysId && _atConfirmationLocked($pdo, $workSysId, $c['sys_id'])) {
            return true;
        }
    }
    return false;
}

function _atLockedResponse(): void
{
    ob_clean();
    http_response_code(403);
    echo json_encode([
        'status'  => 'error',
        'message' => 'A task has already been created from this — it is now locked and cannot be edited or deleted.',
        'locked'  => true,
    ]);
    exit;
}

try {

    // ════════════════════════════════════════════════════════
    // GET — fetch full record
    // ════════════════════════════════════════════════════════
    if ($method === 'GET' && $action === 'get') {
        $taskSysId = $_GET['task_sys_id'] ?? '';
        $workSysId = $_GET['work_sys_id'] ?? '';

        $row = null;
        if ($workSysId) {
            $row = _fetchRowByWork($pdo, $workSysId);
        } elseif ($taskSysId) {
            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
        } else {
            throw new Exception('task_sys_id or work_sys_id is required');
        }

        ob_clean();
        echo json_encode([
            'status' => 'success',
            'data'   => $row,
        ]);
        exit;
    }

    // ════════════════════════════════════════════════════════
    // GET — list works that have at least one booking, for the
    // Booking Copy picker (Work select → Booking select) inside
    // booking-air-ticket.php when it's opened with no id/token/w
    // params. Authenticated only (session checked by the page
    // before it ever calls this).
    // ════════════════════════════════════════════════════════
    if ($method === 'GET' && $action === 'list_bookable_works') {
        if (!isset($_SESSION['user_email'])) {
            ob_clean();
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
            exit;
        }
        // works.sys_id is the table's own primary key — work_sys_id is
        // only the FOREIGN-KEY column name used by other tables (like
        // air_tickets) that reference a work. Joining on w.work_sys_id
        // (a column that doesn't exist on works) was the bug.
        // works.sys_id and air_tickets.work_sys_id were created under
        // different default collations on this DB (utf8mb4_general_ci vs
        // utf8mb4_unicode_ci — SQLSTATE[HY000] 1267 "Illegal mix of
        // collations... for operation '='" on this JOIN), most likely
        // because the two tables/columns were added to the schema at
        // different times before the project settled on one collation.
        // Forcing both sides to the same collation here fixes this one
        // query without needing an ALTER TABLE migration; the proper
        // long-term fix is bringing every text column onto one collation
        // (see note left for Asif), but that's a separate, deliberate
        // schema change, not something to do inline in a bugfix.
        $sql = "
            SELECT at.work_sys_id, at.task_sys_id, at.at_bookings,
                   w.work_name, w.client_info, w.service_type, w.meta_data
            FROM air_tickets at
            LEFT JOIN works w ON w.sys_id COLLATE utf8mb4_unicode_ci = at.work_sys_id COLLATE utf8mb4_unicode_ci
            WHERE at.at_bookings IS NOT NULL AND at.at_bookings != '' AND at.at_bookings != '[]'
        ";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $works = [];
        foreach ($rows as $r) {
            $bookings = json_decode($r['at_bookings'], true) ?: [];
            if (empty($bookings)) continue;
            $clientInfo = $r['client_info'] ? (json_decode($r['client_info'], true) ?: []) : [];
            // created_by_date lives inside works.meta_data as a JSON
            // object ({"created_by_date":{"user":...,"date":"DD-MM-YYYY
            // HH:MM"}, "updated_by_date":[...]}) — works has no own
            // created_at column, per the confirmed requirement for the
            // date-range filter on the Booking Copy work list.
            $workMeta = $r['meta_data'] ? (json_decode($r['meta_data'], true) ?: []) : [];
            $createdDateRaw = $workMeta['created_by_date']['date'] ?? '';
            $createdDateIso = '';
            if ($createdDateRaw) {
                $dt = DateTime::createFromFormat('d-m-Y H:i', $createdDateRaw);
                if ($dt) $createdDateIso = $dt->format('Y-m-d');
            }
            $works[] = [
                'work_sys_id'   => $r['work_sys_id'],
                'task_sys_id'   => $r['task_sys_id'],
                'work_name'     => $r['work_name'] ?? '',
                'client_name'   => $clientInfo['name'] ?? $clientInfo['client_name'] ?? '',
                'client_sys_id' => $clientInfo['sys_id'] ?? $clientInfo['client_sys_id'] ?? '',
                'booking_count' => count($bookings),
                'created_date'  => $createdDateIso, // 'YYYY-MM-DD' or '' — for the date-range filter, sorts/compares cleanly
            ];
        }
        ob_clean();
        echo json_encode(['status' => 'success', 'works' => $works]);
        exit;
    }

    // ════════════════════════════════════════════════════════
    // GET — list_confirmed_tickets: powers confirm-air-ticket.php's
    // Mode A list, Step 1 (Work list). ONE ROW PER WORK — same drill-down
    // shape as booking-air-ticket.php's own Mode A (list_bookable_works's
    // Work list → atPickWork → GET ?action=get&work_sys_id=... for that
    // Work's own bookings). The user confirmed this should show Works
    // first, then Confirmed Tickets once you open a Work — NOT a flat
    // list of every individual Confirmation (that was the previous,
    // wrong shape of this action). The client's own Step 2 (listing a
    // picked Work's Confirmed Tickets) reuses the EXISTING 'get' action
    // above (GET ?action=get&work_sys_id=...), which already returns the
    // full row including at_confirmations — no second new action needed
    // for that step.
    //
    // Requires a session — confirm-air-ticket.php's Mode A page is only
    // reachable to a logged-in user in the first place (unlike
    // booking-air-ticket.php's own list_bookable_works, which has an
    // unrelated reason to tolerate no session — see that action's own
    // comment), so there's no reason for this one to allow anonymous
    // access either.
    // ════════════════════════════════════════════════════════
    if ($method === 'GET' && $action === 'list_confirmed_tickets') {
        if (!isset($_SESSION['user_email'])) {
            ob_clean();
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Not authenticated']);
            exit;
        }
        $sql = "
            SELECT at.work_sys_id, at.task_sys_id, at.at_confirmations,
                   w.work_name, w.client_info, w.meta_data
            FROM air_tickets at
            LEFT JOIN works w ON w.sys_id COLLATE utf8mb4_unicode_ci = at.work_sys_id COLLATE utf8mb4_unicode_ci
            WHERE at.at_confirmations IS NOT NULL AND at.at_confirmations != '' AND at.at_confirmations != '[]'
        ";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $works = [];
        foreach ($rows as $r) {
            $confirmations = json_decode($r['at_confirmations'], true) ?: [];
            if (empty($confirmations)) continue;
            $clientInfo = $r['client_info'] ? (json_decode($r['client_info'], true) ?: []) : [];
            // created_date, same source/shape as list_bookable_works just
            // above, for the same optional date-range filter on this list.
            $workMeta = $r['meta_data'] ? (json_decode($r['meta_data'], true) ?: []) : [];
            $createdDateRaw = $workMeta['created_by_date']['date'] ?? '';
            $createdDateIso = '';
            if ($createdDateRaw) {
                $dt = DateTime::createFromFormat('d-m-Y H:i', $createdDateRaw);
                if ($dt) $createdDateIso = $dt->format('Y-m-d');
            }
            $works[] = [
                'work_sys_id'        => $r['work_sys_id'],
                'task_sys_id'        => $r['task_sys_id'],
                'work_name'          => $r['work_name'] ?? '',
                'client_name'        => $clientInfo['name'] ?? $clientInfo['client_name'] ?? '',
                'client_sys_id'      => $clientInfo['sys_id'] ?? $clientInfo['client_sys_id'] ?? '',
                'confirmation_count' => count($confirmations),
                'created_date'       => $createdDateIso,
            ];
        }
        ob_clean();
        echo json_encode(['status' => 'success', 'works' => $works]);
        exit;
    }

    // ════════════════════════════════════════════════════════
    // GET — PUBLIC booking lookup for booking-air-ticket.php
    // No session/auth required — access is controlled entirely by the
    // booking_sys_id + share_token pair (same unguessable-link model as
    // pay-invoice.php's invoice public_token).
    //
    // ⚠️ booking_sys_id (B-001, B-002...) is generated LOCALLY inside
    // each air_tickets row's own at_bookings array via _localId() — it is
    // NOT globally unique, so two different tasks/works can each have
    // their own, completely different "B-002". The first version of this
    // endpoint used JSON_SEARCH across the whole table to guess which row
    // contained the id, which could — and did — silently return a WRONG
    // row's booking of the same local id, making a perfectly valid share
    // link fail with "invalid or expired" (real bug, found via user
    // report + DB check: the same "B-002" existed in two rows). Fixed by
    // requiring the row's own task_sys_id/work_sys_id in the URL too
    // (embedded by get_booking_share_link) so the exact row is looked up
    // directly, with no guessing.
    // ════════════════════════════════════════════════════════
    if ($method === 'GET' && $action === 'get_booking_public') {
        $bookingSysId = $_GET['id']    ?? '';
        $shareToken   = $_GET['token'] ?? '';
        $pubTaskSysId = $_GET['t']     ?? '';
        $pubWorkSysId = $_GET['w']     ?? '';
        if (!$bookingSysId || !$shareToken || (!$pubTaskSysId && !$pubWorkSysId)) {
            ob_clean();
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid or missing link.']);
            exit;
        }

        $row = $pubWorkSysId ? _fetchRowByWork($pdo, $pubWorkSysId) : _fetchRow($pdo, $pubTaskSysId);

        $booking = null;
        if ($row) {
            foreach ($row['at_bookings'] as $b) {
                if (($b['sys_id'] ?? '') === $bookingSysId) { $booking = $b; break; }
            }
        }

        if (!$booking || ($booking['share_token'] ?? '') === '' || !hash_equals($booking['share_token'], $shareToken)) {
            ob_clean();
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'This link is invalid or has expired.']);
            exit;
        }

        // Real linked travelers for this booking's work — works.traveler_sys_ids
        // already carries a passport snapshot (name, passport_no, etc.) per
        // traveler, written at link-time by api/works/travelers.php, so no
        // extra join to the travelers table is needed here. Used so the
        // document can show the actual linked traveler(s) instead of the
        // "(traveler not yet linked)" placeholder.
        $linkedTravelers = [];
        $workSysIdForTravelers = $row['work_sys_id'] ?? $pubWorkSysId;
        if ($workSysIdForTravelers) {
            $wStmt = $pdo->prepare("SELECT traveler_sys_ids FROM works WHERE sys_id = ? LIMIT 1");
            $wStmt->execute([$workSysIdForTravelers]);
            $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
            if ($wRow && !empty($wRow['traveler_sys_ids'])) {
                $linkedTravelers = json_decode($wRow['traveler_sys_ids'], true) ?: [];
            }
        }

        ob_clean();
        echo json_encode([
            'status'      => 'success',
            'booking'     => $booking,
            'linked_travelers' => $linkedTravelers,
            // Returned so the PHP page (server-side, before any HTML is
            // emitted) can embed these for its own authenticated-only save
            // calls to the existing update_booking action — never exposed
            // to or used by the public/unauthenticated viewer.
            'task_sys_id' => $row['task_sys_id'] ?? null,
            'work_sys_id' => $row['work_sys_id'] ?? null,
        ]);
        exit;
    }

    // get_confirmation_public — same unguessable-link model as
    // get_booking_public above (own share_token, validated with
    // hash_equals, requires id + token + one of t/w since conf_sys_id
    // alone isn't globally unique either). Used by confirm-air-ticket.php's
    // Mode B (ticket preview). Also resolves and returns the linked
    // booking (for PNR/airline/segments/fare — a confirmation still has no
    // snapshot of its own for those, per the existing design) and the
    // Work's linked travelers, same as get_booking_public, so the ticket
    // page has everything in one call.
    if ($method === 'GET' && $action === 'get_confirmation_public') {
        $confSysId    = $_GET['id']    ?? '';
        $shareToken   = $_GET['token'] ?? '';
        $pubTaskSysId = $_GET['t']     ?? '';
        $pubWorkSysId = $_GET['w']     ?? '';
        if (!$confSysId || !$shareToken || (!$pubTaskSysId && !$pubWorkSysId)) {
            ob_clean();
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid or missing link.']);
            exit;
        }

        $row = $pubWorkSysId ? _fetchRowByWork($pdo, $pubWorkSysId) : _fetchRow($pdo, $pubTaskSysId);

        $confirmation = null;
        if ($row) {
            foreach (($row['at_confirmations'] ?? []) as $c) {
                if (($c['sys_id'] ?? '') === $confSysId) { $confirmation = $c; break; }
            }
        }

        if (!$confirmation || ($confirmation['share_token'] ?? '') === '' || !hash_equals($confirmation['share_token'], $shareToken)) {
            ob_clean();
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'This link is invalid or has expired.']);
            exit;
        }

        $booking = null;
        foreach (($row['at_bookings'] ?? []) as $b) {
            if (($b['sys_id'] ?? '') === ($confirmation['booking_sys_id'] ?? '')) { $booking = $b; break; }
        }

        $linkedTravelers = [];
        $workSysIdForTravelers = $row['work_sys_id'] ?? $pubWorkSysId;
        if ($workSysIdForTravelers) {
            $wStmt = $pdo->prepare("SELECT traveler_sys_ids FROM works WHERE sys_id = ? LIMIT 1");
            $wStmt->execute([$workSysIdForTravelers]);
            $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
            if ($wRow && !empty($wRow['traveler_sys_ids'])) {
                $linkedTravelers = json_decode($wRow['traveler_sys_ids'], true) ?: [];
            }
        }

        ob_clean();
        echo json_encode([
            'status'            => 'success',
            'confirmation'      => $confirmation,
            'booking'           => $booking,
            'linked_travelers'  => $linkedTravelers,
            'task_sys_id'       => $row['task_sys_id'] ?? null,
            'work_sys_id'       => $row['work_sys_id'] ?? null,
        ]);
        exit;
    }

    // suggest_clients_works — powers the "Suggested Clients" / "Suggested
    // Work" panel on the Add Booking form (the newly-freed right-side
    // space). Two independent lists, both read-only, GET (same as
    // list_bookable_works above — must sit before the POST-only gate
    // below, or a GET call here dies with "Method not allowed"):
    //   - clients: works.client_info grouped and counted, top 6 by how
    //     many works that client has — "যাদের কাজ সবচেয়ে বেশি করা হয়"
    //   - works: the 6 most-recently-created works (same meta_data.
    //     created_by_date parsing used by list_bookable_works above),
    //     so the user can jump straight to the newest work.
    // No session check here on purpose: this mirrors list_bookable_works
    // (also unauthenticated-tolerant) and only reads works' own public
    // fields, nothing sensitive.
    if ($action === 'suggest_clients_works') {
        $rows = $pdo->query("SELECT sys_id, work_name, client_info, meta_data FROM works")->fetchAll(PDO::FETCH_ASSOC);

        $clientCounts = []; // client_sys_id => ['name'=>, 'count'=>]
        $worksWithDate = [];

        foreach ($rows as $r) {
            $clientInfo = $r['client_info'] ? (json_decode($r['client_info'], true) ?: []) : [];
            $cSysId = $clientInfo['sys_id'] ?? $clientInfo['client_sys_id'] ?? '';
            $cName  = $clientInfo['name'] ?? $clientInfo['client_name'] ?? '';
            if ($cSysId !== '') {
                if (!isset($clientCounts[$cSysId])) {
                    $clientCounts[$cSysId] = ['sys_id' => $cSysId, 'name' => $cName, 'count' => 0];
                }
                $clientCounts[$cSysId]['count']++;
            }

            $workMeta = $r['meta_data'] ? (json_decode($r['meta_data'], true) ?: []) : [];
            $createdDateRaw = $workMeta['created_by_date']['date'] ?? '';
            $ts = 0;
            if ($createdDateRaw) {
                $dt = DateTime::createFromFormat('d-m-Y H:i', $createdDateRaw);
                if ($dt) $ts = $dt->getTimestamp();
            }
            $worksWithDate[] = [
                'work_sys_id' => $r['sys_id'],
                'work_name'   => $r['work_name'] ?? '',
                'client_name' => $cName,
                'client_sys_id' => $cSysId,
                '_ts'         => $ts,
            ];
        }

        usort($clientCounts, function ($a, $b) { return $b['count'] <=> $a['count']; });
        $topClients = array_slice(array_values($clientCounts), 0, 6);

        usort($worksWithDate, function ($a, $b) { return $b['_ts'] <=> $a['_ts']; });
        $recentWorks = array_slice($worksWithDate, 0, 6);
        foreach ($recentWorks as &$w) { unset($w['_ts']); }
        unset($w);

        ob_clean();
        echo json_encode(['status' => 'success', 'clients' => $topClients, 'works' => $recentWorks]);
        exit;
    }

    // ════════════════════════════════════════════════════════
    // POST — all write actions
    // ════════════════════════════════════════════════════════
    if ($method !== 'POST') throw new Exception('Method not allowed');

    // preview_extract_booking_file runs BEFORE the task_sys_id/work_sys_id
    // gate below on purpose — it's called from the "Add Booking" standalone
    // flow (booking-air-ticket.php) at the point where no Work exists yet
    // at all, same as it already runs for a normal new (unsaved) booking
    // inside an existing Work's Booking tab. No DB write here either way —
    // it only extracts and returns data; the caller decides what to do
    // with it (keep it in localStorage until a Work is ready, in this
    // flow's case).
    if ($action === 'preview_extract_booking_file') {
        $kind = $_POST['kind'] ?? 'booking_copy'; // booking_copy | client_conversation
        if (!in_array($kind, ['booking_copy', 'client_conversation'], true)) {
            throw new Exception('Invalid kind');
        }
        if (empty($_FILES['file'])) throw new Exception('No file uploaded');

        require_once __DIR__ . '/../../server/confirmation_file_upload.php';

        $saved     = previewBookingFile(['php_file' => $_FILES['file']]);
        $tempLocal = $saved['_temp_local'];
        $mimeType  = $saved['mime_type'];

        $extractedData = null;
        $transcript     = null;
        try {
            $isImage = str_starts_with($mimeType, 'image/');
            $isPdf   = $mimeType === 'application/pdf';
            $isAudio = str_starts_with($mimeType, 'audio/');

            if ($kind === 'booking_copy' && ($isImage || $isPdf)) {
                $extractedData = geminiCallWithFile($tempLocal, $mimeType, _bookingCopyPrompt(), 8192);
            } elseif ($kind === 'client_conversation') {
                $pendingDataRaw = $_POST['pending_booking_data'] ?? '';
                $pendingData    = $pendingDataRaw !== '' ? json_decode($pendingDataRaw, true) : null;
                $hasPendingData = is_array($pendingData) && (
                    !empty($pendingData['pnr']) || !empty($pendingData['airline']) || !empty($pendingData['segments'])
                );

                if ($hasPendingData) {
                    $currentDataJson = json_encode([
                        'pnr'           => $pendingData['pnr']           ?? '',
                        'airline'       => $pendingData['airline']       ?? '',
                        'segments'      => $pendingData['segments']      ?? [],
                        'total_payable' => $pendingData['total_payable'] ?? 0,
                    ], JSON_UNESCAPED_UNICODE);

                    if ($isAudio) {
                        $convPrompt = "This audio is a recorded conversation between a travel agent and a client about a flight booking. "
                            . "First, transcribe the audio faithfully. Then compare what was discussed against this booking's current (not-yet-saved) data and return ONLY valid JSON:\n"
                            . "{\n  \"transcript\": \"\",\n  \"matches_booking\": true,\n  \"discrepancies\": [\"short description of each mismatch, if any\"]\n}\n\n"
                            . "Current booking data:\n" . $currentDataJson;
                    } else {
                        $convPrompt = "This is a screenshot of a conversation with a client about a flight booking. "
                            . "Read the conversation and compare it against this booking's current (not-yet-saved) data. Return ONLY valid JSON:\n"
                            . "{\n  \"transcript\": \"(the conversation text as read)\",\n  \"matches_booking\": true,\n  \"discrepancies\": [\"short description of each mismatch, if any\"]\n}\n\n"
                            . "Current booking data:\n" . $currentDataJson;
                    }
                } else {
                    $convPrompt = "This is a recorded conversation (or a screenshot of a text conversation) between a travel agent and a client about a flight booking. "
                        . "Transcribe or read it faithfully and return ONLY valid JSON:\n"
                        . "{\n  \"transcript\": \"\"\n}";
                }

                if ($isAudio || $isImage || $isPdf) {
                    $result = geminiCallWithFile($tempLocal, $mimeType, $convPrompt, 4092);
                    if (is_array($result)) {
                        $transcript    = $result['transcript'] ?? null;
                        $extractedData = $result;
                    }
                }
            }
        } catch (Exception $aiErr) {
            error_log('[preview_extract_booking_file AI] ' . $aiErr->getMessage());
        }

        ob_clean();
        echo json_encode([
            'status'         => 'success',
            'temp_token'     => $saved['temp_token'],
            'file_name'      => $saved['name'],
            'mime_type'      => $mimeType,
            'kind'           => $kind,
            'extracted'      => $extractedData !== null,
            'extracted_data' => $extractedData,
            'transcript'     => $transcript,
        ]);
        exit;
    }

    // preview_extract_confirmed_ticket_file — confirm-air-ticket.php's
    // Mode A Step 1 (upload). Same pre-Work-gate placement and the same
    // "extract now, decide what to do with it later" shape as
    // preview_extract_booking_file just above, for the same reason: no
    // Work/Quotation/Booking/Confirmation exists yet at the moment this
    // file is uploaded — the standalone Add Confirmed Ticket flow only
    // creates all four once the user reviews the extracted data and hits
    // Save (see cfSaveConfirmedTicket in confirm-air-ticket.php, which
    // composes save_booking + update_booking_status + add_to_confirmation
    // + update_confirmation — no single new "create everything" action).
    //
    // Uses ITS OWN prompt (_confirmedTicketCopyPrompt() below) rather than
    // reusing _bookingCopyPrompt() as-is: that prompt explicitly says
    // "Do NOT extract ticket numbers — bookings never carry ticket numbers
    // at this stage", because it's written for PRE-ticketing Booking Copy
    // documents. A Confirmed Ticket upload is the OPPOSITE case — an
    // already-issued ticket/confirmation document that DOES carry ticket
    // numbers (and sometimes seats) — so reusing that prompt unmodified
    // would silently defeat the whole point of this feature (the user's
    // original requirement was that ticket numbers get extracted
    // automatically). The new prompt is the same booking-level schema
    // PLUS passengers[].ticket_number/seat, using the same matching
    // guidance already proven in extract_conf_tickets's own prompt
    // (one ticket number for multiple passengers vs. one each).
    if ($action === 'preview_extract_confirmed_ticket_file') {
        if (empty($_FILES['file'])) throw new Exception('No file uploaded');

        require_once __DIR__ . '/../../server/confirmation_file_upload.php';

        $saved     = previewBookingFile(['php_file' => $_FILES['file']]);
        $tempLocal = $saved['_temp_local'];
        $mimeType  = $saved['mime_type'];

        $extractedData = null;
        try {
            $isImage = str_starts_with($mimeType, 'image/');
            $isPdf   = $mimeType === 'application/pdf';
            if ($isImage || $isPdf) {
                $extractedData = geminiCallWithFile($tempLocal, $mimeType, _confirmedTicketCopyPrompt(), 8192);
            }
        } catch (Exception $aiErr) {
            error_log('[preview_extract_confirmed_ticket_file AI] ' . $aiErr->getMessage());
        }

        ob_clean();
        echo json_encode([
            'status'         => 'success',
            'temp_token'     => $saved['temp_token'],
            'file_name'      => $saved['name'],
            'mime_type'      => $mimeType,
            'extracted'      => $extractedData !== null,
            'extracted_data' => $extractedData,
        ]);
        exit;
    }

    // verify_client_copy — re-run the client-copy vs. current-form-data AI
    // comparison on an already-uploaded pending file (no re-upload needed),
    // using THIS moment's form fields. Runs before the work_sys_id gate for
    // the same reason preview_extract_booking_file does: the standalone Add
    // Booking flow has no Work yet when this is called.
    if ($action === 'verify_client_copy') {
        $token = (string)($body['temp_token'] ?? '');
        if ($token === '') throw new Exception('No temp_token given');

        require_once __DIR__ . '/../../server/confirmation_file_upload.php';
        $tempLocal = findPendingBookingTempFile($token);
        if (!$tempLocal) throw new Exception('ফাইলটি আর পাওয়া যাচ্ছে না — আবার আপলোড করুন।');

        $mimeType = (string)($body['mime_type'] ?? 'application/octet-stream');
        $pending  = is_array($body['pending_booking_data'] ?? null) ? $body['pending_booking_data'] : [];
        $currentDataJson = json_encode([
            'pnr'           => $pending['pnr']           ?? '',
            'airline'       => $pending['airline']       ?? '',
            'segments'      => $pending['segments']      ?? [],
            'total_payable' => $pending['total_payable']  ?? 0,
        ], JSON_UNESCAPED_UNICODE);

        $isAudio = str_starts_with($mimeType, 'audio/');
        $isImage = str_starts_with($mimeType, 'image/');
        $isPdf   = $mimeType === 'application/pdf';

        $convPrompt = ($isAudio
            ? "This audio is a recorded conversation between a travel agent and a client about a flight booking. "
              . "First, transcribe the audio faithfully. Then compare what was discussed against this booking's current data and return ONLY valid JSON:\n"
            : "This is a screenshot of a conversation with a client about a flight booking. "
              . "Read the conversation and compare it against this booking's current data. Return ONLY valid JSON:\n")
            . "{\n  \"transcript\": \"\",\n  \"matches_booking\": true,\n  \"discrepancies\": [\"short description of each mismatch, if any\"]\n}\n\n"
            . "Current booking data:\n" . $currentDataJson;

        $result = null;
        if ($isAudio || $isImage || $isPdf) {
            try {
                $result = geminiCallWithFile($tempLocal, $mimeType, $convPrompt, 4092);
            } catch (Exception $aiErr) {
                error_log('[verify_client_copy AI] ' . $aiErr->getMessage());
                throw new Exception('AI ভেরিফিকেশন করা যায়নি।');
            }
        }

        ob_clean();
        echo json_encode(['status' => 'success', 'result' => $result ?: []]);
        exit;
    }

    // suggest_work_titles — Add Booking standalone flow (no work_sys_id
    // yet): generates 2-3 short Work-title suggestions from the already-
    // extracted booking data (client name, airline, route, PNR), so the
    // user can click one instead of typing from scratch, but can still
    // edit the chosen/typed title freely afterward. Read-only, no DB write.
    if ($action === 'suggest_work_titles') {
        $clientName = trim((string)($body['client_name'] ?? ''));
        $airline    = trim((string)($body['airline'] ?? ''));
        $pnr        = trim((string)($body['pnr'] ?? ''));
        $segments   = is_array($body['segments'] ?? null) ? $body['segments'] : [];

        $routeBits = [];
        foreach ($segments as $s) {
            if (!empty($s['route'])) $routeBits[] = $s['route'];
        }
        $routeSummary = $routeBits ? implode(' / ', array_slice(array_unique($routeBits), 0, 3)) : '';

        $context = "Client name: {$clientName}\nAirline: {$airline}\nPNR: {$pnr}\nRoute(s): {$routeSummary}";

        $titles = [];
        try {
            $result = geminiJSON(
                'You generate short, professional Work titles for a travel agency\'s internal system. '
                . 'A Work title should be concise (under 8 words), clearly identify the client and the trip, '
                . 'and read naturally for office use — e.g. "Rahim - Dhaka to Jeddah (Umrah)" or "Ariq Mansur - DAC-DXB Air Ticket". '
                . 'Return ONLY valid JSON: {"titles": ["", "", ""]} — exactly 3 distinct short title suggestions, no extra commentary.',
                $context,
                400
            );
            // geminiJSON() returns ['success' => true, 'data' => [...]] on
            // success, or ['success' => false, 'error' => '...'] on failure
            // — titles live under $result['data']['titles'], NOT
            // $result['titles'] directly (that key never existed, which is
            // why this silently produced zero suggestions every time,
            // with no error ever logged).
            if (!empty($result['success']) && !empty($result['data']['titles']) && is_array($result['data']['titles'])) {
                $titles = array_values(array_filter(array_map('strval', $result['data']['titles'])));
            } elseif (empty($result['success'])) {
                error_log('[suggest_work_titles AI] ' . ($result['error'] ?? 'unknown error'));
            }
        } catch (Exception $aiErr) {
            error_log('[suggest_work_titles AI] ' . $aiErr->getMessage());
        }

        ob_clean();
        echo json_encode(['status' => 'success', 'titles' => $titles]);
        exit;
    }

    // match_booking_travelers_pool — same org-wide pool-matching logic as
    // match_booking_travelers below, but usable with NO work_sys_id (the
    // Add Booking standalone flow calls this before any Work exists, just
    // to tell the user "this traveler already exists in the system" — a
    // check-only read, never a link/write). The real match_booking_travelers
    // action (further below) still requires work_sys_id, unchanged, since
    // it also reports per-work linked/conflict status that has no meaning
    // without a work.
    if ($action === 'match_booking_travelers_pool') {
        $passengers = is_array($body['passengers'] ?? null) ? $body['passengers'] : [];

        $normName = function ($s) {
            $s = mb_strtolower(trim((string)$s));
            $s = preg_replace('/[^a-z0-9\s]/u', '', $s);
            return preg_replace('/\s+/', ' ', $s);
        };
        $normPp = function ($s) { return strtoupper(trim((string)$s)); };

        $allT = $pdo->query("SELECT sys_id, name, passport_info FROM travelers")->fetchAll(PDO::FETCH_ASSOC);
        $pool = [];
        foreach ($allT as $t) {
            $pInfo = [];
            if (!empty($t['passport_info'])) {
                $decoded = json_decode($t['passport_info'], true);
                if (is_array($decoded)) {
                    $pInfo = isset($decoded[0]) && is_array($decoded[0]) ? ($decoded[0]['bio_info'] ?? $decoded[0]) : $decoded;
                }
            }
            $pool[] = [
                'sys_id'      => $t['sys_id'],
                'name'        => $t['name'],
                'passport_no' => $pInfo['passport_no'] ?? $pInfo['passport_number'] ?? '',
            ];
        }

        $results = [];
        foreach ($passengers as $p) {
            $pName = $p['name'] ?? trim(($p['given_name'] ?? '') . ' ' . ($p['surname'] ?? ''));
            $pPp   = $p['passport_no'] ?? '';
            $match = null;

            if ($pPp !== '') {
                foreach ($pool as $t) {
                    if ($t['passport_no'] !== '' && $normPp($t['passport_no']) === $normPp($pPp)) { $match = $t; break; }
                }
            }
            if (!$match && $pName !== '') {
                foreach ($pool as $t) {
                    if ($normName($t['name']) === $normName($pName)) { $match = $t; break; }
                }
            }

            $results[] = $match
                ? ['extracted' => $p, 'exists' => true,  'traveler_sys_id' => $match['sys_id'], 'traveler_name' => $match['name']]
                : ['extracted' => $p, 'exists' => false, 'traveler_sys_id' => null,              'traveler_name' => null];
        }

        ob_clean();
        echo json_encode(['status' => 'success', 'results' => $results]);
        exit;
    }

    $taskSysId = $body['task_sys_id'] ?? $_POST['task_sys_id'] ?? '';
    $workSysId = $body['work_sys_id'] ?? $_POST['work_sys_id'] ?? '';
    $byWork    = !$taskSysId && $workSysId; // new flow: work_sys_id only

    if (!$taskSysId && !$workSysId) throw new Exception('task_sys_id or work_sys_id is required');

    switch ($action) {

        // ── INIT ─────────────────────────────────────────────
        case 'init': {
            $leadSysId = $body['lead_sys_id'] ?? null;
            if (!$workSysId) throw new Exception('work_sys_id is required');

            // Already exists by work?
            $existing = _fetchRowByWork($pdo, $workSysId);
            if (!$existing && $taskSysId) $existing = _fetchByContext($pdo, $taskSysId, $workSysId);
            if ($existing) {
                ob_clean();
                echo json_encode(['status' => 'success', 'message' => 'Already initialized', 'data' => $existing]);
                exit;
            }

            $ids  = generateV2IDs($pdo, 'air_tickets');
            $meta = buildMetaData(null, $userName);

            $pdo->prepare("
                INSERT INTO air_tickets (uuid, sys_id, lead_sys_id, work_sys_id, task_sys_id, at_quotations, at_bookings, at_confirmation, meta_data)
                VALUES (?, ?, ?, ?, ?, '[]', '[]', NULL, ?)
            ")->execute([$ids['uuid'], $ids['sys_id'], $leadSysId, $workSysId, $taskSysId ?: null, $meta]);

            ob_clean();
            echo json_encode([
                'status'  => 'success',
                'message' => 'Air ticket record initialized',
                'sys_id'  => $ids['sys_id'],
            ]);
            break;
        }

        // ── SAVE QUOTATION ────────────────────────────────────
        // at_quotations array তে নতুন quotation push করে
        case 'save_quotation': {
            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found. Call init first.');

            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];

            // ⚠️ Mind Board "Generate Quotation" ফিচার থেকে আসলে source note
            // গুলোর sys_id list পাঠানো হয় — কোন note থেকে এই quotation
            // তৈরি হয়েছে সেটা ট্র্যাক রাখার জন্য (Mind Board-এ badge + এখানে
            // পরে দেখার জন্য)। সাধারণ manual quotation-এ এটা খালি array থাকে।
            $sourceNoteIds = is_array($body['source_note_ids'] ?? null) ? $body['source_note_ids'] : [];

            // ⚠️ SOTO quotation-এর সব field (route, trip_option, baggage/price
            // options, refundable status ইত্যাদি) form_data object-এর ভেতরে
            // থাকে (quotation.js-এর atSaveQ() দেখুন) — আগে এই key-টা এখানে
            // গ্রহণই করা হতো না, ফলে SOTO quotation সেভ হতো ঠিকই (title/
            // airline/gross_fare বেঁচে থাকত, তাই card list-এ price দেখা
            // যেত) কিন্তু ফর্ম আবার খুললে পুরো form_data হারিয়ে যেত —
            // route/pax/baggage সব ফাঁকা দেখাত।
            $newQ = [
                'sys_id'          => _localId($quotations, 'Q'),
                'type'            => $body['type']          ?? 'gds',    // gds | soto
                'title'           => $body['title']         ?? '',
                'airline'         => $body['airline']       ?? '',
                'segments_json'   => $body['segments_json'] ?? [],
                'pax'             => $body['pax']           ?? [],
                'pricing_json'    => $body['pricing_json']  ?? [],
                'raw_input'       => $body['raw_input']       ?? '',
                'copy_text'       => $body['copy_text']       ?? '',
                'currency'        => strtoupper(trim($body['currency'] ?? 'BDT')) ?: 'BDT',
                'conversion_rate' => (float)($body['conversion_rate'] ?? 1) ?: 1,
                'commission_pct'  => (float)($body['commission_pct']  ?? 7),
                'govt_pct'        => (float)($body['govt_pct']        ?? 0.3),
                'markup_pct'      => (float)($body['markup_pct']      ?? 0),
                'client_total'    => (float)($body['client_total']    ?? 0),
                'gross_fare'      => (float)($body['gross_fare']      ?? 0),
                'net_fare'        => (float)($body['net_fare']        ?? 0),
                'total_payable'   => (float)($body['total_payable']   ?? 0),
                'form_data'       => $body['form_data']       ?? null,
                'source_note_ids' => $sourceNoteIds,
                'status'          => 'draft',
                'created_at'      => date('d-m-Y H:i'),
                'created_by'      => $userName,
                'created_by_id'   => $userId,
            ];

            $quotations[] = $newQ;

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, is_array($row['at_bookings']) ? $row['at_bookings'] : [], $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            // Source note গুলোতে "Used in Q-00X" মার্ক করা — quotation save
            // ব্যর্থ হলে এই ধাপ চলবে না (উপরের _saveRow() exception ছুঁড়লে
            // থেমে যাবে), তাই marking সবসময় সফল save-এর পরেই হয়
            if (!empty($sourceNoteIds)) {
                _markNotesUsedInQuotation($pdo, $sourceNoteIds, $newQ['sys_id']);
            }

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Quotation saved', 'quotation_sys_id' => $newQ['sys_id']]);
            break;
        }

        // ── UPDATE QUOTATION ──────────────────────────────────
        // Existing quotation update — sys_id দিয়ে match করে
        case 'update_quotation': {
            $qSysId = $body['quotation_sys_id'] ?? '';
            if (!$qSysId) throw new Exception('quotation_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atQuotationLocked($pdo, $row, $wSysIdForLock, $qSysId)) _atLockedResponse();

            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $found      = false;

            foreach ($quotations as &$q) {
                if ($q['sys_id'] === $qSysId) {
                    // Update allowed fields (status ও preserved)
                    if (isset($body['type']))          $q['type']          = $body['type'];
                    if (isset($body['title']))         $q['title']         = $body['title'];
                    if (isset($body['airline']))       $q['airline']       = $body['airline'];
                    if (isset($body['segments_json'])) $q['segments_json'] = $body['segments_json'];
                    if (isset($body['pax']))           $q['pax']           = $body['pax'];
                    if (isset($body['pricing_json']))  $q['pricing_json']  = $body['pricing_json'];
                    if (isset($body['raw_input']))      $q['raw_input']      = $body['raw_input'];
                    if (isset($body['copy_text']))      $q['copy_text']      = $body['copy_text'];
                    if (isset($body['currency']))       $q['currency']       = strtoupper(trim($body['currency'])) ?: 'BDT';
                    if (isset($body['conversion_rate']))$q['conversion_rate']= (float)$body['conversion_rate'] ?: 1;
                    if (isset($body['commission_pct'])) $q['commission_pct'] = (float)$body['commission_pct'];
                    if (isset($body['govt_pct']))       $q['govt_pct']       = (float)$body['govt_pct'];
                    if (isset($body['markup_pct']))     $q['markup_pct']     = (float)$body['markup_pct'];
                    if (isset($body['client_total']))   $q['client_total']   = (float)$body['client_total'];
                    if (isset($body['gross_fare']))     $q['gross_fare']     = (float)$body['gross_fare'];
                    if (isset($body['net_fare']))       $q['net_fare']       = (float)$body['net_fare'];
                    if (isset($body['total_payable']))  $q['total_payable']  = (float)$body['total_payable'];
                    if (isset($body['form_data']))      $q['form_data']      = $body['form_data']; // ⚠️ SOTO-এর সব field এখানেই থাকে — save_quotation-এর মতোই আগে মিসিং ছিল
                    $q['updated_at'] = date('d-m-Y H:i');
                    $q['updated_by'] = $userName;
                    $found = true;
                    break;
                }
            }
            unset($q);

            if (!$found) throw new Exception("Quotation '{$qSysId}' not found");

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, is_array($row['at_bookings']) ? $row['at_bookings'] : [], $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Quotation updated']);
            break;
        }

        // ── DELETE QUOTATION ──────────────────────────────────
        case 'delete_quotation': {
            $qSysId = $body['quotation_sys_id'] ?? '';
            if (!$qSysId) throw new Exception('quotation_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atQuotationLocked($pdo, $row, $wSysIdForLock, $qSysId)) _atLockedResponse();

            $existingBookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];
            if (array_filter($existingBookings, fn($b) => ($b['quotation_sys_id'] ?? null) === $qSysId)) {
                ob_clean();
                http_response_code(409);
                echo json_encode(['status' => 'error', 'message' => 'একটা Booking এই Quotation থেকে তৈরি হয়েছে — আগে সেই Booking delete করুন।']);
                exit;
            }

            $quotations = array_values(array_filter(
                is_array($row['at_quotations']) ? $row['at_quotations'] : [],
                fn($q) => $q['sys_id'] !== $qSysId
            ));

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, is_array($row['at_bookings']) ? $row['at_bookings'] : [], $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Quotation deleted']);
            break;
        }

        // ── UPDATE QUOTATION STATUS ───────────────────────────
        // draft | sent | moved_to_booking | cancelled
        case 'update_quotation_status': {
            $qSysId    = $body['quotation_sys_id'] ?? '';
            $newStatus = $body['status']           ?? '';
            $allowed   = ['draft', 'sent', 'moved_to_booking', 'cancelled'];

            if (!$qSysId)                        throw new Exception('quotation_sys_id is required');
            if (!in_array($newStatus, $allowed))  throw new Exception('Invalid quotation status');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            foreach ($quotations as &$q) {
                if ($q['sys_id'] === $qSysId) {
                    $q['status']     = $newStatus;
                    $q['updated_at'] = date('d-m-Y H:i');
                    $q['updated_by'] = $userName;
                    break;
                }
            }
            unset($q);

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, is_array($row['at_bookings']) ? $row['at_bookings'] : [], $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Quotation status updated']);
            break;
        }

        // ── MOVE TO BOOKING ───────────────────────────────────
        // Quotation → Booking এ copy করে
        // Original quotation status → 'moved_to_booking'
        // Booking এ নতুন entry, quotation_sys_id reference সহ
        case 'move_to_booking': {
            $qSysId = $body['quotation_sys_id'] ?? '';
            if (!$qSysId) throw new Exception('quotation_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings   = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];

            // Find source quotation
            $sourceQ = null;
            foreach ($quotations as &$q) {
                if ($q['sys_id'] === $qSysId) {
                    $sourceQ = $q;
                    $q['status']     = 'moved_to_booking';
                    $q['updated_at'] = date('d-m-Y H:i');
                    $q['updated_by'] = $userName;
                    break;
                }
            }
            unset($q);

            if (!$sourceQ) throw new Exception("Quotation '{$qSysId}' not found");

            // Build new booking from quotation
            // ⚠️ 'form_data' না কপি করলে SOTO booking-এর currency/prices/route
            // সব হারিয়ে যায় (ঠিক save_quotation-এ যেই bug ছিল) — এখানেও
            // একই ভুল ছিল, এখন ঠিক করা হলো
            $newB = [
                'sys_id'           => _localId($bookings, 'B'),
                'quotation_sys_id' => $qSysId,
                'type'             => $sourceQ['type']          ?? 'gds',
                'title'            => $sourceQ['title']         ?? '',
                'airline'          => $sourceQ['airline']       ?? '',
                'airline_code'     => $sourceQ['airline_code']  ?? '',
                'airline_ref'      => $sourceQ['airline_ref']   ?? '',
                'pnr'              => '',                        // booking এ fill করবে
                'baggage_pieces'    => $sourceQ['baggage_pieces']    ?? 0,
                'baggage_kg'        => $sourceQ['baggage_kg']        ?? 0,
                'cabin'             => $sourceQ['cabin']             ?? '',
                'duration'          => $sourceQ['duration']          ?? '',
                'aircraft'          => $sourceQ['aircraft']          ?? '',
                'departure_terminal'=> $sourceQ['departure_terminal'] ?? '',
                'arrival_terminal'  => $sourceQ['arrival_terminal']   ?? '',
                'meal'              => $sourceQ['meal']              ?? '',
                'seat'              => $sourceQ['seat']              ?? '',
                'ticket_nos'       => [],
                'segments_json'    => $sourceQ['segments_json'] ?? [],
                'pax'              => $sourceQ['pax']           ?? [],
                'pricing_json'     => $sourceQ['pricing_json']  ?? [],
                'raw_input'        => $sourceQ['raw_input']       ?? '',
                'copy_text'        => $sourceQ['copy_text']       ?? '',
                'currency'         => $sourceQ['currency']        ?? 'BDT',
                'conversion_rate'  => $sourceQ['conversion_rate'] ?? 1,
                'commission_pct'   => $sourceQ['commission_pct']  ?? 7,
                'govt_pct'         => $sourceQ['govt_pct']        ?? 0.3,
                'markup_pct'       => $sourceQ['markup_pct']      ?? 0,
                'client_total'     => $sourceQ['client_total']    ?? 0,
                'gross_fare'       => $sourceQ['gross_fare']      ?? 0,
                'net_fare'         => $sourceQ['net_fare']        ?? 0,
                'total_payable'    => $sourceQ['total_payable']   ?? 0,
                'form_data'        => $sourceQ['form_data']       ?? null,
                'status'           => 'tentative',
                'created_at'       => date('d-m-Y H:i'),
                'created_by'       => $userName,
                'created_by_id'    => $userId,
            ];

            $bookings[] = $newB;

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode([
                'status'          => 'success',
                'message'         => 'Moved to booking',
                'booking_sys_id'  => $newB['sys_id'],
            ]);
            break;
        }

        // ── SAVE BOOKING ──────────────────────────────────────
        // at_bookings array তে নতুন booking push (quotation ছাড়া directly)
        case 'save_booking': {
            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found. Call init first.');

            $bookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];

            $newB = [
                'sys_id'           => _localId($bookings, 'B'),
                'quotation_sys_id' => $body['quotation_sys_id'] ?? null,
                'type'             => $body['type']             ?? 'gds',
                'title'            => $body['title']            ?? '',
                'airline'          => $body['airline']          ?? '',
                'airline_code'     => $body['airline_code']     ?? '',
                'airline_ref'      => $body['airline_ref']      ?? '',
                'pnr'              => $body['pnr']              ?? '',
                'baggage_pieces'    => $body['baggage_pieces']    ?? 0,
                'baggage_kg'        => $body['baggage_kg']        ?? 0,
                'cabin'             => $body['cabin']             ?? '',
                'duration'          => $body['duration']          ?? '',
                'aircraft'          => $body['aircraft']          ?? '',
                'departure_terminal'=> $body['departure_terminal'] ?? '',
                'arrival_terminal'  => $body['arrival_terminal']   ?? '',
                'meal'              => $body['meal']              ?? '',
                'seat'              => $body['seat']              ?? '',
                'ticket_nos'       => $body['ticket_nos']       ?? [],
                // Raw passenger names as extracted from the uploaded Booking
                // Copy document itself — kept on the booking regardless of
                // whether anyone has linked/added a real Traveler record to
                // the Work. Used as a fallback source of real names for the
                // generated ticket (mapBookingToTicketData below) so it
                // doesn't always show "(traveler not yet linked)" just
                // because no Traveler profile exists in the system yet.
                'extracted_passengers' => $body['extracted_passengers'] ?? [],
                'segments_json'    => $body['segments_json']    ?? [],
                'pax'              => $body['pax']              ?? [],
                'pricing_json'     => $body['pricing_json']     ?? [],
                'raw_input'        => $body['raw_input']        ?? '',
                'copy_text'        => $body['copy_text']        ?? '',
                // Group 2 — currency (new on bookings; existed on
                // quotations before) + is_domestic flag (brand new,
                // independent of 'type' GDS/SOTO — combinable with either).
                'currency'         => strtoupper(trim($body['currency'] ?? 'BDT')) ?: 'BDT',
                'is_domestic'      => (bool)($body['is_domestic'] ?? false),
                'gross_fare'       => (float)($body['gross_fare']    ?? 0),
                'net_fare'         => (float)($body['net_fare']      ?? 0),
                'total_payable'    => (float)($body['total_payable'] ?? 0),
                'form_data'        => $body['form_data']        ?? null,
                'status'           => 'tentative',
                'created_at'       => date('d-m-Y H:i'),
                'created_by'       => $userName,
                'created_by_id'    => $userId,
            ];

            // Booking থেকে সরাসরি করলে quotation তেও draft entry রাখো
            // (quotation_sys_id null মানে directly created)
            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            if (empty($newB['quotation_sys_id'])) {
                $mirrorQ = array_merge($newB, [
                    'sys_id' => _localId($quotations, 'Q'),
                    'status' => 'moved_to_booking',
                    'note'   => 'Auto-created from booking tab',
                ]);
                $quotations[]          = $mirrorQ;
                $newB['quotation_sys_id'] = $mirrorQ['sys_id'];
            }

            // ── Attach any pending preview-upload files ───────────────
            // Booking Copy / Client Verification files uploaded while this
            // was still a "New" (unsaved) form go through
            // preview_extract_booking_file first (temp storage only, no
            // booking_sys_id yet). Now that $newB['sys_id'] finally exists,
            // move each pending file into its real SMB folder.
            //
            // IMPORTANT: $newB itself is pushed onto $bookings FIRST (below)
            // — a prior version of this code attached pending files to
            // $bookings[count($bookings)-1] before $newB was ever appended,
            // which silently attached the file to whatever the LAST
            // EXISTING booking happened to be (and $newB's own pnr/airline/
            // segments/fares were never saved at all, since $bookings never
            // contained $newB when _saveRow() ran).
            $bookings[] = $newB;

            $pendingAttachments = is_array($body['pending_attachments'] ?? null) ? $body['pending_attachments'] : [];
            if ($pendingAttachments) {
                require_once __DIR__ . '/../../server/confirmation_file_upload.php';
                $copyCount = 0;
                $convCount = 0;
                foreach ($pendingAttachments as $pa) {
                    $token = $pa['temp_token'] ?? '';
                    $kind  = ($pa['kind'] ?? 'booking_copy') === 'client_conversation' ? 'client_conversation' : 'booking_copy';
                    $tempLocal = findPendingBookingTempFile($token);
                    if (!$tempLocal) continue; // already consumed / expired — skip silently

                    try {
                        $existingCt = $kind === 'booking_copy' ? $copyCount : $convCount;
                        $entry = attachPendingBookingFile($pdo, [
                            'work_sys_id'    => $row['work_sys_id'] ?? $workSysId,
                            'service_slug'   => 'air_ticket',
                            'booking_sys_id' => $newB['sys_id'],
                            'kind'           => $kind,
                            'existing_count' => $existingCt,
                            'uploaded_by'    => $userName,
                            'temp_local'     => $tempLocal,
                            'original_name'  => $pa['name']      ?? basename($tempLocal),
                            'mime_type'      => $pa['mime_type'] ?? 'application/octet-stream',
                        ]);
                        if (isset($pa['extracted_data'])) $entry['extracted_data'] = $pa['extracted_data'];
                        if (isset($pa['transcript']))     $entry['transcript']     = $pa['transcript'];

                        $filesKey = $kind === 'booking_copy' ? 'files_json' : 'conversation_files_json';
                        // $newB is now the LAST element of $bookings (just pushed above) —
                        // this is the correct, intentional use of count()-1.
                        $bookings[count($bookings) - 1][$filesKey][] = $entry;
                        if ($kind === 'booking_copy') $copyCount++; else $convCount++;
                    } catch (Exception $attachErr) {
                        error_log('[save_booking pending attach] ' . $attachErr->getMessage());
                    }
                }
            }

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode([
                'status'         => 'success',
                'message'        => 'Booking saved',
                'booking_sys_id' => $newB['sys_id'],
            ]);
            break;
        }

        // ── UPDATE BOOKING ────────────────────────────────────
        // Booking update করলে:
        //   1. booking update হয়
        //   2. quotation-এ নতুন snapshot entry তৈরি হয় (Fix 4)
        //   3. original quotation touch হয় না
        case 'update_booking': {
            $bSysId = $body['booking_sys_id'] ?? '';
            if (!$bSysId) throw new Exception('booking_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atBookingLocked($pdo, $row, $wSysIdForLock, $bSysId)) _atLockedResponse();

            $bookings   = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $found      = false;
            $sourceQSysId = null;

            foreach ($bookings as &$b) {
                if ($b['sys_id'] === $bSysId) {
                    $sourceQSysId = $b['quotation_sys_id'] ?? null;
                    if (isset($body['pnr']))           $b['pnr']           = $body['pnr'];
                    if (isset($body['ticket_nos']))    $b['ticket_nos']    = $body['ticket_nos'];
                    if (isset($body['airline']))       $b['airline']       = $body['airline'];
                    if (isset($body['airline_code']))  $b['airline_code']  = $body['airline_code'];
                    if (isset($body['airline_ref']))   $b['airline_ref']   = $body['airline_ref'];
                    // In-place "Issued By" edit — an explicit override here
                    // takes priority over the "TravHub-XXXX" code derived
                    // from created_by_id (see booking-air-ticket.php's
                    // mapBookingToTicketData). Still never the raw staff
                    // name unless someone types it in themselves.
                    if (isset($body['issued_by']))     $b['issued_by']     = $body['issued_by'];
                    // baggage_pieces/baggage_kg sent directly (the Booking
                    // form stage) take priority; a legacy/in-place-edit
                    // 'baggage' combined string (from the rendered
                    // ticket's editable Baggage field) is parsed back into
                    // the two numeric fields instead — see
                    // _parseBaggageString() above.
                    if (isset($body['baggage_pieces']))     $b['baggage_pieces']     = $body['baggage_pieces'];
                    if (isset($body['baggage_kg']))         $b['baggage_kg']         = $body['baggage_kg'];
                    if (isset($body['baggage']) && !isset($body['baggage_pieces']) && !isset($body['baggage_kg'])) {
                        $parsedBag = _parseBaggageString((string)$body['baggage']);
                        $b['baggage_pieces'] = $parsedBag['baggage_pieces'];
                        $b['baggage_kg']     = $parsedBag['baggage_kg'];
                    }
                    if (isset($body['cabin']))              $b['cabin']              = $body['cabin'];
                    if (isset($body['duration']))           $b['duration']           = $body['duration'];
                    if (isset($body['aircraft']))           $b['aircraft']           = $body['aircraft'];
                    if (isset($body['departure_terminal'])) $b['departure_terminal'] = $body['departure_terminal'];
                    if (isset($body['arrival_terminal']))   $b['arrival_terminal']   = $body['arrival_terminal'];
                    if (isset($body['meal']))               $b['meal']               = $body['meal'];
                    if (isset($body['seat']))               $b['seat']               = $body['seat'];
                    // Group 2 — currency + Domestic flag, editable here too
                    // for consistency with every other booking field.
                    if (isset($body['currency']))      $b['currency']      = strtoupper(trim($body['currency'])) ?: 'BDT';
                    if (isset($body['is_domestic']))   $b['is_domestic']   = (bool)$body['is_domestic'];
                    // See save_booking above for why this is carried
                    // forward independent of Traveler linking.
                    if (isset($body['extracted_passengers']) && is_array($body['extracted_passengers'])) {
                        $b['extracted_passengers'] = $body['extracted_passengers'];
                    }
                    // Pricing-summary show/hide toggle on booking-air-ticket.php —
                    // persisted here so a public/unauthenticated viewer always sees
                    // whatever state an authenticated user last saved (see that
                    // page's own save handler for the auth gate on who may set this).
                    if (isset($body['pricing_visible']))    $b['pricing_visible']    = (bool)$body['pricing_visible'];
                    // Editable Important Notices (defaults to the template's
                    // DEFAULT_NOTES when absent — see booking-air-ticket.php).
                    if (isset($body['important_notices']) && is_array($body['important_notices'])) {
                        $b['important_notices'] = $body['important_notices'];
                    }
                    if (isset($body['segments_json'])) $b['segments_json'] = $body['segments_json'];
                    // In-place per-segment edits from the rendered document
                    // (editableSpan() on flight number + departure/arrival
                    // time in segmentCard(), see collectSegmentEdits()
                    // client-side). Route codes and dates are deliberately
                    // NOT editable there (confirmed requirement), so this
                    // only ever writes into segments_json's own 'flight',
                    // 'departure', 'arrival' keys — by flat position, same
                    // order the renderer walks all journeys' segments in.
                    // dep_time/arr_time arrive as "HH:MM" (the on-screen
                    // display format) and are stored back as "HHMM" to
                    // match this schema's existing departure/arrival shape.
                    if (isset($body['segments']) && is_array($body['segments'])) {
                        $existingSegs = is_array($b['segments_json'] ?? null) ? $b['segments_json'] : [];
                        foreach ($body['segments'] as $i => $edit) {
                            if (!isset($existingSegs[$i])) continue;
                            if (array_key_exists('flight_no', $edit) && trim((string)$edit['flight_no']) !== '') {
                                $existingSegs[$i]['flight'] = $edit['flight_no'];
                            }
                            foreach (['dep_time' => 'departure', 'arr_time' => 'arrival'] as $editKey => $segKey) {
                                if (!array_key_exists($editKey, $edit)) continue;
                                $digits = preg_replace('/\D/', '', (string)$edit[$editKey]);
                                if ($digits !== '') $existingSegs[$i][$segKey] = $digits;
                            }
                            // Flight date — kept as whatever text the user
                            // typed (same DDMMM-style free text the
                            // extraction already stores in seg['date'],
                            // e.g. "05DEC"), not reformatted/validated here.
                            if (array_key_exists('date', $edit) && trim((string)$edit['date']) !== '') {
                                $existingSegs[$i]['date'] = trim((string)$edit['date']);
                            }
                        }
                        $b['segments_json'] = $existingSegs;
                    }
                    if (isset($body['pax']))           $b['pax']           = $body['pax'];
                    // In-place passenger edits from booking-air-ticket.php's
                    // editable document rows (editableSpan()/paxRow(), see
                    // collectPassengerEdits() client-side). A passenger row
                    // backed by a REAL linked traveler (works.traveler_sys_ids)
                    // renders name/passport read-only there, so this never
                    // overwrites that source of truth — it only ever merges
                    // into the booking's own $b['pax'] fare-bucket/placeholder
                    // rows, by position.
                    if (isset($body['passengers']) && is_array($body['passengers'])) {
                        $existingPax = is_array($b['pax'] ?? null) ? $b['pax'] : [];
                        $mergedPax = [];
                        foreach ($body['passengers'] as $i => $edit) {
                            $row2 = $existingPax[$i] ?? [];
                            if (array_key_exists('name', $edit) && trim((string)$edit['name']) !== '') {
                                $row2['name'] = $edit['name'];
                            }
                            if (array_key_exists('type', $edit))      $row2['type']      = $edit['type'];
                            if (array_key_exists('ticket_no', $edit)) $row2['ticket_no'] = $edit['ticket_no'];
                            if (array_key_exists('passport', $edit) && trim((string)$edit['passport']) !== '') {
                                $row2['passport'] = $edit['passport'];
                            }
                            $mergedPax[] = $row2;
                        }
                        if ($mergedPax) $b['pax'] = $mergedPax;
                    }
                    if (isset($body['pricing_json']))  $b['pricing_json']  = $body['pricing_json'];
                    if (isset($body['raw_input']))      $b['raw_input']      = $body['raw_input'];
                    if (isset($body['copy_text']))      $b['copy_text']      = $body['copy_text'];
                    if (isset($body['currency']))       $b['currency']       = strtoupper(trim($body['currency'])) ?: 'BDT';
                    if (isset($body['conversion_rate']))$b['conversion_rate']= (float)$body['conversion_rate'] ?: 1;
                    if (isset($body['commission_pct'])) $b['commission_pct'] = (float)$body['commission_pct'];
                    if (isset($body['govt_pct']))       $b['govt_pct']       = (float)$body['govt_pct'];
                    if (isset($body['markup_pct']))     $b['markup_pct']     = (float)$body['markup_pct'];
                    if (isset($body['client_total']))   $b['client_total']   = (float)$body['client_total'];
                    if (isset($body['gross_fare']))     $b['gross_fare']     = (float)($body['gross_fare'] ?? 0);
                    if (isset($body['net_fare']))       $b['net_fare']       = (float)($body['net_fare']   ?? 0);
                    if (isset($body['total_payable']))  $b['total_payable']  = (float)($body['total_payable'] ?? 0);
                    if (isset($body['form_data']))      $b['form_data']      = $body['form_data'];
                    if (isset($body['status']))        $b['status']        = $body['status'];
                    $b['updated_at'] = date('d-m-Y H:i');
                    $b['updated_by'] = $userName;
                    $found = true;
                    break;
                }
            }
            unset($b);

            if (!$found) throw new Exception("Booking '{$bSysId}' not found");

            // ⚠️ আগে এখানে booking update করলে Quotation list-এ একটা
            // 'Auto-revision' quotation তৈরি হতো (source_booking সেট করে) —
            // এটা UI-তে বিভ্রান্তিকর ছিল (booking-এর update Quotation
            // list-এও দেখা যেত)। এখন সরিয়ে দেওয়া হলো — booking update
            // করলে শুধু at_bookings-ই আপডেট হবে, at_quotations অপরিবর্তিত
            // থাকবে। Confirmation tab booking-এর data থেকেই সরাসরি পড়ে
            // (window._atReload() করলে), তাই আলাদা sync করার দরকার নেই।
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode([
                'status'               => 'success',
                'message'              => 'Booking updated',
                'new_quotation_sys_id' => null,
            ]);
            break;
        }

        // ── DELETE BOOKING ────────────────────────────────────
        case 'delete_booking': {
            $bSysId = $body['booking_sys_id'] ?? '';
            if (!$bSysId) throw new Exception('booking_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atBookingLocked($pdo, $row, $wSysIdForLock, $bSysId)) _atLockedResponse();

            $bookings = array_values(array_filter(
                is_array($row['at_bookings']) ? $row['at_bookings'] : [],
                fn($b) => $b['sys_id'] !== $bSysId
            ));

            // Confirmation এ এই booking ছিল কিনা check
            $confirmation = $row['at_confirmation'];
            if (is_array($confirmation) && ($confirmation['booking_sys_id'] ?? '') === $bSysId) {
                $confirmation = null; // Confirmation ও clear হবে
            }

            // ⚠️ যেই quotation থেকে এই booking তৈরি হয়েছিল, তার status
            // 'moved_to_booking'-এ আটকে থাকত booking delete করার পরেও —
            // ফলে সেই quotation UI-তে "already moved" দেখাত এবং আবার নতুন
            // করে Move to Booking করা যেত না, যদিও booking-টা আর নেই।
            // এখানে সেই quotation-এর status ফিরিয়ে 'draft'-এ আনা হচ্ছে,
            // যাতে আবার move করা যায়। booking থেকে তৈরি হওয়া revision-type
            // quotation (source_booking সেট আছে) touch করা হয় না — সেগুলো
            // historical snapshot হিসেবেই থেকে যায়।
            $quotations = is_array($row['at_quotations']) ? $row['at_quotations'] : [];

            // Delete হওয়া booking-টার quotation_sys_id বের করি (filter করার
            // আগের original array থেকে, যেহেতু এখন $bookings থেকে বাদ পড়ে গেছে)
            $deletedBooking = null;
            foreach ((is_array($row['at_bookings']) ? $row['at_bookings'] : []) as $b) {
                if ($b['sys_id'] === $bSysId) { $deletedBooking = $b; break; }
            }
            if ($deletedBooking && !empty($deletedBooking['quotation_sys_id'])) {
                $qSysIdToRevert = $deletedBooking['quotation_sys_id'];
                foreach ($quotations as &$q) {
                    if ($q['sys_id'] === $qSysIdToRevert && ($q['status'] ?? '') === 'moved_to_booking') {
                        $q['status']     = 'draft';
                        $q['updated_at'] = date('d-m-Y H:i');
                        $q['updated_by'] = $userName;
                        break;
                    }
                }
                unset($q);
            }

            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmation, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Booking deleted']);
            break;
        }

        // ── UPDATE BOOKING STATUS ─────────────────────────────
        // tentative | confirmed | failed | cancelled
        case 'update_booking_status': {
            $bSysId    = $body['booking_sys_id'] ?? '';
            $newStatus = $body['status']         ?? '';
            $allowed   = ['tentative', 'confirmed', 'failed', 'cancelled'];

            if (!$bSysId)                        throw new Exception('booking_sys_id is required');
            if (!in_array($newStatus, $allowed))  throw new Exception('Invalid booking status');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $bookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];
            foreach ($bookings as &$b) {
                if ($b['sys_id'] === $bSysId) {
                    $b['status']     = $newStatus;
                    $b['updated_at'] = date('d-m-Y H:i');
                    $b['updated_by'] = $userName;
                    break;
                }
            }
            unset($b);

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRow($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $row['at_confirmation'] ?: null, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Booking status updated']);
            break;
        }

        // ── SET CONFIRMATION ──────────────────────────────────
        // Booking থেকে একটা select করে confirmation এ set করে
        // at_confirmation = single JSON object
        // ── ADD TO CONFIRMATION ───────────────────────────────
        // at_confirmations array এ একটা নতুন entry যোগ করে
        // একটা booking একবারই active confirmation এ থাকতে পারবে
        case 'add_to_confirmation': {
            $bSysId = $body['booking_sys_id'] ?? '';
            if (!$bSysId) throw new Exception('booking_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $bookings      = is_array($row['at_bookings'])      ? $row['at_bookings']      : [];
            $confirmations = is_array($row['at_confirmations'])  ? $row['at_confirmations'] : [];

            // Source booking check
            $sourceB = null;
            foreach ($bookings as $b) { if ($b['sys_id'] === $bSysId) { $sourceB = $b; break; } }
            if (!$sourceB) throw new Exception("Booking '{$bSysId}' not found");

            // Check not already in active confirmation
            foreach ($confirmations as $c) {
                if ($c['booking_sys_id'] === $bSysId && !in_array($c['status'] ?? 'pending', ['failed', 'cancelled'])) {
                    throw new Exception("Booking '{$bSysId}' is already in active confirmation");
                }
            }

            // Per-traveler ticket_number/seat (confirmed requirement): seeded
            // from the Work's own linked-traveler list (works.traveler_sys_ids
            // — the same list confirmation.js's _loadConfTravelers already
            // reads) so the Confirmation tab has one row per actual traveler
            // to fill in, rather than only the flat ticket_nos array. Each
            // entry starts blank; see upload_conf_ticket_extract below for
            // how a confirm-file upload fills these in automatically.
            $confWorkSysId = $row['work_sys_id'] ?? $workSysId;
            $passengers = [];
            if ($confWorkSysId) {
                $wStmt = $pdo->prepare("SELECT traveler_sys_ids FROM works WHERE sys_id = ? LIMIT 1");
                $wStmt->execute([$confWorkSysId]);
                $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
                $refs = ($wRow && !empty($wRow['traveler_sys_ids'])) ? (json_decode($wRow['traveler_sys_ids'], true) ?: []) : [];
                foreach ($refs as $r) {
                    $passengers[] = [
                        'traveler_sys_id' => $r['traveler_sys_id'] ?? null,
                        'name'            => $r['name'] ?? '',
                        'ticket_number'   => '',
                        'seat'            => '',
                    ];
                }
            }

            $newC = [
                'sys_id'         => _localId($confirmations, 'C'),
                'booking_sys_id' => $bSysId,
                'ticket_nos'     => $sourceB['ticket_nos'] ?? [],
                'passengers'     => $passengers,
                'files_json'     => [],
                'note'           => '',
                'status'         => 'pending',
                'added_at'       => date('d-m-Y H:i'),
                'added_by'       => $userName,
            ];

            $confirmations[] = $newC;

            $row['at_confirmations'] = $confirmations;
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Added to confirmation', 'conf_sys_id' => $newC['sys_id']]);
            break;
        }

        // ── UPDATE CONFIRMATION ───────────────────────────────
        // ticket_nos, note, files_json update
        case 'update_confirmation': {
            $confSysId = $body['conf_sys_id'] ?? '';
            if (!$confSysId) throw new Exception('conf_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atConfirmationLocked($pdo, $wSysIdForLock, $confSysId)) _atLockedResponse();

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $found = false;
            foreach ($confirmations as &$c) {
                if ($c['sys_id'] === $confSysId) {
                    if (isset($body['ticket_nos']))  $c['ticket_nos']  = $body['ticket_nos'];
                    if (isset($body['note']))        $c['note']        = $body['note'];
                    if (isset($body['files_json']))  $c['files_json']  = $body['files_json'];
                    // Per-traveler ticket_number/seat edits (manual, or
                    // promoted from an extraction result client-side) —
                    // whole-array replace, same pattern as ticket_nos/
                    // files_json above. Client sends the full current array
                    // back (same shape _loadConfTravelers/confirmation.js
                    // renders), not a partial patch.
                    if (isset($body['passengers']) && is_array($body['passengers'])) {
                        $c['passengers'] = $body['passengers'];
                    }
                    // pricing_visible / important_notices (task #75 —
                    // confirm-air-ticket.php's own Confirm Copy parity
                    // with booking-air-ticket.php's Booking Copy) — same
                    // two fields update_booking already supports above,
                    // stored on the CONFIRMATION object here instead, so
                    // the Confirm Copy's pricing toggle/notices stay
                    // independent of the linked Booking's own Booking Copy.
                    if (isset($body['pricing_visible'])) $c['pricing_visible'] = (bool)$body['pricing_visible'];
                    if (isset($body['important_notices']) && is_array($body['important_notices'])) {
                        $c['important_notices'] = $body['important_notices'];
                    }
                    // copy_text (task #77 — WhatsApp/PDF share with the
                    // Client Copy Preview message) — same field name/shape
                    // as the Booking's own copy_text (save_booking/
                    // update_booking), stored on the CONFIRMATION object
                    // here so the Confirm Copy's share message stays
                    // independent of the linked Booking's own copy_text.
                    if (isset($body['copy_text'])) $c['copy_text'] = (string)$body['copy_text'];
                    $c['updated_at'] = date('d-m-Y H:i');
                    $c['updated_by'] = $userName;
                    $found = true;
                    break;
                }
            }
            unset($c);
            if (!$found) throw new Exception("Confirmation '{$confSysId}' not found");

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Confirmation updated']);
            break;
        }

        // ── UPDATE CONFIRMATION STATUS ────────────────────────
        // pending | confirmed | failed | cancelled
        case 'update_confirmation_status': {
            $confSysId = $body['conf_sys_id'] ?? '';
            $newStatus = $body['status']      ?? '';
            $allowed   = ['pending', 'confirmed', 'failed', 'cancelled'];
            if (!in_array($newStatus, $allowed)) throw new Exception('Invalid confirmation status');

            $row = $byWork ? _fetchRowByWork($pdo, $workSysId) : _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $found = false;
            $confirmedConf = null;
            foreach ($confirmations as &$c) {
                if ($c['sys_id'] === $confSysId) {
                    $c['status']     = $newStatus;
                    $c['updated_at'] = date('d-m-Y H:i');
                    $c['updated_by'] = $userName;
                    $found = true;
                    if ($newStatus === 'confirmed') $confirmedConf = $c;
                    break;
                }
            }
            unset($c);
            if (!$found) throw new Exception("Confirmation '{$confSysId}' not found");

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);

            $id = $byWork ? $workSysId : $taskSysId;
            _saveRowFull($pdo, $id, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Confirmation status updated']);
            break;
        }

        // ── CONFIRM AND CREATE TASK ───────────────────────────
        case 'confirm_and_create_task': {
            $confSysId = $body['conf_sys_id'] ?? '';
            if (!$confSysId) throw new Exception('conf_sys_id required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $found = false;
            $confirmedConf = null;
            foreach ($confirmations as &$c) {
                if ($c['sys_id'] === $confSysId) {
                    $c['status']     = 'confirmed';
                    $c['updated_at'] = date('d-m-Y H:i');
                    $c['updated_by'] = $userName;
                    $found = true;
                    $confirmedConf = $c;
                    break;
                }
            }
            unset($c);
            if (!$found) throw new Exception("Confirmation '{$confSysId}' not found");

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);

            $id = $byWork ? $workSysId : $taskSysId;
            _saveRowFull($pdo, $id, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            $wSysId = $row['work_sys_id'] ?? $workSysId;
            $autoTaskResult = null;
            if ($wSysId) {
                $autoTaskResult = _autoCreateTaskOnConfirmed($pdo, $confirmedConf, $wSysId, $userName);
            }

            // ERR: বা NO_WORK string মানে failure — null বা valid sys_id মানে success
            $taskOk    = $autoTaskResult !== null
                      && !str_starts_with((string)$autoTaskResult, 'ERR:')
                      && $autoTaskResult !== 'NO_WORK';

            // Source booking (for auto-filling a vendor payment amount on the frontend)
            $srcBooking = null;
            foreach ($bookings as $b) { if ($b['sys_id'] === ($confirmedConf['booking_sys_id'] ?? null)) { $srcBooking = $b; break; } }

            ob_clean();
            echo json_encode([
                'status'       => 'success',
                'message'      => 'Confirmed' . ($taskOk ? ' and task created' : ' (task creation failed)'),
                'task_created' => $taskOk,
                'auto_task_id' => $taskOk    ? $autoTaskResult : null,
                'task_error'   => !$taskOk   ? $autoTaskResult : null,
                'work_sys_id'  => $wSysId,
                'booking'      => $srcBooking, // { sys_id, airline, total_payable, ... } or null
            ]);
            break;
        }

        // ── REMOVE CONFIRMATION ───────────────────────────────
        // Failed/cancelled confirmation remove করা
        case 'remove_confirmation': {
            $confSysId = $body['conf_sys_id'] ?? '';
            if (!$confSysId) throw new Exception('conf_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];

            // ⚠️ আগে শুধু failed/cancelled status-এই remove করা যেত — এখন
            // pending-ও allow করা হচ্ছে (ভুল করে confirmation-এ পাঠানো
            // entry মুছে ফেলার জন্য)। শুধু 'confirmed' + task already
            // তৈরি হয়ে গেলে block করা হয়, কারণ সেই task-এর সাথে link
            // ছিন্ন করা data-integrity ভাঙতে পারে।
            foreach ($confirmations as $c) {
                if ($c['sys_id'] !== $confSysId) continue;
                if (($c['status'] ?? 'pending') === 'confirmed') {
                    $taskCheck = $pdo->prepare("SELECT sys_id FROM tasks WHERE confirmation_sys_id = ? LIMIT 1");
                    $taskCheck->execute([$confSysId]);
                    if ($taskCheck->fetchColumn()) {
                        throw new Exception('Task already created from this confirmation — cannot remove');
                    }
                }
            }
            $confirmations = array_values(array_filter($confirmations, fn($c) => $c['sys_id'] !== $confSysId));

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Confirmation removed']);
            break;
        }

        // ── LEGACY: set_confirmation (backward compat) ────────
        case 'set_confirmation': {
            // Redirect to add_to_confirmation
            $body['action'] = 'add_to_confirmation';
            // fall-through not possible in PHP switch, so duplicate minimal logic
            $bSysId = $body['booking_sys_id'] ?? '';
            if (!$bSysId) throw new Exception('booking_sys_id is required');
            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');
            $bookings      = is_array($row['at_bookings'])     ? $row['at_bookings']     : [];
            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $sourceB = null;
            foreach ($bookings as $b) { if ($b['sys_id'] === $bSysId) { $sourceB = $b; break; } }
            if (!$sourceB) throw new Exception("Booking '{$bSysId}' not found");
            // Remove any existing entry for this booking first
            $confirmations = array_values(array_filter($confirmations, fn($c) => $c['booking_sys_id'] !== $bSysId));
            $newC = [
                'sys_id'         => _localId($confirmations, 'C'),
                'booking_sys_id' => $bSysId,
                'ticket_nos'     => $body['ticket_nos']  ?? $sourceB['ticket_nos'] ?? [],
                'files_json'     => $body['files_json']  ?? [],
                'note'           => $body['note']        ?? '',
                'status'         => 'pending',
                'added_at'       => date('d-m-Y H:i'),
                'added_by'       => $userName,
            ];
            $confirmations[] = $newC;
            $quotations      = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $existingMeta    = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);
            ob_clean();
            echo json_encode(['status' => 'success', 'message' => 'Confirmation set', 'conf_sys_id' => $newC['sys_id']]);
            break;
        }

        case 'upload_conf_file': {
            // multipart/form-data — $_POST থেকে নিতে হবে, $body থেকে না
            $confSysId = $_POST['conf_sys_id'] ?? '';
            $taskSysId = $_POST['task_sys_id'] ?? $taskSysId; // fallback to already-parsed
            if (!$confSysId) throw new Exception('conf_sys_id required');
            if (empty($_FILES['file'])) throw new Exception('No file uploaded');

            // ── fetch air_tickets row ─────────────────────────
            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            // ── find conf ─────────────────────────────────────
            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $confIdx = null;
            foreach ($confirmations as $i => $c) {
                if (($c['sys_id'] ?? '') === $confSysId) { $confIdx = $i; break; }
            }
            if ($confIdx === null) throw new Exception("Confirmation '{$confSysId}' not found");

            // ── Shared upload logic (client lookup, SMB path, file save) ──
            // See server/confirmation_file_upload.php for why this is a shared
            // helper — confirmation uploads always happen BEFORE a task exists.
            require_once __DIR__ . '/../../server/confirmation_file_upload.php';

            $existingFiles = $confirmations[$confIdx]['files_json'] ?? [];
            $saved = uploadConfirmationFile($pdo, [
                'work_sys_id'    => $row['work_sys_id'] ?? $workSysId,
                'service_slug'   => 'air_ticket',
                'conf_sys_id'    => $confSysId,
                'existing_count' => count($existingFiles),
                'uploaded_by'    => $userName,
                'php_file'       => $_FILES['file'],
            ]);
            $tempLocal = $saved['_temp_local'];
            $mimeType  = $saved['mime_type'];

            // ── AI Extraction (air_ticket-specific — temp file delete এর আগে) ──
            $extractedData = null;
            try {
                $isImage = str_starts_with($mimeType, 'image/');
                $isPdf   = $mimeType === 'application/pdf';
                if ($isImage || $isPdf) {
                    $prompt = "Extract flight itinerary details from this travel document (PDF/image) and return ONLY valid JSON matching this exact schema. Extract ALL flight segments in chronological order.

                    SCHEMA:
                    {
                      \"purpose\": [
                        {
                          \"route\": \"\", 
                          \"route_type\": \"One-way/Return/Multi-city\",
                          \"passengers\": [],
                          \"travel_date\": \"Departure Date | Arrival Date\",
                          \"others\": []
                        }
                      ],
                      \"booking_details\": {
                        \"booking_reference_pnr\": \"\",
                        \"booking_platform\": \"\",
                        \"booking_number\": \"\",
                        \"date_of_issue\": \"YYYY-MM-DD\"
                      },
                      \"airline_details\": {
                        \"primary_airline\": \"\",
                        \"airline_pnr\": \"\",
                        \"galileo_pnr\": \"\"
                      },
                      \"passengers\": [
                        {
                          \"name\": {\"first\": \"\", \"last\": \"\"},
                          \"full_name\": \"\",
                          \"type\": \"Adult/Child/Infant\",
                          \"ticket_number\": \"\",
                          \"passport_number\": \"\",
                          \"frequent_flyer_number\": \"\",
                          \"seat_assignment\": \"\"
                        }
                      ],
                      \"journey\": {
                        \"type\": \"One-way/Return/Multi-city\",
                        \"total_passengers\": 0,
                        \"flights\": [
                          {
                            \"segment_id\": 1,
                            \"flight_number\": \"\",
                            \"operating_airline\": \"\",
                            \"marketing_airline\": \"\",
                            \"departure\": {
                              \"city\": \"\",
                              \"airport\": \"\",
                              \"airport_code\": \"\",
                              \"terminal\": \"\",
                              \"date\": \"YYYY-MM-DD\",
                              \"time\": \"HH:MM\",
                              \"full_datetime\": \"\"
                            },
                            \"arrival\": {
                              \"city\": \"\",
                              \"airport\": \"\",
                              \"airport_code\": \"\",
                              \"terminal\": \"\",
                              \"date\": \"YYYY-MM-DD\",
                              \"time\": \"HH:MM\",
                              \"full_datetime\": \"\"
                            },
                            \"duration\": \"\",
                            \"class\": \"\",
                            \"status\": \"\",
                            \"aircraft\": \"\",
                            \"meal\": \"\",
                            \"stops\": 0,
                            \"stopover_info\": [],
                            \"baggage_info\": {
                              \"checked\": \"\",
                              \"cabin\": \"\",
                              \"personal_item\": \"\",
                              \"details\": \"\"
                            },
                            \"special_services\": \"\"
                          }
                        ],
                        \"transfers\": [
                          {
                            \"from_flight\": 1,
                            \"to_flight\": 2,
                            \"transfer_location\": \"\",
                            \"transfer_duration\": \"\",
                            \"transfer_notes\": \"\",
                            \"baggage_checked_through\": true
                          }
                        ]
                      },
                      \"baggage_allowance\": {
                        \"summary\": \"\",
                        \"per_passenger\": [
                          {
                            \"passenger_name\": \"\",
                            \"checked_baggage\": \"\",
                            \"cabin_baggage\": \"\",
                            \"personal_item\": \"\",
                            \"total_weight_allowance\": \"\",
                            \"restrictions\": \"\"
                          }
                        ]
                      },
                      \"fare_details\": {
                        \"base_fare\": {\"amount\": 0, \"currency\": \"\"},
                        \"taxes\": {\"amount\": 0, \"breakdown\": []},
                        \"total_fare\": {\"amount\": 0, \"currency\": \"\"},
                        \"fare_rules\": {
                          \"refundable\": true,
                          \"changeable\": true,
                          \"cancellation_penalty\": \"\",
                          \"validity\": \"\"
                        }
                      },
                      \"important_notes\": [
                        {
                          \"type\": \"check-in/visa/baggage/other\",
                          \"message\": \"\"
                        }
                      ],
                      \"raw_extracted_text\": \"\"
                    }
                    
                    EXTRACTION RULES:
                    
                    PNR IDENTIFICATION (TWO DISTINCT TYPES):
                    1. galileo_pnr: GDS/agency code (labels: RESERVATION CODE, BOOKING REF, PNR, GDS PNR, REC LOC, REFERENCE)
                    2. airline_pnr: Airline-issued code (labels: AIRLINE RES CODE, AIRLINE BOOKING CODE, AIRLINE PNR, CARRIER PNR, CONFIRMATION CODE)
                    → Identify by LABELS & CONTEXT. Populate only available fields.
                    
                    PURPOSE FIELD CONSTRUCTION:
                    • route: Join segments chronologically with hyphen (-) | Use IATA code if present, otherwise full city name | Examples: DAC-SIN, DAC-SIN-DAC, DAC-SIN-DPS
                    • route_type: One-way (no return) | Return (returns to origin) | Multi-city (multiple segments, no return)
                    • passengers: Array of STRINGS | Parse \"LAST/FIRST TITLE\" → \"Salutation FirstName LastName\" | Convert: MR→Mr., MRS→Mrs., MS→Ms., MISS→Miss, DR→Dr.
                    • travel_date: \"DD MMM | DD MMM\" (first departure | final arrival)
                    • others: Array in order [\"GDS: {galileo_pnr}\", \"Airline PNR: {airline_pnr}\", \"Ticket: {ticket1}, {ticket2}\"] | Use \"Not Found\" for missing items
                    
                    FIELD EXTRACTION:
                    • airport_code: Use explicit IATA code; if absent, infer from airport/city name; otherwise null
                    • fare_rules: NON REF/NONEND/NON REFUNDABLE → refundable:false | NON CHANGE/NON ENDORSABLE → changeable:false
                    • passenger_type: Default \"Adult\" unless explicitly \"Child\" or \"Infant\"
                    • transfers: Create only for connecting flights with stopovers; empty array for direct flights
                    • multiple bookings: Create separate purpose objects
                    
                    DEFAULT VALUES: strings=\"\", numbers=0, arrays=[], objects=null";
                    
                    $extractedData = geminiCallWithFile($tempLocal, $mimeType, $prompt, 4092);
                }
            } catch (Exception $aiErr) {
                error_log('[conf upload AI] ' . $aiErr->getMessage());
            }

            // temp file delete করো
            if (file_exists($tempLocal)) unlink($tempLocal);

            // ── files_json update ─────────────────────────────
            $fileEntry = array_merge($saved, ['extracted_data' => $extractedData]);
            unset($fileEntry['_temp_local']);

            $confirmations[$confIdx]['files_json'][] = $fileEntry;

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode([
                'status'    => 'success',
                'file_name' => $saved['file_name'],
                'smb_token' => $saved['smb_token'],
                'extracted' => $extractedData !== null,
            ]);
            break;
        }

        // ── EXTRACT & APPLY per-traveler ticket number + seat ────
        // Dedicated, narrow extraction — separate from upload_conf_file's
        // existing full-itinerary extraction above (that one stays
        // untouched; this is purely additive). Takes the same uploaded
        // confirm file, asks for ONLY ticket_number + seat per passenger
        // (cheaper/more focused than the full schema), then matches the
        // result onto the confirmation's existing passengers[] list
        // (confirmed matching rule: if the document has only ONE ticket
        // number but multiple passengers, that one number applies to
        // every passenger — airlines often issue one number covering a
        // whole party; if it has multiple numbers, match them to
        // passengers 1:1 in the order both lists are in). Writes straight
        // into passengers[] and saves — no separate "review" step, since
        // confirmation.js's own traveler-list UI (task #68) is still a
        // normal editable field the user can correct afterward.
        case 'extract_conf_tickets': {
            $confSysId = $_POST['conf_sys_id'] ?? '';
            if (!$confSysId) throw new Exception('conf_sys_id required');
            if (empty($_FILES['file'])) throw new Exception('No file uploaded');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $confIdx = null;
            foreach ($confirmations as $i => $c) {
                if (($c['sys_id'] ?? '') === $confSysId) { $confIdx = $i; break; }
            }
            if ($confIdx === null) throw new Exception("Confirmation '{$confSysId}' not found");

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atConfirmationLocked($pdo, $wSysIdForLock, $confSysId)) _atLockedResponse();

            // Reuse the same shared upload helper as upload_conf_file so the
            // file is saved/SMB'd identically — this action also appends the
            // raw file to files_json (same as upload_conf_file) so the
            // confirm file itself is kept as an attachment, not just used
            // transiently for extraction.
            require_once __DIR__ . '/../../server/confirmation_file_upload.php';
            $existingFiles = $confirmations[$confIdx]['files_json'] ?? [];
            $saved = uploadConfirmationFile($pdo, [
                'work_sys_id'    => $row['work_sys_id'] ?? $workSysId,
                'service_slug'   => 'air_ticket',
                'conf_sys_id'    => $confSysId,
                'existing_count' => count($existingFiles),
                'uploaded_by'    => $userName,
                'php_file'       => $_FILES['file'],
            ]);
            $tempLocal = $saved['_temp_local'];
            $mimeType  = $saved['mime_type'];

            $extractedPassengers = [];
            try {
                $isImage = str_starts_with($mimeType, 'image/');
                $isPdf   = $mimeType === 'application/pdf';
                if ($isImage || $isPdf) {
                    $prompt = "Extract ONLY ticket numbers and seat assignments from this airline ticket/confirmation document. Return ONLY valid JSON matching this exact schema:

                    {
                      \"passengers\": [
                        {\"name\": \"\", \"ticket_number\": \"\", \"seat\": \"\"}
                      ]
                    }

                    RULES:
                    - List every passenger named on the document, in the order they appear.
                    - name: full name as printed (e.g. \"SURNAME/GIVEN NAME\" or \"GIVEN NAME SURNAME\" — keep as printed, don't reformat).
                    - ticket_number: the airline e-ticket number actually printed for that passenger (usually a 13-digit number, sometimes with the airline's 3-digit prefix). If the document shows only ONE ticket number total and multiple passengers, still list that same ticket_number under every passenger — do not leave the others blank just because only one number was printed.
                    - seat: seat assignment if printed (e.g. \"12A\"); empty string if not shown.
                    - If NO passengers are identifiable at all, return {\"passengers\": []}.
                    - Do not invent names, ticket numbers, or seats that are not actually printed on the document.";

                    $result = geminiCallWithFile($tempLocal, $mimeType, $prompt, 1024);
                    if (is_array($result) && isset($result['passengers']) && is_array($result['passengers'])) {
                        $extractedPassengers = $result['passengers'];
                    }
                }
            } catch (Exception $aiErr) {
                error_log('[extract_conf_tickets AI] ' . $aiErr->getMessage());
            }

            if (file_exists($tempLocal)) unlink($tempLocal);

            // Keep the uploaded file as an attachment too (same files_json
            // shape upload_conf_file produces), tagged with what this
            // action itself extracted for traceability.
            $fileEntry = array_merge($saved, ['extracted_data' => ['passengers' => $extractedPassengers]]);
            unset($fileEntry['_temp_local']);
            $confirmations[$confIdx]['files_json'][] = $fileEntry;

            // ── Match extracted passengers onto the confirmation's
            //    existing passengers[] list ──────────────────────
            $existingPax = is_array($confirmations[$confIdx]['passengers'] ?? null) ? $confirmations[$confIdx]['passengers'] : [];
            $ticketNumbers = array_values(array_filter(array_map(
                fn($p) => trim((string)($p['ticket_number'] ?? '')),
                $extractedPassengers
            ), fn($t) => $t !== ''));
            $uniqueTickets = array_values(array_unique($ticketNumbers));

            if ($existingPax && $ticketNumbers) {
                if (count($uniqueTickets) === 1) {
                    // One ticket number covers every passenger on this
                    // confirmation (confirmed rule above).
                    $oneTicket = $uniqueTickets[0];
                    $oneSeat   = trim((string)($extractedPassengers[0]['seat'] ?? ''));
                    foreach ($existingPax as &$p) {
                        $p['ticket_number'] = $oneTicket;
                        // Only apply the single extracted seat if there's
                        // genuinely one passenger — multiple passengers
                        // with one ticket number almost never share one
                        // seat, so don't fan that out.
                        if (count($existingPax) === 1 && $oneSeat !== '') $p['seat'] = $oneSeat;
                    }
                    unset($p);
                } else {
                    // Multiple distinct ticket numbers — match 1:1 by
                    // position (document order vs existing passengers[]
                    // order), the simplest reliable pairing without named
                    // matching logic.
                    foreach ($existingPax as $i => &$p) {
                        if (isset($extractedPassengers[$i])) {
                            $tn = trim((string)($extractedPassengers[$i]['ticket_number'] ?? ''));
                            $st = trim((string)($extractedPassengers[$i]['seat'] ?? ''));
                            if ($tn !== '') $p['ticket_number'] = $tn;
                            if ($st !== '') $p['seat'] = $st;
                        }
                    }
                    unset($p);
                }
            }
            $confirmations[$confIdx]['passengers'] = $existingPax;

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode([
                'status'     => 'success',
                'file_name'  => $saved['file_name'],
                'smb_token'  => $saved['smb_token'],
                'extracted'  => (bool)$extractedPassengers,
                'passengers' => $existingPax, // updated list, so the client can refresh its UI without a full reload
            ]);
            break;
        }

        case 'delete_conf_file': {
            $confSysId = $body['conf_sys_id'] ?? '';
            $fileIndex = $body['file_index'] ?? null;
            if (!$confSysId) throw new Exception('conf_sys_id required');
            if ($fileIndex === null) throw new Exception('file_index required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Record not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atConfirmationLocked($pdo, $wSysIdForLock, $confSysId)) _atLockedResponse();

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $confIdx = null;
            foreach ($confirmations as $i => $c) {
                if (($c['sys_id'] ?? '') === $confSysId) { $confIdx = $i; break; }
            }
            if ($confIdx === null) throw new Exception('Confirmation not found');

            $files = $confirmations[$confIdx]['files_json'] ?? [];
            $fileIndex = (int)$fileIndex;
            if (!isset($files[$fileIndex])) throw new Exception('File not found');

            // SMB থেকে delete
            require_once __DIR__ . '/../../server/smb_upload_handler.php';
            require_once __DIR__ . '/../../server/safe_folder_name.php';
            require_once __DIR__ . '/../../server/live_storage.php';
            try {
                $fileName = $files[$fileIndex]['file_name'] ?? '';
                if ($fileName) {
                    $tStmt = $pdo->prepare("
                        SELECT t.work_sys_id,
                               JSON_UNQUOTE(JSON_EXTRACT(w.client_info, '$.sys_id')) AS client_sys_id,
                               JSON_UNQUOTE(JSON_EXTRACT(w.client_info, '$.name'))   AS client_name
                        FROM tasks t JOIN works w ON w.sys_id COLLATE utf8mb4_unicode_ci = t.work_sys_id COLLATE utf8mb4_unicode_ci
                        WHERE t.sys_id = ? LIMIT 1
                    ");
                    $tStmt->execute([$taskSysId]);
                    $tRow = $tStmt->fetch(PDO::FETCH_ASSOC);
                    if ($tRow) {
                        $ctx = [
                            'client_sys_id' => $tRow['client_sys_id'],
                            'client_name'   => $tRow['client_name'],
                            'work_sys_id'   => $tRow['work_sys_id'],
                            'task_sys_id'   => $taskSysId,
                            'module'        => 'files',
                        ];
                        $smbPath = smbBuildPath($ctx) . '/' . $fileName;
                        $omv = new OMV_SMB_Manager();
                        $omv->delete_file($smbPath);
                    }
                }
            } catch (Exception $delErr) {
                error_log('[delete_conf_file SMB] ' . $delErr->getMessage());
            }

            // files_json থেকে remove
            array_splice($files, $fileIndex, 1);
            $confirmations[$confIdx]['files_json'] = array_values($files);

            $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
            $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
            $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success']);
            break;
        }

        // ── UPLOAD BOOKING FILE ────────────────────────────────
        // Two kinds, both stored under the same booking's files_json:
        //   kind=booking_copy        — airline-issued booking PDF/image.
        //                               Always runs Gemini extraction, and
        //                               if the booking already has data,
        //                               compares extracted vs existing and
        //                               returns a mismatch list instead of
        //                               silently overwriting anything.
        //   kind=client_conversation — screenshot/image OR voice recording
        //                               of the client conversation. Voice
        //                               is transcribed via Gemini first;
        //                               then (image or transcript) is
        //                               compared against the booking data
        //                               the same way, to confirm the
        //                               conversation matches what was
        //                               booked.
        // ── PREVIEW-EXTRACT BOOKING FILE (no booking_sys_id yet) ──
        // Used by the Booking tab's "New" (unsaved) form. The user hasn't
        // clicked Save Booking yet, so there's nothing to attach the file
        // to. We stash the upload in local temp storage (NOT SMB — see
        // previewBookingFile() in confirmation_file_upload.php), run the
        // same Gemini extraction/comparison the saved-booking flow uses,
        // and return the result plus a temp_token. The client populates
        // the form from extracted_data and remembers the temp_token; once
        // Save Booking actually runs, save_booking attaches every pending
        // token's file into its real SMB folder (see 'pending_attachments'
        // handling inside the 'save_booking' case below).
        // ── Reconcile Booking Copy-extracted passengers against travelers ──
        // Given the passenger list extracted from a Booking Copy (name,
        // given_name, surname, passport_no, dob) and a work_sys_id, matches
        // each passenger against:
        //   1. The org-wide `travelers` table (primary key: passport_no;
        //      fallback: fuzzy name match) → tells us if the person exists
        //      anywhere in the system at all.
        //   2. The work's own traveler_sys_ids (works.traveler_sys_ids) →
        //      tells us if they're already linked to THIS booking/work.
        // Returns a status per extracted passenger: 'matched' (exists in
        // travelers AND linked to this work), 'found_not_linked' (exists in
        // travelers but not linked to this work yet), or 'new' (no match in
        // travelers at all). The frontend shows this as a review modal
        // before/at Save Booking.
        case 'match_booking_travelers': {
            $workSysId  = $body['work_sys_id'] ?? $_POST['work_sys_id'] ?? '';
            $passengers = is_array($body['passengers'] ?? null) ? $body['passengers'] : [];
            if (!$workSysId) throw new Exception('work_sys_id is required');

            $normName = function ($s) {
                $s = mb_strtolower(trim((string)$s));
                $s = preg_replace('/[^a-z0-9\s]/u', '', $s);
                return preg_replace('/\s+/', ' ', $s);
            };
            $normPp = function ($s) { return strtoupper(trim((string)$s)); };

            // ── Pull every traveler in the org, plus which ones are
            //    already linked to this specific work ──
            $allT = $pdo->query("SELECT sys_id, name, passport_info FROM travelers")->fetchAll(PDO::FETCH_ASSOC);
            $pool = [];
            foreach ($allT as $t) {
                $pInfo = [];
                if (!empty($t['passport_info'])) {
                    $decoded = json_decode($t['passport_info'], true);
                    // passport_info can be an array-of-pages (see
                    // api/works/travelers.php) or a flat object — handle both
                    if (is_array($decoded)) {
                        $pInfo = isset($decoded[0]) && is_array($decoded[0]) ? ($decoded[0]['bio_info'] ?? $decoded[0]) : $decoded;
                    }
                }
                $pool[] = [
                    'sys_id'      => $t['sys_id'],
                    'name'        => $t['name'],
                    'passport_no' => $pInfo['passport_no'] ?? $pInfo['passport_number'] ?? '',
                ];
            }

            $wStmt = $pdo->prepare("SELECT traveler_sys_ids FROM works WHERE sys_id = ? LIMIT 1");
            $wStmt->execute([$workSysId]);
            $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
            if ($wRow === false) throw new Exception('Work not found');
            $linkedRefs = json_decode($wRow['traveler_sys_ids'] ?? '[]', true) ?: [];
            $linkedIds  = array_column(array_map(fn($r) => is_array($r) ? $r : ['traveler_sys_id' => $r], $linkedRefs), 'traveler_sys_id');

            $results = [];
            foreach ($passengers as $p) {
                $pName = $p['name'] ?? trim(($p['given_name'] ?? '') . ' ' . ($p['surname'] ?? ''));
                $pPp   = $p['passport_no'] ?? '';
                $match = null;

                if ($pPp !== '') {
                    foreach ($pool as $t) {
                        if ($t['passport_no'] !== '' && $normPp($t['passport_no']) === $normPp($pPp)) { $match = $t; break; }
                    }
                }
                if (!$match && $pName !== '') {
                    foreach ($pool as $t) {
                        if ($normName($t['name']) === $normName($pName)) { $match = $t; break; }
                    }
                }

                if ($match) {
                    $status = in_array($match['sys_id'], $linkedIds, true) ? 'matched' : 'found_not_linked';
                    $results[] = [
                        'extracted'       => $p,
                        'status'          => $status,
                        'traveler_sys_id' => $match['sys_id'],
                        'traveler_name'   => $match['name'],
                    ];
                } else {
                    $results[] = ['extracted' => $p, 'status' => 'new', 'traveler_sys_id' => null, 'traveler_name' => null];
                }
            }

            // ── Conflict check (confirmed requirement) ──────────────────
            // A traveler can already be linked to this work from an earlier
            // stage (e.g. assigned when the Work itself was created), well
            // before any Booking Copy is ever uploaded here. If the Booking
            // Copy's passenger name doesn't match that already-linked
            // traveler at all (not even a partial/fuzzy hit), the old
            // matching logic above just reports the extracted passenger as
            // "new" — nothing ever told the user that a DIFFERENT person
            // was already on this booking. Surface that explicitly: any
            // already-linked traveler whose sys_id never appeared as a
            // match for ANY extracted passenger is a conflict candidate —
            // the Booking Copy says one person, the work already has
            // another, and the user must say which one to keep.
            $matchedSysIds = array_filter(array_column($results, 'traveler_sys_id'));
            $conflicts = [];
            foreach ($pool as $t) {
                if (in_array($t['sys_id'], $linkedIds, true) && !in_array($t['sys_id'], $matchedSysIds, true)) {
                    $conflicts[] = ['traveler_sys_id' => $t['sys_id'], 'traveler_name' => $t['name']];
                }
            }

            ob_clean();
            echo json_encode(['status' => 'success', 'results' => $results, 'conflicts' => $conflicts]);
            break;
        }

        case 'upload_booking_file': {
            $bookingSysId = $_POST['booking_sys_id'] ?? '';
            $kind         = $_POST['kind'] ?? 'booking_copy'; // booking_copy | client_conversation
            if (!$bookingSysId) throw new Exception('booking_sys_id is required');
            if (!in_array($kind, ['booking_copy', 'client_conversation'], true)) {
                throw new Exception('Invalid kind');
            }
            if (empty($_FILES['file'])) throw new Exception('No file uploaded');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $bookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];
            $bIdx = null;
            foreach ($bookings as $i => $b) {
                if (($b['sys_id'] ?? '') === $bookingSysId) { $bIdx = $i; break; }
            }
            if ($bIdx === null) throw new Exception("Booking '{$bookingSysId}' not found");

            require_once __DIR__ . '/../../server/confirmation_file_upload.php';

            $filesKey      = $kind === 'booking_copy' ? 'files_json' : 'conversation_files_json';
            $existingFiles = $bookings[$bIdx][$filesKey] ?? [];
            $saved = uploadBookingFile($pdo, [
                'work_sys_id'    => $row['work_sys_id'] ?? $workSysId,
                'service_slug'   => 'air_ticket',
                'booking_sys_id' => $bookingSysId,
                'kind'           => $kind,
                'existing_count' => count($existingFiles),
                'uploaded_by'    => $userName,
                'php_file'       => $_FILES['file'],
            ]);
            $tempLocal = $saved['_temp_local'];
            $mimeType  = $saved['mime_type'];

            // ── AI extraction / transcription (before temp file delete) ──
            $extractedData = null;
            $transcript     = null;
            try {
                $isImage = str_starts_with($mimeType, 'image/');
                $isPdf   = $mimeType === 'application/pdf';
                $isAudio = str_starts_with($mimeType, 'audio/');

                if ($kind === 'booking_copy' && ($isImage || $isPdf)) {
                    $extractedData = geminiCallWithFile($tempLocal, $mimeType, _bookingCopyPrompt(), 8192);
                } elseif ($kind === 'client_conversation') {
                    if ($isAudio) {
                        // Transcribe, then ask Gemini to compare the transcript
                        // against the booking's current data in one pass.
                        $bk = $bookings[$bIdx];
                        $convPrompt = "This audio is a recorded conversation between a travel agent and a client about a flight booking. "
                            . "First, transcribe the audio faithfully. Then compare what was discussed against this booking's current recorded data and return ONLY valid JSON:\n"
                            . "{\n  \"transcript\": \"\",\n  \"matches_booking\": true,\n  \"discrepancies\": [\"short description of each mismatch, if any\"]\n}\n\n"
                            . "Current booking data:\n" . json_encode([
                                'pnr'      => $bk['pnr']     ?? '',
                                'airline'  => $bk['airline'] ?? '',
                                'segments' => array_map(fn($s) => $s['route'] ?? '', $bk['segments_json'] ?? []),
                                'total_payable' => $bk['total_payable'] ?? 0,
                            ], JSON_UNESCAPED_UNICODE);
                        $result = geminiCallWithFile($tempLocal, $mimeType, $convPrompt, 4092);
                        if (is_array($result)) {
                            $transcript    = $result['transcript'] ?? null;
                            $extractedData = $result;
                        }
                    } elseif ($isImage || $isPdf) {
                        $bk = $bookings[$bIdx];
                        $convPrompt = "This is a screenshot of a conversation with a client about a flight booking. "
                            . "Read the conversation and compare it against this booking's current recorded data. Return ONLY valid JSON:\n"
                            . "{\n  \"transcript\": \"(the conversation text as read)\",\n  \"matches_booking\": true,\n  \"discrepancies\": [\"short description of each mismatch, if any\"]\n}\n\n"
                            . "Current booking data:\n" . json_encode([
                                'pnr'      => $bk['pnr']     ?? '',
                                'airline'  => $bk['airline'] ?? '',
                                'segments' => array_map(fn($s) => $s['route'] ?? '', $bk['segments_json'] ?? []),
                                'total_payable' => $bk['total_payable'] ?? 0,
                            ], JSON_UNESCAPED_UNICODE);
                        $result = geminiCallWithFile($tempLocal, $mimeType, $convPrompt, 4092);
                        if (is_array($result)) {
                            $transcript    = $result['transcript'] ?? null;
                            $extractedData = $result;
                        }
                    }
                }
            } catch (Exception $aiErr) {
                error_log('[booking upload AI] ' . $aiErr->getMessage());
            }

            if (file_exists($tempLocal)) unlink($tempLocal);

            // ── Compare vs existing booking data (booking_copy only) ──
            // An empty booking (no pnr/airline/segments yet) has nothing
            // to compare against — extracted data should just populate it,
            // handled client-side once this response comes back.
            $mismatches = [];
            if ($kind === 'booking_copy' && is_array($extractedData)) {
                $bk = $bookings[$bIdx];
                $hasExistingData = !empty($bk['pnr']) || !empty($bk['airline']) || !empty($bk['segments_json']);
                if ($hasExistingData) {
                    $mismatches = _compareBookingData($extractedData, $bk);
                }
            }

            $fileEntry = array_merge($saved, [
                'extracted_data' => $extractedData,
                'transcript'     => $transcript,
            ]);
            unset($fileEntry['_temp_local']);

            $bookings[$bIdx][$filesKey][] = $fileEntry;

            $quotations    = is_array($row['at_quotations'])    ? $row['at_quotations']    : [];
            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $existingMeta  = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode([
                'status'          => 'success',
                'file_name'       => $saved['file_name'],
                'smb_token'       => $saved['smb_token'],
                'kind'            => $kind,
                'extracted'       => $extractedData !== null,
                'extracted_data'  => $extractedData,
                'transcript'      => $transcript,
                'mismatches'      => $mismatches,
                'has_existing'    => !empty($bookings[$bIdx]['pnr']) || !empty($bookings[$bIdx]['airline']),
            ]);
            break;
        }

        // ── DELETE BOOKING FILE ────────────────────────────────
        case 'delete_booking_file': {
            $bookingSysId = $body['booking_sys_id'] ?? '';
            $kind         = $body['kind'] ?? 'booking_copy';
            $fileIndex    = $body['file_index'] ?? null;
            if (!$bookingSysId) throw new Exception('booking_sys_id is required');
            if ($fileIndex === null) throw new Exception('file_index is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Record not found');

            $bookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];
            $bIdx = null;
            foreach ($bookings as $i => $b) {
                if (($b['sys_id'] ?? '') === $bookingSysId) { $bIdx = $i; break; }
            }
            if ($bIdx === null) throw new Exception('Booking not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atBookingLocked($pdo, $row, $wSysIdForLock, $bookingSysId)) _atLockedResponse();

            $filesKey = $kind === 'booking_copy' ? 'files_json' : 'conversation_files_json';
            $files    = $bookings[$bIdx][$filesKey] ?? [];
            $fileIndex = (int)$fileIndex;
            if (!isset($files[$fileIndex])) throw new Exception('File not found');

            // SMB থেকে delete
            require_once __DIR__ . '/../../server/smb_upload_handler.php';
            require_once __DIR__ . '/../../server/safe_folder_name.php';
            require_once __DIR__ . '/../../server/live_storage.php';
            try {
                $fileName = $files[$fileIndex]['file_name'] ?? '';
                if ($fileName) {
                    $wStmt = $pdo->prepare("
                        SELECT JSON_UNQUOTE(JSON_EXTRACT(client_info, '$.sys_id')) AS client_sys_id,
                               JSON_UNQUOTE(JSON_EXTRACT(client_info, '$.name'))   AS client_name
                        FROM works WHERE sys_id = ? LIMIT 1
                    ");
                    $wStmt->execute([$row['work_sys_id'] ?? $workSysId]);
                    $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
                    if ($wRow) {
                        $ctx = [
                            'client_sys_id' => $wRow['client_sys_id'],
                            'client_name'   => $wRow['client_name'],
                            'work_sys_id'   => $row['work_sys_id'] ?? $workSysId,
                            'service_slug'  => 'air_ticket',
                            'sub_folder'    => 'bookings/' . $bookingSysId . '/' . $kind,
                        ];
                        $smbPath = smbBuildPath($ctx) . '/' . $fileName;
                        $omv = new OMV_SMB_Manager();
                        $omv->delete_file($smbPath);
                    }
                }
            } catch (Exception $delErr) {
                error_log('[delete_booking_file SMB] ' . $delErr->getMessage());
            }

            array_splice($files, $fileIndex, 1);
            $bookings[$bIdx][$filesKey] = array_values($files);

            $quotations    = is_array($row['at_quotations'])    ? $row['at_quotations']    : [];
            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $existingMeta  = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success']);
            break;
        }

        // ── RESOLVE BOOKING MISMATCHES ─────────────────────────
        // After upload_booking_file returns mismatches, the user picks
        // existing vs extracted per field; this applies the chosen values.
        case 'resolve_booking_file': {
            $bookingSysId = $body['booking_sys_id'] ?? '';
            $resolutions  = $body['resolutions'] ?? []; // [{field, value}]
            if (!$bookingSysId) throw new Exception('booking_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Record not found');

            $bookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];
            $bIdx = null;
            foreach ($bookings as $i => $b) {
                if (($b['sys_id'] ?? '') === $bookingSysId) { $bIdx = $i; break; }
            }
            if ($bIdx === null) throw new Exception('Booking not found');

            $wSysIdForLock = $row['work_sys_id'] ?? $workSysId;
            if (_atBookingLocked($pdo, $row, $wSysIdForLock, $bookingSysId)) _atLockedResponse();

            foreach ($resolutions as $r) {
                $field = $r['field'] ?? '';
                $value = $r['value'] ?? null;
                if (!$field) continue;
                if (in_array($field, [
                    'pnr', 'airline', 'airline_code', 'airline_ref',
                    'baggage_pieces', 'baggage_kg', 'cabin', 'duration', 'aircraft',
                    'departure_terminal', 'arrival_terminal', 'meal', 'seat',
                ], true)) {
                    $bookings[$bIdx][$field] = $value;
                } elseif (in_array($field, ['net_fare', 'payable'], true) && $field === 'net_fare') {
                    $bookings[$bIdx]['net_fare'] = (float)$value;
                }
                // 'segments' and fare-level 'payable' mismatches are informational
                // only — resolving the raw booking record's segments/pricing_json
                // in detail needs the full GDS/SOTO form, so the user edits those
                // directly in the booking form rather than a single scalar swap.
            }

            $quotations    = is_array($row['at_quotations'])    ? $row['at_quotations']    : [];
            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $existingMeta  = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
            _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);

            ob_clean();
            echo json_encode(['status' => 'success']);
            break;
        }

        // ── GET/CREATE BOOKING SHARE LINK ─────────────────────
        // Called when an authenticated user clicks "Download Booking Copy".
        // Generates a random share_token the first time (persisted into the
        // booking's own JSON), then always returns the same public link +
        // QR code URL for that booking. Same unguessable-link model as
        // Invoice's public_token (see pay-invoice.php) — no expiry, scoped
        // to this one booking.
        case 'get_booking_share_link': {
            $bookingSysId = $body['booking_sys_id'] ?? '';
            if (!$bookingSysId) throw new Exception('booking_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $bookings = is_array($row['at_bookings']) ? $row['at_bookings'] : [];
            $bIdx = null;
            foreach ($bookings as $i => $b) {
                if (($b['sys_id'] ?? '') === $bookingSysId) { $bIdx = $i; break; }
            }
            if ($bIdx === null) throw new Exception('Booking not found');

            if (empty($bookings[$bIdx]['share_token'])) {
                $bookings[$bIdx]['share_token'] = bin2hex(random_bytes(16));
                $quotations    = is_array($row['at_quotations'])    ? $row['at_quotations']    : [];
                $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
                $existingMeta  = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
                _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);
            }

            // Base URL — ippath.txt pattern used elsewhere in this codebase
            // (umrah-group-public.php, booking-air-ticket.php) instead of a
            // hardcoded domain. ippath.txt lives at the project root
            // (/var/www/projects/tmss/ippath.txt); this file is at
            // api/air-tickets/endpoints.php, so two levels up.
            $ip_port = @file_get_contents(__DIR__ . '/../../ippath.txt');
            if (empty($ip_port)) $ip_port = 'http://103.104.219.3:898';
            $ip_port  = rtrim($ip_port, '/') . '/';
            // task_sys_id/work_sys_id embedded in the link too — see the
            // big comment on get_booking_public above for why this is
            // required (booking_sys_id alone is NOT globally unique).
            $ctxParam = $byWork ? ('&w=' . urlencode($workSysId)) : ('&t=' . urlencode($taskSysId));
            $shareUrl = $ip_port . 'pages/booking-air-ticket.php?id=' . urlencode($bookingSysId) . '&token=' . urlencode($bookings[$bIdx]['share_token']) . $ctxParam;
            $qrCodeUrl  = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . urlencode($shareUrl);

            ob_clean();
            echo json_encode([
                'status'      => 'success',
                'share_url'   => $shareUrl,
                'qr_code_url' => $qrCodeUrl,
            ]);
            break;
        }

        // Mirrors get_booking_share_link exactly, for confirmations — see
        // that case's comment above for the share-link model (random
        // token, persisted once, no expiry). confirm-air-ticket.php's
        // Mode B uses the resulting URL.
        case 'get_confirmation_share_link': {
            $confSysId = $body['conf_sys_id'] ?? '';
            if (!$confSysId) throw new Exception('conf_sys_id is required');

            $row = _fetchByContext($pdo, $taskSysId, $workSysId);
            if (!$row) throw new Exception('Air ticket record not found');

            $confirmations = is_array($row['at_confirmations']) ? $row['at_confirmations'] : [];
            $cIdx = null;
            foreach ($confirmations as $i => $c) {
                if (($c['sys_id'] ?? '') === $confSysId) { $cIdx = $i; break; }
            }
            if ($cIdx === null) throw new Exception('Confirmation not found');

            if (empty($confirmations[$cIdx]['share_token'])) {
                $confirmations[$cIdx]['share_token'] = bin2hex(random_bytes(16));
                $quotations   = is_array($row['at_quotations']) ? $row['at_quotations'] : [];
                $bookings     = is_array($row['at_bookings'])   ? $row['at_bookings']   : [];
                $existingMeta = json_encode($row['meta_data'], JSON_UNESCAPED_UNICODE);
                _saveRowFull($pdo, $byWork ? $workSysId : $taskSysId, $quotations, $bookings, $confirmations, $existingMeta, $userName, $byWork);
            }

            $ip_port = @file_get_contents(__DIR__ . '/../../ippath.txt');
            if (empty($ip_port)) $ip_port = 'http://103.104.219.3:898';
            $ip_port  = rtrim($ip_port, '/') . '/';
            $ctxParam = $byWork ? ('&w=' . urlencode($workSysId)) : ('&t=' . urlencode($taskSysId));
            $shareUrl = $ip_port . 'pages/confirm-air-ticket.php?id=' . urlencode($confSysId) . '&token=' . urlencode($confirmations[$cIdx]['share_token']) . $ctxParam;
            $qrCodeUrl  = 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . urlencode($shareUrl);

            ob_clean();
            echo json_encode([
                'status'      => 'success',
                'share_url'   => $shareUrl,
                'qr_code_url' => $qrCodeUrl,
            ]);
            break;
        }

        default:
            throw new Exception("Unknown action: '{$action}'");
    }

} catch (Exception $e) {
    ob_clean();
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}