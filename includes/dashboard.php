<?php
// What waits for an expert, for the Dashboard (pages/dashboard.php): requests that need a quote,
// repairs to start or to finish, and customers without an answer. It all comes from the same
// rows and rules as Requests and Messages, so the three always say the same about a repair.
require_once __DIR__ . '/messages.php';   // the requests, their quotations, and the conversations

// The whole page. What was last, and whether there has ever been a request, only matters when
// there is nothing to do. A query that fails is an exception, never an empty list.
function expertWork(mysqli $conn, int $expertId): array
{
    $isTheirs = 'rq.service_id IN (SELECT service_id FROM services WHERE expert_id = ?)';
    $requests = requestsWith($conn, "$isTheirs AND COALESCE(NULLIF(rq.status, ''), 'Pending') IN ('Pending', 'Accepted', 'In Progress')", [$expertId]);

    // The earliest date first, and the others after them, the longest wait first
    usort($requests, fn(array $a, array $b): int => [neededBy($a) ?? '9999-12-31', $a['submitted_time']] <=> [neededBy($b) ?? '9999-12-31', $b['submitted_time']]);
    $those = fn(string ...$states): array => array_values(array_filter($requests, fn(array $request): bool => in_array($request['state'], $states, true)));

    $work = [
        'quotes'  => $those('awaiting'),   // none yet, or the customer has declined the last one
        'repairs' => $those('accepted', 'progress'),
        'replies' => unansweredCustomers($conn, $expertId),
        'last'    => null,
        'isNew'   => false,
    ];
    $work['isEmpty'] = !$work['quotes'] && !$work['repairs'] && !$work['replies'];
    if (!$requests) {
        $work['isNew'] = !allRows($conn, "SELECT 1 FROM repair_requests rq WHERE $isTheirs LIMIT 1", [$expertId]);
    }
    if ($work['isEmpty'] && !$work['isNew']) {
        // Nobody noted at the time when an older one was completed
        $last = allRows($conn, "SELECT rq.request_id FROM repair_requests rq WHERE $isTheirs AND rq.status = 'Completed'
            ORDER BY COALESCE(rq.completed_at, rq.request_date) DESC, rq.request_id DESC LIMIT 1", [$expertId])[0] ?? null;
        $work['last'] = $last ? requestsWith($conn, 'rq.request_id = ?', [$last['request_id']])[0] : null;
    }
    return $work;
}

// Conversations in which the customer had the last word, the latest first, whether it has been
// read or not. Words are what somebody has written: not the steps of a repair, but a proposal
// for the collection, which comes with a message. The expert can also answer that one by
// confirming it, and it needs no answer any more once the item is back.
function unansweredCustomers(mysqli $conn, int $expertId): array
{
    return allRows($conn, "SELECT c.conversation_id, c.request_id, c.service_id, p.full_name AS customer_name,
            COALESCE(rq.item_name, s.title, 'Earlier messages') AS about,
            m.message_type, m.sender_type, m.message_text, m.attachment_path, UNIX_TIMESTAMP(m.sent_at) AS sent_at,
            NULL AS total, rq.status, NULL AS quotation_status
        FROM conversations c
        INNER JOIN customers p ON p.customer_id = c.customer_id
        INNER JOIN messages m ON m.message_id = (SELECT MAX(message_id) FROM messages
            WHERE conversation_id = c.conversation_id AND message_type IN ('text', 'collection'))
        LEFT JOIN collection_preferences w ON w.preference_id = m.preference_id
        LEFT JOIN repair_requests rq ON rq.request_id = c.request_id
        LEFT JOIN services s ON s.service_id = COALESCE(rq.service_id, c.service_id)
        WHERE c.expert_id = ? AND m.sender_type = 'customer'
          AND (m.message_type = 'text' OR w.status = 'proposed' AND rq.status = 'Ready for Collection')
        ORDER BY m.message_id DESC", [$expertId]);
}

// ---------------------------------------------------------------------
// Dates, as they are in Malaysia
// ---------------------------------------------------------------------
// The day that counts for a repair. The customer's date is a wish. A day that both have agreed
// on would be "agreed_date", but nobody can agree on one yet: quotes don't ask for it, and the
// database has no place for it.
function neededBy(array $request): ?string
{
    return $request['agreed_date'] ?? $request['preferred_date'];
}

// The same in words, and how it looks: [words, class]. Only an agreed day can be late. A wish
// stands out from the day before, and stays a wish when it has passed.
function neededInWords(array $request): array
{
    $date = neededBy($request);
    if ($date === null) {
        return ['No date given', ''];
    }
    $left = daysUntil($date);
    $day  = dayInShort(malaysianTime($date));
    if (!isset($request['agreed_date'])) {
        return [([0 => 'Needed today, ', 1 => 'Needed tomorrow, '][$left] ?? 'Needed by ') . $day, $left > 1 ? '' : ' class="is-soon"'];
    }
    return match (true) {
        $left < 0   => [-$left . ($left === -1 ? ' day' : ' days') . " late, $day", ' class="is-late"'],
        $left === 0 => ["Due today, $day", ' class="is-soon"'],
        $left === 1 => ["Due tomorrow, $day", ' class="is-soon"'],
        default     => ["Due $day", ''],
    };
}

// 1 for tomorrow, -1 for yesterday
function daysUntil(string $date): int
{
    return (int) malaysianTime('today')->diff(malaysianTime($date))->format('%r%a');
}

// "20 Jan", or "20 Jan 2028" in another year
function dayInShort(DateTimeImmutable $day): string
{
    return $day->format($day->format('Y') === malaysianTime()->format('Y') ? 'j M' : 'j M Y');
}

// When something happened (a UNIX time): "today", "yesterday", "5 Jan"
function daySince(int $time): string
{
    $day = malaysianTime("@$time");
    return [0 => 'today', -1 => 'yesterday'][daysUntil($day->format('Y-m-d'))] ?? dayInShort($day);
}

// ---------------------------------------------------------------------
// The question before a step
// ---------------------------------------------------------------------
// The item as a question names it, and whether it is several: "Navy Blazer" is ["blazer", false],
// and "Leather Boots" are ["leather boots", true]. What we don't know stays as it was typed.
function itemInQuestion(string $name): array
{
    $item = lcfirst(itemFromTitle($name));
    if ($item === '') {
        return [preg_replace('/^(my|our|the|an?)\s+/i', '', $name), false];
    }
    if (in_array(substr((string) strrchr(" $item", ' '), 1, -1), PAIRS, true)) {
        return [$item, true];
    }
    return preg_match("/\b$item(e?s)\b/i", $name, $end) ? [$item . strtolower($end[1]), true] : [$item, false];
}

// What the expert is asked before they start a repair or finish it. The customer hears of both
// at once, and neither can be taken back.
function questionBefore(array $request): array
{
    [$item, $isMany] = itemInQuestion(itemName($request));
    $first = firstName($request['customer_name']);
    $is    = $isMany ? 'Are' : 'Is';
    $it    = $isMany ? 'them' : 'it';

    return $request['state'] === 'accepted' ? [
        'status' => 'In Progress',
        'button' => 'Start repair',
        'title'  => "$is the $item here?",
        'text'   => match ($request['handover_method']) {
            'drop_off' => "Start once $first has dropped $it off. They’ll be told that you’ve started.",
            'courier'  => "Start once the courier has brought $it. $first will be told that you’ve started.",
            default    => "Start once you have $it, as agreed in your chat. $first will be told that you’ve started.",
        },
        'yes'    => 'Yes, start repair',
    ] : [
        'status' => 'Ready for Collection',
        'button' => 'Mark as ready',
        'title'  => "$is the $item ready?",
        'text'   => "$first will be told, and can then choose how to get $it back.",
        'yes'    => 'Yes, mark as ready',
    ];
}

// What the customer calls the item. Very old requests may not have a name for it.
function itemName(array $request): string
{
    return trim((string) $request['item_name']) ?: $request['title'];
}

// "RM 45, drop off": what was agreed, as far as it is known
function termsInWords(array $request): string
{
    return ucfirst(implode(', ', array_filter([
        $request['quoted_price'] === null ? '' : ringgit((float) $request['quoted_price']),
        lcfirst(HANDOVER_METHODS[$request['handover_method'] ?? ''][0] ?? ''),
    ])));
}
