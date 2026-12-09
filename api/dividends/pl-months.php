<?php
/**
 * GET /api/dividends/pl-months.php
 * Returns available P&L months from profit_loss (read-only, cron-generated data).
 * Used by dividend calculator to let user select which months to include.
 */

require_once '../../server/db_connection.php';
require_once '../../server/director-calculation.php';
jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed', 405);

$stmt = $pdo->prepare("
    SELECT
        DATE_FORMAT(date, '%Y-%m')           AS period_key,
        MIN(DATE_FORMAT(date, '%M %Y'))      AS period_label,
        SUM(CASE WHEN type='profit' THEN amount ELSE -amount END) AS net_profit,
        SUM(CASE WHEN type='profit' THEN amount ELSE 0 END)       AS total_profit,
        SUM(CASE WHEN type='loss'   THEN amount ELSE 0 END)       AS total_loss
    FROM profit_loss
    GROUP BY DATE_FORMAT(date, '%Y-%m')
    ORDER BY DATE_FORMAT(date, '%Y-%m') DESC
");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($rows as &$r) {
    $r['net_profit']   = (float)$r['net_profit'];
    $r['total_profit'] = (float)$r['total_profit'];
    $r['total_loss']   = (float)$r['total_loss'];
}
unset($r);

sendSuccess($rows);