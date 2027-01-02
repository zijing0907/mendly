<?php
// What customers say about an expert, or about one service (pages/expert-review.php): which of
// the reviews an address asks for, and what somebody can do with each. api/reviews.php sends
// them again when a filter changes, and the next ones.
require_once __DIR__ . '/browse.php';       // reviewCount()
require_once __DIR__ . '/messages.php';     // aboutRepair()
require_once __DIR__ . '/moderation.php';   // reviews, and who has reported one
require_once __DIR__ . '/experts.php';      // the way back to Find experts

const REVIEWS_AT_ONCE = 10;

// With fewer there are no bars and no orders: everything is in view anyway
const MANY_REVIEWS = 5;

const REVIEW_ORDERS = ['newest' => 'Most recent', 'highest' => 'Highest rating', 'lowest' => 'Lowest rating'];

// ---------------------------------------------------------------------
// The address
// ---------------------------------------------------------------------
// Whose reviews they are: those of one service (?service=3), or those of all services of an
// expert (?expert_id=1, and from=3 for somebody who comes from that service). Null if there is
// nobody like that, or if only an admin has seen them yet. Experts always see their own.
function reviewScope(mysqli $conn, array $query): ?array
{
    $number   = fn(string $name): int => is_numeric($query[$name] ?? null) ? (int) $query[$name] : 0;
    $me       = currentRole() === 'expert' ? (int) $_SESSION['user_id'] : 0;
    $service  = allRows($conn, "SELECT service_id, title, expert_id FROM services WHERE service_id = ? AND (status = 'active' OR expert_id = ?)",
        [$number('service'), $me])[0] ?? null;
    $expertId = $number('service') ? $service['expert_id'] ?? 0 : $number('expert_id');
    $expert   = allRows($conn, "SELECT expert_id, full_name, accepting_requests FROM experts WHERE expert_id = ? AND (approval_status = 'approved' OR expert_id = ?)",
        [$expertId, $me])[0] ?? null;
    if (!$expert) {
        return null;
    }

    $services = allRows($conn, "SELECT s.service_id, s.title, s.starting_price, c.category_name FROM services s
        INNER JOIN categories c ON c.category_id = s.category_id WHERE s.expert_id = ? AND s.status = 'active' ORDER BY s.service_id", [$expertId]);
    $from   = $service['service_id'] ?? (in_array($number('from'), array_column($services, 'service_id'), true) ? $number('from') : 0);
    $crafts = array_unique(array_column($services, 'category_name'));
    $came   = $_SERVER['HTTP_REFERER'] ?? '';
    return [
        'expert'   => $expert,
        'first'    => firstName($expert['full_name']),
        'services' => $service ? [$service] : $services,   // what can be asked for
        'title'    => $service ? "{$service['title']} by {$expert['full_name']}"
            : implode(', ', [$expert['full_name'], ...array_map(fn(string $craft): string => str_replace('&', 'and', mb_strtolower($craft)), $crafts)]),
        'back'     => match (true) {
            $from > 0                                                                    => ['Back to service', "pages/service-details.php?id=$from"],
            str_ends_with((string) parse_url($came, PHP_URL_PATH), 'pages/experts.php')  => ['Back to experts', expertsUrl(choicesAt($came))],
            default                                                                      => ['Back to ' . firstName($expert['full_name']), profileUrl($expertId, profileAt($came)[1])],
        },
        'address'  => $service ? ['service' => $from] : array_filter(['expert_id' => $expertId, 'from' => $from]),
        'where'    => ($service ? 'rq.service_id' : 's.expert_id') . ' = ? AND ' . PUBLIC_REVIEWS,
        'values'   => [$service ? $from : $expertId],
    ];
}

// What can't be is left out
function reviewChoices(array $query): array
{
    $text = fn(string $name): string => is_string($query[$name] ?? null) ? $query[$name] : '';
    return [
        'show'  => $text('show') === 'photos' ? 'photos' : '',
        'stars' => preg_match('/^[1-5]$/', $text('stars')) ? (int) $text('stars') : 0,
        'sort'  => isset(REVIEW_ORDERS[$text('sort')]) ? $text('sort') : 'newest',
        'page'  => max(1, min(999, (int) $text('page'))),
    ];
}

// The address with some changes. What is as usual isn't part of it.
function reviewsUrl(array $scope, array $choices, array $changes = []): string
{
    $asked = array_filter(array_merge($choices, ['page' => 1], $changes), fn(mixed $one): bool => !in_array($one, ['', 0, 1, 'newest'], true));
    if (($changes['stars'] ?? $choices['stars']) === 1) {
        $asked['stars'] = 1;
    }
    return 'pages/expert-review.php?' . http_build_query($scope['address'] + $asked);
}

// ---------------------------------------------------------------------
// The reviews
// ---------------------------------------------------------------------
// The number and the rating of every public review, the latest first
function ratingsWith(mysqli $conn, array $scope): array
{
    return allRows($conn, 'SELECT r.review_id, r.rating ' . REVIEWS_FROM . " WHERE {$scope['where']} ORDER BY r.review_date DESC, r.review_id DESC", $scope['values']);
}

// These reviews in this order, as everybody sees them, with what somebody can do: "mine" is their
// own, which they can edit ("about" is for the editor, and has the photos that an admin has hidden,
// too), and others they can report. Experts do that, and reply, on a page of their own
// (includes/own-reviews.php).
function reviewsToShow(mysqli $conn, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $role    = currentRole();
    $userId  = (int) ($_SESSION['user_id'] ?? 0);
    $found   = array_column(reviewsWith($conn, 'r.review_id IN (' . marksFor($ids) . ')', $ids), null, 'review_id');
    $isMine  = fn(array $review): bool => $role === 'customer' && $review['customer_id'] === $userId;
    $own     = array_column(array_filter($found, $isMine), 'request_id');
    $repairs = $own ? array_column(requestsWith($conn, 'rq.request_id IN (' . marksFor($own) . ')', $own), null, 'request_id') : [];
    $reports = $userId ? reportedBy($conn, $role, $userId, $ids) : [];

    return array_map(fn(array $review): array => withoutHidden($review) + [
        'mine'     => $isMine($review),
        'about'    => isset($repairs[$review['request_id']]) ? aboutRepair($repairs[$review['request_id']], $review) : null,
        'reports'  => $userId > 0 && !$isMine($review) && !($role === 'expert' && $review['expert_id'] === $userId),
        'reported' => in_array($review['review_id'], $reports, true),
    ], array_values(array_filter(array_map(fn(int $id): ?array => $found[$id] ?? null, $ids))));
}

// Everything that the page shows for an address. The rating and the numbers of the tabs are
// always those of all reviews. $wanted is a review that has to be among them (a link leads to
// it). $after is the last one that a page has already: then only the next ones are there.
function reviewResults(mysqli $conn, array $scope, array $choices, int $wanted = 0, int $after = 0): array
{
    $all    = ratingsWith($conn, $scope);
    $photos = [];
    foreach (allRows($conn, 'SELECT r.review_id, m.media_path AS path ' . REVIEWS_FROM . " INNER JOIN review_media m ON m.review_id = r.review_id
        WHERE {$scope['where']} AND m.media_type = 'image' AND " . isNotHidden(REVIEW_PHOTO) . '
        UNION ALL SELECT r.review_id, r.before_photo ' . REVIEWS_FROM . " WHERE {$scope['where']} AND r.before_photo IS NOT NULL
            AND EXISTS (SELECT 1 FROM review_media m WHERE m.review_id = r.review_id) AND " . isNotHidden(BEFORE_PHOTO),
        [...$scope['values'], ...$scope['values']]) as $one) {
        if (isReviewFile($one['path'])) {
            $photos[$one['review_id']] = true;
        }
    }

    $found = array_filter($all, fn(array $one): bool => ($choices['show'] === '' || isset($photos[$one['review_id']]))
        && in_array($choices['stars'], [0, $one['rating']], true));
    if ($choices['sort'] !== 'newest') {
        // Those with the same rating stay in their order
        usort($found, fn(array $a, array $b): int => $choices['sort'] === 'highest' ? $b['rating'] <=> $a['rating'] : $a['rating'] <=> $b['rating']);
    }
    $ids   = array_column($found, 'review_id');
    $at    = array_search($after, $ids, true);   // it can have been deleted since
    $start = match (true) {
        $after === 0  => 0,
        $at === false => max(0, ($choices['page'] - 1) * REVIEWS_AT_ONCE - 1),
        default       => $at + 1,
    };
    $end = $after ? $start + REVIEWS_AT_ONCE
        : REVIEWS_AT_ONCE * max($choices['page'], intdiv((int) array_search($wanted, $ids, true), REVIEWS_AT_ONCE) + 1);
    $choices['page'] = (int) ceil(max(1, min($end, count($ids))) / REVIEWS_AT_ONCE);
    return [
        'scope'      => $scope,
        'choices'    => $choices,
        'rating'     => ratingSummary($all),
        'withPhotos' => count($photos),
        'found'      => count($ids),
        'reviews'    => reviewsToShow($conn, array_slice($ids, $start, $end - $start)),
        'hasMore'    => count($ids) > $end,
    ];
}

// One of the parts of the page (includes/review-summary.php, -results.php and -list.php)
function reviewPart(string $name, array $results): string
{
    extract($results);
    ob_start();
    include __DIR__ . "/review-$name.php";
    return ob_get_clean();
}
