<?php
// Expert applications, and how admins decide about them (admin/experts.php). An expert who signs up
// is 'pending' until an admin approves or rejects them, and only who is approved can be found by
// customers. Approving never touches their services: what they have hidden stays hidden.
//
// Every step locks the expert first and looks at how the application stands now. So two admins
// can't decide at the same moment, and nobody decides without having seen the latest details. Each
// step is kept (application_actions). Emails go out once it is saved, and never twice for it.
require_once __DIR__ . '/admin.php';             // waitingTime(), dayAndTime()
require_once __DIR__ . '/own-application.php';   // applicationSteps()
require_once __DIR__ . '/experts.php';           // yearsOfWork(), likeText()
require_once __DIR__ . '/mailer.php';

const APPLICATIONS_AT_ONCE = 50;
const REJECTION_LENGTH     = 255;   // as long as experts.rejection_reason
const UNDO_MINUTES         = 10;

// Those with a decision. An expert whom nobody had to approve has none, and who has deleted their
// account isn't an application any more.
const IS_DECIDED = "(u.approval_status <> 'pending' AND u.reviewed_at IS NOT NULL AND u.deleted_at IS NULL)";

// ---------------------------------------------------------------------
// Finding them
// ---------------------------------------------------------------------
// What an address asks for. What can't be is left out.
function applicationChoices(array $query): array
{
    $text = fn(string $name): string => is_string($query[$name] ?? null) ? trimmed(mb_scrub($query[$name])) : '';
    return [
        'show'   => $text('show') === 'done' ? 'done' : 'waiting',
        'search' => mb_substr($text('search'), 0, 100),
        'page'   => max(1, min(999, (int) $text('page'))),
        'id'     => max(0, (int) $text('id')),
        'next'   => max(0, (int) $text('next')),   // this one has been dealt with, so the next one opens
    ];
}

// The address with some changes. What is as usual isn't part of it.
function applicationsUrl(array $choices, array $changes = []): string
{
    $asked = array_diff_assoc(array_merge($choices, $changes), applicationChoices([]));
    return rtrim('admin/experts.php?' . http_build_query($asked), '?');
}

// The applications that somebody asks for, in their order: first what waits, with the oldest on
// top, then what is done, with the last decision on top. Asking for details changes nothing about
// that. A search looks at both. All of its words have to be in the name, the business, the place,
// the email or a service.
function findApplications(mysqli $conn, array $choices): array
{
    $where = match (true) {
        $choices['search'] !== ''    => ["(u.approval_status = 'pending' OR " . IS_DECIDED . ')'],
        $choices['show'] === 'done'  => [IS_DECIDED],
        default                      => ["u.approval_status = 'pending'"],
    };
    $values = [];
    foreach (preg_split('/\s+/u', $choices['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
        // Two kinds of apostrophe are the same to somebody who searches
        $like    = '%' . preg_replace("/['‘’]/u", '_', likeText($word)) . '%';
        $where[] = "(CONCAT_WS(' ', u.full_name, u.business_name, u.city, u.state) LIKE ? OR u.email LIKE ? OR EXISTS (
            SELECT 1 FROM services s INNER JOIN categories c ON c.category_id = s.category_id
            WHERE s.expert_id = u.expert_id AND CONCAT_WS(' ', s.title, c.category_name) LIKE ?))";
        array_push($values, $like, $like, $like);
    }
    return allRows($conn, "SELECT u.expert_id, u.approval_status <> 'pending' AS is_done, UNIX_TIMESTAMP(u.created_at) AS sent_time,
            u.approval_status = 'pending' AND COALESCE((SELECT action FROM application_actions WHERE expert_id = u.expert_id
                AND action IN ('asked', 'answered') ORDER BY action_id DESC LIMIT 1), '') = 'asked' AS is_asked
        FROM experts u WHERE " . implode(' AND ', $where) . "
        ORDER BY is_done, IF(u.approval_status = 'pending', u.created_at, NULL), u.reviewed_at DESC,
            IF(u.approval_status = 'pending', u.expert_id, -u.expert_id)", $values);
}

// The one that comes after an application that has just been dealt with: the next that somebody can
// decide about, or the first one if it was the last. Those that wait for their expert come after
// all of these. 0 if nothing waits.
function nextApplication(mysqli $conn, array $found, int $id): int
{
    $sent    = allRows($conn, 'SELECT UNIX_TIMESTAMP(created_at) AS time FROM experts WHERE expert_id = ?', [$id])[0]['time'] ?? 0;
    $waiting = array_filter($found, fn(array $one): bool => !$one['is_done'] && $one['expert_id'] !== $id);
    $ready   = array_filter($waiting, fn(array $one): bool => !$one['is_asked']);
    $later   = array_filter($ready, fn(array $one): bool => [$one['sent_time'], $one['expert_id']] > [$sent, $id]);
    return (reset($later) ?: reset($ready) ?: reset($waiting) ?: ['expert_id' => 0])['expert_id'];
}

// What is known about some experts, in the order of their numbers, with all of their services (the
// main one first: the first that customers would see), the last step, and whether an admin can undo it
function applicationsOf(mysqli $conn, int $adminId, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $experts = array_column(allRows($conn, 'SELECT u.expert_id, u.full_name, u.email, u.phone, u.city, u.state, u.business_name, u.description,
            u.repairing_since, u.years_experience, u.experience, u.approval_status, u.rejection_reason, u.approval_status <> \'pending\' AS is_done,
            LENGTH(u.photo_path) > 0 AND u.photo_path_mime IN (\'image/jpeg\', \'image/png\', \'image/webp\') AS has_photo,
            UNIX_TIMESTAMP(u.created_at) AS sent_time, UNIX_TIMESTAMP(u.reviewed_at) AS decided_time,
            COALESCE(n.action_id, 0) AS step, n.action, n.admin_id, a.username,
            COALESCE(n.created_at > CURRENT_TIMESTAMP - INTERVAL ' . UNDO_MINUTES . ' MINUTE, FALSE) AS is_recent,
            (SELECT action FROM application_actions WHERE expert_id = u.expert_id
                AND action IN (\'asked\', \'answered\') ORDER BY action_id DESC LIMIT 1) AS details
        FROM experts u
        LEFT JOIN application_actions n ON n.action_id = (SELECT MAX(action_id) FROM application_actions WHERE expert_id = u.expert_id)
        LEFT JOIN admins a ON a.admin_id = n.admin_id
        WHERE u.expert_id IN (' . marksFor($ids) . ')', $ids), null, 'expert_id');
    $services = [];
    foreach (allRows($conn, "SELECT s.expert_id, s.service_id, s.title, s.description, s.starting_price, s.estimated_duration,
            s.status = 'inactive' AS is_hidden, c.category_name
        FROM services s INNER JOIN categories c ON c.category_id = s.category_id
        WHERE s.expert_id IN (" . marksFor($ids) . ') ORDER BY is_hidden, s.service_id', $ids) as $service) {
        $services[$service['expert_id']][] = $service;
    }

    return array_map(function (int $id) use ($conn, $adminId, $experts, $services): array {
        $expert  = $experts[$id];
        $decided = $expert['action'] === $expert['approval_status'];   // the last step is this decision
        return $expert + [
            'services' => $services[$id] ?? [],
            'about'    => $services[$id][0]['title'] ?? $expert['business_name'],
            'place'    => $expert['city'] ?: $expert['state'],
            'admin'    => $decided ? $expert['username'] ?? 'a former admin' : '',
            'canUndo'  => $decided && whyNoUndo($conn, $adminId, $expert) === '',
        ];
    }, array_values(array_filter($ids, fn(int $id): bool => isset($experts[$id]))));
}

// One application with everything that has happened to it, and all photos: file => caption. Null if
// there is no such application.
function applicationWith(mysqli $conn, int $adminId, int $id): ?array
{
    $isThere = allRows($conn, "SELECT 1 FROM experts u WHERE u.expert_id = ? AND (u.approval_status = 'pending' OR " . IS_DECIDED . ')', [$id]);
    $expert  = $isThere ? applicationsOf($conn, $adminId, [$id])[0] : null;
    if (!$expert) {
        return null;
    }

    // Only photos of the expert, never ours for a craft, and only those whose file is still there
    $photos = [];
    foreach (allRows($conn, "SELECT i.image_path, COALESCE(NULLIF(i.caption, ''), s.title) AS caption
        FROM service_images i INNER JOIN services s ON s.service_id = i.service_id
        WHERE s.expert_id = ? ORDER BY s.status = 'inactive', s.service_id, i.display_order, i.image_id", [$id]) as $photo) {
        if (is_file(dirname(__DIR__) . '/' . $photo['image_path'])) {
            $photos[$photo['image_path']] = $photo['caption'];
        }
    }
    return $expert + [
        'photos'  => $photos,
        'history' => applicationSteps($conn, $id),
    ];
}

// Everything that admin/experts.php shows for an address
function applicationsToShow(mysqli $conn, int $adminId, array $choices): array
{
    if ($choices['next']) {
        $choices = array_merge($choices, ['show' => 'waiting', 'page' => 1]);
        $next    = nextApplication($conn, findApplications($conn, $choices), $choices['next']);
        // Nothing else waits among what was searched for, so the queue goes on without the search
        if (!$next && $choices['search'] !== '') {
            $choices['search'] = '';
            $next = nextApplication($conn, findApplications($conn, $choices), $choices['next']);
        }
        $choices = array_merge($choices, ['id' => $next, 'next' => 0]);
    }

    // An application with its own address is in its own list, whatever else the address says
    $case = $choices['id'] ? applicationWith($conn, $adminId, $choices['id']) : null;
    $choices['id'] = $case['expert_id'] ?? 0;
    if ($case && $choices['search'] === '') {
        $choices['show'] = $case['is_done'] ? 'done' : 'waiting';
    }

    $ids   = array_column(findApplications($conn, $choices), 'expert_id');
    $place = $case ? array_search($case['expert_id'], $ids, true) : false;
    // The queue reaches at least as far as the one that is open
    $choices['page'] = max(1, min(max($choices['page'], intdiv((int) $place, APPLICATIONS_AT_ONCE) + 1), (int) ceil(count($ids) / APPLICATIONS_AT_ONCE)));

    return [
        'choices' => $choices,
        'rows'    => applicationsOf($conn, $adminId, array_slice($ids, 0, $choices['page'] * APPLICATIONS_AT_ONCE)),
        'total'   => count($ids),
        'place'   => $place === false ? 0 : $place + 1,
        'waiting' => adminCounts($conn)['experts'],
        // A wide window always has one open: the first, if nobody has chosen another
        'case'    => $case ?? ($ids ? applicationWith($conn, $adminId, $ids[0]) : null),
    ];
}

// ---------------------------------------------------------------------
// Deciding
// ---------------------------------------------------------------------
// An expert as they stand now, with the last step of their application (or null), locked until the
// transaction is over
function lockApplication(mysqli $conn, int $id): array
{
    $expert = allRows($conn, "SELECT u.expert_id, u.full_name, u.email, u.approval_status, UNIX_TIMESTAMP(u.reviewed_at) AS decided_time FROM experts u
        WHERE u.expert_id = ? AND (u.approval_status = 'pending' OR " . IS_DECIDED . ') FOR UPDATE', [$id])[0]
        ?? throw new Refusal('The expert has deleted their account.', 404, ['title' => 'This application is gone', 'isLate' => true]);
    $last = allRows($conn, 'SELECT action_id, admin_id, action, note, created_at > CURRENT_TIMESTAMP - INTERVAL ' . UNDO_MINUTES . ' MINUTE AS is_recent
        FROM application_actions WHERE expert_id = ? ORDER BY action_id DESC LIMIT 1', [$id])[0] ?? null;
    return $expert + ['last' => $last, 'name' => firstName($expert['full_name'])];
}

// The answer to a first try can get lost. This says whether it has done the same already, so that
// the second changes nothing.
function isDoneAlready(array $expert, int $adminId, string $action, ?string $note): bool
{
    $last   = $expert['last'];
    $status = $action === 'asked' ? 'pending' : $action;
    return $last && $expert['approval_status'] === $status && [$last['admin_id'], $last['action'], $last['note']] === [$adminId, $action, $note];
}

// Somebody was faster. It can also have been the same admin, in another tab, or the expert, who has
// sent what an admin had asked for. $seen is the last step that the admin knows of.
function refuseIfChanged(array $expert, int $adminId, int $seen): void
{
    ['approval_status' => $status, 'name' => $name, 'last' => $last] = $expert;
    $isOwn = ($last['admin_id'] ?? 0) === $adminId;
    if ($status !== 'pending') {
        throw new Refusal($isOwn ? "You $status $name in another tab." : "Another admin $status $name while you were reading.",
            409, ['title' => "Already $status", 'isLate' => true, 'state' => $status]);
    }
    if (($last['action_id'] ?? 0) !== $seen) {
        [$title, $text] = match ($last['action']) {
            'answered' => ["New details from $name", "$name sent them while you were reading. Look at them first."],
            'asked'    => ['Already asked', $isOwn ? "You asked $name for details in another tab." : "Another admin asked $name for details while you were reading."],
            default    => ['Something has changed', "Another admin dealt with {$name}’s application while you were reading."],
        };
        throw new Refusal($text, 409, ['title' => $title, 'isLate' => true, 'state' => $status]);
    }
}

// What an admin has written for the expert, checked. $empty is what to say without any words.
function checkNote(string $note, int $most, string $empty): void
{
    $mistake = $note === '' ? $empty : (mb_strlen($note) > $most ? 'Use ' . number_format($most) . ' characters at most.' : '');
    if ($mistake !== '') {
        throw new Refusal($mistake, 422, ['errors' => ['note' => $mistake]]);
    }
}

// Keeps what has happened, and returns its number
function recordStep(mysqli $conn, int $adminId, array $expert, string $action, ?string $note = null): int
{
    runSql($conn, 'INSERT INTO application_actions (expert_id, admin_id, action, status_before, note) VALUES (?, ?, ?, ?, ?)',
        [$expert['expert_id'], $adminId, $action, $expert['approval_status'], $note]);
    return (int) mysqli_insert_id($conn);
}

// Approves or rejects ($action) an expert. $reason is only there for a no. The number of the
// decision is for undoing it.
function decideApplication(mysqli $conn, int $adminId, int $id, string $action, int $seen, ?string $reason = null): array
{
    if ($action === 'rejected') {
        checkNote((string) $reason, REJECTION_LENGTH, 'Add a reason. ' . nameOfExpert($conn, $id) . ' will see it.');
    }
    [$expert, $decision, $isNew] = inTransaction($conn, function () use ($conn, $adminId, $id, $action, $seen, $reason): array {
        $expert = lockApplication($conn, $id);
        if (isDoneAlready($expert, $adminId, $action, $reason)) {
            return [$expert, $expert['last']['action_id'], false];
        }
        refuseIfChanged($expert, $adminId, $seen);
        $done = runSql($conn, "UPDATE experts SET approval_status = ?, verified = ?, rejection_reason = ?, reviewed_at = NOW()
            WHERE expert_id = ? AND approval_status = 'pending'", [$action, (int) ($action === 'approved'), $reason, $id]);
        if (mysqli_stmt_affected_rows($done) !== 1) {
            throw new RuntimeException("The decision about expert $id changed nothing");
        }
        return [$expert, recordStep($conn, $adminId, $expert, $action, $reason), true];
    });
    $isTold = !$isNew || tellDecision($conn, $expert, $decision, $action, $reason);
    return [
        'success'  => true,
        'said'     => "{$expert['name']} $action" . ($isTold ? '' : '. The email about it couldn’t be sent.'),
        'decision' => $decision,
    ];
}

// Asks the expert for more. They keep their place, and nobody else sees them meanwhile.
function askForDetails(mysqli $conn, int $adminId, int $id, int $seen, string $request): array
{
    checkNote($request, DETAILS_LENGTH, 'Say what you need.');
    [$expert, $step, $isNew] = inTransaction($conn, function () use ($conn, $adminId, $id, $seen, $request): array {
        $expert = lockApplication($conn, $id);
        if (isDoneAlready($expert, $adminId, 'asked', $request)) {
            return [$expert, $expert['last']['action_id'], false];
        }
        refuseIfChanged($expert, $adminId, $seen);
        if (openRequest(applicationSteps($conn, $id))) {
            throw new Refusal("{$expert['name']} hasn’t answered the last question yet.", 409, ['title' => 'Already asked', 'isLate' => true, 'state' => 'pending']);
        }
        return [$expert, recordStep($conn, $adminId, $expert, 'asked', $request), true];
    });
    $isTold = !$isNew || emailExpert($conn, $expert, $step, 'We need a few details for your Mendly application',
        "Thank you for applying to Mendly. Before we can decide, we need a little more from you:\n\n$request\n\n"
        . 'Send it here: ' . appUrl('pages/application.php'));
    return ['success' => true, 'said' => $isTold ? "Sent to {$expert['name']}" : "{$expert['name']} sees it after logging in. The email about it couldn’t be sent."];
}

function nameOfExpert(mysqli $conn, int $id): string
{
    return firstName(allRows($conn, 'SELECT full_name FROM experts WHERE expert_id = ?', [$id])[0]['full_name'] ?? 'The expert');
}

// ---------------------------------------------------------------------
// Undoing
// ---------------------------------------------------------------------
// Why an admin can't take back the last step of an application, or ''. $expert has the step with it:
// action, admin_id, is_recent, and since when it counts (decided_time).
function whyNoUndo(mysqli $conn, int $adminId, array $expert): string
{
    $name = firstName($expert['full_name']);
    if ($expert['admin_id'] !== $adminId) {
        return 'Only the admin who decided can undo it.';
    }
    if (!$expert['is_recent']) {
        return 'A decision can be undone for ' . UNDO_MINUTES . ' minutes.';
    }
    // Once a customer relies on it, hiding the expert again would leave them alone with that
    $since = [$expert['expert_id'], $expert['decided_time']];
    return $expert['approval_status'] === 'approved' && allRows($conn, 'SELECT 1 FROM conversations WHERE expert_id = ? AND created_at >= FROM_UNIXTIME(?)
        UNION ALL SELECT 1 FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
            WHERE s.expert_id = ? AND rq.request_date >= FROM_UNIXTIME(?) LIMIT 1', [...$since, ...$since])
        ? "A customer has already been in touch with $name." : '';
}

// Puts an application back to where it was before the decision with this number. That stays in the
// history, and so does an email that has been sent.
function undoDecision(mysqli $conn, int $adminId, int $id, int $decision): array
{
    return inTransaction($conn, function () use ($conn, $adminId, $id, $decision): array {
        $expert = lockApplication($conn, $id);
        ['approval_status' => $status, 'name' => $name, 'last' => $last] = $expert;
        $isBack = $last && $status === 'pending' && $last['action'] === 'undone' && $last['admin_id'] === $adminId;   // by the first try
        if (!$isBack) {
            $why = $last && $status !== 'pending' && $last['action_id'] === $decision
                ? whyNoUndo($conn, $adminId, $last + $expert)
                : "Somebody has dealt with {$name}’s application again since then.";
            if ($why !== '') {
                throw new Refusal($why, 409, ['title' => 'Can’t be undone', 'isLate' => true, 'state' => $status]);
            }
            runSql($conn, "UPDATE experts SET approval_status = 'pending', verified = FALSE, rejection_reason = NULL, reviewed_at = NULL WHERE expert_id = ?", [$id]);
            recordStep($conn, $adminId, $expert, 'undone');
        }
        return ['success' => true, 'said' => "$name is waiting again" . (lastEmailed($conn, $id) ? '. The email we sent stays sent.' : '')];
    });
}

// ---------------------------------------------------------------------
// Emails
// ---------------------------------------------------------------------
// The last decision that the expert has an email about, or null
function lastEmailed(mysqli $conn, int $id): ?array
{
    return allRows($conn, "SELECT action_id, action, note FROM application_actions
        WHERE expert_id = ? AND action IN ('approved', 'rejected') AND is_emailed ORDER BY action_id DESC LIMIT 1", [$id])[0] ?? null;
}

// Sends an email about a step that is saved, and keeps that it was sent. Returns false if it
// couldn't be. Without an email server there is none, and the expert reads it on their pages.
function emailExpert(mysqli $conn, array $expert, int $step, string $subject, string $text): bool
{
    if (!mailConfigured()) {
        return true;
    }
    if (!sendMail($expert['email'], $subject, "Hi {$expert['full_name']},\n\n$text\n\n- The Mendly team\n")) {
        return false;
    }
    runSql($conn, 'UPDATE application_actions SET is_emailed = TRUE WHERE action_id = ?', [$step]);
    return true;
}

// Tells the expert what was decided. After an undone decision they can have an email that isn't
// true any more, or one that says just this. Then there is no second one.
function tellDecision(mysqli $conn, array $expert, int $decision, string $action, ?string $reason): bool
{
    $earlier = lastEmailed($conn, $expert['expert_id']);
    if ($earlier && [$earlier['action'], $earlier['note']] === [$action, $reason]) {
        runSql($conn, 'UPDATE application_actions SET is_emailed = TRUE WHERE action_id = ?', [$decision]);
        return true;
    }
    $before = $earlier ? "We've looked at your application again, so please ignore our last email about it.\n\n" : '';
    return $action === 'approved'
        ? emailExpert($conn, $expert, $decision, 'Your Mendly expert account is approved', $before
            . "Good news: your Mendly expert profile has been approved. Your services are now visible to customers.\n\n"
            . 'Manage them here: ' . appUrl('pages/my-services.php'))
        : emailExpert($conn, $expert, $decision, 'About your Mendly expert application', $before
            . "Thank you for applying to Mendly. Unfortunately we couldn't approve your expert profile this time.\n\n"
            . "Reason: $reason\n\n"
            . 'If you have questions, reply through our Contact page: ' . appUrl('pages/contact.php'));
}
