/**
 * FILE PATH: /assets/js/travhub-ticket-renderer.js
 *
 * TravHubTicket — shared A4-paginated ticket/document renderer.
 *
 * Extracted (task #75, confirm-air-ticket.php parity rebuild) from
 * booking-air-ticket.php's inline copy so that BOTH booking-air-ticket.php
 * ("Booking Copy") and confirm-air-ticket.php ("Confirm Copy") render
 * through this exact same engine — true pixel-for-pixel parity (same
 * pagination, same pricing-toggle-aware layout, same editable-field
 * machinery, same fixes) instead of two independently-maintained copies
 * that inevitably drift apart. Each page still writes its OWN
 * window.TICKET_DATA (mapped from its own data model: a Booking vs a
 * Confirmation) and its OWN window.IS_EDITABLE / IS_AUTHENTICATED flags
 * before this file's own DOMContentLoaded listener below fires
 * TravHubTicket.render() into #ticket — nothing else about the calling
 * page needs to change.
 *
 * No behavior changed from the original inline version; this is a
 * straight extraction. See booking-air-ticket.php's own history for the
 * confirmed requirements this renderer encodes (pillClass colors,
 * editableSpan contenteditable gating, multi-page pagination, etc).
 */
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

})(window);
