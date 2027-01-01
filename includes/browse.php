<?php
// Browse Services: what somebody is looking for, read from the address, and the services
// for it. The page (pages/browse-services.php) shows them, and api/browse-services.php
// sends them again when a filter changes.
require_once __DIR__ . '/search.php';      // CRAFTS, searchCondition(), searchScore()
require_once __DIR__ . '/locations.php';   // the states

const SERVICES_PER_PAGE = 12;

const SORT_ORDERS = [
    'relevance'  => 'Relevance',   // only for a search, and then it is the usual one
    'newest'     => 'Newest',
    'rating'     => 'Highest rated',
    'price_low'  => 'Price: low to high',
    'price_high' => 'Price: high to low',
];

// How many stars at least, and what the filter calls it. A service without reviews has
// no stars, so only "Any rating" finds it.
const MINIMUM_RATINGS = [
    5 => '5 only',
    4 => '4 & up',
    3 => '3 & up',
    2 => '2 & up',
    1 => '1 & up',
];

// Services with what the filters and the cards need: "s", their expert "u", their
// category "c" and their "rated". Each part adds one row at most, so no service comes twice.
const BROWSE_FROM = "FROM services s
    INNER JOIN experts u ON u.expert_id = s.expert_id
    INNER JOIN categories c ON c.category_id = s.category_id
    LEFT JOIN (
        SELECT rq.service_id, AVG(r.rating) AS average_rating, COUNT(r.review_id) AS total_reviews
        FROM repair_requests rq INNER JOIN reviews r ON r.request_id = rq.request_id AND r.hidden_at IS NULL
        GROUP BY rq.service_id
    ) rated ON rated.service_id = s.service_id";

// ---------------------------------------------------------------------
// The address
// ---------------------------------------------------------------------
// What an address asks for. Whatever can't be is left out: a category or a state that
// doesn't exist, a price that isn't a number, an order nobody offers.
function browseChoices(mysqli $conn, array $query): array
{
    $text = function (string $name) use ($query): string {
        $value = $query[$name] ?? '';
        return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
    };
    $price = fn(string $name): float => is_numeric($text($name)) ? round(max(0, min(99999999, (float) $text($name))), 2) : 0.0;

    $categories = array_map('intval', array_filter((array) ($query['category'] ?? []), 'is_scalar'));
    $states     = [...searchStates($conn), ...array_keys(STATES + FEDERAL_TERRITORIES)];
    $prices     = [$price('min_price'), $price('max_price')];
    if ($prices[1] > 0 && $prices[0] > $prices[1]) {
        $prices = array_reverse($prices);   // "from 100 to 50" can only mean "from 50 to 100"
    }

    $choices = [
        'search'    => mb_substr($text('search'), 0, 100),
        'category'  => array_values(array_intersect(array_keys(CRAFTS), $categories)),
        'location'  => current(array_filter($states, fn($state) => strcasecmp($state, $text('location')) === 0)) ?: '',
        'expert'    => max(0, (int) $text('expert')),
        'min_price' => $prices[0],
        'max_price' => $prices[1],
        'rating'    => max(0, min(5, (int) $text('rating'))),
        'sort'      => $text('sort'),
        'page'      => max(1, (int) $text('page')),
    ];
    if (!isset(sortOrders($choices)[$choices['sort']])) {
        $choices['sort'] = usualOrder($choices);
    }
    return $choices;
}

// The orders to choose from, the usual one first
function sortOrders(array $choices): array
{
    return array_slice(SORT_ORDERS, $choices['search'] !== '' ? 0 : 1);
}

function usualOrder(array $choices): string
{
    return array_key_first(sortOrders($choices));
}

// The address of a list. $changes are choices that differ from the present ones; without
// a page among them it starts at the first. What is as usual isn't part of an address.
function browseUrl(array $choices, array $changes = []): string
{
    $choices = array_merge($choices, ['page' => 1], $changes);
    if (in_array($choices['sort'], ['relevance', usualOrder($choices)], true)) {
        unset($choices['sort']);
    }
    if ($choices['page'] === 1) {
        unset($choices['page']);
    }
    $query = http_build_query(array_filter($choices, fn($choice) => !in_array($choice, ['', 0, 0.0, []], true)));
    $query = preg_replace('/(^|&)category%5B\d+%5D=/', '$1category%5B%5D=', $query);   // as a form writes it
    return 'pages/browse-services.php' . ($query !== '' ? '?' . $query : '');
}

// The way back from Service Details: the list somebody came from, with its search,
// filters, order and page. From anywhere else it is the whole list.
function browseReturnUrl(mysqli $conn): string
{
    $from = parse_url($_SERVER['HTTP_REFERER'] ?? '');
    $list = str_ends_with($from['path'] ?? '', '/pages/browse-services.php') ? $from['query'] ?? '' : '';
    parse_str($list, $query);
    $choices = browseChoices($conn, $query);
    return browseUrl($choices, ['page' => $choices['page']]);
}

// ---------------------------------------------------------------------
// The filters in use
// ---------------------------------------------------------------------
// What "Clear all" clears. The search, the place and the order stay.
const NO_FILTERS = ['category' => [], 'expert' => 0, 'min_price' => 0.0, 'max_price' => 0.0, 'rating' => 0];

// Each one with its name, and the choices without it: [["Books", ["category" => []]], ...]
function filtersInUse(array $choices, ?string $expertName = null): array
{
    $filters = [];
    if ($choices['expert']) {
        $filters[] = ['By ' . ($expertName ?? 'one expert'), ['expert' => 0]];
    }
    foreach ($choices['category'] as $id) {
        $filters[] = [CRAFTS[$id]['label'], ['category' => array_values(array_diff($choices['category'], [$id]))]];
    }
    [$min, $max] = [$choices['min_price'], $choices['max_price']];
    if ($min || $max) {
        $filters[] = [
            $min && $max ? ringgit($min) . ' – ' . ringgit($max) : ($max ? 'Up to ' . ringgit($max) : 'From ' . ringgit($min)),
            ['min_price' => 0.0, 'max_price' => 0.0],
        ];
    }
    if ($stars = $choices['rating']) {
        $filters[] = [$stars . ($stars === 1 ? ' star' : ' stars') . substr(MINIMUM_RATINGS[$stars], 1), ['rating' => 0]];
    }
    return $filters;
}

// How many of them can be changed in the filters: an expert can't
function filterCount(array $choices): int
{
    return count(filtersInUse(['expert' => 0] + $choices));
}

// The name of the expert in the address, or null if customers can't see them
function browseExpertName(mysqli $conn, array $choices): ?string
{
    return $choices['expert'] ? searchRows($conn, "SELECT COALESCE(NULLIF(business_name, ''), full_name) AS name
        FROM experts WHERE expert_id = ? AND approval_status = 'approved'", [$choices['expert']])[0]['name'] ?? null : null;
}

// ---------------------------------------------------------------------
// The services
// ---------------------------------------------------------------------
// The condition for the choices, in a query with BROWSE_FROM. Returns the SQL and the
// values for its question marks.
function browseCondition(array $choices): array
{
    // Only active services, and only from experts that an admin has approved
    $parts = [["s.status = 'active' AND u.approval_status = 'approved'", []]];
    if ($choices['search'] !== '') {
        $parts[] = searchCondition($choices['search']);
    }
    if ($choices['category']) {
        $parts[] = ['s.category_id IN (' . implode(', ', array_fill(0, count($choices['category']), '?')) . ')', $choices['category']];
    }
    if ($choices['expert']) {
        $parts[] = ['s.expert_id = ?', [$choices['expert']]];
    }
    if ($choices['location'] !== '') {
        $parts[] = ['u.state = ?', [$choices['location']]];
    }
    if ($choices['min_price']) {
        $parts[] = ['s.starting_price >= ?', [$choices['min_price']]];
    }
    if ($choices['max_price']) {
        $parts[] = ['s.starting_price BETWEEN 0.01 AND ?', [$choices['max_price']]];   // not those without a price
    }
    if ($choices['rating']) {
        $parts[] = ['rated.average_rating >= ?', [$choices['rating']]];
    }
    return [implode(' AND ', array_column($parts, 0)), array_merge(...array_column($parts, 1))];
}

function countServices(mysqli $conn, array $choices): int
{
    [$where, $values] = browseCondition($choices);
    return (int) searchRows($conn, 'SELECT COUNT(*) AS number ' . BROWSE_FROM . " WHERE $where", $values)[0]['number'];
}

// One page of services. The customer is 0 for everybody else: only customers have favorites.
function findServices(mysqli $conn, array $choices, int $customerId): array
{
    [$where, $values] = browseCondition($choices);
    [$score, $words]  = $choices['sort'] === 'relevance' ? searchScore($choices['search']) : ['', []];

    // With the same rank the newest comes first, and with the same date the latest number:
    // so every service has one place, and none is on two pages
    $order = match ($choices['sort']) {
        'relevance'  => "$score DESC, ",
        'rating'     => 'ROUND(rated.average_rating, 1) DESC, rated.total_reviews DESC, ',
        'price_low'  => 'NULLIF(s.starting_price, 0) IS NULL, s.starting_price, ',
        'price_high' => 's.starting_price DESC, ',
        default      => '',
    } . 's.created_at DESC, s.service_id DESC';

    return searchRows($conn, 'SELECT s.service_id, s.title, s.starting_price, s.estimated_duration, u.full_name, u.city, u.state,
            COALESCE((SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1), c.image_path) AS photo,
            rated.average_rating, rated.total_reviews,
            EXISTS (SELECT 1 FROM favorites WHERE service_id = s.service_id AND customer_id = ?) AS is_favorite '
        . BROWSE_FROM . '
        WHERE ' . $where . '
        ORDER BY ' . $order . '
        LIMIT ' . SERVICES_PER_PAGE . ' OFFSET ' . ($choices['page'] - 1) * SERVICES_PER_PAGE, [$customerId, ...$values, ...$words]);
}

// The lowest and the highest starting price of all services, in whole ringgit: the ends of
// the price slider. They don't depend on what is chosen, so it never changes while it is used.
function priceBounds(mysqli $conn): array
{
    [$where, $values] = browseCondition(browseChoices($conn, []));
    $row = searchRows($conn, 'SELECT FLOOR(MIN(s.starting_price)) AS lowest, CEIL(MAX(s.starting_price)) AS highest '
        . BROWSE_FROM . " WHERE $where AND s.starting_price > 0", $values)[0];
    return [(int) $row['lowest'], (int) $row['highest']];
}

// Everything that includes/browse-results.php shows for an address
function browseResults(mysqli $conn, array $query): array
{
    $choices = browseChoices($conn, $query);
    $count   = countServices($conn, $choices);
    $pages   = max(1, (int) ceil($count / SERVICES_PER_PAGE));
    $choices['page'] = min($choices['page'], $pages);

    return [
        'choices'    => $choices,
        'count'      => $count,
        'pages'      => $pages,
        'services'   => findServices($conn, $choices, currentRole() === 'customer' ? (int) $_SESSION['user_id'] : 0),
        'expertName' => browseExpertName($conn, $choices),
    ];
}

// The page numbers to show, with a gap (0) where some are left out: 1 0 4 5 6 0 12
function pageNumbers(int $page, int $pages): array
{
    $numbers = [];
    for ($number = 1; $number <= $pages; $number++) {
        if ($pages <= 7 || $number === 1 || $number === $pages || abs($number - $page) <= 1) {
            $numbers[] = $number;
        } elseif (end($numbers) !== 0) {
            $numbers[] = 0;
        }
    }
    return $numbers;
}

// ---------------------------------------------------------------------
// Nothing found
// ---------------------------------------------------------------------
// What to say about it, and where to go on. Only what really leads to services is offered.
// Returns the title, a line of text, and links as [label, address].
function nothingFound(mysqli $conn, array $choices, ?string $expertName): array
{
    ['search' => $search, 'location' => $location] = $choices;
    $filters    = filtersInUse($choices);
    $onlyExpert = $choices['expert'] && count($filters) === 1;
    $title      = match (true) {
        $location !== '' => "No matches in $location",
        $search !== ''   => "No matches for “{$search}”",
        $onlyExpert      => 'No services from ' . ($expertName ?? 'this expert') . ' right now',
        $filters !== []  => 'No matching services',
        default          => 'No services yet',
    };
    $clear    = ['Clear filters', browseUrl($choices, NO_FILTERS)];
    $anywhere = ['location' => ''] + $choices;

    // 1. The same anywhere in Malaysia
    if ($location !== '' && ($found = foundIn($conn, $anywhere))) {
        $links = [['Search all Malaysia', browseUrl($anywhere)]];
        return [$title, "$found.", $filters ? [...$links, $clear] : $links];
    }

    // 2. The same without the filters
    if ($filters && !$onlyExpert && ($number = countServices($conn, NO_FILTERS + $choices))) {
        return [$title, serviceCount($number) . ($number === 1 ? ' matches' : ' match') . ' without your filters.', [$clear]];
    }

    // 3. Both together
    if ($location !== '' && $filters && ($found = foundIn($conn, NO_FILTERS + $anywhere))) {
        return [$title, "$found without your filters.", [['Search all Malaysia', browseUrl(NO_FILTERS + $anywhere)]]];
    }

    // 4. Everything there is
    $everything = browseChoices($conn, []);
    $number     = countServices($conn, $everything);
    if ($number === 0) {
        return [$title, 'Our experts haven’t added their services yet. Please look in again soon.', []];
    }
    return [
        $title,
        $search !== '' ? 'Check the spelling, or try a simpler word such as “bag” or “shoes”.' : 'Have a look at what our other experts offer.',
        [['View all services', browseUrl($everything)]],
    ];
}

// "We found 3 services for “bag” in Penang and Johor", or null if there are none
function foundIn(mysqli $conn, array $choices): ?string
{
    [$where, $values] = browseCondition($choices);
    $found = searchRows($conn, 'SELECT u.state, COUNT(*) AS number ' . BROWSE_FROM
        . " WHERE $where GROUP BY u.state ORDER BY number DESC, u.state", $values);

    return $found ? 'We found ' . serviceCount(array_sum(array_column($found, 'number')))
        . ($choices['search'] !== '' ? " for “{$choices['search']}”" : '') . placeList(array_column($found, 'state')) : null;
}

// ---------------------------------------------------------------------
// Words and figures
// ---------------------------------------------------------------------
function serviceCount(int $number): string
{
    return number_format($number) . ($number === 1 ? ' service' : ' services');
}

// " in Penang", " in Penang and Johor", " in Penang, Johor and 2 other states"
function placeList(array $states): string
{
    $states = array_values(array_filter($states));   // an old account may have none
    $more   = count($states) - 2;
    return match (true) {
        !$states     => '',
        $more === -1 => " in $states[0]",
        $more === 0  => " in $states[0] and $states[1]",
        default      => " in $states[0], $states[1] and " . ($more === 1 ? $states[2] : "$more other states"),
    };
}

// "1 review", "12 reviews"
function reviewCount(int $number): string
{
    return number_format($number) . ($number === 1 ? ' review' : ' reviews');
}

// "RM 80", and "RM 79.50" with cents
function ringgit(float $price): string
{
    return "RM\u{a0}" . number_format($price, fmod($price, 1) ? 2 : 0);
}

// Experts write "3-5 Days"; the cards show "3–5 days"
function durationText(?string $duration): string
{
    $text = preg_replace('/(\d)\s*[-–]\s*(\d)/u', '$1–$2', trim((string) $duration)) ?? '';
    return preg_replace_callback('/\b(hour|day|week|month)s?\b/i', fn($word) => strtolower($word[0]), $text);
}
