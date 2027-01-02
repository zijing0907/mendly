<?php
// Find experts: who somebody is looking for, read from the address, and the experts for it.
// The page (pages/experts.php) shows them, and api/experts.php sends them again when something
// changes. Customers can save an expert (actions/favorite-expert.php).
require_once __DIR__ . '/search.php';         // CRAFTS, searchTerms(), craftsFor(), the photos
require_once __DIR__ . '/reviews.php';        // REVIEWS_FROM, PUBLIC_REVIEWS
require_once __DIR__ . '/requests.php';       // malaysianTime()
require_once __DIR__ . '/town-centres.php';   // placeCalled(), knownPlaces(), kilometres()
require_once __DIR__ . '/favorites.php';      // what a customer has saved

// Bags and other leather goods are one craft, so only the words of a service "s" can tell them
// apart. A leather bag is both.
const SERVICE_WORDS = "CONCAT_WS(' ', s.title, s.description)";
const ABOUT_BAGS    = SERVICE_WORDS . " REGEXP 'bag|purse|pouch|clutch|tote|briefcase|luggage'";

// The categories to choose from, always in this order, and the services of each. The numbers
// are the crafts of search.php.
const EXPERT_CATEGORIES = [
    'bags'    => ['Bags',    's.category_id = 7 AND ' . ABOUT_BAGS],
    'leather' => ['Leather', 's.category_id = 7 AND (' . SERVICE_WORDS . " REGEXP 'leather' OR NOT (" . ABOUT_BAGS . '))'],
    'clothes' => ['Clothes', 's.category_id IN (1, 2, 3)'],
    'shoes'   => ['Shoes',   's.category_id = 8'],
    'toys'    => ['Toys',    's.category_id = 4'],
    'books'   => ['Books',   's.category_id IN (5, 6)'],
];

const NUMBER_WORDS = [1 => 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];

// ---------------------------------------------------------------------
// The address
// ---------------------------------------------------------------------
// What an address asks for: search, category, near and sort. Whatever can't be is left out: a
// category or a place that doesn't exist, an order nobody offers. $home is where a logged-in
// visitor lives. Besides, there are
//   place:  where "nearest" counts from, or '' if we don't know. It is never guessed.
//   order:  nearest, rating, or newest as long as there is no place
function expertChoices(array $query, string $home = ''): array
{
    $text = function (string $name) use ($query): string {
        $value = $query[$name] ?? '';
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trimmed($value) : '';
    };
    $category = $text('category') === 'textiles' ? 'clothes' : $text('category');   // from an earlier address
    $near     = placeCalled($text('near'));
    $place    = $near ?: $home;
    $sort     = in_array($text('sort'), ['rating', 'newest'], true) ? $text('sort') : '';

    return [
        'search'   => mb_substr($text('search'), 0, 100),
        'category' => isset(EXPERT_CATEGORIES[$category]) ? $category : '',
        'near'     => $near === $home ? '' : $near,
        'sort'     => $sort,
        'place'    => $place,
        'order'    => $sort ?: ($place === '' ? 'newest' : 'nearest'),
    ];
}

// The address of a list, with some changes. What is as usual isn't part of it.
function expertsUrl(array $choices, array $changes = []): string
{
    $asked = array_intersect_key(array_merge($choices, $changes), ['search' => 1, 'category' => 1, 'near' => 1, 'sort' => 1]);
    $query = http_build_query(array_filter($asked, fn(string $one): bool => $one !== ''));
    return 'pages/experts.php' . ($query !== '' ? '?' . $query : '');
}

// What the address of a list asks for, for a way back to it. Any other address is the whole
// list, so the way back never leads to another site.
function choicesAt(string $address): array
{
    $parts = parse_url($address) ?: [];
    parse_str(str_ends_with($parts['path'] ?? '', 'pages/experts.php') ? $parts['query'] ?? '' : '', $query);
    return expertChoices($query);
}

// The address of the profile of an expert (pages/expert-profile.php). $from is the service that
// somebody comes from, where its way back leads then.
function profileUrl(int $expertId, int $from = 0): string
{
    return 'pages/expert-profile.php?' . http_build_query(array_filter(['id' => $expertId, 'from' => $from]));
}

// The same the other way round: the number of the expert and that of the service, or twice 0
// for any other address
function profileAt(string $address): array
{
    $parts = parse_url($address) ?: [];
    parse_str(str_ends_with($parts['path'] ?? '', 'pages/expert-profile.php') ? $parts['query'] ?? '' : '', $query);
    $number = fn(string $name): int => is_numeric($query[$name] ?? null) ? max(0, (int) $query[$name]) : 0;
    return [$number('id'), $number('from')];
}

// Where a logged-in visitor lives, or '' for everybody else. An old account can have a place
// that isn't in our list.
function homePlace(mysqli $conn): string
{
    $role = currentRole();
    if ($role === 'guest') {
        return '';
    }
    $account = allRows($conn, "SELECT city, state FROM {$role}s WHERE {$role}_id = ?", [$_SESSION['user_id']])[0] ?? null;
    return $account ? placeCalled(placeName($account)) ?: placeCalled((string) $account['state']) : '';
}

// ---------------------------------------------------------------------
// The experts
// ---------------------------------------------------------------------
// Which services "s" fit: active ones of the chosen category, and for a search those where each
// of its words begins a word of the service, of its craft "c" or of its expert "u". A search
// can also be about the craft itself ("zip", "resole"). The last word may not be finished yet.
// Returns the SQL and the values for its question marks.
function fittingServices(array $choices): array
{
    $sql    = "s.status = 'active'";
    $values = [];
    if ($choices['category'] !== '') {
        $sql .= ' AND ' . EXPERT_CATEGORIES[$choices['category']][1];
    }
    if ($choices['search'] !== '') {
        $words  = "CONCAT_WS(' ', u.full_name, u.business_name, s.title, c.category_name) REGEXP ?";
        $values = array_map(fn(string $term): string => '\b' . $term, searchTerms($choices['search']));   // letters and digits only
        $found  = [$values ? implode(' AND ', array_fill(0, count($values), $words)) : 'FALSE'];
        if ($crafts = craftsFor($choices['search'], true)) {
            $found[] = 's.category_id IN (' . implode(', ', $crafts) . ')';
        }
        $sql .= ' AND ((' . implode(') OR (', $found) . '))';
    }
    return [$sql, $values];
}

// The condition for the experts "u": approved, and with a service that fits
function fittingExperts(array $choices): array
{
    [$sql, $values] = fittingServices($choices);
    return ["u.approval_status = 'approved' AND EXISTS (SELECT 1 FROM services s
        INNER JOIN categories c ON c.category_id = s.category_id WHERE s.expert_id = u.expert_id AND $sql)", $values];
}

function countExperts(mysqli $conn, array $choices): int
{
    [$sql, $values] = fittingExperts($choices);
    return (int) allRows($conn, "SELECT COUNT(*) AS number FROM experts u WHERE $sql", $values)[0]['number'];
}

// Everything that includes/expert-results.php shows for an address
function expertResults(mysqli $conn, array $query): array
{
    $choices = expertChoices($query, homePlace($conn));
    $experts = inOrder(findExperts($conn, $choices), $choices);
    return [
        'choices' => $choices,
        'experts' => $experts,
        // For the same search in every category, and if there are none: how many there are at all
        'all'     => $choices['category'] === '' ? count($experts) : countExperts($conn, ['category' => ''] + $choices),
        'others'  => $experts ? 0 : countExperts($conn, expertChoices([])),
    ];
}

// What the script of the page has to know about them: the address of this list, how many they
// are, here and in every category, the order in words, and where "nearest" counts from. "back"
// is the address for after a login. The newest stay first then, although we know the place.
function expertsState(array $results): array
{
    ['choices' => $choices, 'experts' => $experts, 'all' => $all] = $results;
    return [
        'url'   => expertsUrl($choices),
        'back'  => expertsUrl($choices, $choices['order'] === 'newest' ? ['sort' => 'newest'] : []),
        'count' => count($experts),
        'all'   => $all,
        'order' => orderName($choices),
        'place' => $choices['place'],
    ];
}

// The experts for the choices, the newest first. Each has their rating, a "service" that fits,
// a "photo", and whether the customer who is logged in has saved them.
function findExperts(mysqli $conn, array $choices): array
{
    [$sql, $values] = fittingExperts($choices);
    $experts = allRows($conn, "SELECT u.expert_id, u.full_name, u.state, u.city, u.repairing_since, u.experience, u.years_experience, u.verified,
            LENGTH(u.photo_path) > 0 AND u.photo_path_mime <> '' AS has_photo, rated.stars, COALESCE(rated.reviews, 0) AS reviews
        FROM experts u
        LEFT JOIN (SELECT s.expert_id, AVG(r.rating) AS stars, COUNT(*) AS reviews " . REVIEWS_FROM . '
            WHERE ' . PUBLIC_REVIEWS . " GROUP BY s.expert_id) rated ON rated.expert_id = u.expert_id
        WHERE $sql
        ORDER BY u.expert_id DESC", $values);
    if (!$experts) {
        return [];
    }

    // All their services, with the photos of each
    [$fits, $values] = fittingServices($choices);
    $ids      = array_column($experts, 'expert_id');
    $services = [];
    foreach (allRows($conn, "SELECT s.expert_id, s.service_id, s.category_id, s.title, c.image_path AS craft_photo, i.image_path, $fits AS fits
        FROM services s
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN service_images i ON i.service_id = s.service_id
        WHERE s.status = 'active' AND s.expert_id IN (" . marksFor($ids) . ')
        ORDER BY fits DESC, s.service_id, i.display_order, i.image_id', [...$values, ...$ids]) as $row) {
        $services[$row['expert_id']][$row['service_id']] ??= $row + ['photos' => []];
        $services[$row['expert_id']][$row['service_id']]['photos'][] = (string) $row['image_path'];
    }

    // The one on the card has most of the searched words in its name. Otherwise it is the first.
    $terms = searchTerms($choices['search']);
    $named = fn(array $service): int => count(array_filter($terms, fn(string $term): bool => startsOne($term, searchWords($service['title']))));
    foreach ($services as &$theirs) {
        usort($theirs, fn(array $a, array $b): int => [$b['fits'], $named($b)] <=> [$a['fits'], $named($a)]);
    }
    unset($theirs);

    $saved  = savedExperts($conn);
    $photos = [];
    foreach (array_reverse($experts) as $expert) {   // the earliest first, so that a new one doesn't change their photos
        $photos[$expert['expert_id']] = expertPhoto($expert, $services[$expert['expert_id']], array_count_values($photos));
    }
    return array_map(fn(array $expert): array => $expert + [
        'service' => $services[$expert['expert_id']][0]['title'],
        'photo'   => $photos[$expert['expert_id']],
        'saved'   => in_array($expert['expert_id'], $saved, true),
    ], $experts);
}

// The photo on a card: one that the expert has uploaded, of this service or of another, or of
// their business. Without any it is one of ours for the craft, and not one that somebody else
// has already ($used) as long as there are others.
function expertPhoto(array $expert, array $services, array $used): string
{
    foreach (array_merge(...array_column($services, 'photos')) as $photo) {
        if (!str_starts_with($photo, 'assets/') && $photo !== '' && is_file(__DIR__ . '/../' . $photo)) {
            return $photo;
        }
    }
    if ($expert['has_photo']) {
        return 'api/expert-photo.php?id=' . $expert['expert_id'];
    }

    ['title' => $title, 'craft_photo' => $ours, 'category_id' => $craft] = $services[0];
    $choice = [
        featuredPhoto(fittingPhoto($ours, $title)),
        ...(isset(CRAFTS[$craft]) ? ['assets/images/home/' . CRAFTS[$craft]['photo'] . '.webp'] : []),
        featuredPhoto($ours),
    ];
    usort($choice, fn(string $a, string $b): int => ($used[$a] ?? 0) <=> ($used[$b] ?? 0));
    return $choice[0];
}

// The nearest first, to about a kilometre. From equally far away, and for "Highest rated", the
// best average comes first, then the one with more reviews, and last those without any.
function inOrder(array $experts, array $choices): array
{
    $here = knownPlaces()[$choices['place']] ?? null;
    foreach ($experts as &$expert) {
        $there  = townCentre((string) $expert['state'], (string) $expert['city']);
        $rating = [-round((float) $expert['stars'], 1), -$expert['reviews']];
        $expert['rank'] = match ($choices['order']) {
            'nearest' => [$here && $there ? round(kilometres($here, $there)) : INF, ...$rating],
            'rating'  => $rating,
            'newest'  => [],
        };
    }
    unset($expert);
    usort($experts, fn(array $a, array $b): int => $a['rank'] <=> $b['rank']);
    return $experts;
}

// ---------------------------------------------------------------------
// Words
// ---------------------------------------------------------------------
function orderName(array $choices): string
{
    return match ($choices['order']) {
        'nearest' => 'Nearest to ' . strtok($choices['place'], ','),
        'rating'  => 'Highest rated',
        'newest'  => 'Sort by distance or rating',
    };
}

// "8 years", "5–10 years", or '' if it isn't known. It is counted from the year they began. Nobody
// has asked older accounts for that, so there it is what they have said about it once.
function yearsOfWork(array $expert): string
{
    $since = $expert['repairing_since'];
    $years = $since === null ? (int) $expert['years_experience'] : (int) malaysianTime()->format('Y') - $since;
    return match (true) {
        $years > 0       => $years . ($years === 1 ? ' year' : ' years'),
        $since !== null  => EXPERIENCE_LABELS['0-1'],
        default          => str_replace(' – ', '–', EXPERIENCE_LABELS[$expert['experience'] ?? ''] ?? ''),
    };
}

// What to say when nobody was found: the title, and a line of text
function nobodyFound(array $choices, int $number): array
{
    ['search' => $search, 'category' => $category] = $choices;
    $where = $category !== '' ? ' in ' . EXPERT_CATEGORIES[$category][0] : '';
    return [
        $search !== '' ? "No experts found for ‘{$search}’$where" : "No experts$where yet",
        match ($number) {
            0       => 'Ask Mendly if someone can help, or look in again soon.',
            1       => 'Ask Mendly if someone can help, or meet the expert we have.',
            default => 'Ask Mendly if someone can help, or look through all ' . (NUMBER_WORDS[$number] ?? number_format($number)) . ' experts.',
        },
    ];
}

// ---------------------------------------------------------------------
// Saving an expert
// ---------------------------------------------------------------------
// The numbers of the experts that the customer who is logged in has saved
function savedExperts(mysqli $conn): array
{
    return currentRole() === 'customer'
        ? array_column(allRows($conn, 'SELECT expert_id FROM expert_favorites WHERE customer_id = ?', [$_SESSION['user_id']]), 'expert_id')
        : [];
}

// A customer saves an expert or takes them out again. The same twice changes nothing. With $isUndo
// they are back in their old place on Saved (favorites.php).
function saveExpert(mysqli $conn, int $customerId, int $expertId, bool $isSaved = true, bool $isUndo = false): void
{
    if (!$isSaved) {
        unsave($conn, $customerId, 'expert', $expertId);
        return;
    }
    if ($isUndo && saveAgain($conn, $customerId, 'expert', $expertId)) {
        return;
    }
    if (!allRows($conn, "SELECT expert_id FROM experts WHERE expert_id = ? AND approval_status = 'approved'", [$expertId])) {
        throw new Refusal('This expert isn’t on Mendly any more.', 404);
    }
    runSql($conn, 'INSERT IGNORE INTO expert_favorites (customer_id, expert_id) VALUES (?, ?)', [$customerId, $expertId]);
}

// The same on the way back to the list or the profile: after a login, or without scripts. That
// page says once that somebody is saved, or what went wrong. Experts can't save anybody.
function saveAndReturn(mysqli $conn, int $expertId, bool $isSaved = true): void
{
    if (currentRole() !== 'customer') {
        return;
    }
    $mistake = '';
    try {
        saveExpert($conn, (int) $_SESSION['user_id'], $expertId, $isSaved);
    } catch (Refusal $refusal) {
        $mistake = $refusal->getMessage();
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        $mistake = 'We couldn’t save this. Please try again.';
    }
    if ($isSaved || $mistake) {
        $_SESSION['saved_expert'] = ['id' => $expertId, 'mistake' => $mistake];
    }
}
