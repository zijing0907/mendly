<?php
// The two lists of Saved (pages/wishlist.php): the services and the experts that a customer has
// saved, the latest first. Both give the same kind of row:
//   id, saved   its number, and when it was saved. Together they say where it belongs in the list.
//   name        what the messages about it call it
//   title       with the link, which is '' if customers can't open it any more
//   photo       or null if there is none. isDimmed: it isn't offered any more.
//   line        below the title
//   notice      why it can't be requested, or '', and then
//   terms       [the price or the place, how long it takes or how many years]
//   stars, reviews   null if there is nothing to say about that
//   button      [words, address]
require_once __DIR__ . '/expert-profile.php';   // the services of an expert, ratings, the photos

const NOT_THERE = 'Not available on Mendly right now.';   // an admin has taken the expert off it

// How many of each, for the tabs
function savedCounts(mysqli $conn, int $customerId): array
{
    return allRows($conn, 'SELECT (SELECT COUNT(*) FROM favorites WHERE customer_id = ?) AS services,
        (SELECT COUNT(*) FROM expert_favorites WHERE customer_id = ?) AS experts', [$customerId, $customerId])[0];
}

// A service stays here when its expert stops offering it or takes a break. If an admin has taken
// the expert off Mendly, only the craft is left of it: nothing that they have written or uploaded.
function servicesSavedBy(mysqli $conn, int $customerId): array
{
    $rows = allRows($conn, "SELECT s.service_id, s.expert_id, s.title, s.starting_price, s.estimated_duration, s.status,
            u.full_name, u.city, u.state, u.approval_status, u.accepting_requests,
            c.category_name, c.image_path AS craft_photo, rated.stars, COALESCE(rated.reviews, 0) AS reviews, UNIX_TIMESTAMP(f.created_at) AS saved,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS photo,
            EXISTS (SELECT 1 FROM services theirs WHERE theirs.expert_id = s.expert_id AND theirs.status = 'active') AS offers_others
        FROM favorites f
        INNER JOIN services s ON s.service_id = f.service_id
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN (SELECT s.service_id, AVG(r.rating) AS stars, COUNT(*) AS reviews " . REVIEWS_FROM . '
            WHERE ' . PUBLIC_REVIEWS . ' GROUP BY s.service_id) rated ON rated.service_id = s.service_id
        WHERE f.customer_id = ?
        ORDER BY f.created_at DESC, f.service_id DESC', [$customerId]);

    return array_map(function (array $row): array {
        ['service_id' => $id, 'expert_id' => $expertId, 'title' => $title] = $row;
        $same = ['id' => $id, 'saved' => $row['saved'], 'isDimmed' => false, 'notice' => '', 'terms' => []];
        if ($row['approval_status'] !== 'approved') {
            return ['name' => 'Service', 'title' => $row['category_name'], 'link' => '', 'line' => '', 'notice' => NOT_THERE,
                'photo'  => featuredPhoto(servicePhoto(null, $row['craft_photo'], '')), 'isDimmed' => true, 'stars' => null, 'reviews' => null,
                'button' => ['Browse services', 'pages/browse-services.php']] + $same;
        }

        $first = firstName($row['full_name']);
        $same += ['name' => $title, 'title' => $title, 'photo' => featuredPhoto(servicePhoto($row['photo'], $row['craft_photo'], $title)),
            'line' => implode(', ', array_filter([$row['full_name'], $row['city'] ?: $row['state']]))];
        if ($row['status'] !== 'active') {
            return ['link' => '', 'notice' => "$first no longer offers this.", 'isDimmed' => true, 'stars' => null, 'reviews' => null,
                'button' => $row['offers_others'] ? ["See what $first offers", profileUrl($expertId) . '#services'] : ["See {$first}’s profile", profileUrl($expertId)]] + $same;
        }
        $isOpen = (bool) $row['accepting_requests'];
        return [
            'link'    => "pages/service-details.php?id=$id",
            'notice'  => $isOpen ? '' : 'Not taking new requests',
            'terms'   => [$row['starting_price'] > 0 ? 'From ' . ringgit((float) $row['starting_price']) : 'Price on request', durationText($row['estimated_duration'])],
            'stars'   => $row['stars'],
            'reviews' => $row['reviews'],
            'button'  => $isOpen ? ['Request repair', "pages/submit-request.php?service=$id"] : ["Message $first", "pages/messages.php?service=$id"],
        ] + $same;
    }, $rows);
}

// The experts, each with the craft of most of their services. "Message" finds out where to go when
// somebody clicks it: the conversation that there is, or a question about a service (messageAfterLogin
// in expert-profile.php). Nothing is sent by that.
function expertsSavedBy(mysqli $conn, int $customerId): array
{
    $rows = allRows($conn, "SELECT u.expert_id, u.full_name, u.city, u.state, u.repairing_since, u.experience, u.years_experience, u.approval_status, u.accepting_requests,
            LENGTH(u.photo_path) > 0 AND u.photo_path_mime <> '' AS has_photo, rated.stars, COALESCE(rated.reviews, 0) AS reviews, UNIX_TIMESTAMP(f.created_at) AS saved,
            EXISTS (SELECT 1 FROM conversations c WHERE c.customer_id = f.customer_id AND c.expert_id = f.expert_id) AS has_talked
        FROM expert_favorites f
        INNER JOIN experts u ON u.expert_id = f.expert_id
        LEFT JOIN (SELECT s.expert_id, AVG(r.rating) AS stars, COUNT(*) AS reviews " . REVIEWS_FROM . '
            WHERE ' . PUBLIC_REVIEWS . ' GROUP BY s.expert_id) rated ON rated.expert_id = u.expert_id
        WHERE f.customer_id = ?
        ORDER BY f.created_at DESC, f.expert_id DESC', [$customerId]);
    $services = servicesOfEach($conn, array_column($rows, 'expert_id'));
    $photos   = [];

    return array_map(function (array $row) use ($services, &$photos): array {
        ['expert_id' => $id, 'full_name' => $name] = $row;
        $same = ['id' => $id, 'saved' => $row['saved'], 'isDimmed' => false, 'terms' => []];
        if ($row['approval_status'] !== 'approved') {
            return ['name' => 'Expert', 'title' => 'Expert', 'link' => '', 'photo' => null, 'isDimmed' => true, 'line' => '',
                'notice' => NOT_THERE, 'stars' => null, 'reviews' => null, 'button' => ['Find experts', 'pages/experts.php']] + $same;
        }

        $theirs = $services[$id] ?? [];
        $photo  = match (true) {
            (bool) $theirs           => expertPhoto($row, $theirs, array_count_values($photos)),   // as on Find experts
            (bool) $row['has_photo'] => "api/expert-photo.php?id=$id",
            default                  => null,
        };
        $photos[] = (string) $photo;
        $years    = yearsOfWork($row);
        return [
            'name'    => $name,
            'title'   => $name,
            'link'    => profileUrl($id),
            'photo'   => $photo,
            'line'    => craftsInWords($theirs, 1),
            'notice'  => $row['accepting_requests'] && $theirs ? '' : 'Not taking new requests',
            'terms'   => [(string) ($row['city'] ?: $row['state']), $years === '' ? '' : "$years of experience"],
            'stars'   => $row['stars'],
            'reviews' => $row['reviews'],
            'button'  => $theirs || $row['has_talked'] ? ['Message', "pages/login.php?expert=$id&then=message"] : ['See profile', profileUrl($id)],
        ] + $same;
    }, $rows);
}
