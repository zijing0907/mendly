<?php
// The repair requests of an expert, for pages/my-requests-expert.php: which of them a tab and a
// search show, in which order, and what a row says. Where a request stands and what comes next
// is in messages.php, for all pages. Whatever an expert does is checked again when they do it
// (lifecycle.php).
require_once __DIR__ . '/dashboard.php';   // the requests, and dates in words

// The tabs (see WORK_KINDS), and the orders
const WORK_TABS   = ['all' => 'All', 'quotes' => 'Quotes', 'active' => 'Active', 'closed' => 'Closed'];
const WORK_ORDERS = ['action' => 'Action first', 'due' => 'Due soonest', 'newest' => 'Newest', 'oldest' => 'Oldest'];

function requestsOfExpert(mysqli $conn, int $expertId): array
{
    return requestsWith($conn, 'rq.service_id IN (SELECT service_id FROM services WHERE expert_id = ?)', [$expertId]);
}

// Those of a tab that have every word of the search in the name of the item or the customer, in
// the chosen order. 'open' stands for all that aren't closed.
function chosenRequests(array $requests, string $tab, string $search, string $order): array
{
    // Two kinds of apostrophe are the same to somebody who searches
    $plain  = fn(string $text): string => str_replace(['‘', '’'], "'", mb_strtolower($text));
    $words  = preg_split('/\s+/u', $plain($search), -1, PREG_SPLIT_NO_EMPTY);
    $chosen = array_filter($requests, function (array $request) use ($tab, $plain, $words): bool {
        $names   = $plain(itemName($request) . ' ' . $request['customer_name']);
        $missing = array_filter($words, fn(string $word): bool => !str_contains($names, $word));
        $its     = WORK_KINDS[workKind($request)][2];
        return !$missing && in_array($tab, ['all', $its, $its === 'closed' ? '' : 'open'], true);
    });
    usort($chosen, fn(array $a, array $b): int => placeIn($order, $a) <=> placeIn($order, $b));
    return $chosen;
}

// What the requests are sorted by, the most important first. The one that is needed first comes
// first, and those without a date after the others, the longest wait first. What is over stands
// at the end, the latest first.
function placeIn(string $order, array $request): array
{
    $sent = (int) $request['submitted_time'];
    $id   = (int) $request['request_id'];
    $turn = turnOf($request);
    $over = (int) (endedAt($request) ?? $sent);
    $due  = $turn === 3 ? ['', -$over, -$id] : [neededBy($request) ?? '9999-12-31', $sent, $id];
    return match ($order) {
        'newest' => [-$sent, -$id],
        'oldest' => [$sent, $id],
        'due'    => [$turn === 3, ...$due],
        default  => [$turn, ...$due],
    };
}

// Whose turn it is: 0 for quotes to write and for repairs whose day is near or over, 1 for the
// other work, 2 for what waits for the customer, and 3 for what is over
function turnOf(array $request): int
{
    return match (workKind($request)) {
        'needs', 'declined'            => 0,
        'accepted', 'progress', 'send' => neededBy($request) !== null && daysUntil(neededBy($request)) <= 1 ? 0 : 1,
        'sent', 'collect', 'away'      => 2,
        default                        => 3,
    };
}

// When it was completed or cancelled (a UNIX time), if that is over and on record
function endedAt(array $request): ?int
{
    $time = $request[$request['state'] . '_time'] ?? null;
    return $time === null ? null : (int) $time;
}

// What stands below the badge: when it is needed or when it was over, how that looks (a class),
// and what else counts right now
function rowFacts(array $request): array
{
    $kind   = workKind($request);
    $price  = $request['quoted_price'] === null ? '' : ringgit((float) $request['quoted_price']);
    $photos = count($request['photos']);
    $end    = endedAt($request);

    [$when, $look] = WORK_KINDS[$kind][2] === 'closed'
        ? [$end ? WORK_KINDS[$kind][0] . ' ' . dayInShort(malaysianTime("@$end")) : '', '']
        : neededInWords($request);
    return [$when, $look, match ($kind) {
        'needs', 'sent'        => ($photos ?: 'No') . ($photos === 1 ? ' photo' : ' photos'),
        'declined'             => 'Your quote was ' . ringgit((float) $request['quotations'][0]['total']),
        'send', 'away'         => ucfirst(implode(', ', array_filter([$price, 'courier']))),
        'completed'            => $price,
        'refused', 'cancelled' => ['customer' => 'By ' . firstName($request['customer_name']), 'expert' => 'By you'][$request['cancelled_by'] ?? ''] ?? '',
        default                => termsInWords($request),
    }];
}

// "two" for 2, as far as people write it in words
function countInWords(int $count): string
{
    return ['no', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine'][$count] ?? (string) $count;
}
