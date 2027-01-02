<?php
// What a customer has saved: services (table favorites) and experts (expert_favorites). Each heart
// only changes its own table, so a service never saves or removes its expert, or the other way
// round. Saving and removing say what should be true afterwards. So the same twice changes nothing,
// and another try after a lost connection is safe.
require_once __DIR__ . '/db.php';

const SAVED_IN = ['service' => 'favorites', 'expert' => 'expert_favorites'];

// Takes a service or an expert ($what) out again. The session keeps in mind since when it was
// saved, for "Undo".
function unsave(mysqli $conn, int $customerId, string $what, int $id): void
{
    [$table, $mine] = [SAVED_IN[$what], [$customerId, $id]];
    $since = allRows($conn, "SELECT created_at FROM $table WHERE customer_id = ? AND {$what}_id = ?", $mine)[0]['created_at'] ?? null;
    runSql($conn, "DELETE FROM $table WHERE customer_id = ? AND {$what}_id = ?", $mine);
    if ($since !== null) {
        $_SESSION['unsaved'][$customerId][$what][$id] = $since;
    }
}

// "Undo": saved again since when it was, so it is back in its old place. That also works for what
// nobody could save any more, because this customer had it until just now. Returns whether it is
// saved, which it can't be if it was deleted meanwhile, or if it wasn't taken out in this session.
function saveAgain(mysqli $conn, int $customerId, string $what, int $id): bool
{
    $table = SAVED_IN[$what];
    $since = $_SESSION['unsaved'][$customerId][$what][$id] ?? null;
    if ($since !== null) {
        runSql($conn, "INSERT IGNORE INTO $table (customer_id, {$what}_id, created_at) SELECT ?, {$what}_id, ? FROM {$what}s WHERE {$what}_id = ?", [$customerId, $since, $id]);
    }
    return isSaved($conn, $customerId, $what, $id);
}

function isSaved(mysqli $conn, int $customerId, string $what, int $id): bool
{
    return (bool) allRows($conn, 'SELECT 1 FROM ' . SAVED_IN[$what] . " WHERE customer_id = ? AND {$what}_id = ?", [$customerId, $id]);
}

// Only a service that customers can see can be saved anew. (For an expert it is saveExpert in
// experts.php.)
function keepService(mysqli $conn, int $customerId, int $serviceId, bool $isUndo = false): void
{
    if ($isUndo && saveAgain($conn, $customerId, 'service', $serviceId)) {
        return;
    }
    if (!allRows($conn, "SELECT 1 FROM services s INNER JOIN experts u ON u.expert_id = s.expert_id
            WHERE s.service_id = ? AND s.status = 'active' AND u.approval_status = 'approved'", [$serviceId])) {
        throw new Refusal('This service isn’t available any more.', 404);
    }
    runSql($conn, 'INSERT IGNORE INTO favorites (customer_id, service_id) VALUES (?, ?)', [$customerId, $serviceId]);
}

// The tab of Saved that an address leads to, for the way back from what somebody has opened there,
// or '' for any other address
function savedAt(string $address): string
{
    $parts = parse_url($address) ?: [];
    parse_str($parts['query'] ?? '', $query);
    return str_ends_with($parts['path'] ?? '', '/pages/wishlist.php') ? savedUrl(($query['tab'] ?? '') === 'experts' ? 'experts' : 'services') : '';
}

function savedUrl(string $tab): string
{
    return 'pages/wishlist.php' . ($tab === 'experts' ? '?tab=experts' : '');
}
