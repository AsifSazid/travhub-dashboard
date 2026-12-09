<?php
// PATH: /api/directors/investor-model-placeholder.php
//
// Shared placeholder endpoint for two future flows that are NOT built yet:
//   1. "Personal / Investor investment" — when a director's extra
//      contribution is routed to the separate investor track instead of
//      raising everyone's quota (see quota-raise-request.php for the
//      other path, "raise everyone's share", which IS built).
//   2. Dividend "Reinvest" — when a director chooses to reinvest their
//      dividend payout instead of taking it as cash. This also routes to
//      the personal/investor track, so it shares the same message.
//
// Both buttons in the UI should call this endpoint rather than silently
// doing nothing, so the director gets a clear, honest response instead
// of a dead click.
//
// POST { context: 'extra_contribution' | 'dividend_reinvest', director_id, amount? }

session_start();

require_once '../../server/db_connection.php';
require_once '../../server/permissions.php';
require_once '../../server/generate_meta_data.php';
require '../../server/uuid_with_system_id_generator.php';

jsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed', 405);

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) sendError('Invalid JSON body');

$context    = trim($input['context'] ?? '');
$directorId = trim($input['director_id'] ?? '');
$amount     = (float)($input['amount'] ?? 0);

if (!in_array($context, ['extra_contribution', 'dividend_reinvest'], true)) {
    sendError("context must be 'extra_contribution' or 'dividend_reinvest'");
}
if (!$directorId) sendError('director_id is required');

$db = $pdo;

try {
    // Log the interest so it isn't lost — this is useful signal for
    // deciding when to actually build the investor-model workflow later.
    $dirStmt = $db->prepare("SELECT sys_id, name FROM directors WHERE sys_id = ? LIMIT 1");
    $dirStmt->execute([$directorId]);
    $director = $dirStmt->fetch(PDO::FETCH_ASSOC);
    if (!$director) sendError('Director not found', 404);

    $ids  = generateIDs('director_feature_interest_log');
    $meta = buildMetaData(null, $_SESSION['user_name'] ?? 'system');

    // Best-effort log; if the table doesn't exist yet, don't block the
    // response -- the message to the director matters more than the log.
    try {
        $db->prepare("
            INSERT INTO director_feature_interest_log
                (uuid, sys_id, director_sys_id, director_name, context, amount, meta_data)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $ids['uuid'], $ids['sys_id'],
            $director['sys_id'], $director['name'],
            $context, $amount, json_encode($meta),
        ]);
    } catch (Throwable $logErr) {
        // Table may not exist yet -- safe to ignore, this is non-critical.
    }

    $message = $context === 'extra_contribution'
        ? 'Personal / investor-style investment is not available yet — this will be built in a future release. For now you can request that your fixed contribution (and everyone else\'s) be raised together instead.'
        : 'Reinvesting your dividend is not available yet — this will be built in a future release as part of the personal investment model. Your dividend will be paid out as usual for now.';

    sendSuccess([
        'available' => false,
        'message'   => $message,
    ]);

} catch (Exception $e) {
    sendError('Request failed: ' . $e->getMessage(), 500);
}
