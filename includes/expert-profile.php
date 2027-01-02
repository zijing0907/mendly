<?php
// The public profile of an expert (pages/expert-profile.php): who they are, what they offer and
// have repaired, and what customers say. All of it is worked out from the database each time,
// and what isn't known is left out. The dialog "Choose a service" and the conversation that
// "Message" opens are here too.
require_once __DIR__ . '/public-reviews.php';   // reviews, prices, the addresses of Find experts
require_once __DIR__ . '/requests.php';         // servicePhoto()

const REVIEWS_ON_PROFILE  = 3;
const SERVICES_ON_PROFILE = 4;
const REPAIRS_ON_PROFILE  = 8;

// How many conversations it takes to say how soon somebody usually replies
const ENOUGH_REPLIES = 5;

// Everything that the page shows, or null if there is no such expert. Everybody sees those that
// an admin has approved, and an expert always sees their own. Each part is one query for all
// services, all repairs or all reviews.
function expertProfile(mysqli $conn, int $expertId): ?array
{
    $isPhoto = "IN ('image/jpeg', 'image/png', 'image/webp')";   // as in api/expert-photo.php
    $expert  = allRows($conn, "SELECT u.expert_id, u.full_name, u.business_name, u.city, u.state, u.description, u.repairing_since, u.experience, u.years_experience,
            u.verified, u.accepting_requests, u.approval_status,
            LENGTH(u.photo_path) > 0 AND u.photo_path_mime $isPhoto AS has_photo, LENGTH(u.avatar) > 0 AND u.avatar_mime $isPhoto AS has_portrait,
            (SELECT COUNT(*) FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
                WHERE s.expert_id = u.expert_id AND rq.status = 'Completed') AS repairs
        FROM experts u WHERE u.expert_id = ? AND (u.approval_status = 'approved' OR u.expert_id = ?)",
        [$expertId, currentRole() === 'expert' ? $_SESSION['user_id'] : 0])[0] ?? null;
    if (!$expert) {
        return null;
    }

    $services = servicesOf($conn, $expertId);
    $ratings  = ratingsWith($conn, ['where' => 's.expert_id = ? AND ' . PUBLIC_REVIEWS, 'values' => [$expertId]]);
    $latest   = array_slice(array_column($ratings, 'review_id'), 0, REVIEWS_ON_PROFILE);
    $repairs  = repairsWithPhotos($conn, $expertId);
    $reviews  = array_column(reviewsToShow($conn, array_values(array_unique([...$latest, ...array_keys($repairs)]))), null, 'review_id');
    $isOpen   = $expert['accepting_requests'] && $services;

    return [
        'expert'   => $expert,
        'first'    => firstName($expert['full_name']),
        'craft'    => craftsInWords($services),
        'photo'    => photoOfExpert($expert, $services),
        'services' => $services,
        'rating'   => ratingSummary($ratings),
        'reviews'  => array_values(array_intersect_key($reviews, array_flip($latest))),
        'work'     => recentWork($repairs, $reviews),
        'replies'  => replyTime($conn, $expertId),
        'isOpen'   => $isOpen,
        'similar'  => $isOpen ? '' : similarExperts($conn, $expertId, $services),
    ];
}

// ---------------------------------------------------------------------
// The expert
// ---------------------------------------------------------------------
// Their large photo: one that they have uploaded, of their business, of themselves or of a
// service, or else ours for the craft. Null without a service.
function photoOfExpert(array $expert, array $services): ?string
{
    $address = 'api/expert-photo.php?id=' . $expert['expert_id'];
    $photos  = array_column($services, 'photo');
    $own     = array_filter($photos, fn(string $photo): bool => !str_starts_with($photo, 'assets/'));
    return match (true) {
        (bool) $expert['has_photo']    => $address,
        (bool) $expert['has_portrait'] => "$address&of=portrait",
        default                        => current($own) ?: $photos[0] ?? null,
    };
}

// What they repair, from the categories of their services: "Plushie and doll repair". Those
// with the most services come first, three ($most) at most.
function craftsInWords(array $services, int $most = 3): string
{
    $crafts = array_count_values(array_map(fn(array $service): string => str_replace('&', 'and', mb_strtolower($service['category_name'])), $services));
    arsort($crafts);
    return ucfirst(implode(', ', array_slice(array_keys($crafts), 0, $most)));
}

// How soon they usually reply, in words, or '' as long as that can't be said. For each
// conversation of the past year it counts how long the first message of the customer has waited
// for something that the expert wrote. A quote or a step of a repair isn't that: where one of
// those came first, the conversation says nothing. One that nobody has answered for a day counts
// as too long. Three out of four have to fit.
function replyTime(mysqli $conn, int $expertId): string
{
    $waits = [];
    foreach (allRows($conn, "SELECT a.message_type, TIMESTAMPDIFF(MINUTE, q.sent_at, COALESCE(a.sent_at, CURRENT_TIMESTAMP)) AS minutes
        FROM (
            SELECT m.conversation_id, MIN(m.message_id) AS first_id
            FROM conversations c INNER JOIN messages m ON m.conversation_id = c.conversation_id AND m.sender_type = 'customer'
            WHERE c.expert_id = ? AND c.created_at > CURRENT_TIMESTAMP - INTERVAL 1 YEAR
            GROUP BY m.conversation_id
        ) asked
        INNER JOIN messages q ON q.message_id = asked.first_id
        LEFT JOIN messages a ON a.message_id = (
            SELECT MIN(m.message_id) FROM messages m
            WHERE m.conversation_id = asked.conversation_id AND m.sender_type = 'expert' AND m.message_id > asked.first_id
        )", [$expertId]) as ['message_type' => $type, 'minutes' => $minutes]) {
        if ($type === 'text') {
            $waits[] = max(0, $minutes);
        } elseif ($type === null && $minutes > 1440) {
            $waits[] = INF;
        }
    }
    if (count(array_filter($waits, 'is_finite')) < ENOUGH_REPLIES) {
        return '';
    }

    sort($waits);
    $usual = $waits[(int) ceil(count($waits) * 0.75) - 1];
    return match (true) {
        $usual <= 60       => 'Usually replies within an hour',
        $usual <= 23 * 60  => 'Usually replies within ' . ceil($usual / 60) . ' hours',
        $usual <= 24 * 60  => 'Usually replies within a day',
        $usual <= 7 * 1440 => 'Usually replies within ' . ceil($usual / 1440) . ' days',
        default            => '',
    };
}

// Find experts with one of their categories, first the one that most of their services fit, in
// which somebody else takes requests. Without any it is the whole list.
function similarExperts(mysqli $conn, int $expertId, array $services): string
{
    $fits = allRows($conn, 'SELECT ' . implode(', ', array_map(fn(string $category): string => 'SUM(' . EXPERT_CATEGORIES[$category][1] . ") AS $category", array_keys(EXPERT_CATEGORIES)))
        . ' FROM services s WHERE s.expert_id = ?' . ($services ? " AND s.status = 'active'" : ''), [$expertId])[0];
    arsort($fits);
    foreach (array_keys(array_filter($fits)) as $category) {
        $choices        = expertChoices(['category' => $category]);
        [$sql, $values] = fittingExperts($choices);
        if (allRows($conn, "SELECT u.expert_id FROM experts u WHERE $sql AND u.expert_id <> ? AND u.accepting_requests LIMIT 1", [...$values, $expertId])) {
            return expertsUrl($choices);
        }
    }
    return expertsUrl(expertChoices([]));
}

// ---------------------------------------------------------------------
// Their services
// ---------------------------------------------------------------------
// Those that customers can request, each with its "photos", the "photo" that shows it, and its
// "terms": "From RM 45 · 3–5 days"
function servicesOf(mysqli $conn, int $expertId): array
{
    return servicesOfEach($conn, [$expertId])[$expertId] ?? [];
}

// The same for several experts with one query: the number of each => their services
function servicesOfEach(mysqli $conn, array $expertIds): array
{
    if (!$expertIds) {
        return [];
    }
    $services = [];
    foreach (allRows($conn, "SELECT s.expert_id, s.service_id, s.category_id, s.title, s.starting_price, s.estimated_duration,
            c.category_name, c.image_path AS craft_photo, i.image_path
        FROM services s
        INNER JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN service_images i ON i.service_id = s.service_id
        WHERE s.expert_id IN (" . marksFor($expertIds) . ") AND s.status = 'active'
        ORDER BY s.service_id, i.display_order, i.image_id", $expertIds) as $row) {
        $services[$row['service_id']] ??= $row + ['photos' => []];
        $services[$row['service_id']]['photos'][] = (string) $row['image_path'];
    }

    $each = [];
    foreach ($services as $service) {
        $each[$service['expert_id']][] = $service + [
            'photo' => servicePhoto($service['photos'][0], $service['craft_photo'], $service['title']),
            'terms' => implode(' · ', array_filter([
                $service['starting_price'] > 0 ? 'From ' . ringgit((float) $service['starting_price']) : 'Price on request',
                durationText($service['estimated_duration']),
            ])),
        ];
    }
    return $each;
}

// ---------------------------------------------------------------------
// What they have repaired
// ---------------------------------------------------------------------
// Finished repairs with photos from before and after, the latest first: the number of the review
// => how many days it took, or 0 if that isn't known. The customer has put the one into their
// review and agreed to show the other beside it. Once they take that back, delete the review, or
// an admin hides it or one of the two photos, it isn't here any more. No other photo of a request ever is.
function repairsWithPhotos(mysqli $conn, int $expertId): array
{
    $days = [];
    foreach (allRows($conn, 'SELECT r.review_id, UNIX_TIMESTAMP(rq.started_at) AS started, UNIX_TIMESTAMP(COALESCE(rq.ready_at, rq.completed_at)) AS finished
        ' . REVIEWS_FROM . ' WHERE s.expert_id = ? AND ' . PUBLIC_REVIEWS . " AND rq.status = 'Completed' AND r.before_photo IS NOT NULL
            AND " . isNotHidden(BEFORE_PHOTO) . "
            AND EXISTS (SELECT 1 FROM review_media m WHERE m.review_id = r.review_id AND m.media_type = 'image' AND " . isNotHidden(REVIEW_PHOTO) . ")
        ORDER BY r.review_date DESC, r.review_id DESC LIMIT " . REPAIRS_ON_PROFILE, [$expertId]) as $one) {
        $isKnown = $one['started'] && $one['finished'] >= $one['started'];
        $days[$one['review_id']] = $isKnown ? max(1, (int) round(($one['finished'] - $one['started']) / 86400)) : 0;
    }
    return $days;
}

// The same as the page shows them: the files "before" and "after" (one or more), what it was,
// and the line below the photos. $reviews come from reviewsToShow(), by their number. A photo
// whose file is gone isn't there, and without one of each there is nothing to compare.
function recentWork(array $repairs, array $reviews): array
{
    $work = [];
    foreach (array_intersect_key($repairs, $reviews) as $number => $days) {
        $review = $reviews[$number];
        $after  = array_column(array_filter($review['media'], fn(array $one): bool => !$one['video']), 'file');
        if ($review['before'] === null || !$after) {
            continue;
        }
        $isSaid = mb_stripos($review['title'], $review['item']) !== false;   // "Doll" in "Vintage Doll Repair"
        $time   = $days ? $days . ($days === 1 ? ' day' : ' days') : '';
        $work[] = [
            'before' => $review['before'],
            'after'  => $after,
            'item'   => $review[$isSaid ? 'title' : 'item'],
            'about'  => implode(' · ', array_filter([$isSaid ? '' : $review['title'], $time])),
        ];
    }
    return $work;
}

// ---------------------------------------------------------------------
// "Message"
// ---------------------------------------------------------------------
// Where it leads a customer: on to the question that they have asked this expert already, or to
// one about the only service. Their repairs have conversations of their own. Those come first
// when the expert takes no new requests, because that is what there is to talk about.
// Returns the address, or '' if they have to say which service it is about ("Choose a service"),
// or null if there is nothing to write about. Nothing starts before the first message is sent.
function conversationWith(mysqli $conn, int $customerId, array $profile): ?string
{
    ['expert' => ['expert_id' => $expertId], 'services' => $services, 'isOpen' => $isOpen] = $profile;
    if (!$isOpen && $repair = allRows($conn, "SELECT rq.request_id FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
            WHERE rq.customer_id = ? AND s.expert_id = ?
            ORDER BY rq.status IN ('Completed', 'Cancelled'), rq.request_date DESC, rq.request_id DESC LIMIT 1", [$customerId, $expertId])) {
        return 'pages/messages.php?request=' . $repair[0]['request_id'];
    }
    $asked = allRows($conn, 'SELECT service_id FROM conversations WHERE customer_id = ? AND expert_id = ? AND service_id IS NOT NULL
        ORDER BY last_message_at DESC, conversation_id DESC LIMIT 1', [$customerId, $expertId])[0]['service_id'] ?? null;
    return match (true) {
        $asked !== null        => "pages/messages.php?service=$asked",
        count($services) === 1 => "pages/messages.php?service={$services[0]['service_id']}",
        default                => $services ? '' : null,
    };
}

// The same after a login (pageAfterLogin in auth.php). If a service has to be chosen first, the
// profile asks for it, once.
function messageAfterLogin(mysqli $conn, int $expertId): string
{
    try {
        $profile = expertProfile($conn, $expertId);
        $address = $profile ? conversationWith($conn, (int) $_SESSION['user_id'], $profile) : null;
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        $address = null;
    }
    if ($address === '') {
        $_SESSION['ask_expert'] = $expertId;
    }
    return $address ?: profileUrl($expertId);
}
