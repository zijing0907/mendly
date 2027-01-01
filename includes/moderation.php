<?php
// Reports about reviews, and what admins decide about them (admin/reviews.php). A report alone
// changes nothing. A hidden review is gone for everybody but its customer: from the pages, and
// from every count and rating.
require_once __DIR__ . '/reviews.php';

const REPORT_REASONS = [
    'fake'      => 'Fake or spam',
    'offensive' => 'Offensive language',
    'personal'  => 'Shows personal details',
    'other'     => 'Something else',
];
const REPORT_LENGTH = 500;

// What experts choose from about a review of their own (pages/my-reviews.php). The first one is
// no reason of its own: admins read it below "Something else" (api/report-review.php).
const OWN_REPORT_REASONS = [
    'repair'    => 'It’s about a different repair',
    'offensive' => 'It’s rude or threatening',
    'personal'  => 'It shares private details',
    'other'     => 'Something else',
];

// ---------------------------------------------------------------------
// Reporting
// ---------------------------------------------------------------------
// Somebody who is logged in reports the review of another customer. Only admins know of it.
function saveReport(mysqli $conn, string $role, int $userId, int $reviewId, string $reason, string $details): void
{
    $review = allRows($conn, 'SELECT rq.customer_id ' . REVIEWS_FROM . ' WHERE r.review_id = ? AND ' . PUBLIC_REVIEWS, [$reviewId])[0] ?? null;
    if (!$review) {
        throw new Refusal('This review isn’t there any more.', 404);
    }
    if ($role === 'customer' && $review['customer_id'] === $userId) {
        throw new Refusal('You can’t report your own review.', 403);
    }
    $stmt = runSql($conn, 'INSERT INTO review_reports (review_id, reporter_type, reporter_id, reason, details) VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE report_id = report_id', [$reviewId, $role, $userId, $reason, $details === '' ? null : $details]);
    if (mysqli_stmt_affected_rows($stmt) !== 1) {
        throw new Refusal('You’ve already reported this review. Mendly will check it.', 409);
    }
}

// Which of these reviews somebody has reported, as long as nobody has decided about it
function reportedBy(mysqli $conn, string $role, int $userId, array $reviewIds): array
{
    return $reviewIds ? array_column(allRows($conn, 'SELECT review_id FROM review_reports
        WHERE reporter_type = ? AND reporter_id = ? AND is_open = TRUE AND review_id IN (' . marksFor($reviewIds) . ')', [$role, $userId, ...$reviewIds]), 'review_id') : [];
}

// ---------------------------------------------------------------------
// Deciding
// ---------------------------------------------------------------------
// Written again after an admin had hidden the one before it, and nobody has looked at it yet
const IS_WAITING = 'r.hidden_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM review_moderation m WHERE m.review_id = r.review_id)';

// How much there is to decide
function waitingReports(mysqli $conn): int
{
    return allRows($conn, "SELECT (SELECT COUNT(*) FROM review_reports WHERE status = 'pending')
        + (SELECT COUNT(*) FROM reviews r WHERE " . IS_WAITING . ') AS number')[0]['number'];
}

// An admin dismisses a report ("dismissed"), hides a review ("hidden") or shows it again
// ("restored"). It is noted who it was. Returns false if it has been decided already.
function moderate(mysqli $conn, int $adminId, string $action, int $reviewId, ?int $reportId): bool
{
    return inTransaction($conn, function () use ($conn, $adminId, $action, $reviewId, $reportId): bool {
        // First the request, like everything else that changes a review
        $requestId = allRows($conn, 'SELECT request_id FROM reviews WHERE review_id = ?', [$reviewId])[0]['request_id'] ?? 0;
        allRows($conn, 'SELECT request_id FROM repair_requests WHERE request_id = ? FOR UPDATE', [$requestId]);
        $review = allRows($conn, 'SELECT r.hidden_at IS NOT NULL AS is_hidden, ' . IS_WAITING . ' AS is_waiting FROM reviews r WHERE r.review_id = ?', [$reviewId])[0] ?? null;
        $report = allRows($conn, 'SELECT status FROM review_reports WHERE report_id = ? AND review_id = ?', [$reportId, $reviewId])[0] ?? null;
        $isOpen = $review && match ($action) {
            'dismissed' => $report && $report['status'] === 'pending',
            'hidden'    => !$review['is_hidden'] || $review['is_waiting'],
            'restored'  => (bool) $review['is_hidden'],
        };
        if (!$isOpen) {
            return false;
        }

        if ($action !== 'dismissed') {
            runSql($conn, 'UPDATE reviews SET hidden_at = ' . ($action === 'hidden' ? 'COALESCE(hidden_at, CURRENT_TIMESTAMP)' : 'NULL') . ' WHERE review_id = ?', [$reviewId]);
        }
        // What is hidden answers every open report about it
        $status = ['dismissed' => 'dismissed', 'hidden' => 'resolved'][$action] ?? null;
        if ($status) {
            runSql($conn, 'UPDATE review_reports SET status = ?, is_open = NULL, handled_at = CURRENT_TIMESTAMP, handled_by = ?
                WHERE review_id = ? AND ' . ($action === 'hidden' ? "(status = 'pending' OR report_id = ?)" : 'report_id = ?'), [$status, $adminId, $reviewId, $reportId]);
        }
        runSql($conn, 'INSERT INTO review_moderation (request_id, review_id, report_id, admin_id, action) VALUES (?, ?, ?, ?, ?)',
            [$requestId, $reviewId, $report ? $reportId : null, $adminId, $action]);
        return true;
    });
}

// The reports with a status, each with its "review" and the "history" of what admins decided
// about it. What waits comes with the oldest first, and the rest with the last decision first.
// Hidden reviews that nobody has reported are in the list too, without a reason.
function reportsWith(mysqli $conn, string $status): array
{
    $isPending = $status === 'pending';
    $reports   = allRows($conn, 'SELECT review_id, report_id, reason, details, reporter_type, UNIX_TIMESTAMP(created_at) AS reported_time,
            UNIX_TIMESTAMP(COALESCE(handled_at, created_at)) AS time
        FROM review_reports WHERE status = ? ORDER BY ' . ($isPending ? 'created_at, report_id' : 'handled_at DESC, report_id DESC') . ' LIMIT 100', [$status]);
    if ($status !== 'dismissed') {
        array_push($reports, ...allRows($conn, 'SELECT r.review_id, NULL AS report_id, NULL AS reason, NULL AS details, NULL AS reporter_type,
                NULL AS reported_time, UNIX_TIMESTAMP(r.hidden_at) AS time
            FROM reviews r WHERE ' . ($isPending ? IS_WAITING
                : 'r.hidden_at IS NOT NULL AND NOT (' . IS_WAITING . ') AND NOT EXISTS (SELECT 1 FROM review_reports p WHERE p.review_id = r.review_id)') . ' LIMIT 100'));
        usort($reports, fn(array $a, array $b): int => $isPending ? $a['time'] <=> $b['time'] : $b['time'] <=> $a['time']);
    }

    $ids     = array_values(array_unique(array_column($reports, 'review_id')));
    $reviews = $ids ? array_column(reviewsWith($conn, 'r.review_id IN (' . marksFor($ids) . ')', $ids), null, 'review_id') : [];
    $history = [];
    foreach ($ids ? allRows($conn, 'SELECT m.request_id, m.action, UNIX_TIMESTAMP(m.created_at) AS time, a.username FROM review_moderation m
        LEFT JOIN admins a ON a.admin_id = m.admin_id
        WHERE m.request_id IN (SELECT request_id FROM reviews WHERE review_id IN (' . marksFor($ids) . ')) ORDER BY m.action_id', $ids) : [] as $one) {
        $history[$one['request_id']][] = $one;
    }

    // A review can be deleted in between
    return array_filter(array_map(fn(array $report): ?array => isset($reviews[$report['review_id']])
        ? $report + ['review' => $reviews[$report['review_id']], 'history' => $history[$reviews[$report['review_id']]['request_id']] ?? []]
        : null, $reports));
}
