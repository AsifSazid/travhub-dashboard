<?php
/**
 * FILE PATH: migrations/hrm-eps-f2/f3-vendor-types-seed.php
 *
 * One-off seed script for the new `vendor_types` master-data table
 * (created by f3-vendor-purchase-schema.sql, run that first). Run this
 * ONCE, after the schema migration, via CLI:
 *
 *   php migrations/hrm-eps-f2/f3-vendor-types-seed.php
 *
 * What it does:
 *   1. Seeds vendor_types with the initial list (v2 sys_ids, via
 *      generateV2IDs()) -- Local Agent, Company Agent, General
 *      Purchasing Vendor. Super-admin can add more later via the
 *      vendor-types management UI -- this is only the starting set.
 *   2. Backfills every EXISTING `vendors` row's new
 *      `vendor_type_sys_id` column: every current row has
 *      type = 'local agent' (confirmed against the dev DB dump), so
 *      every one gets pointed at the seeded "Local Agent" vendor_type.
 *
 * Safe to run only once -- re-running will fail on the vendor_types
 * UNIQUE KEY (name) constraint rather than silently duplicating rows,
 * but does NOT re-check whether backfill step 2 already ran, so don't
 * re-run this after vendors have picked up varied vendor_type_sys_id
 * values through normal use.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("This script is CLI-only.\n");
}

require_once __DIR__ . '/../../server/db_connection.php';
require_once __DIR__ . '/../../server/sys_id_generator_v2.php';

$initialTypes = ['Local Agent', 'Company Agent', 'General Purchasing Vendor'];
$sysIdByName = [];

foreach ($initialTypes as $name) {
    $ids = generateV2IDs($pdo, 'vendor_types');
    $pdo->prepare("
        INSERT INTO vendor_types (uuid, sys_id, name, status)
        VALUES (?, ?, ?, 1)
    ")->execute([$ids['uuid'], $ids['sys_id'], $name]);
    $sysIdByName[$name] = $ids['sys_id'];
    echo "Seeded vendor_type: {$name} -> {$ids['sys_id']}\n";
}

$localAgentSysId = $sysIdByName['Local Agent'];
$stmt = $pdo->prepare("
    UPDATE vendors SET vendor_type_sys_id = ?
    WHERE type = 'local agent' AND vendor_type_sys_id IS NULL
");
$stmt->execute([$localAgentSysId]);
echo "Backfilled {$stmt->rowCount()} existing 'local agent' vendor(s) -> vendor_type_sys_id = {$localAgentSysId}\n";
echo "Done.\n";
