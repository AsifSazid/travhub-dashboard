<?php
// FILE PATH: server/company_calendar.php
//
// Single source of truth for "is this day-of-week a weekend" across the
// HRM module. Previously this was hardcoded as `$dow === 5` (ISO
// day-of-week, Friday) independently in six places across
// api/attendance/endpoints.php and api/leaves/endpoints.php -- a two-day
// weekend policy change would have needed six synchronized edits, and
// missing even one would silently produce inconsistent attendance/leave
// calculations between the two modules.
//
// Usage: require_once this file, then call isWeekendDay($dow), where $dow
// is ISO-8601 day-of-week (1=Monday ... 7=Sunday, i.e. DateTime::format('N')).

/**
 * Company weekend days, as ISO-8601 day-of-week numbers (1=Mon..7=Sun).
 * Currently Friday only. Change this single array to adjust company-wide
 * weekend policy (e.g. add 6 for a Friday+Saturday weekend) -- every
 * attendance/leave calculation that uses isWeekendDay() will follow.
 */
const COMPANY_WEEKEND_DAYS = [5]; // Friday

function isWeekendDay(int $isoDayOfWeek): bool
{
    return in_array($isoDayOfWeek, COMPANY_WEEKEND_DAYS, true);
}
