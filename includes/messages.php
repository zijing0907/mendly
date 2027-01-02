<?php
// What Messages shows of somebody's conversations: the list, what a conversation is about, and
// its messages. api/chat-fetch.php sends it to the pages, and the scripts there put it into
// words and cards (assets/js/messages.js and conversation.js).
//
// A message about a quotation or an arrangement only leads to it. What the card says is read
// from there each time, so an old card never offers what can't be done any more.
require_once __DIR__ . '/lifecycle.php';   // requests, quotations, arrangements

const MESSAGES_AT_ONCE = 30;

// What a message says about something that somebody did: "Grace started the repair"
const EVENT_WORDS = [
    'request'    => 'sent the request',
    'quotation'  => 'sent a quote',
    'accepted'   => 'accepted the quote',
    'declined'   => 'declined the quote',
    'started'    => 'started the repair',
    'ready'      => 'finished the repair',
    'completed'  => 'completed the repair',
    'collection' => 'proposed how to collect it',
    'confirmed'  => 'confirmed the arrangement',
    'dispatched' => 'gave it to the courier',
    'reviewed'   => 'reviewed the repair',
    'replied'    => 'replied to the review',
];

// How a repair stands right after such a message
const STATE_AFTER = [
    'request'   => 'awaiting',
    'quotation' => 'quoted',
    'accepted'  => 'accepted',
    'declined'  => 'awaiting',
    'started'   => 'progress',
    'ready'     => 'ready',
    'completed' => 'completed',
    'cancelled' => 'cancelled',
];

// The name of a state, for the one who reads it. What the customer calls "Quote ready" has been
// sent by the expert.
function stateName(string $state, string $role): string
{
    $forExperts = ['awaiting' => 'Needs quote', 'quoted' => 'Quote sent'];
    return ($role === 'expert' ? $forExperts[$state] ?? null : null) ?? REQUEST_STATES[$state]['name'];
}

function otherRole(string $role): string
{
    return $role === 'customer' ? 'expert' : 'customer';
}

// How a page asks for a conversation, also for one that hasn't started: "request-5",
// "service-2" or "conversation-7" (see askedConversation). An expert can have many enquiries
// about the same service, so theirs go by the number of the conversation.
function conversationKey(array $conversation, string $role): string
{
    return match (true) {
        isset($conversation['request_id'])                          => "request-{$conversation['request_id']}",
        isset($conversation['service_id']) && $role === 'customer' => "service-{$conversation['service_id']}",
        default                                                     => "conversation-{$conversation['conversation_id']}",
    };
}

// A print of what a page has been sent. It sends that back with its next question, and only
// gets the same again if it has changed.
function stampOf(array $what): string
{
    return md5((string) json_encode($what, JSON_INVALID_UTF8_SUBSTITUTE));
}

// ---------------------------------------------------------------------
// The list
// ---------------------------------------------------------------------
// Somebody's conversations, the one with the latest message first. With a $search, only those
// that have every word of it in the name of the other person, the item, the service, the
// description or a message. $onlyUnread leaves out what they have seen, except for $openKey:
// the conversation they are reading right now stays where it is.
function conversationList(mysqli $conn, string $role, int $userId, string $search = '', bool $onlyUnread = false, string $openKey = ''): array
{
    $other = otherRole($role);

    // Two kinds of apostrophe are the same to somebody who searches
    $words  = array_map(fn(string $word): string => '%' . preg_replace("/['‘’]/u", '_', likeText($word)) . '%', preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY));
    $where  = '';
    $values = [];
    foreach ($words as $word) {
        $where .= " AND (p.full_name LIKE ? OR rq.item_name LIKE ? OR s.title LIKE ? OR rq.repair_description LIKE ? OR EXISTS (
            SELECT 1 FROM messages f WHERE f.conversation_id = c.conversation_id AND f.message_type IN ('text', 'collection') AND f.message_text LIKE ?))";
        array_push($values, $word, $word, $word, $word, $word);
    }
    // Where a message has all the words, the list shows that one
    $found = $words ? "(SELECT f.message_text FROM messages f WHERE f.conversation_id = c.conversation_id AND f.message_type IN ('text', 'collection')"
        . str_repeat(' AND f.message_text LIKE ?', count($words)) . ' ORDER BY f.message_id DESC LIMIT 1)' : 'NULL';

    $rows = allRows($conn, "SELECT c.conversation_id, c.service_id, c.request_id, p.full_name AS person,
            m.message_type, m.sender_type, m.message_text, m.attachment_path, UNIX_TIMESTAMP(m.sent_at) AS sent_at, q.total,
            rq.item_name, rq.reference_image, rq.status, " . WAS_AGREED . " AS was_agreed, s.title, ca.image_path AS category_photo,
            (SELECT status FROM quotations WHERE request_id = c.request_id ORDER BY version DESC LIMIT 1) AS quotation_status,
            (SELECT image_id FROM request_images WHERE request_id = c.request_id ORDER BY display_order, image_id LIMIT 1) AS own_photo_id,
            (SELECT image_path FROM request_images WHERE request_id = c.request_id ORDER BY display_order, image_id LIMIT 1) AS own_photo,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS service_photo,
            (SELECT COUNT(*) FROM messages u WHERE u.conversation_id = c.conversation_id AND u.is_read = FALSE AND u.sender_type = ?) AS unread,
            $found AS found_text
        FROM conversations c
        INNER JOIN {$other}s p ON p.{$other}_id = c.{$other}_id
        INNER JOIN messages m ON m.message_id = (SELECT MAX(message_id) FROM messages WHERE conversation_id = c.conversation_id)
        LEFT JOIN quotations q ON q.quotation_id = m.quotation_id
        LEFT JOIN repair_requests rq ON rq.request_id = c.request_id
        LEFT JOIN services s ON s.service_id = COALESCE(rq.service_id, c.service_id)
        LEFT JOIN categories ca ON ca.category_id = s.category_id
        WHERE c.{$role}_id = ? $where
        ORDER BY c.last_message_at DESC, m.message_id DESC", [$other, ...$words, $userId, ...$values]);

    $list = array_map(fn(array $row): array => [
        'key'     => conversationKey($row, $role),
        'title'   => $row['item_name'] ?? $row['title'] ?? 'Earlier messages',
        'photo'   => $row['title'] === null ? null : conversationPhoto($row),
        'person'  => $row['person'],
        'preview' => $row['found_text'] === null ? previewOf($row, $role) : excerpt($row['found_text'], $search),
        'time'    => (int) $row['sent_at'],
        'unread'  => (int) $row['unread'],
    ], $rows);
    return $onlyUnread
        ? array_values(array_filter($list, fn(array $row): bool => $row['unread'] > 0 || $row['key'] === $openKey))
        : $list;
}

// The picture of a request, or of a service that somebody asks about
function conversationPhoto(array $row): string
{
    if ($row['item_name'] === null) {
        return servicePhoto($row['service_photo'], $row['category_photo'], $row['title']);
    }
    $first = array_filter([$row['own_photo_id'] => $row['own_photo']]);
    return itemPhoto(array_key_first(customerPhotos($row['request_id'], $first, $row['reference_image'])), $row);
}

// The latest message in a few words: how the repair stands, or what somebody wrote. How it
// stands is up to the request. An older one can have moved on without a message about it, and
// then the list says what the request says, not what the last message did.
function previewOf(array $row, string $role): string
{
    $after = STATE_AFTER[$row['message_type']] ?? null;
    $state = isset($row['request_id']) ? requestState($row['status'], $row['quotation_status']) : $after;
    if ($after !== null && $after !== $state) {
        return stateName($state, $role);
    }
    $isMine = $row['sender_type'] === $role;
    $price  = $row['total'] === null ? '' : ', ' . ringgit((float) $row['total']);
    return match ($row['message_type']) {
        'request'    => stateName('awaiting', $role),
        'quotation'  => ($isMine ? 'Quote sent' : 'Quote ready') . $price,
        'accepted'   => 'Quote accepted' . $price,
        'declined'   => 'Quote declined' . $price,
        'started'    => 'Repair in progress',
        'ready'      => 'Ready for collection',
        'confirmed'  => 'Collection confirmed',
        'dispatched' => 'On its way by courier',
        'completed'  => 'Repair completed',
        'cancelled'  => ucfirst(implode(' ', array_reverse(endingOf($row['sender_type'], (bool) $row['was_agreed'])))),
        'reviewed'   => 'Repair reviewed',
        'replied'    => $isMine ? 'Review answered' : 'Reply to your review',
        default      => ($isMine ? 'You: ' : '') . (excerpt((string) $row['message_text']) ?: (isVideo($row['attachment_path']) ? 'Video' : 'Photo')),
    };
}

// A message on one line, short enough for the list. With a $search, it starts near what was
// searched for.
function excerpt(string $text, string $search = ''): string
{
    $text  = trimmed(preg_replace('/\s+/u', ' ', $text) ?? '');
    $first = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY)[0] ?? '';
    $place = $first === '' ? false : mb_stripos($text, $first);
    $start = $place > 24 ? $place - 16 : 0;
    return ($start ? '…' : '') . mb_substr($text, $start, 160);
}

function isVideo(?string $path): bool
{
    return str_ends_with((string) $path, '.mp4');
}

// ---------------------------------------------------------------------
// What a conversation is about
// ---------------------------------------------------------------------
// The other person, the item or service, and the request with all its quotations and
// arrangements if there is one. $conversation comes from askedConversation().
function aboutConversation(mysqli $conn, string $role, array $conversation): array
{
    $other  = otherRole($role);
    $person = allRows($conn, "SELECT full_name, NULLIF(LENGTH(avatar), 0) AS photo_size, CRC32(avatar) AS photo_mark,
            " . ($other === 'expert' ? 'verified' : '0') . " AS is_verified, deleted_at IS NOT NULL AS is_gone
        FROM {$other}s WHERE {$other}_id = ?", [$conversation[$other . '_id']])[0];
    $key    = conversationKey($conversation, $role);
    $about  = [
        'key'     => $key,
        'started' => isset($conversation['conversation_id']),
        'role'    => $role,
        'person'  => [
            'name'     => $person['full_name'],
            'first'    => firstName($person['full_name']),
            'initials' => nameInitials($person['full_name']),
            'verified' => (bool) $person['is_verified'],
            'gone'     => (bool) $person['is_gone'],   // what was written stays, but nothing new can come
            // The mark changes with the photo, so a new one isn't taken from the cache
            'photo'    => $person['photo_size'] ? 'api/chat-file.php?' . http_build_query(array_combine(['of', 'number'], explode('-', $key)) + ['v' => $person['photo_mark']]) : null,
        ],
        'title'   => 'Earlier messages',
        'photo'   => null,
        'request' => null,
    ];

    if (isset($conversation['request_id'])) {
        $request = requestsWith($conn, 'rq.request_id = ?', [$conversation['request_id']])[0];
        $history = allRows($conn, ARRANGEMENTS . ' WHERE request_id = ? ORDER BY preference_id', [$conversation['request_id']]);
        return array_merge($about, [
            'title'   => $request['item_name'],
            'photo'   => $request['photo'],
            'href'    => $role === 'customer'
                ? "pages/my-requests.php?request={$request['request_id']}#request-{$request['request_id']}"
                : workAddress((int) $request['request_id']),
            'request' => requestForPage($request, $history, $role),
        ]);
    }

    $service = isset($conversation['service_id']) ? allRows($conn, "SELECT s.title, s.starting_price, s.category_id, ca.image_path AS category_photo,
            s.status = 'active' AND u.approval_status = 'approved' AS is_offered,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS service_photo
        FROM services s
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories ca ON ca.category_id = s.category_id
        WHERE s.service_id = ?", [$conversation['service_id']])[0] ?? null : null;
    return $service === null ? $about : array_merge($about, [
        'title'     => $service['title'],
        'photo'     => servicePhoto($service['service_photo'], $service['category_photo'], $service['title']),
        'price'     => $service['starting_price'] > 0 ? 'From ' . ringgit((float) $service['starting_price']) : 'Price on request',
        'href'      => $service['is_offered'] ? "pages/service-details.php?id={$conversation['service_id']}" : null,
        'questions' => $role === 'customer' ? commonQuestions((int) $service['category_id'], $service['title']) : [],
    ]);
}

// A request as its cards and dialogs show it, on Messages, My requests and Requests. $request is
// a row of requestsWith(), and $arrangements are those of its collection, the oldest first.
function requestForPage(array $request, array $arrangements, string $role): array
{
    $names = ['customer' => firstName($request['customer_name']), 'expert' => firstName($request['expert_name'])];
    $state = $request['state'];
    $kind  = $role === 'expert' ? workKind($request) : null;

    // Each quotation with the price of the one before it. Only the last one can be answered,
    // and only while its request waits for that.
    $quotations = [];
    foreach ($request['quotations'] as $i => $one) {
        $before = $request['quotations'][$i + 1] ?? null;
        $quotations[$one['quotation_id']] = [
            'id'       => (int) $one['quotation_id'],
            'revised'  => $one['version'] > 1,
            'total'    => ringgit((float) $one['total']),
            'previous' => $before ? ringgit((float) $before['total']) : null,
            'time'     => durationText($one['estimated_duration']),
            'items'    => array_map(fn(array $item): array => [$item['description'], ringgit((float) $item['amount'])], $one['items']),
            'note'     => $one['note'],
            'reason'   => $one['decline_reason'],
            'state'    => $one['status'] !== 'sent' ? $one['status'] : ($state === 'quoted' && $i === 0 ? 'open' : 'closed'),
        ];
    }

    $plans = [];
    foreach ($arrangements as $one) {
        [$name, $picture] = COLLECTION_METHODS[$one['method']];
        $plans[$one['preference_id']] = [
            'id'      => (int) $one['preference_id'],
            'method'  => $one['method'],
            'name'    => $name,
            'icon'    => $picture,
            'date'    => $one['preferred_date'],
            'day'     => $one['preferred_date'] === null ? null : dateInWords($one['preferred_date']),
            'mine'    => $one['proposed_by'] === $role,
            'state'   => match (true) {
                $one['status'] === 'replaced' => 'changed',
                isset($one['dispatched_at'])  => 'sent',
                default                       => $one['status'],
            },
            'words'   => arrangementState($one, $role, $names),
            'courier' => $one['courier_name'],
            'number'  => $one['tracking_number'],
        ];
    }

    return [
        'id'           => (int) $request['request_id'],
        'item'         => $request['item_name'],
        'service'      => $request['title'],
        'photo'        => $request['photo'],
        'state'        => $state,
        'badge'        => $kind ? WORK_KINDS[$kind][0] : stateName($state, $role),
        'look'         => $kind ? WORK_KINDS[$kind][1] : $state,   // of the badge
        'icon'         => REQUEST_STATES[$state]['icon'],
        'words'        => trim((string) $request['repair_description']),
        'photos'       => $request['photos'],
        'quotations'   => (object) $quotations,
        'arrangements' => (object) $plans,
        'quotation'    => isset($request['quotations'][0]) ? (int) $request['quotations'][0]['quotation_id'] : null,
        'arrangement'  => $plans ? array_key_last($plans) : null,
        // What an admin has hidden is only there for the customer, without the reply
        'review'       => $request['review_id'] === null || $request['review_is_hidden'] && $role === 'expert' ? null : [
            'rating' => (int) $request['review_rating'],
            'href'   => $role === 'expert' ? reviewAddress($request, $role) : "pages/my-requests.php?review={$request['request_id']}",
            'reply'  => $request['reply_text'] === null || $request['review_is_hidden'] ? null
                : ['text' => excerpt($request['reply_text']), 'href' => reviewAddress($request, $role)],
        ],
    ] + ($kind ? [
        // What the expert can do next, and when the customer needs the item
        'kind'   => $kind,
        'step'   => questionBefore($request),
        'needed' => $request['preferred_date'] === null ? null : dayInShort(malaysianTime($request['preferred_date'])),
    ] : []);
}

// ---------------------------------------------------------------------
// A request, from the side of its expert
// ---------------------------------------------------------------------
// Where it stands for them, more exactly than its state says: the words of its badge and their
// look (.badge-... in request-dialogs.css), and its tab on Requests
const WORK_KINDS = [
    'needs'     => ['Needs quote', 'awaiting', 'quotes'],
    'sent'      => ['Quote sent', 'completed', 'quotes'],
    'declined'  => ['Quote declined', 'quoted', 'quotes'],
    'accepted'  => ['Accepted', 'accepted', 'active'],
    'progress'  => ['In progress', 'progress', 'active'],
    'collect'   => ['Ready for collection', 'ready', 'active'],
    'send'      => ['Ready to send', 'ready', 'active'],
    'away'      => ['On its way', 'ready', 'active'],
    'completed' => ['Completed', 'completed', 'closed'],
    'refused'   => ['Declined', 'cancelled', 'closed'],
    'cancelled' => ['Cancelled', 'cancelled', 'closed'],
];

function workKind(array $request): string
{
    return match ($request['state']) {
        'awaiting'  => $request['quotations'] ? 'declined' : 'needs',
        'quoted'    => 'sent',
        'ready'     => wayBack($request['wish']),
        'cancelled' => endingOf($request['cancelled_by'], (bool) $request['was_agreed'])[0] === 'declined' ? 'refused' : 'cancelled',
        default     => $request['state'],
    };
}

// Where the expert finds it, with its details open. With "&quote=1" their quote opens too.
function workAddress(int $requestId, string $more = ''): string
{
    return "pages/my-requests-expert.php?request=$requestId$more#request-$requestId";
}

// What the customer calls the item. Very old requests may not have a name for it.
function itemName(array $request): string
{
    return trim((string) $request['item_name']) ?: $request['title'];
}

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

// What the expert is asked before the next step of a repair, or null if there is none. The
// customer hears of each step at once, and none can be taken back. "talk" is there where the
// customer knows what the expert waits for: the page then offers to ask them.
function questionBefore(array $request): ?array
{
    [$item, $isMany] = itemInQuestion(itemName($request));
    $first = firstName($request['customer_name']);
    $is    = $isMany ? 'Are' : 'Is';
    $it    = $isMany ? 'them' : 'it';
    $over  = "This closes the repair, and $first can then leave a review.";

    return match (workKind($request)) {
        'accepted' => [
            'status' => 'In Progress',
            'button' => 'Start repair',
            'title'  => "$is the $item here?",
            'text'   => match ($request['handover_method']) {
                'drop_off' => "Start once $first has dropped $it off. They’ll be told that you’ve started.",
                'courier'  => "Start once the courier has brought $it. $first will be told that you’ve started.",
                default    => "Start once you have $it, as agreed in your chat. $first will be told that you’ve started.",
            },
            'yes'    => 'Yes, start repair',
            'talk'   => true,
        ],
        'progress' => [
            'status' => 'Ready for Collection',
            'button' => 'Mark as ready',
            'title'  => "$is the $item ready?",
            'text'   => "$first will be told that " . ($isMany ? 'they’re' : 'it’s') . ' ready to collect.',
            'yes'    => 'Yes, mark as ready',
            'talk'   => false,
        ],
        // The owner gets it from the expert
        'collect' => [
            'status' => 'Completed',
            'button' => 'Mark as collected',
            'title'  => "Collected by $first?",
            'text'   => $over,
            'yes'    => "Yes, $first has $it",
            'talk'   => false,
        ],
        // The courier has it, and that alone doesn't mean that it has arrived
        'away' => [
            'status' => 'Completed',
            'button' => 'Mark as delivered',
            'title'  => "Delivered to $first?",
            'text'   => "Only say yes once $first has $it. $over",
            'yes'    => "Yes, $first has $it",
            'talk'   => true,
        ],
        default => null,
    };
}

// What the dialogs of a repair know of it, for its expert (request-dialogs.js, quote-editor.js)
function aboutWork(array $request): array
{
    return [
        'role'    => 'expert',
        'person'  => ['name' => $request['customer_name'], 'first' => firstName($request['customer_name'])],
        'request' => requestForPage($request, array_filter([$request['wish']]), 'expert'),
    ];
}

// Where the review of a request is: among those that its expert replies to, or where everybody
// sees it
function reviewAddress(array $request, string $role): string
{
    $page = $role === 'expert' ? 'pages/my-reviews.php?' : "pages/expert-review.php?expert_id={$request['expert_id']}&";
    return "{$page}review={$request['review_id']}#review-{$request['review_id']}";
}

// What the dialogs of a repair know of it, for its customer (request-dialogs.js and
// review-dialogs.js). $review is its review, or null (reviewsWith). An expert who isn't
// approved has no page where a review could appear.
function aboutRepair(array $request, ?array $review): array
{
    return [
        'role'       => 'customer',
        'person'     => ['name' => $request['expert_name'], 'first' => $request['first_name']],
        'request'    => requestForPage($request, array_filter([$request['wish']]), 'customer'),
        'review'     => $review ? array_intersect_key($review, array_flip(['review_id', 'stamp', 'rating', 'comment', 'tags', 'media', 'before', 'is_hidden'])) : null,
        'hasProfile' => (bool) $request['has_profile'],
    ];
}

// ---------------------------------------------------------------------
// Its messages
// ---------------------------------------------------------------------
// The last messages of a conversation, or those $before a number, or everything $after one,
// always with the oldest first. "more" says whether there are older ones.
function conversationMessages(mysqli $conn, ?int $conversationId, string $role, string $firstName, ?int $before = null, ?int $after = null): array
{
    $range = match (true) {
        $after !== null  => ['AND message_id > ? ORDER BY message_id', [$after]],
        $before !== null => ['AND message_id < ? ORDER BY message_id DESC LIMIT ' . (MESSAGES_AT_ONCE + 1), [$before]],
        default          => ['ORDER BY message_id DESC LIMIT ' . (MESSAGES_AT_ONCE + 1), []],
    };
    $rows = $conversationId === null ? [] : allRows($conn, MESSAGES . " WHERE conversation_id = ? {$range[0]}", [$conversationId, ...$range[1]]);

    $hasMore = $after === null && count($rows) > MESSAGES_AT_ONCE;
    if ($after === null) {
        $rows = array_reverse(array_slice($rows, 0, MESSAGES_AT_ONCE));
    }
    return [
        'messages' => array_map(fn(array $row): array => messageForPage($row, $role, $firstName), $rows),
        'more'     => $hasMore,
    ];
}

const MESSAGES = 'SELECT message_id, sender_type, message_type, message_text, attachment_path, quotation_id, preference_id,
        send_key, UNIX_TIMESTAMP(sent_at) AS sent_at, ' . WAS_AGREED . ' AS was_agreed
    FROM messages LEFT JOIN repair_requests rq ON rq.request_id = messages.request_id';

// One message. "line" is what happened, in words. The words of a card aren't here: the page
// takes them from the quotation or arrangement whose number is. "sent" is the key that the
// sender's browser made up, so that it knows its own message again.
function messageForPage(array $row, string $role, string $firstName): array
{
    $type   = $row['message_type'];
    $isMine = $row['sender_type'] === $role;
    $leads  = ['quotation' => $row['quotation_id'], 'arrangement' => $row['preference_id']];

    $message = ['id' => (int) $row['message_id'], 'type' => $type, 'mine' => $isMine, 'time' => (int) $row['sent_at']];
    if (in_array($type, ['text', 'collection', 'cancelled'], true)) {
        $message['text'] = (string) $row['message_text'];
    }
    if ($isMine && $type === 'text' && $row['send_key'] !== null) {
        $message['sent'] = $row['send_key'];
    }
    if ($type !== 'text') {
        $message['line'] = ($isMine ? 'You' : $firstName) . ' '
            . ($type === 'cancelled' ? implode(' the ', endingOf($row['sender_type'], (bool) $row['was_agreed'])) : EVENT_WORDS[$type]);
    }
    if ($row['attachment_path'] !== null) {
        $message += ['file' => "api/chat-file.php?message={$row['message_id']}", 'video' => isVideo($row['attachment_path'])];
    }
    return $message + array_map('intval', array_filter($leads));
}

// The last message of mine that the other one has read
function lastRead(mysqli $conn, ?int $conversationId, string $role): int
{
    return $conversationId === null ? 0 : (int) allRows($conn, 'SELECT MAX(message_id) AS number FROM messages
        WHERE conversation_id = ? AND is_read = TRUE AND sender_type = ?', [$conversationId, $role])[0]['number'];
}

// ---------------------------------------------------------------------
// Writing
// ---------------------------------------------------------------------
// Somebody writes: a text, a photo or video, or both in one message. The first message starts
// the conversation. $file says what came with it (sentAttachment), but only once it is clear
// that this message hasn't arrived before. Returns it as the page gets it.
function writeMessage(mysqli $conn, array $conversation, string $role, string $text, ?string $key, ?callable $file = null): array
{
    if (mb_strlen($text) > MESSAGE_LENGTH) {
        throw new Refusal('Please use up to ' . number_format(MESSAGE_LENGTH) . ' characters.', 422);
    }
    $row = $key === null ? null : allRows($conn, MESSAGES . ' WHERE conversation_id = ? AND sender_type = ? AND send_key = ?', [
        $conversation['conversation_id'], $role, $key,
    ])[0] ?? null;

    if (!$row) {
        $other = otherRole($role);
        if (allRows($conn, "SELECT 1 FROM {$other}s WHERE {$other}_id = ? AND deleted_at IS NOT NULL", [$conversation[$other . '_id']])) {
            throw new Refusal("This $other isn’t on Mendly any more.", 409);
        }
        $file = $file ? $file() : null;
        if ($text === '' && !$file) {
            throw new Refusal('Please write a message or add a photo.', 422);
        }
        $number = savingFiles($conn, function (array &$paths) use ($conn, $conversation, $role, $text, $key, $file): int {
            return saveMessage($conn, startConversation($conn, $conversation), [
                'sender_type' => $role,
                'sender_id'   => $conversation[$role . '_id'],
                'text'        => $text,
                'send_key'    => $key,
            ], $file, $paths)[0];
        });
        $row = allRows($conn, MESSAGES . ' WHERE message_id = ?', [$number])[0];
    }
    return ['message' => messageForPage($row, $role, '')];
}
