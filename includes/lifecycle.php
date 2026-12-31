<?php
// The way of a repair, from the request to the review: its six stages, the quotation that
// the customer accepts or declines, and who may take the next step. Every page and endpoint
// that changes a request does it through here, so the same rules count everywhere:
//
//   Submitted -> Quoted -> Accepted -> In progress -> Ready for collection -> Completed
//
// "Quoted" is no status of its own in the database. It is a request that is still 'Pending'
// and whose last quotation waits for an answer. The customer's yes makes it 'Accepted', and
// no work starts before that. Mendly takes no money: the two arrange the payment in the chat.
require_once __DIR__ . '/chat.php';       // sendAutoMessage()
require_once __DIR__ . '/browse.php';     // ringgit(), durationText()
require_once __DIR__ . '/requests.php';   // the photos and dates of a request

const REQUEST_STAGES = ['Submitted', 'Quoted', 'Accepted', 'In progress', 'Ready for collection', 'Completed'];

// Where a request stands, as the customer sees it: the words and the icon of its badge, its
// stage (counted from 0), and its turn when what needs an answer comes first
const REQUEST_STATES = [
    'awaiting'  => ['name' => 'Awaiting quote',       'icon' => 'clock',        'stage' => 0, 'turn' => 3],
    'quoted'    => ['name' => 'Quote ready',          'icon' => 'file-text',    'stage' => 1, 'turn' => 1],
    'accepted'  => ['name' => 'Accepted',             'icon' => 'check',        'stage' => 2, 'turn' => 3],
    'progress'  => ['name' => 'In progress',          'icon' => 'wrench',       'stage' => 3, 'turn' => 3],
    'ready'     => ['name' => 'Ready for collection', 'icon' => 'shopping-bag', 'stage' => 4, 'turn' => 2],
    'completed' => ['name' => 'Completed',            'icon' => 'verified',     'stage' => 5, 'turn' => 4],
    'cancelled' => ['name' => 'Cancelled',            'icon' => 'circle-x',     'stage' => null, 'turn' => 4],
];

// What an expert can do next with a request. 'Accepted' isn't here, because that is up to
// the customer.
const EXPERT_STEPS = [
    'Pending'              => ['Cancelled'],
    'Accepted'             => ['In Progress', 'Cancelled'],
    'In Progress'          => ['Ready for Collection', 'Cancelled'],
    'Ready for Collection' => ['Completed'],
];

// Which column says when a request got there
const STEP_TIMES = [
    'Accepted'             => 'accepted_at',
    'In Progress'          => 'started_at',
    'Ready for Collection' => 'ready_at',
    'Completed'            => 'completed_at',
    'Cancelled'            => 'cancelled_at',
];

// How a finished repair can come back: its name and icon
const COLLECTION_METHODS = [
    'pick_up' => ['Pick up', 'store'],
    'courier' => ['Courier', 'package'],
];

// The most that fits: the parts of a quotation, the amount of each in sen, and the letters
// of each text
const QUOTATION_ITEMS   = 10;
const QUOTATION_SEN     = 9999999;   // RM 99,999.99
const QUOTATION_LENGTHS = ['description' => 150, 'estimated_duration' => 50, 'decline_reason' => 500];
const COLLECTION_LENGTH = 1000;

// ---------------------------------------------------------------------
// Where a request stands
// ---------------------------------------------------------------------
// $quotation is the status of its last quotation, if it has one
function requestState(?string $status, ?string $quotation): string
{
    return match ($status) {
        'Accepted'             => 'accepted',
        'In Progress'          => 'progress',
        'Ready for Collection' => 'ready',
        'Completed'            => 'completed',
        'Cancelled'            => 'cancelled',
        default                => $quotation === 'sent' ? 'quoted' : 'awaiting',
    };
}

// "Grace" for Grace Ng
function firstName(string $name): string
{
    return strtok(trim($name), ' ') ?: $name;
}

// The quotations of some requests: request_id => [the last one, the one before, ...], each
// with its "items". The times are UNIX times, or null if they aren't known.
function quotationsOf(mysqli $conn, array $requestIds): array
{
    if (!$requestIds) {
        return [];
    }
    $marks = implode(', ', array_fill(0, count($requestIds), '?'));
    $rows  = allRows($conn, "SELECT quotation_id, request_id, version, total, estimated_duration, status, decline_reason,
            UNIX_TIMESTAMP(sent_at) AS sent_at, UNIX_TIMESTAMP(accepted_at) AS accepted_at, UNIX_TIMESTAMP(declined_at) AS declined_at
        FROM quotations WHERE request_id IN ($marks) ORDER BY version DESC", $requestIds);

    $items = [];
    foreach (allRows($conn, "SELECT i.quotation_id, i.description, i.amount
        FROM quotation_items i INNER JOIN quotations q ON q.quotation_id = i.quotation_id
        WHERE q.request_id IN ($marks) ORDER BY i.display_order, i.item_id", $requestIds) as $item) {
        $items[$item['quotation_id']][] = $item;
    }

    $quotations = [];
    foreach ($rows as $row) {
        $quotations[$row['request_id']][] = $row + ['items' => $items[$row['quotation_id']] ?? []];
    }
    return $quotations;
}

function lastQuotation(mysqli $conn, int $requestId): ?array
{
    return quotationsOf($conn, [$requestId])[$requestId][0] ?? null;
}

// The repairs that a customer and an expert have together, the newest first, with what tells
// them apart in the chat
function requestsOfPair(mysqli $conn, int $customerId, int $expertId): array
{
    $rows = allRows($conn, "SELECT rq.request_id, rq.item_name, rq.status, s.title, c.image_path AS category_photo,
            (SELECT image_path FROM request_images WHERE request_id = rq.request_id ORDER BY display_order, image_id LIMIT 1) AS own_photo,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS service_photo,
            (SELECT status FROM quotations WHERE request_id = rq.request_id ORDER BY version DESC LIMIT 1) AS quotation
        FROM repair_requests rq
        INNER JOIN services s ON s.service_id = rq.service_id
        INNER JOIN categories c ON c.category_id = s.category_id
        WHERE rq.customer_id = ? AND s.expert_id = ?
        ORDER BY rq.request_id DESC", [$customerId, $expertId]);

    return array_map(fn(array $row): array => [
        'request_id' => (int) $row['request_id'],
        'item'       => $row['item_name'],
        'photo'      => itemPhoto($row['own_photo'], $row),
        'state'      => REQUEST_STATES[requestState($row['status'], $row['quotation'])]['name'],
    ], $rows);
}

// Every request of a customer, the newest first, with all that My requests shows of it: the
// columns of the request and its service, and
//   state, first_name (of the expert), photo (for the card), photos (the customer's own),
//   quotations (the last one first), wish (how it is to be collected)
function requestsOfCustomer(mysqli $conn, int $customerId): array
{
    // An expert can only be written to while they are approved, or in a chat that is there
    // already (see api/chat-send.php)
    $requests = allRows($conn, "SELECT rq.*, r.review_id,
            UNIX_TIMESTAMP(rq.request_date) AS submitted_time,
            UNIX_TIMESTAMP(rq.completed_at) AS completed_time,
            UNIX_TIMESTAMP(rq.cancelled_at) AS cancelled_time,
            s.title, s.starting_price,
            s.status = 'active' AND u.approval_status = 'approved' AS is_offered,
            u.expert_id, u.full_name AS expert_name,
            u.approval_status = 'approved' OR EXISTS (
                SELECT 1 FROM conversations WHERE customer_id = rq.customer_id AND expert_id = u.expert_id
            ) AS can_write,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS service_photo,
            c.image_path AS category_photo
        FROM repair_requests rq
        INNER JOIN services s ON s.service_id = rq.service_id
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN reviews r ON r.request_id = rq.request_id
        WHERE rq.customer_id = ?
        ORDER BY rq.request_id DESC", [$customerId]);

    $numbers    = array_column($requests, 'request_id');
    $quotations = quotationsOf($conn, $numbers);
    $wishes     = collectionWishes($conn, $numbers);

    // The photos of all requests in one query. A file may be gone.
    $photos = [];
    foreach (allRows($conn, 'SELECT ri.request_id, ri.image_path
        FROM request_images ri
        INNER JOIN repair_requests rq ON rq.request_id = ri.request_id
        WHERE rq.customer_id = ?
        ORDER BY ri.display_order, ri.image_id', [$customerId]) as $photo) {
        if (is_file(__DIR__ . '/../' . $photo['image_path'])) {
            $photos[$photo['request_id']][] = $photo['image_path'];
        }
    }

    return array_map(function (array $request) use ($quotations, $wishes, $photos): array {
        $number = $request['request_id'];
        return $request + [
            'state'      => requestState($request['status'], $quotations[$number][0]['status'] ?? null),
            'first_name' => firstName($request['expert_name']),
            'photo'      => itemPhoto($photos[$number][0] ?? null, $request),
            'photos'     => $photos[$number] ?? [],
            'quotations' => $quotations[$number] ?? [],
            'wish'       => $wishes[$number] ?? null,
        ];
    }, $requests);
}

// ---------------------------------------------------------------------
// Changing a request
// ---------------------------------------------------------------------
// All of these run in a transaction and begin with this: the request is locked until the
// end, so two clicks, two tabs or two people can't change it at the same moment. Only the
// two people of a request get it. Everybody else hears the same as for one that isn't there.
function lockRequest(mysqli $conn, int $requestId, string $role, int $userId): array
{
    allRows($conn, 'SELECT request_id FROM repair_requests WHERE request_id = ? FOR UPDATE', [$requestId]);
    $request = allRows($conn, "SELECT rq.request_id, rq.customer_id, rq.item_name, s.expert_id, u.full_name AS expert_name,
            COALESCE(NULLIF(rq.status, ''), 'Pending') AS status
        FROM repair_requests rq
        INNER JOIN services s ON s.service_id = rq.service_id
        INNER JOIN experts u ON u.expert_id = s.expert_id
        WHERE rq.request_id = ?", [$requestId])[0] ?? null;

    if (!$request || (int) $request[$role . '_id'] !== $userId) {
        throw new Refusal('Not your request', 403);
    }
    return $request;
}

function setStatus(mysqli $conn, array $request, string $status): void
{
    runSql($conn, 'UPDATE repair_requests SET status = ?, ' . STEP_TIMES[$status] . ' = CURRENT_TIMESTAMP WHERE request_id = ?', [
        $status, $request['request_id'],
    ]);
}

// The expert takes the next step, or cancels
function takeStep(mysqli $conn, int $expertId, int $requestId, string $status): void
{
    inTransaction($conn, function () use ($conn, $expertId, $requestId, $status): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        if ($request['status'] === 'Pending' && $status === 'Accepted') {
            throw new Refusal('Please send a quotation. The request is accepted once the customer agrees to it.', 409);
        }
        if (!in_array($status, EXPERT_STEPS[$request['status']] ?? [], true)) {
            throw new Refusal("A request that is {$request['status']} can't be moved to {$status}.", 409);
        }
        // No work without a yes. Only requests from before there were quotations have none.
        $quotation = lastQuotation($conn, $requestId);
        if ($status === 'In Progress' && $quotation && $quotation['status'] !== 'accepted') {
            throw new Refusal('The customer hasn’t accepted your quotation yet.', 409);
        }

        setStatus($conn, $request, $status);
        $item = $request['item_name'];
        sendAutoMessage($conn, $request, match ($status) {
            'In Progress'          => "🔧 Your repair request for {$item} is now In Progress — our expert has started repairing it.",
            'Ready for Collection' => "📦 Good news — your {$item} is repaired and ready for collection.",
            'Completed'            => "🎉 Your repair request for {$item} is marked Completed. Thanks for using Mendly!",
            'Cancelled'            => "❌ Your repair request for {$item} has been cancelled. Reach out in chat if you have any questions.",
        });
    });
}

// The customer takes a request back. That is possible until they have accepted a quotation;
// after that they ask the expert.
function cancelRequest(mysqli $conn, int $customerId, int $requestId): void
{
    inTransaction($conn, function () use ($conn, $customerId, $requestId): void {
        $request = lockRequest($conn, $requestId, 'customer', $customerId);
        if ($request['status'] !== 'Pending') {
            throw new Refusal('That request can no longer be cancelled.', 409);
        }
        setStatus($conn, $request, 'Cancelled');
        sendAutoMessage($conn, $request, "❌ I've cancelled my repair request for {$request['item_name']}.", 'customer');
    });
}

// ---------------------------------------------------------------------
// Quotations
// ---------------------------------------------------------------------
// An amount as somebody types it ("45", "RM 1,250.50"), in sen. Null if it can't be one.
// The page uses the same rule (amountInSen in assets/js/my-requests-expert.js).
function amountInSen(string $typed): ?int
{
    $number = preg_replace('/^RM\s*/i', '', trimmed($typed));
    if (!preg_match('/^(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?$/D', $number, $part)) {
        return null;
    }
    $ringgit = str_replace(',', '', $part[1]);
    return strlen($ringgit) > 8 ? null : (int) $ringgit * 100 + (int) str_pad($part[2] ?? '', 2, '0');
}

// The quotation in the expert's form: its parts, the time it takes, and what is wrong with
// them (field => message). A part that was left empty isn't one.
function sentQuotation(): array
{
    $words    = is_array($_POST['description'] ?? null) ? array_values($_POST['description']) : [];
    $amounts  = is_array($_POST['amount'] ?? null) ? array_values($_POST['amount']) : [];
    $items    = [];
    $mistakes = [];
    foreach ($words as $i => $text) {
        $text   = is_string($text) ? trimmed(mb_scrub($text)) : '';
        $amount = is_string($amounts[$i] ?? null) ? trimmed(mb_scrub($amounts[$i])) : '';
        if ($text === '' && $amount === '') {
            continue;
        }
        $sen = amountInSen($amount);
        if ($text === '') {
            $mistakes["description-$i"] = 'Please say what this is for.';
        } elseif (mb_strlen($text) > QUOTATION_LENGTHS['description']) {
            $mistakes["description-$i"] = 'Please use up to ' . QUOTATION_LENGTHS['description'] . ' characters.';
        }
        if (!$sen) {
            $mistakes["amount-$i"] = 'Please enter an amount in RM, for example 45 or 45.50.';
        } elseif ($sen > QUOTATION_SEN) {
            $mistakes["amount-$i"] = 'Please enter up to ' . plainRinggit(QUOTATION_SEN / 100) . '.';
        }
        $items[] = ['description' => $text, 'sen' => (int) $sen];
    }
    if (!$items) {
        $mistakes['description-0'] = 'Please say what you’ll do, and what it costs.';
    } elseif (count($items) > QUOTATION_ITEMS) {
        $mistakes['form'] = 'Please use up to ' . QUOTATION_ITEMS . ' parts.';
    }

    $duration = sentText('estimated_duration');
    if ($duration === '') {
        $mistakes['estimated_duration'] = 'Please say how long the repair takes.';
    } elseif (mb_strlen($duration) > QUOTATION_LENGTHS['estimated_duration']) {
        $mistakes['estimated_duration'] = 'Please use up to ' . QUOTATION_LENGTHS['estimated_duration'] . ' characters.';
    }
    return [$items, $duration, $mistakes];
}

// 4550 sen are "45.50", as the database keeps it. Whole numbers all the way, so no cent is
// lost in a sum.
function senInRinggit(int $sen): string
{
    return sprintf('%d.%02d', intdiv($sen, 100), $sen % 100);
}

// Sends a quotation to the customer. $basedOn is the version that the expert's page knew (0
// for none): after a second click, or in an older tab, it isn't the last one any more.
function sendQuotation(mysqli $conn, int $expertId, int $requestId, int $basedOn, array $items, string $duration): void
{
    inTransaction($conn, function () use ($conn, $expertId, $requestId, $basedOn, $items, $duration): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        if ($request['status'] !== 'Pending') {
            throw new Refusal('This request no longer takes a quotation. Please reload the page.', 409);
        }
        $last = lastQuotation($conn, $requestId);
        if ((int) ($last['version'] ?? 0) !== $basedOn) {
            throw new Refusal('A newer quotation was sent already. Please reload the page.', 409);
        }

        if (($last['status'] ?? null) === 'sent') {
            runSql($conn, "UPDATE quotations SET status = 'replaced' WHERE quotation_id = ?", [$last['quotation_id']]);
        }
        $total = senInRinggit(array_sum(array_column($items, 'sen')));
        runSql($conn, 'INSERT INTO quotations (request_id, version, total, estimated_duration, sent_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)', [
            $requestId, $basedOn + 1, $total, $duration,
        ]);
        $quotationId = mysqli_insert_id($conn);
        foreach ($items as $i => $item) {
            runSql($conn, 'INSERT INTO quotation_items (quotation_id, description, amount, display_order) VALUES (?, ?, ?, ?)', [
                $quotationId, $item['description'], senInRinggit($item['sen']), $i + 1,
            ]);
        }

        $what = $last ? 'Your new quotation' : 'Your quotation';
        sendAutoMessage($conn, $request, "🧾 {$what} for {$request['item_name']} is ready: " . plainRinggit((float) $total)
            . ', estimated repair time ' . durationText($duration) . '. You can review it on My requests.');
    });
}

// The customer's yes or no to a quotation. Only the last one can be answered, and only once.
// The same answer again (a second click, or another try after the connection broke) changes
// nothing. A no leaves the request open, so that the expert can send another quotation.
function answerQuotation(mysqli $conn, int $customerId, int $requestId, int $quotationId, bool $isYes, string $reason = ''): void
{
    inTransaction($conn, function () use ($conn, $customerId, $requestId, $quotationId, $isYes, $reason): void {
        $request = lockRequest($conn, $requestId, 'customer', $customerId);
        $last    = lastQuotation($conn, $requestId);
        $isLast  = $last && (int) $last['quotation_id'] === $quotationId;
        if ($isLast && $last['status'] === ($isYes ? 'accepted' : 'declined')) {
            return;
        }
        if ($request['status'] !== 'Pending') {
            throw new Refusal('This request has moved on, so its quote can’t be answered any more.', 409);
        }
        if (!$isLast) {
            throw new Refusal(firstName($request['expert_name']) . ' has sent a new quote. Please check it before you answer.', 409);
        }
        if ($last['status'] !== 'sent') {
            throw new Refusal('You’ve already answered this quote.', 409);
        }

        $price = plainRinggit((float) $last['total']);
        if ($isYes) {
            runSql($conn, "UPDATE quotations SET status = 'accepted', accepted_at = CURRENT_TIMESTAMP WHERE quotation_id = ?", [$quotationId]);
            runSql($conn, 'UPDATE repair_requests SET quoted_price = ? WHERE request_id = ?', [$last['total'], $requestId]);
            setStatus($conn, $request, 'Accepted');
            $text = "✅ I've accepted the quotation of {$price} for {$request['item_name']}.";
        } else {
            runSql($conn, "UPDATE quotations SET status = 'declined', declined_at = CURRENT_TIMESTAMP, decline_reason = ? WHERE quotation_id = ?", [
                $reason === '' ? null : $reason, $quotationId,
            ]);
            $text = "❌ I've declined the quotation of {$price} for {$request['item_name']}." . ($reason === '' ? '' : "\nReason: {$reason}");
        }
        sendAutoMessage($conn, $request, $text, 'customer');
    });
}

// "RM 45" with an ordinary space, for the chat
function plainRinggit(float $price): string
{
    return str_replace("\u{a0}", ' ', ringgit($price));
}

// ---------------------------------------------------------------------
// Collection
// ---------------------------------------------------------------------
// Keeps how the customer would like to get the item back, and sends their message to the
// expert. That is a question: nothing is confirmed by it, and the request stays where it is.
// Returns the conversation.
function arrangeCollection(mysqli $conn, int $customerId, int $requestId, string $method, ?string $date, string $text, string $key): int
{
    return inTransaction($conn, function () use ($conn, $customerId, $requestId, $method, $date, $text, $key): int {
        $request        = lockRequest($conn, $requestId, 'customer', $customerId);
        $conversationId = conversationOf($conn, $customerId, (int) $request['expert_id']);
        [$messageId, $isNew] = saveMessage($conn, $conversationId, [
            'sender_type' => 'customer',
            'sender_id'   => $customerId,
            'text'        => $text,
            'request_id'  => $requestId,
            'send_key'    => $key,
        ]);
        if ($isNew) {
            if ($request['status'] !== 'Ready for Collection') {
                throw new Refusal('This item isn’t ready for collection.', 409);
            }
            runSql($conn, 'INSERT INTO collection_preferences (request_id, method, preferred_date, message_id) VALUES (?, ?, ?, ?)', [
                $requestId, $method, $date, $messageId,
            ]);
        }
        return $conversationId;
    });
}

// What they asked for last, for some requests: request_id => ["method", "preferred_date"]
function collectionWishes(mysqli $conn, array $requestIds): array
{
    if (!$requestIds) {
        return [];
    }
    $marks = implode(', ', array_fill(0, count($requestIds), '?'));
    return array_column(allRows($conn, "SELECT request_id, method, preferred_date FROM collection_preferences
        WHERE preference_id IN (SELECT MAX(preference_id) FROM collection_preferences WHERE request_id IN ($marks) GROUP BY request_id)", $requestIds), null, 'request_id');
}

// "Courier, 20 February 2027", or just "Courier"
function collectionInWords(array $wish): string
{
    return COLLECTION_METHODS[$wish['method']][0] . ($wish['preferred_date'] !== null ? ', ' . dateInWords($wish['preferred_date']) : '');
}
