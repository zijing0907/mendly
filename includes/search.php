<?php
// The eight crafts, and the search for services. The home page shows the crafts and
// featuredServices(), Browse Services finds with searchCondition() (see browse.php), and
// api/search-suggestions.php offers searchSuggestions() while somebody types.

// The key is the category_id (database/mendly-data.sql).
//   label:   its short name on the home page and in the filters; the full one is in the database
//   photo:   its picture in assets/images/home/
//   repairs: what people often look for, offered as suggestions. A search for one
//            finds every service of the craft, however the expert has worded it.
//   words:   other words for the same things: understood, but never shown
const CRAFTS = [
    1 => [
        'label'   => 'Clothing',
        'photo'   => 'clothing',
        'repairs' => ['Alterations', 'Dress alteration', 'Trouser hemming', 'Zipper replacement'],
        'words'   => 'clothes garment tailor tailoring sewing resize resizing fitting zip hem seam button patch '
            . 'shirt blouse skirt pants jeans jacket blazer coat suit gown wedding uniform',
    ],
    2 => [
        'label'   => 'Traditional wear',
        'photo'   => 'traditional-wear',
        'repairs' => ['Baju kurung repair', 'Cheongsam repair', 'Kebaya restoration', 'Embroidery repair'],
        'words'   => 'melayu qipao samfu saree sari lehenga songket batik samping cultural heritage costume '
            . 'beading sequin lace lining',
    ],
    3 => [
        'label'   => 'Home textiles',
        'photo'   => 'home-textiles',
        'repairs' => ['Curtain repair', 'Cushion repair', 'Sofa cover repair', 'Carpet repair'],
        'words'   => 'textile furnishing upholstery fabric rug pillow blanket quilt bedsheet tablecloth zip hem',
    ],
    4 => [
        'label'   => 'Plushies & dolls',
        'photo'   => 'plushies-dolls',
        'repairs' => ['Plushie repair', 'Teddy bear repair', 'Doll repair', 'Toy re-stuffing'],
        'words'   => 'plush soft stuffed stuffing childhood limb arm leg ear eye seam',
    ],
    5 => [
        'label'   => 'Books',
        'photo'   => 'books',
        'repairs' => ['Book repair', 'Book rebinding', 'Book cover restoration'],
        'words'   => 'novel antique binding bookbinding spine page diary journal album',
    ],
    6 => [
        'label'   => 'Paper & art',
        'photo'   => 'paper-art',
        'repairs' => ['Photo restoration', 'Certificate restoration', 'Artwork restoration', 'Calligraphy restoration'],
        'words'   => 'photograph picture painting drawing poster print map letter document memorabilia historic',
    ],
    7 => [
        'label'   => 'Bags & leather',
        'photo'   => 'bags-leather',
        'repairs' => ['Bag repair', 'Bag zipper replacement', 'Leather restoration', 'Wallet repair'],
        'words'   => 'handbag backpack purse pouch briefcase luggage belt strap handle buckle hardware zip edge colour color goods',
    ],
    8 => [
        'label'   => 'Footwear',
        'photo'   => 'footwear',
        'repairs' => ['Shoe repair', 'Sole replacement', 'Heel repair', 'Boot repair'],
        'words'   => 'sneaker trainer sandal slipper loafer insole resole resoling rubber leather stitching polish',
    ],
];

// They fit every craft, so they don't narrow a search: "fix my old bag" is about a bag
const FILLER_WORDS = [
    'a', 'an', 'and', 'broke', 'broken', 'clean', 'cleaning', 'damaged', 'fix', 'fixing', 'for', 'i', 'in', 'mend',
    'mending', 'my', 'need', 'of', 'old', 'on', 'repair', 'repairing', 'replace', 'replacement', 'restoration',
    'restore', 'restoring', 'service', 'the', 'to', 'torn', 'vintage', 'with', 'worn',
];

// The words of a text, in small letters and without the "s" of a plural
function searchWords(string $text): array
{
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return array_map(fn($word) => preg_replace('/(?<=ss|sh|ch|x)es$|(?<=[^su])s$/', '', $word), $words);
}

// The words a search is about, at most ten: a longer one would only slow the database down
function searchTerms(string $search): array
{
    $words = array_unique(searchWords($search));
    return array_slice(array_diff($words, FILLER_WORDS) ?: $words, 0, 10);
}

// The crafts that a search is about, by their category_id: they know all of its words.
// "leather boots" is about footwear, "zip" about clothes, cushions and bags.
// While somebody is typing, the last word can be the start of one.
function craftsFor(string $search, bool $typing = false): array
{
    $terms = searchTerms($search);
    $last  = $typing ? array_pop($terms) : null;

    return $terms || $last !== null ? array_keys(array_filter(CRAFTS, function (array $craft) use ($terms, $last) {
        $known = searchWords(implode(' ', [$craft['label'], ...$craft['repairs'], $craft['words']]));
        return !array_diff($terms, $known) && ($last === null || startsOne($last, $known));
    })) : [];
}

function startsOne(string $start, array $words): bool
{
    return (bool) array_filter($words, fn($word) => str_starts_with($word, $start));
}

// "50%" is about a percent sign, not about the wildcard of LIKE
function likeText(string $text): string
{
    return addcslashes($text, '%_\\');
}

// The condition that finds the services for a search, in a query with "services s":
// all of its words are in the title or in the description, or it is about their craft.
// Returns the SQL and the values for its question marks (all of them strings).
function searchCondition(string $search): array
{
    $terms  = searchTerms($search) ?: [$search];
    $sql    = implode(' AND ', array_fill(0, count($terms), '(s.title LIKE ? OR s.description LIKE ?)'));
    $values = [];
    foreach ($terms as $term) {
        array_push($values, '%' . likeText($term) . '%', '%' . likeText($term) . '%');
    }

    $crafts = craftsFor($search);
    if ($crafts) {
        $sql .= ' OR s.category_id IN (' . implode(', ', $crafts) . ')';   // numbers from CRAFTS
    }
    return ["($sql)", $values];
}

// How well a service answers a search, for ORDER BY: the words as they were typed in its
// title count most, then each word in the title, then each one in the description. A
// service that is only of the right craft comes last.
// Returns the SQL and the values for its question marks, like searchCondition().
function searchScore(string $search): array
{
    $sql    = '(s.title LIKE ?) * 50';
    $values = ['%' . likeText($search) . '%'];
    foreach (searchTerms($search) as $term) {
        $sql .= " + (s.title LIKE ?) * 5 + COALESCE(s.description LIKE ?, 0)";
        array_push($values, '%' . likeText($term) . '%', '%' . likeText($term) . '%');
    }
    return ["($sql)", $values];
}

// Where people can search: every state that has an expert. An account from before there
// were two fields may not have one (database/mendly-update-state-city.sql).
function searchStates(mysqli $conn): array
{
    $result = mysqli_query($conn, "SELECT DISTINCT state FROM experts WHERE approval_status = 'approved' AND state <> '' ORDER BY state");
    return $result ? array_column(mysqli_fetch_all($result), 0) : [];
}

// The services on the home page: the best rated of each craft, the highest first. With
// fewer crafts than places the next best follow. A service without reviews ranks like
// one with three stars, so it comes after the good ones and before the bad ones.
function featuredServices(mysqli $conn, int $customerId, int $count = 4): array
{
    $services = searchRows($conn, "SELECT s.service_id, s.category_id, s.title, s.starting_price, u.full_name, u.city, u.state,
            COALESCE((SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1), c.image_path) AS photo,
            f.favorite_id IS NOT NULL AS is_favorite
        FROM services s
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN favorites f ON f.service_id = s.service_id AND f.customer_id = ?
        LEFT JOIN (
            SELECT rq.service_id, AVG(r.rating) AS stars, COUNT(*) AS reviews
            FROM repair_requests rq INNER JOIN reviews r ON r.request_id = rq.request_id AND r.hidden_at IS NULL
            GROUP BY rq.service_id
        ) rated ON rated.service_id = s.service_id
        WHERE s.status = 'active' AND u.approval_status = 'approved' AND s.starting_price > 0
        ORDER BY COALESCE(rated.stars, 3) DESC, rated.reviews DESC, s.service_id
        LIMIT 100", [(string) $customerId]);

    $best = $others = [];
    foreach ($services as $service) {
        if (isset($best[$service['category_id']])) {
            $others[] = $service;
        } else {
            $best[$service['category_id']] = $service;
        }
    }
    return array_slice([...$best, ...$others], 0, $count);
}

// The project's own service photos are large, so the home page has small copies of
// them. A photo that an expert has uploaded is shown as it is.
function featuredPhoto(?string $photo): string
{
    $small = 'assets/images/home/services/' . pathinfo((string) $photo, PATHINFO_FILENAME) . '.webp';
    return str_starts_with((string) $photo, 'assets/images/services/') && is_file(__DIR__ . '/../' . $small)
        ? $small
        : ($photo ?: 'assets/images/logo.png');
}

// The project has one photo for all leather goods, so a handbag and a wallet would look
// like the same service. The title tells which of these pictures in assets/images/browse/
// fits better, if it is there. A photo that an expert has uploaded always stays.
const LEATHER_PHOTOS = ['bag' => 'handbag-repair', 'wallet' => 'wallet-repair'];

function fittingPhoto(?string $photo, string $title): ?string
{
    if ($photo === 'assets/images/services/bag-refurbishment.jpg') {
        foreach (LEATHER_PHOTOS as $item => $name) {
            $better = "assets/images/browse/$name.webp";
            if (stripos($title, $item) !== false && is_file(__DIR__ . "/../$better")) {
                return $better;
            }
        }
    }
    return $photo;
}

// What to offer while somebody types, the best first: common repairs, services of that
// name, and the craft itself. Each one leads to at least one service in the chosen state.
// A service also has its photo and its place, which Browse Services shows.
function searchSuggestions(mysqli $conn, string $typed, string $state = ''): array
{
    $terms = searchTerms($typed);
    if (!$terms) {
        return [];
    }

    $services = "FROM services s INNER JOIN experts u ON u.expert_id = s.expert_id
        WHERE s.status = 'active' AND u.approval_status = 'approved'" . ($state !== '' ? ' AND u.state = ?' : '');
    $place    = $state !== '' ? [$state] : [];

    // 1. Repairs that begin like that, then the ones with these words, then the
    //    others of the craft: "bag" is also about leather
    $offered = array_column(searchRows($conn, "SELECT DISTINCT s.category_id $services", $place), 'category_id');
    $about   = craftsFor($typed, true);
    $last    = array_pop($terms);
    $groups  = [[], [], []];
    foreach (array_intersect_key(CRAFTS, array_flip($offered)) as $id => $craft) {
        foreach ($craft['repairs'] as $repair) {
            $words = searchWords($repair);
            if (str_starts_with(mb_strtolower($repair), mb_strtolower($typed))) {
                $groups[0][] = $repair;
            } elseif (!array_diff($terms, $words) && startsOne($last, $words)) {
                $groups[1][] = $repair;
            } elseif (in_array($id, $about, true)) {
                $groups[2][] = $repair;
            }
        }
    }
    $found = array_map(
        fn($repair) => ['label' => $repair, 'kind' => 'repair', 'filter' => ['search' => $repair]],
        array_slice(array_merge(...$groups), 0, 3)
    );

    // 2. Services with a word in their name that begins like each of these
    $values = $place;
    $named  = '';
    foreach ([...$terms, $last] as $term) {
        $named .= ' AND (s.title LIKE ? OR s.title LIKE ?)';
        array_push($values, likeText($term) . '%', '% ' . likeText($term) . '%');
    }
    $rows = searchRows($conn, "SELECT s.title, same.number, u.city, u.state,
            COALESCE((SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1), c.image_path) AS photo
        FROM (SELECT MIN(s.service_id) AS service_id, COUNT(*) AS number $services$named GROUP BY s.title ORDER BY s.title LIMIT 3) same
        INNER JOIN services s ON s.service_id = same.service_id
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories c ON c.category_id = s.category_id
        ORDER BY s.title", $values);
    foreach ($rows as $row) {
        $found[] = [
            'label'  => $row['title'],
            'kind'   => 'service',
            'filter' => ['search' => $row['title']],
            'more'   => [
                'photo' => featuredPhoto(fittingPhoto($row['photo'], $row['title'])),
                'place' => $row['number'] > 1 ? $row['number'] . ' services' : placeName($row),
            ],
        ];
    }

    // 3. The craft
    foreach (array_slice(array_intersect($about, $offered), 0, 1) as $id) {
        $found[] = ['label' => CRAFTS[$id]['label'], 'kind' => 'category', 'filter' => ['category' => [$id]]];
    }

    // The same words only once, and at most six
    $suggestions = [];
    foreach ($found as $one) {
        $suggestions[mb_strtolower($one['label'])] ??= [
            'label' => $one['label'],
            'kind'  => $one['kind'],
            'url'   => 'pages/browse-services.php?' . http_build_query($one['filter'] + ($state !== '' ? ['location' => $state] : [])),
        ] + ($one['more'] ?? []);
    }
    return array_slice(array_values($suggestions), 0, 6);
}

// The rows of a query whose values are all strings
function searchRows(mysqli $conn, string $sql, array $values): array
{
    $stmt = prepareOrFail($conn, $sql);
    if ($values) {
        mysqli_stmt_bind_param($stmt, str_repeat('s', count($values)), ...$values);
    }
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
}
