<?php
// What customers say about an expert, as the expert sees it (pages/my-reviews.php): which of
// the reviews an address asks for, and which of them have no reply yet. The same ones count as
// on the public page, so the rating is the same everywhere.
require_once __DIR__ . '/public-reviews.php';   // reviewsToShow(), reviewCount(), REVIEWS_AT_ONCE

const OWN_REVIEW_ORDERS = [
    'newest'  => 'Newest first',
    'oldest'  => 'Oldest first',
    'highest' => 'Highest rated first',
    'lowest'  => 'Lowest rated first',
];

// What can't be is left out
function ownReviewChoices(array $query): array
{
    $text = fn(string $name): string => is_string($query[$name] ?? null) ? $query[$name] : '';
    return [
        'show' => $text('show') === 'unanswered' ? 'unanswered' : 'all',
        'sort' => isset(OWN_REVIEW_ORDERS[$text('sort')]) ? $text('sort') : 'newest',
        'page' => max(1, min(999, (int) $text('page'))),
    ];
}

// The address with some changes. What is as usual isn't part of it.
function ownReviewsUrl(array $choices, array $changes = []): string
{
    $asked = array_diff_assoc(array_merge($choices, ['page' => 1], $changes), ['show' => 'all', 'sort' => 'newest', 'page' => 1]);
    return rtrim('pages/my-reviews.php?' . http_build_query($asked), '?');
}

// The number and the rating of every review, and whether it has a reply, the latest first
function ownRatings(mysqli $conn, int $expertId): array
{
    return allRows($conn, 'SELECT r.review_id, r.rating, a.reply_id IS NOT NULL AS has_reply ' . REVIEWS_FROM . '
        LEFT JOIN review_replies a ON a.review_id = r.review_id
        WHERE s.expert_id = ? AND ' . PUBLIC_REVIEWS . ' ORDER BY r.review_date DESC, r.review_id DESC', [$expertId]);
}

// "No reply yet 2"
function waitingWords(array $ratings): string
{
    $number = count(array_filter($ratings, fn(array $one): bool => !$one['has_reply']));
    return 'No reply yet' . ($number ? ' ' . number_format($number) : '');
}

// Everything that the page shows for an address. The rating and the numbers of the tabs are
// always those of all reviews. $wanted is a review that has to be among them: a link leads to it.
function ownReviews(mysqli $conn, int $expertId, array $choices, int $wanted = 0): array
{
    $all   = ownRatings($conn, $expertId);
    $found = $choices['show'] === 'all' ? $all : array_values(array_filter($all, fn(array $one): bool => !$one['has_reply']));
    match ($choices['sort']) {
        'newest'  => null,
        'oldest'  => $found = array_reverse($found),
        // Those with the same rating stay in their order
        'highest' => usort($found, fn(array $a, array $b): int => $b['rating'] <=> $a['rating']),
        'lowest'  => usort($found, fn(array $a, array $b): int => $a['rating'] <=> $b['rating']),
    };
    $ids   = array_column($found, 'review_id');
    $pages = max($choices['page'], intdiv((int) array_search($wanted, $ids, true), REVIEWS_AT_ONCE) + 1);
    $shown = array_slice($ids, 0, $pages * REVIEWS_AT_ONCE);
    return [
        'choices' => array_merge($choices, ['page' => max(1, (int) ceil(count($shown) / REVIEWS_AT_ONCE))]),
        'rating'  => ratingSummary($all),
        'waiting' => waitingWords($all),
        'reviews' => reviewsToShow($conn, $shown),
        'hasMore' => count($ids) > count($shown),
    ];
}

// "Liked the craftsmanship and communication": what the customer picked out. With one or two
// stars that was what could be better.
function pickedWords(array $review): string
{
    $tags = array_map(mb_strtolower(...), $review['tags']);
    $last = array_pop($tags);
    return ($review['rating'] < 3 ? 'Hoped for better ' : 'Liked the ') . ($tags ? implode(', ', $tags) . ' and ' : '') . $last;
}

// One of them, from reviewsToShow()
function ownReviewCard(array $review): string
{
    ob_start();
    include __DIR__ . '/own-review.php';
    return ob_get_clean();
}

// After something has changed about a review: what the page shows now in its place, and on the
// tab. It is the expert's own, or the change would have been refused.
function ownReviewNow(mysqli $conn, int $expertId, int $reviewId): array
{
    $ratings = ownRatings($conn, $expertId);
    $isTheir = in_array($reviewId, array_column($ratings, 'review_id'), true);
    return [
        'card'    => implode('', array_map(ownReviewCard(...), $isTheir ? reviewsToShow($conn, [$reviewId]) : [])),
        'waiting' => waitingWords($ratings),
    ];
}
