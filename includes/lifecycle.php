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
//
// Every step leaves a message in the conversation of the request, in the same transaction. The
// message only says what happened, and leads to the quotation or arrangement it is about.
require_once __DIR__ . '/chat.php';       // saveMessage(), saveEvent()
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

// The next step that an expert can take. A request that is still pending has none, because
// that is up to the customer.
const EXPERT_STEPS = [
    'Accepted'             => 'In Progress',
    'In Progress'          => 'Ready for Collection',
    'Ready for Collection' => 'Completed',
];

// Until the work starts they can also say no: they decline a request, or cancel a repair that
// was agreed (refuseRequest)
const EXPERT_CAN_REFUSE = ['Pending', 'Accepted'];

// Which column says when a request got there
const STEP_TIMES = [
    'Accepted'             => 'accepted_at',
    'In Progress'          => 'started_at',
    'Ready for Collection' => 'ready_at',
    'Completed'            => 'completed_at',
    'Cancelled'            => 'cancelled_at',
];

// Which message the expert's steps leave in the conversation
const STEP_MESSAGES = [
    'In Progress'          => 'started',
    'Ready for Collection' => 'ready',
    'Completed'            => 'completed',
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
const QUOTATION_LENGTHS = ['description' => 150, 'estimated_duration' => 50, 'note' => 500, 'decline_reason' => 500];
const REASON_LENGTH     = 500;   // why an expert says no
const COLLECTION_LENGTH = 1000;
const COURIER_LENGTH    = 60;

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

// Who somebody was that has deleted their account (deleteExpert in expert-account.php, and
// deleteCustomer in customer-account.php)
const FORMER_EXPERT   = 'Former expert';
const FORMER_CUSTOMER = 'Former customer';

// "Grace" for Grace Ng
function firstName(string $name): string
{
    return in_array($name, [FORMER_EXPERT, FORMER_CUSTOMER], true) ? $name : (strtok(trim($name), ' ') ?: $name);
}

// The quotations of some requests: request_id => [the last one, the one before, ...], each
// with its "items". The times are UNIX times, or null if they aren't known.
function quotationsOf(mysqli $conn, array $requestIds): array
{
    if (!$requestIds) {
        return [];
    }
    $marks = implode(', ', array_fill(0, count($requestIds), '?'));
    $rows  = allRows($conn, "SELECT quotation_id, request_id, version, total, estimated_duration, status, note, decline_reason,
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

// The requests that $where finds, with all that the pages show of them: the columns of the
// request and its service, both names, and
//   state, first_name (of the expert), photo (for the card), photos (the customer's own),
//   quotations (the last one first), wish (how it is to be collected),
//   was_agreed (WAS_AGREED), cancelled_by ('customer' or 'expert') and cancel_reason, as far
//   as that is on record
function requestsWith(mysqli $conn, string $where, array $values): array
{
    $requests = allRows($conn, "SELECT rq.*, r.review_id, r.rating AS review_rating, r.hidden_at IS NOT NULL AS review_is_hidden, a.reply_text,
            UNIX_TIMESTAMP(rq.request_date) AS submitted_time,
            UNIX_TIMESTAMP(rq.completed_at) AS completed_time,
            UNIX_TIMESTAMP(rq.cancelled_at) AS cancelled_time,
            " . WAS_AGREED . " AS was_agreed,
            s.title, s.starting_price,
            s.status = 'active' AND u.approval_status = 'approved' AS is_offered,
            u.approval_status = 'approved' AS has_profile, u.deleted_at IS NOT NULL AS is_gone,
            cu.deleted_at IS NOT NULL AS customer_is_gone,
            u.expert_id, u.full_name AS expert_name, cu.full_name AS customer_name,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS service_photo,
            c.image_path AS category_photo
        FROM repair_requests rq
        INNER JOIN customers cu ON cu.customer_id = rq.customer_id
        INNER JOIN services s ON s.service_id = rq.service_id
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN reviews r ON r.request_id = rq.request_id
        LEFT JOIN review_replies a ON a.review_id = r.review_id
        WHERE $where", $values);

    $numbers    = array_column($requests, 'request_id');
    $quotations = quotationsOf($conn, $numbers);
    $wishes     = collectionWishes($conn, $numbers);

    // The photos of all requests in one query
    $photos = [];
    foreach (allRows($conn, "SELECT ri.request_id, ri.image_id, ri.image_path
        FROM request_images ri
        INNER JOIN repair_requests rq ON rq.request_id = ri.request_id
        WHERE $where
        ORDER BY ri.display_order, ri.image_id", $values) as $photo) {
        $photos[$photo['request_id']][$photo['image_id']] = $photo['image_path'];
    }

    // Who has cancelled, and why, is in the conversation
    $ends      = [];
    $cancelled = array_column(array_filter($requests, fn(array $request): bool => $request['status'] === 'Cancelled'), 'request_id');
    if ($cancelled) {
        $marks = implode(', ', array_fill(0, count($cancelled), '?'));
        $ends  = array_column(allRows($conn, "SELECT request_id, sender_type, message_text
            FROM messages WHERE message_type = 'cancelled' AND request_id IN ($marks)", $cancelled), null, 'request_id');
    }

    return array_map(function (array $request) use ($quotations, $wishes, $photos, $ends): array {
        $number = $request['request_id'];
        $own    = array_keys(customerPhotos($number, $photos[$number] ?? [], $request['reference_image']));
        return $request + [
            'state'         => requestState($request['status'], $quotations[$number][0]['status'] ?? null),
            'first_name'    => firstName($request['expert_name']),
            'photo'         => itemPhoto($own[0] ?? null, $request),
            'photos'        => $own,
            'quotations'    => $quotations[$number] ?? [],
            'wish'          => $wishes[$number] ?? null,
            'cancelled_by'  => $ends[$number]['sender_type'] ?? null,
            'cancel_reason' => $ends[$number]['message_text'] ?? null,
        ];
    }, $requests);
}

// Has a request (rq) ever been accepted? Before there were quotations, the expert did that
// together with a price, and nobody noted when.
const WAS_AGREED = '(rq.accepted_at IS NOT NULL OR rq.quoted_price IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM quotations WHERE request_id = rq.request_id))';

// What has happened to what, if a request ends without a repair: an expert declines a request,
// or cancels a repair that was agreed. A customer can only take back a request. $by is null if
// nobody has noted who it was.
function endingOf(?string $by, bool $wasAgreed): array
{
    return match (true) {
        $by !== 'expert' => ['cancelled', 'request'],
        $wasAgreed       => ['cancelled', 'repair'],
        default          => ['declined', 'request'],
    };
}

// The same as a sentence for the one who reads it ($role): "Sarah declined this request"
function endingInWords(array $request, string $role): string
{
    $by = $request['cancelled_by'];
    [$done, $what] = endingOf($by, (bool) $request['was_agreed']);
    return $by === null ? "This $what was $done" : ($by === $role ? 'You' : firstName($request[$by . '_name'])) . " $done this $what";
}

// Every request of a customer, for My requests
function requestsOfCustomer(mysqli $conn, int $customerId): array
{
    return requestsWith($conn, 'rq.customer_id = ?', [$customerId]);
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
    $request = allRows($conn, "SELECT rq.request_id, rq.customer_id, rq.item_name, s.expert_id,
            u.full_name AS expert_name, c.full_name AS customer_name,
            COALESCE(NULLIF(rq.status, ''), 'Pending') AS status
        FROM repair_requests rq
        INNER JOIN services s ON s.service_id = rq.service_id
        INNER JOIN experts u ON u.expert_id = s.expert_id
        INNER JOIN customers c ON c.customer_id = rq.customer_id
        WHERE rq.request_id = ?", [$requestId])[0] ?? null;

    if (!$request || (int) $request[$role . '_id'] !== $userId) {
        throw new Refusal('Not your request', 403);
    }
    return $request;
}

function setStatus(mysqli $conn, array $request, string $status): void
{
    // Whatever comes after 'Pending', there is nothing left to quote
    runSql($conn, 'DELETE FROM quotation_drafts WHERE request_id = ?', [$request['request_id']]);
    runSql($conn, 'UPDATE repair_requests SET status = ?, ' . STEP_TIMES[$status] . ' = CURRENT_TIMESTAMP WHERE request_id = ?', [
        $status, $request['request_id'],
    ]);
}

// The expert takes the next step. $message is what they write with it, if they do: a photo of
// the finished repair, a few words, or both (see saveMessage).
function takeStep(mysqli $conn, int $expertId, int $requestId, string $status, array $message = [], ?array $file = null): void
{
    savingFiles($conn, function (array &$paths) use ($conn, $expertId, $requestId, $status, $message, $file): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        if ($request['status'] === 'Pending' && $status === 'Accepted') {
            throw new Refusal('Please send a quote. The request is accepted once the customer agrees to it.', 409);
        }
        if ((EXPERT_STEPS[$request['status']] ?? null) !== $status) {
            throw new Refusal("A request that is {$request['status']} can’t be moved to {$status}.", 409);
        }
        // No work without a yes. Only requests from before there were quotations have none.
        $quotation = lastQuotation($conn, $requestId);
        if ($status === 'In Progress' && $quotation && $quotation['status'] !== 'accepted') {
            throw new Refusal('The customer hasn’t accepted your quote yet.', 409);
        }

        setStatus($conn, $request, $status);
        if ($file || ($message['text'] ?? '') !== '') {
            $conversationId = startConversation($conn, aboutRequest($request));
            saveMessage($conn, $conversationId, $message + ['sender_type' => 'expert', 'sender_id' => $expertId], $file, $paths);
        }
        saveEvent($conn, $request, STEP_MESSAGES[$status], 'expert');
    });
}

// The expert says no: they decline a request, or cancel a repair before the work starts. The
// customer reads the $reason in the chat and on My requests. $from is the status that the
// expert's page knew: somebody who declines a request doesn't mean to cancel a repair, if the
// customer has said yes in the meantime.
function refuseRequest(mysqli $conn, int $expertId, int $requestId, string $from, string $reason): void
{
    inTransaction($conn, function () use ($conn, $expertId, $requestId, $from, $reason): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        if (!in_array($request['status'], EXPERT_CAN_REFUSE, true)) {
            throw new Refusal($request['status'] === 'Cancelled' ? 'This request has been cancelled already.'
                : 'The work has started, so this can’t be cancelled any more.', 409);
        }
        if ($request['status'] !== $from) {
            throw new Refusal(firstName($request['customer_name']) . ' has accepted your quote in the meantime.', 409);
        }
        setStatus($conn, $request, 'Cancelled');
        saveEvent($conn, $request, 'cancelled', 'expert', ['text' => $reason]);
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
        saveEvent($conn, $request, 'cancelled', 'customer');
    });
}

// ---------------------------------------------------------------------
// Quotations
// ---------------------------------------------------------------------
// An amount as somebody types it ("45", "RM 1,250.50"), in sen. Null if it can't be one.
// The page uses the same rule (amountInSen in assets/js/quote-editor.js).
function amountInSen(string $typed): ?int
{
    $number = preg_replace('/^RM\s*/i', '', trimmed($typed));
    if (!preg_match('/^(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?$/D', $number, $part)) {
        return null;
    }
    $ringgit = str_replace(',', '', $part[1]);
    return strlen($ringgit) > 8 ? null : (int) $ringgit * 100 + (int) str_pad($part[2] ?? '', 2, '0');
}

// The expert's form as it was typed: the parts, each with a "description" and an "amount", the
// time and the note
function typedQuotation(): array
{
    $words   = is_array($_POST['description'] ?? null) ? array_values($_POST['description']) : [];
    $amounts = is_array($_POST['amount'] ?? null) ? array_values($_POST['amount']) : [];
    $typed   = fn(mixed $text): string => is_string($text) ? trimmed(mb_scrub($text)) : '';
    return [
        'items'              => array_map(fn(mixed $text, mixed $amount): array => [
            'description' => $typed($text),
            'amount'      => $typed($amount),
        ], $words, array_slice(array_pad($amounts, count($words), ''), 0, count($words))),
        'estimated_duration' => sentText('estimated_duration'),
        'note'               => sentText('note'),
    ];
}

// The same, ready to be sent: its parts, the time it takes, the note, and what is wrong with
// them (field => message). A part that was left empty isn't one.
function sentQuotation(): array
{
    ['items' => $parts, 'estimated_duration' => $duration, 'note' => $note] = typedQuotation();
    $items    = [];
    $mistakes = [];
    foreach ($parts as $i => ['description' => $text, 'amount' => $amount]) {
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
        $mistakes['form'] = 'Please use up to ' . QUOTATION_ITEMS . ' items.';
    }

    if ($duration === '') {
        $mistakes['estimated_duration'] = 'Please say how long the repair takes.';
    } elseif (mb_strlen($duration) > QUOTATION_LENGTHS['estimated_duration']) {
        $mistakes['estimated_duration'] = 'Please use up to ' . QUOTATION_LENGTHS['estimated_duration'] . ' characters.';
    }
    if (mb_strlen($note) > QUOTATION_LENGTHS['note']) {
        $mistakes['note'] = 'Please use up to ' . QUOTATION_LENGTHS['note'] . ' characters.';
    }
    return [$items, $duration, $note, $mistakes];
}

// 4550 sen are "45.50", as the database keeps it. Whole numbers all the way, so no cent is
// lost in a sum.
function senInRinggit(int $sen): string
{
    return sprintf('%d.%02d', intdiv($sen, 100), $sen % 100);
}

// Sends a quotation to the customer. $basedOn is the version that the expert's page knew (0
// for none): in an older tab it isn't the last one any more. The very same quotation again (a
// second click, or another try after the connection broke) changes nothing.
function sendQuotation(mysqli $conn, int $expertId, int $requestId, int $basedOn, array $items, string $duration, string $note): void
{
    inTransaction($conn, function () use ($conn, $expertId, $requestId, $basedOn, $items, $duration, $note): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        $last    = lastQuotation($conn, $requestId);
        $version = (int) ($last['version'] ?? 0);
        $rows    = array_map(fn(array $item): array => [$item['description'], senInRinggit($item['sen'])], $items);
        if ($version === $basedOn + 1 && $last['status'] === 'sent' && $last['estimated_duration'] === $duration && (string) $last['note'] === $note
            && $rows === array_map(fn(array $item): array => [$item['description'], $item['amount']], $last['items'])) {
            return;
        }
        requireQuotable($request, $version, $basedOn);

        if (($last['status'] ?? null) === 'sent') {
            runSql($conn, "UPDATE quotations SET status = 'replaced' WHERE quotation_id = ?", [$last['quotation_id']]);
        }
        runSql($conn, 'INSERT INTO quotations (request_id, version, total, estimated_duration, note, sent_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)', [
            $requestId, $basedOn + 1, senInRinggit(array_sum(array_column($items, 'sen'))), $duration, $note === '' ? null : $note,
        ]);
        $quotationId = (int) mysqli_insert_id($conn);
        foreach ($rows as $i => [$text, $amount]) {
            runSql($conn, 'INSERT INTO quotation_items (quotation_id, description, amount, display_order) VALUES (?, ?, ?, ?)', [
                $quotationId, $text, $amount, $i + 1,
            ]);
        }
        runSql($conn, 'DELETE FROM quotation_drafts WHERE request_id = ?', [$requestId]);
        saveEvent($conn, $request, 'quotation', 'expert', ['quotation_id' => $quotationId]);
    });
}

// Does the request still take a quotation, and has the expert seen the last one?
function requireQuotable(array $request, int $version, int $basedOn): void
{
    if ($request['status'] !== 'Pending') {
        throw new Refusal('This request no longer takes a quote.', 409);
    }
    if ($version !== $basedOn) {
        throw new Refusal('You’ve sent a newer quote in the meantime.', 409);
    }
}

// Keeps what the expert has typed so far, exactly as it is, also when it can't be sent yet.
// Nobody else sees it. An empty form is no draft.
function saveQuotationDraft(mysqli $conn, int $expertId, int $requestId, int $basedOn, array $typed): void
{
    $cut   = fn(string $text, int $length): string => mb_substr($text, 0, $length);
    $draft = [
        'items' => array_map(fn(array $item): array => [
            'description' => $cut($item['description'], QUOTATION_LENGTHS['description']),
            'amount'      => $cut($item['amount'], 12),
        ], array_slice($typed['items'], 0, QUOTATION_ITEMS)),
        'estimated_duration' => $cut($typed['estimated_duration'], QUOTATION_LENGTHS['estimated_duration']),
        'note'               => $cut($typed['note'], QUOTATION_LENGTHS['note']),
    ];
    $isEmpty = trim(implode('', array_merge(...array_map('array_values', $draft['items']))) . $draft['estimated_duration'] . $draft['note']) === '';

    inTransaction($conn, function () use ($conn, $expertId, $requestId, $basedOn, $draft, $isEmpty): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        requireQuotable($request, (int) (lastQuotation($conn, $requestId)['version'] ?? 0), $basedOn);
        if ($isEmpty) {
            runSql($conn, 'DELETE FROM quotation_drafts WHERE request_id = ?', [$requestId]);
            return;
        }
        $content = json_encode($draft, JSON_UNESCAPED_UNICODE);
        runSql($conn, 'INSERT INTO quotation_drafts (request_id, based_on, content) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE based_on = ?, content = ?', [$requestId, $basedOn, $content, $basedOn, $content]);
    });
}

// The expert doesn't want their draft any more. Quotations that were sent stay as they are.
function deleteQuotationDraft(mysqli $conn, int $expertId, int $requestId): void
{
    inTransaction($conn, function () use ($conn, $expertId, $requestId): void {
        lockRequest($conn, $requestId, 'expert', $expertId);
        runSql($conn, 'DELETE FROM quotation_drafts WHERE request_id = ?', [$requestId]);
    });
}

// What the expert's form starts with: their draft, or else the last quotation, which they
// change into the next one, or else an empty row and the usual time of the service.
// "based_on" goes back with the form.
function quotationToEdit(mysqli $conn, int $expertId, int $requestId): array
{
    $request = allRows($conn, 'SELECT rq.status, s.estimated_duration
        FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
        WHERE rq.request_id = ? AND s.expert_id = ?', [$requestId, $expertId])[0] ?? null;
    if (!$request) {
        throw new Refusal('Not your request', 403);
    }
    $last    = lastQuotation($conn, $requestId);
    $version = (int) ($last['version'] ?? 0);
    requireQuotable(['status' => $request['status'] ?: 'Pending'], $version, $version);

    $draft = allRows($conn, 'SELECT content FROM quotation_drafts WHERE request_id = ? AND based_on = ?', [$requestId, $version])[0] ?? null;
    return ['based_on' => $version, 'is_draft' => $draft !== null] + ($draft ? json_decode($draft['content'], true) : [
        'items' => array_map(fn(array $item): array => [
            'description' => $item['description'],
            'amount'      => preg_replace('/\.00$/', '', $item['amount']),
        ], ($last['items'] ?? []) ?: [['description' => '', 'amount' => '']]),
        'estimated_duration' => durationText($last['estimated_duration'] ?? $request['estimated_duration']),
        'note'               => (string) ($last['note'] ?? ''),
    ]);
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

        if ($isYes) {
            runSql($conn, "UPDATE quotations SET status = 'accepted', accepted_at = CURRENT_TIMESTAMP WHERE quotation_id = ?", [$quotationId]);
            runSql($conn, 'UPDATE repair_requests SET quoted_price = ? WHERE request_id = ?', [$last['total'], $requestId]);
            setStatus($conn, $request, 'Accepted');
        } else {
            runSql($conn, "UPDATE quotations SET status = 'declined', declined_at = CURRENT_TIMESTAMP, decline_reason = ? WHERE quotation_id = ?", [
                $reason === '' ? null : $reason, $quotationId,
            ]);
        }
        saveEvent($conn, $request, $isYes ? 'accepted' : 'declined', 'customer', ['quotation_id' => $quotationId]);
    });
}

// "RM 45" with an ordinary space
function plainRinggit(float $price): string
{
    return str_replace("\u{a0}", ' ', ringgit($price));
}

// ---------------------------------------------------------------------
// Collection
// ---------------------------------------------------------------------
// How a finished repair gets back to its owner. One of the two proposes it, with a message in
// the chat, and the other one confirms it or proposes something else in its place. The last
// proposal counts. None of this completes the repair: the expert does that once the item is
// back with its owner.
//
// $basedOn is the arrangement that the page of the sender knew (0 for none), so that nobody
// replaces one they haven't seen. $key makes another try safe. Returns the conversation.
function proposeCollection(mysqli $conn, string $role, int $userId, int $requestId, int $basedOn, string $method, ?string $date, string $text, string $key): int
{
    return inTransaction($conn, function () use ($conn, $role, $userId, $requestId, $basedOn, $method, $date, $text, $key): int {
        $request        = lockRequest($conn, $requestId, $role, $userId);
        $conversationId = startConversation($conn, aboutRequest($request));
        if (allRows($conn, 'SELECT message_id FROM messages WHERE conversation_id = ? AND sender_type = ? AND send_key = ?', [$conversationId, $role, $key])) {
            return $conversationId;   // it has arrived already
        }

        $current = collectionWishes($conn, [$requestId])[$requestId] ?? null;
        requireOpenArrangement($request, $current, $role, $basedOn);
        if ($current) {
            runSql($conn, "UPDATE collection_preferences SET status = 'replaced' WHERE preference_id = ?", [$current['preference_id']]);
        }
        runSql($conn, 'INSERT INTO collection_preferences (request_id, proposed_by, method, preferred_date) VALUES (?, ?, ?, ?)', [
            $requestId, $role, $method, $date,
        ]);
        saveMessage($conn, $conversationId, [
            'type'          => 'collection',
            'sender_type'   => $role,
            'sender_id'     => $userId,
            'text'          => $text,
            'request_id'    => $requestId,
            'preference_id' => (int) mysqli_insert_id($conn),
            'send_key'      => $key,
        ]);
        return $conversationId;
    });
}

// The other one agrees to what was proposed. The same yes again changes nothing.
function confirmCollection(mysqli $conn, string $role, int $userId, int $requestId, int $preferenceId): void
{
    inTransaction($conn, function () use ($conn, $role, $userId, $requestId, $preferenceId): void {
        $request = lockRequest($conn, $requestId, $role, $userId);
        $current = collectionWishes($conn, [$requestId])[$requestId] ?? null;
        requireOpenArrangement($request, $current, $role, $preferenceId);
        if (!$current || $current['status'] === 'confirmed') {
            return;
        }
        if ($current['proposed_by'] === $role) {
            throw new Refusal('This is up to ' . firstName($request[($role === 'customer' ? 'expert' : 'customer') . '_name']) . '.', 409);
        }
        agreeToWish($conn, $request, $role, $preferenceId);
    });
}

function agreeToWish(mysqli $conn, array $request, string $role, int $preferenceId): void
{
    runSql($conn, "UPDATE collection_preferences SET status = 'confirmed', confirmed_at = CURRENT_TIMESTAMP WHERE preference_id = ?", [$preferenceId]);
    saveEvent($conn, $request, 'confirmed', $role, ['preference_id' => $preferenceId]);
}

// How a finished item gets back to its owner: 'away' (the courier has it), 'send' (a courier
// can take it, because the owner has asked for that or has confirmed it), or 'collect'
function wayBack(?array $wish): string
{
    $isWanted = ($wish['method'] ?? '') === 'courier' && ($wish['status'] === 'confirmed' || $wish['proposed_by'] === 'customer');
    return isset($wish['dispatched_at']) ? 'away' : ($isWanted ? 'send' : 'collect');
}

// The expert has given the item to the courier. That is their yes to what the customer has
// proposed, too. It doesn't complete the repair, because the item isn't back yet. They can
// still correct the number later: the card in the conversation shows what is in the arrangement.
function dispatchItem(mysqli $conn, int $expertId, int $requestId, int $preferenceId, string $courier, string $number): void
{
    inTransaction($conn, function () use ($conn, $expertId, $requestId, $preferenceId, $courier, $number): void {
        $request = lockRequest($conn, $requestId, 'expert', $expertId);
        $current = collectionWishes($conn, [$requestId])[$requestId] ?? null;
        requireOpenArrangement($request, $current, 'expert', $preferenceId, true);
        if (wayBack($current) === 'collect') {
            throw new Refusal('Please agree on the courier with ' . firstName($request['customer_name']) . ' first.', 409);
        }
        if ($current['status'] !== 'confirmed') {
            agreeToWish($conn, $request, 'expert', $preferenceId);
        }
        runSql($conn, 'UPDATE collection_preferences
            SET courier_name = ?, tracking_number = ?, dispatched_at = COALESCE(dispatched_at, CURRENT_TIMESTAMP)
            WHERE preference_id = ?', [$courier, $number, $preferenceId]);
        saveEvent($conn, $request, 'dispatched', 'expert', ['preference_id' => $preferenceId]);
    });
}

// Is the item still waiting to get back, and is $basedOn the arrangement that counts?
function requireOpenArrangement(array $request, ?array $current, string $role, int $basedOn, bool $mayBeSent = false): void
{
    if ($request['status'] !== 'Ready for Collection') {
        throw new Refusal('This item isn’t ready for collection.', 409);
    }
    if ((int) ($current['preference_id'] ?? 0) !== $basedOn) {
        $isTheirs = $current && $current['proposed_by'] !== $role;
        throw new Refusal(($isTheirs ? firstName($request[$current['proposed_by'] . '_name']) . ' has' : 'You’ve')
            . ' changed the arrangement in the meantime. Please check it first.', 409);
    }
    if (!$mayBeSent && isset($current['dispatched_at'])) {
        throw new Refusal('The item is on its way already.', 409);
    }
}

// The arrangement that counts, for some requests: request_id => its row in the database, with
// the times as UNIX times
function collectionWishes(mysqli $conn, array $requestIds): array
{
    if (!$requestIds) {
        return [];
    }
    $marks = implode(', ', array_fill(0, count($requestIds), '?'));
    return array_column(allRows($conn, ARRANGEMENTS . " WHERE preference_id IN
        (SELECT MAX(preference_id) FROM collection_preferences WHERE request_id IN ($marks) GROUP BY request_id)", $requestIds), null, 'request_id');
}

const ARRANGEMENTS = 'SELECT preference_id, request_id, proposed_by, method, preferred_date, status, courier_name, tracking_number,
        UNIX_TIMESTAMP(confirmed_at) AS confirmed_at, UNIX_TIMESTAMP(dispatched_at) AS dispatched_at
    FROM collection_preferences';

// "Courier, 20 February 2027", or just "Courier"
function collectionInWords(array $wish): string
{
    return COLLECTION_METHODS[$wish['method']][0] . ($wish['preferred_date'] !== null ? ', ' . dateInWords($wish['preferred_date']) : '');
}

// How far an arrangement is, for the one who reads it. $names are the first names of both.
function arrangementState(array $wish, string $role, array $names): string
{
    $by = $wish['proposed_by'];
    return match (true) {
        $wish['status'] === 'replaced'  => 'Changed',
        isset($wish['dispatched_at'])   => 'On its way',
        $wish['status'] === 'confirmed' => 'Confirmed',
        $by === $role                   => 'Waiting for ' . $names[$by === 'customer' ? 'expert' : 'customer'],
        default                         => 'Please confirm',
    };
}
