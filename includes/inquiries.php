<?php
// Inquiries: what people write through the Contact page, and how admins deal with it
// (admin/inquiries.php). "Pending" and "In Progress" wait, and "Resolved" is done.
//
// An inquiry is resolved with a reply or without one. Mendly's own email server sends the reply,
// and it only counts as sent once that server has taken it. Without such a server, admins reply
// from their own email app. Mendly can't see that, so they say whether they did.
//
// Every decision locks its inquiry first and looks at how it stands now. So two admins can't
// decide at the same moment, and nobody undoes what they haven't seen.
require_once __DIR__ . '/admin.php';      // waitingTime(), dayAndTime()
require_once __DIR__ . '/messages.php';   // excerpt()
require_once __DIR__ . '/mailer.php';     // sendMail()

const INQUIRY_SUBJECTS     = ['Question' => 'Questions', 'Complaint' => 'Complaints', 'Suggestion' => 'Suggestions'];
const INQUIRIES_AT_ONCE    = 50;
const INQUIRY_REPLY_LENGTH = 5000;

// What happened to an inquiry, in its history. A reply comes with its outcome.
const INQUIRY_STEPS = [
    'resolved'  => 'Marked as resolved',
    'undone'    => 'Resolving undone',
    'reopened'  => 'Reopened',
    'sent'      => 'Reply sent',
    'confirmed' => 'Replied from an email app',
    'failed'    => 'This reply wasn’t sent',
    'sending'   => 'This reply is on its way',
    'unknown'   => 'We don’t know if this reply was sent',
];

// ---------------------------------------------------------------------
// Finding them
// ---------------------------------------------------------------------
// What an address asks for. What can't be is left out.
function inquiryChoices(array $query): array
{
    $text = fn(string $name): string => is_string($query[$name] ?? null) ? trimmed(mb_scrub($query[$name])) : '';
    return [
        'show'   => $text('show') === 'done' ? 'done' : 'waiting',
        'type'   => isset(INQUIRY_SUBJECTS[$text('type')]) ? $text('type') : '',
        'search' => mb_substr($text('search'), 0, 100),
        'page'   => max(1, min(999, (int) $text('page'))),
        'id'     => max(0, (int) $text('id')),
        'next'   => max(0, (int) $text('next')),   // this one has been dealt with, so the next one opens
    ];
}

// The address with some changes. What is as usual isn't part of it.
function inquiriesUrl(array $choices, array $changes = []): string
{
    $asked = array_diff_assoc(array_merge($choices, $changes), inquiryChoices([]));
    return rtrim('admin/inquiries.php?' . http_build_query($asked), '?');
}

// The inquiries that somebody asks for, in their order: first what waits, with the oldest on top,
// then what is done, with the last one on top. A search looks at both. All of its words have to
// be in the name, the email or the message, or one of them is the inquiry's number.
function findInquiries(mysqli $conn, array $choices): array
{
    $where  = ['TRUE'];
    $values = [];
    if ($choices['type'] !== '') {
        $where[]  = 'subject_type = ?';
        $values[] = $choices['type'];
    }
    if ($choices['search'] === '') {
        $where[] = $choices['show'] === 'done' ? "status = 'Resolved'" : "status IN ('Pending', 'In Progress')";
    }
    foreach (preg_split('/\s+/u', $choices['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
        // Two kinds of apostrophe are the same to somebody who searches
        $like     = '%' . preg_replace("/['‘’]/u", '_', likeText($word)) . '%';
        $number   = preg_match('/^#?(\d{1,9})$/D', $word, $part) ? (int) $part[1] : 0;
        $where[]  = '(full_name LIKE ? OR email LIKE ? OR message LIKE ? OR inquiry_id = ?)';
        array_push($values, $like, $like, $like, $number);
    }
    return allRows($conn, "SELECT inquiry_id, status = 'Resolved' AS is_done, UNIX_TIMESTAMP(created_at) AS sent_time
        FROM inquiries WHERE " . implode(' AND ', $where) . "
        ORDER BY is_done, IF(status = 'Resolved', NULL, created_at), resolved_at DESC,
            IF(status = 'Resolved', -inquiry_id, inquiry_id)", $values);
}

// The one that comes after an inquiry that has just been dealt with: the next that waits, or
// the first one if it was the last. 0 if nothing waits.
function nextInquiry(mysqli $conn, array $found, int $id): int
{
    $sent    = allRows($conn, 'SELECT UNIX_TIMESTAMP(created_at) AS time FROM inquiries WHERE inquiry_id = ?', [$id])[0]['time'] ?? 0;
    $waiting = array_filter($found, fn(array $one): bool => !$one['is_done'] && $one['inquiry_id'] !== $id);
    $later   = array_filter($waiting, fn(array $one): bool => [$one['sent_time'], $one['inquiry_id']] > [$sent, $id]);
    return (reset($later) ?: reset($waiting) ?: ['inquiry_id' => 0])['inquiry_id'];
}

// The rows of the queue, in the order of these numbers. What was decided last comes with them.
function inquiryRows(mysqli $conn, array $ids): array
{
    $rows = $ids ? array_column(allRows($conn, 'SELECT i.inquiry_id, i.full_name, i.user_type, i.subject_type, i.message,
            i.status = \'Resolved\' AS is_done, UNIX_TIMESTAMP(i.created_at) AS sent_time, UNIX_TIMESTAMP(i.resolved_at) AS resolved_time,
            COALESCE(a.action_id, 0) AS decision, r.outcome
        FROM inquiries i
        LEFT JOIN inquiry_actions a ON a.action_id = (SELECT MAX(action_id) FROM inquiry_actions WHERE inquiry_id = i.inquiry_id)
        LEFT JOIN inquiry_replies r ON r.reply_id = a.reply_id
        WHERE i.inquiry_id IN (' . marksFor($ids) . ')', $ids), null, 'inquiry_id') : [];
    return array_values(array_filter(array_map(fn(int $id): ?array => $rows[$id] ?? null, $ids)));
}

// One inquiry with everything that admins did about it (history), the first thing first, and the
// number of the last decision (0 if there is none). Null if there is no such inquiry.
function inquiryWith(mysqli $conn, int $id): ?array
{
    $inquiry = allRows($conn, "SELECT inquiry_id, full_name, email, user_type, subject_type, message, status = 'Resolved' AS is_done,
        UNIX_TIMESTAMP(created_at) AS sent_time FROM inquiries WHERE inquiry_id = ?", [$id])[0] ?? null;
    if (!$inquiry) {
        return null;
    }

    $replies = array_column(allRows($conn, 'SELECT r.reply_id, r.reply_text, r.outcome, ' . IS_LOST . ' AS is_lost,
            UNIX_TIMESTAMP(r.created_at) AS time, a.username
        FROM inquiry_replies r LEFT JOIN admins a ON a.admin_id = r.admin_id
        WHERE r.inquiry_id = ? ORDER BY r.reply_id', [$id]), null, 'reply_id');
    $actions = allRows($conn, 'SELECT n.action_id, n.action, n.reply_id, UNIX_TIMESTAMP(n.created_at) AS time, a.username
        FROM inquiry_actions n LEFT JOIN admins a ON a.admin_id = n.admin_id
        WHERE n.inquiry_id = ? ORDER BY n.action_id', [$id]);

    // A reply that resolved it is one step together with that
    $history = [];
    foreach ($actions as $action) {
        $reply     = $replies[$action['reply_id'] ?? 0] ?? null;
        $history[] = ['what' => $reply ? INQUIRY_STEPS[$reply['outcome']] . ', inquiry resolved' : INQUIRY_STEPS[$action['action']],
                      'text' => $reply['reply_text'] ?? ''] + $action;
        unset($replies[$action['reply_id'] ?? 0]);
    }
    foreach ($replies as $reply) {
        $history[] = ['what' => INQUIRY_STEPS[$reply['is_lost'] ? 'unknown' : $reply['outcome']], 'text' => $reply['reply_text']] + $reply;
    }
    usort($history, fn(array $a, array $b): int => $a['time'] <=> $b['time']);

    return $inquiry + ['history' => $history, 'decision' => end($actions)['action_id'] ?? 0];
}

// Everything that admin/inquiries.php shows for an address
function inquiriesToShow(mysqli $conn, array $choices): array
{
    if ($choices['next']) {
        $choices = array_merge($choices, ['show' => 'waiting', 'page' => 1]);
        $next    = nextInquiry($conn, findInquiries($conn, $choices), $choices['next']);
        // Nothing else waits among what was searched for, so the queue goes on without the search
        if (!$next && $choices['search'] !== '') {
            $choices['search'] = '';
            $next = nextInquiry($conn, findInquiries($conn, $choices), $choices['next']);
        }
        $choices = array_merge($choices, ['id' => $next, 'next' => 0]);
    }

    // An inquiry with its own address is in its own list, whatever else the address says
    $case = $choices['id'] ? inquiryWith($conn, $choices['id']) : null;
    $choices['id'] = $case['inquiry_id'] ?? 0;
    if ($case && $choices['search'] === '') {
        $choices['show'] = $case['is_done'] ? 'done' : 'waiting';
        $choices['type'] = $case['subject_type'] === $choices['type'] ? $choices['type'] : '';
    }

    $ids   = array_column(findInquiries($conn, $choices), 'inquiry_id');
    $place = $case ? array_search($case['inquiry_id'], $ids, true) : false;
    // The queue reaches at least as far as the one that is open
    $choices['page'] = max(1, min(max($choices['page'], intdiv((int) $place, INQUIRIES_AT_ONCE) + 1), (int) ceil(count($ids) / INQUIRIES_AT_ONCE)));
    $shown = array_slice($ids, 0, $choices['page'] * INQUIRIES_AT_ONCE);

    return [
        'choices' => $choices,
        'rows'    => inquiryRows($conn, $shown),
        'total'   => count($ids),
        'place'   => $place === false ? 0 : $place + 1,
        'waiting' => $choices['show'] === 'waiting' && $choices['search'] === '' ? count($ids)
            : count(findInquiries($conn, ['show' => 'waiting', 'search' => ''] + $choices)),
        // A wide window always has one open: the first, if nobody has chosen another
        'case'    => $case ?? ($ids ? inquiryWith($conn, $ids[0]) : null),
    ];
}

// ---------------------------------------------------------------------
// Deciding
// ---------------------------------------------------------------------
// A reply "r" that was on its way when something went wrong: sending never takes this long
const IS_LOST = "(r.outcome = 'sending' AND r.created_at < CURRENT_TIMESTAMP - INTERVAL 5 MINUTE)";

// An inquiry as it stands now, with the last decision about it (or null), locked until the
// transaction is over
function lockInquiry(mysqli $conn, int $id): array
{
    $inquiry = allRows($conn, 'SELECT inquiry_id, full_name, email, subject_type, status FROM inquiries WHERE inquiry_id = ? FOR UPDATE', [$id])[0]
        ?? throw new Refusal('This inquiry isn’t there any more.', 404);
    $last = allRows($conn, 'SELECT action_id, admin_id, action, status_before, reply_id FROM inquiry_actions
        WHERE inquiry_id = ? ORDER BY action_id DESC LIMIT 1', [$id])[0] ?? null;
    return $inquiry + ['last' => $last, 'name' => firstName($inquiry['full_name'])];
}

// Somebody was faster. It can also have been the same admin, in another tab.
function refuseIfResolved(array $inquiry, int $adminId): void
{
    if ($inquiry['status'] === 'Resolved') {
        throw new Refusal(($inquiry['last']['admin_id'] ?? null) === $adminId
            ? "You resolved {$inquiry['name']}’s inquiry in another tab."
            : "Another admin resolved {$inquiry['name']}’s inquiry while you were reading.", 409, ['title' => 'Already resolved', 'isLate' => true]);
    }
}

// Saves a decision: the new status, and who it was. Returns its number.
function decideInquiry(mysqli $conn, int $adminId, array $inquiry, string $action, string $status, ?int $replyId = null): int
{
    runSql($conn, 'UPDATE inquiries SET status = ?, resolved_at = ' . ($status === 'Resolved' ? 'CURRENT_TIMESTAMP' : 'NULL')
        . ' WHERE inquiry_id = ?', [$status, $inquiry['inquiry_id']]);
    runSql($conn, 'INSERT INTO inquiry_actions (inquiry_id, admin_id, action, status_before, reply_id) VALUES (?, ?, ?, ?, ?)',
        [$inquiry['inquiry_id'], $adminId, $action, $inquiry['status'], $replyId]);
    return mysqli_insert_id($conn);
}

// The answer once an inquiry is resolved. The number of the decision is for undoing it.
function resolvedAnswer(array $inquiry, int $decision, bool $isSent = false): array
{
    return [
        'success'  => true,
        'said'     => $isSent ? "Reply sent to {$inquiry['name']}" : "{$inquiry['name']}’s inquiry resolved",
        'decision' => $decision,
    ];
}

// Resolves an inquiry without a reply
function resolveInquiry(mysqli $conn, int $adminId, int $id): array
{
    return inTransaction($conn, function () use ($conn, $adminId, $id): array {
        $inquiry = lockInquiry($conn, $id);
        // The answer to the first try can get lost. What it did is there, and the second changes nothing.
        if ($inquiry['status'] === 'Resolved' && ($inquiry['last']['admin_id'] ?? null) === $adminId) {
            return resolvedAnswer($inquiry, $inquiry['last']['action_id']);
        }
        refuseIfResolved($inquiry, $adminId);
        return resolvedAnswer($inquiry, decideInquiry($conn, $adminId, $inquiry, 'resolved', 'Resolved'));
    });
}

// Puts an inquiry back to where it was before somebody resolved it ("undone" right after that,
// "reopened" later). $decision is the last one that the admin knows of. What was sent stays sent.
function reopenInquiry(mysqli $conn, int $adminId, int $id, string $action, int $decision): array
{
    return inTransaction($conn, function () use ($conn, $adminId, $id, $action, $decision): array {
        $inquiry = lockInquiry($conn, $id);
        $last    = $inquiry['last'];
        if ($inquiry['status'] === 'Resolved') {
            if (($last['action_id'] ?? 0) !== $decision) {
                throw new Refusal("Somebody has changed {$inquiry['name']}’s inquiry while you were reading.", 409, ['title' => 'Already changed', 'isLate' => true]);
            }
            // Nobody knows how it was before, if it was resolved before Mendly kept that
            $before = ($last['action'] ?? '') === 'resolved' ? $last['status_before'] : 'In Progress';
            decideInquiry($conn, $adminId, $inquiry, $action, $before);
        }
        $isSent = $last && allRows($conn, "SELECT 1 FROM inquiry_replies WHERE reply_id = ? AND outcome = 'sent'", [$last['reply_id']]);
        return ['success' => true, 'said' => "{$inquiry['name']}’s inquiry is waiting again" . ($isSent ? '. Your email stays sent.' : '')];
    });
}

// ---------------------------------------------------------------------
// Replying
// ---------------------------------------------------------------------
// What the email is called, also in an email app
function replySubject(array $inquiry): string
{
    return 'Your ' . (strtolower($inquiry['subject_type']) ?: 'message') . ' to Mendly';
}

function checkReply(string $text, string $key): void
{
    $mistake = match (true) {
        $text === ''                            => 'Write a reply first.',
        mb_strlen($text) > INQUIRY_REPLY_LENGTH => 'Use ' . number_format(INQUIRY_REPLY_LENGTH) . ' characters at most.',
        default                                 => '',
    };
    if ($mistake) {
        throw new Refusal($mistake, 422, ['errors' => ['reply' => $mistake]]);
    }
    if (!preg_match('/^[0-9a-f]{32}$/D', $key)) {
        throw new Refusal('Something is missing. Please load the page again.', 400);
    }
}

// The reply that came with this key before, if somebody tries the same one again
function earlierReply(mysqli $conn, int $id, string $key): ?array
{
    $reply = allRows($conn, 'SELECT r.reply_id, r.inquiry_id, r.reply_text, r.outcome, ' . IS_LOST . ' AS is_lost
        FROM inquiry_replies r WHERE r.send_key = ?', [$key])[0] ?? null;
    if ($reply && $reply['inquiry_id'] !== $id) {
        throw new Refusal('Something is missing. Please load the page again.', 400);
    }
    return $reply;
}

function storeReply(mysqli $conn, int $adminId, int $id, string $text, string $outcome, string $key): int
{
    runSql($conn, 'INSERT INTO inquiry_replies (inquiry_id, admin_id, reply_text, outcome, send_key) VALUES (?, ?, ?, ?, ?)', [$id, $adminId, $text, $outcome, $key]);
    return mysqli_insert_id($conn);
}

// Sends a reply from Mendly's email server, and resolves the inquiry once that server has taken
// it. The same $key never sends twice, however often it is tried.
function sendReply(mysqli $conn, int $adminId, int $id, string $text, string $key): array
{
    checkReply($text, $key);
    if (!mailConfigured()) {
        throw new Refusal('Mendly can’t send emails yet. Reply from your own email app.', 409, ['title' => 'Your reply wasn’t sent']);
    }

    // First it is noted that the reply is on its way, so that nobody sends another one meanwhile
    $start = inTransaction($conn, function () use ($conn, $adminId, $id, $text, $key): array {
        $inquiry = lockInquiry($conn, $id);
        $earlier = earlierReply($conn, $id, $key);

        // It was sent the first time, and only the answer got lost
        if ($earlier && $earlier['outcome'] === 'sent' && $inquiry['status'] === 'Resolved' && ($inquiry['last']['reply_id'] ?? 0) === $earlier['reply_id']) {
            if ($earlier['reply_text'] !== $text) {
                throw new Refusal('Your reply was sent the first time already, in the words that it had then.', 409, ['title' => 'Already sent', 'isLate' => true]);
            }
            return ['answer' => resolvedAnswer($inquiry, $inquiry['last']['action_id'], true)];
        }
        refuseIfResolved($inquiry, $adminId);
        if ($earlier && $earlier['is_lost']) {
            throw new Refusal("Something went wrong while it was on its way. {$inquiry['name']} may have it already.", 409, ['title' => 'We don’t know if it was sent', 'isLate' => true]);
        }
        if (allRows($conn, "SELECT 1 FROM inquiry_replies r WHERE r.inquiry_id = ? AND r.outcome = 'sending' AND NOT " . IS_LOST, [$id])) {
            throw new Refusal("A reply to {$inquiry['name']} is on its way right now. Look again in a moment.", 409, ['title' => 'One moment']);
        }

        // After a failed try it is the same reply, perhaps in other words
        if ($earlier) {
            runSql($conn, "UPDATE inquiry_replies SET admin_id = ?, reply_text = ?, outcome = 'sending', created_at = CURRENT_TIMESTAMP
                WHERE reply_id = ?", [$adminId, $text, $earlier['reply_id']]);
        }
        return ['inquiry' => $inquiry, 'reply' => $earlier['reply_id'] ?? storeReply($conn, $adminId, $id, $text, 'sending', $key)];
    });
    if (isset($start['answer'])) {
        return $start['answer'];
    }

    $inquiry = $start['inquiry'];
    $isSent  = sendMail($inquiry['email'], replySubject($inquiry), $text, $key);

    try {
        $decision = inTransaction($conn, function () use ($conn, $adminId, $id, $start, $isSent): int {
            $inquiry = lockInquiry($conn, $id);
            runSql($conn, 'UPDATE inquiry_replies SET outcome = ? WHERE reply_id = ?', [$isSent ? 'sent' : 'failed', $start['reply']]);
            return match (true) {
                !$isSent                          => 0,
                // Somebody has marked it as resolved in the meantime. That isn't for this admin to undo.
                $inquiry['status'] === 'Resolved' => 0,
                default                           => decideInquiry($conn, $adminId, $inquiry, 'resolved', 'Resolved', $start['reply']),
            };
        });
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        if ($isSent) {
            throw new Refusal('Your reply was sent, but the inquiry is still open. Mark it as resolved.', 500, ['title' => 'That wasn’t saved']);
        }
    }
    if (!$isSent) {
        throw new Refusal('The email server didn’t take it. What you wrote is still here.', 500, ['title' => 'Your reply wasn’t sent']);
    }
    return resolvedAnswer($inquiry, $decision, true);
}

// An admin has replied from their own email app, and says so. Kept with what they wrote here.
function confirmReply(mysqli $conn, int $adminId, int $id, string $text, string $key): array
{
    checkReply($text, $key);
    return inTransaction($conn, function () use ($conn, $adminId, $id, $text, $key): array {
        $inquiry = lockInquiry($conn, $id);
        $replyId = earlierReply($conn, $id, $key)['reply_id'] ?? 0;
        if ($replyId && $inquiry['status'] === 'Resolved' && ($inquiry['last']['reply_id'] ?? 0) === $replyId) {
            return resolvedAnswer($inquiry, $inquiry['last']['action_id']);   // the first try has saved it already
        }
        refuseIfResolved($inquiry, $adminId);
        $replyId = $replyId ?: storeReply($conn, $adminId, $id, $text, 'confirmed', $key);
        return resolvedAnswer($inquiry, decideInquiry($conn, $adminId, $inquiry, 'resolved', 'Resolved', $replyId));
    });
}
