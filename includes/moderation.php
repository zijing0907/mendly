<?php
// Reports about reviews and about their photos, and what admins decide about them. A report alone
// changes nothing. A hidden review is gone for everybody but its customer: from the pages, and from
// every count and rating. A hidden photo leaves the review as it is (includes/photos.php). What
// admins see of all this is in includes/reports.php.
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
// The photos of a review that somebody can report: the name of each => its address. They are those
// that everybody sees.
function photosToReport(array $review): array
{
    $review = withoutHidden($review);
    $files  = array_column(array_filter($review['media'], fn(array $one): bool => !$one['video']), 'file');
    $files  = array_filter([$review['before'], ...$files]);
    return array_combine(array_map(nameOfPhoto(...), $files), $files);
}

// Somebody who is logged in reports the review of another customer, or only one $photo of it. Only
// admins know of it. Nobody can change the review until this is saved.
function saveReport(mysqli $conn, string $role, int $userId, int $reviewId, string $reason, string $details, string $photo = ''): void
{
    $requestId = requestOfReview($conn, $reviewId);
    inTransaction($conn, function () use ($conn, $role, $userId, $requestId, $reviewId, $reason, $details, $photo): void {
        allRows($conn, 'SELECT request_id FROM repair_requests WHERE request_id = ? FOR UPDATE', [$requestId]);
        $review = reviewsWith($conn, 'r.review_id = ? AND ' . PUBLIC_REVIEWS, [$reviewId])[0] ?? null;
        if (!$review) {
            throw new Refusal('This review isn’t there any more.', 404);
        }
        if ($role === 'customer' && $review['customer_id'] === $userId) {
            throw new Refusal('You can’t report your own review.', 403);
        }
        if ($photo !== '' && !isset(photosToReport($review)[$photo])) {
            throw new Refusal('This photo isn’t in the review any more. Please load the page again.', 409);
        }
        $stmt = runSql($conn, 'INSERT INTO review_reports (review_id, reporter_type, reporter_id, reason, details, photo) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE report_id = report_id', [$reviewId, $role, $userId, $reason, $details === '' ? null : $details, $photo === '' ? null : $photo]);
        if (mysqli_stmt_affected_rows($stmt) !== 1) {
            throw new Refusal('You’ve already reported this review. Mendly will check it.', 409);
        }
    });
}

// Which of these reviews somebody has reported, as long as nobody has decided about it
function reportedBy(mysqli $conn, string $role, int $userId, array $reviewIds): array
{
    return $reviewIds ? array_column(allRows($conn, 'SELECT review_id FROM review_reports
        WHERE reporter_type = ? AND reporter_id = ? AND is_open = TRUE AND review_id IN (' . marksFor($reviewIds) . ')', [$role, $userId, ...$reviewIds]), 'review_id') : [];
}

// ---------------------------------------------------------------------
// What waits for an admin
// ---------------------------------------------------------------------
// Written again after an admin had hidden the one before it, and nobody has decided about it yet
const IS_WAITING = 'r.hidden_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM review_moderation m WHERE m.review_id = r.review_id AND ' . ON_WHOLE_REVIEW . ')';

// How much there is to decide
function waitingReports(mysqli $conn): int
{
    return allRows($conn, "SELECT (SELECT COUNT(*) FROM review_reports WHERE status = 'pending')
        + (SELECT COUNT(*) FROM reviews r WHERE " . IS_WAITING . ') AS number')[0]['number'];
}
