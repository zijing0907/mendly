<?php
// Reported reviews, and how admins decide about them (admin/reviews.php). Each report is a case of
// its own, with its number. So is a review that was written again after an admin had hidden the one
// before it: nobody has reported that one, and its number is that of the review, below zero.
//
// Every step locks the repair first, like everything that changes a review, and looks at how the
// case stands now. So two admins can't decide at the same moment, and nobody decides about something
// they haven't seen. Each step is kept (review_moderation), also one that was undone.
require_once __DIR__ . '/admin.php';   // waitingTime(), dayAndTime(), and with it moderation.php

const REPORTS_AT_ONCE = 50;

// What an admin can do about a case => what is kept of it
const REPORT_STEPS = [
    'keep'       => 'dismissed',
    'hide'       => 'hidden',
    'hide-photo' => 'photo_hidden',
    'show'       => 'restored',
    'show-photo' => 'photo_restored',
];

// An admin has decided about a review "r" without a report: it was written again, or what was hidden
// in the one before it still is. IS_WAITING (moderation.php) are those without a decision.
const IS_UNREPORTED = "(EXISTS (SELECT 1 FROM review_moderation m WHERE m.review_id = r.review_id AND m.report_id IS NULL AND " . ON_WHOLE_REVIEW . ")
    OR NOT EXISTS (SELECT 1 FROM review_reports p WHERE p.review_id = r.review_id) AND (r.hidden_at IS NOT NULL
        OR EXISTS (SELECT 1 FROM hidden_photos h WHERE h.photo = " . BEFORE_PHOTO . ")
        OR EXISTS (SELECT 1 FROM hidden_photos h INNER JOIN review_media m ON h.photo = " . REVIEW_PHOTO . ' WHERE m.review_id = r.review_id)))';

// ---------------------------------------------------------------------
// Finding them
// ---------------------------------------------------------------------
// What an address asks for. What can't be is left out.
function reportChoices(array $query): array
{
    $text   = fn(string $name): string => is_string($query[$name] ?? null) ? trimmed(mb_scrub($query[$name])) : '';
    $number = fn(string $name): int => preg_match('/^-?\d{1,10}$/D', $text($name)) ? (int) $text($name) : 0;
    return [
        'show'   => $text('show') === 'done' ? 'done' : 'waiting',
        'search' => mb_substr($text('search'), 0, 100),
        'page'   => max(1, min(999, $number('page'))),
        'id'     => $number('id'),
        'next'   => $number('next'),   // this one has been dealt with, so the next one opens
    ];
}

// The address with some changes. What is as usual isn't part of it.
function reportsUrl(array $choices, array $changes = []): string
{
    $asked = array_diff_assoc(array_merge($choices, $changes), reportChoices([]));
    return rtrim('admin/reviews.php?' . http_build_query($asked), '?');
}

// The cases that two conditions find, one for reports "p" and one for reviews "r" without one: the
// number of each, its review, whether it is done, since when it waits, and the time of the last
// decision that counts for it
function reportRows(mysqli $conn, string $reports, array $reportValues, string $reviews, array $reviewValues): array
{
    $lastOf = fn(string $which): string => "(SELECT MAX(m.created_at) FROM review_moderation m WHERE m.review_id = r.review_id AND $which AND " . IS_STANDING . ')';
    return allRows($conn, "SELECT p.report_id AS id, r.review_id, p.status <> 'pending' AS is_done, UNIX_TIMESTAMP(p.created_at) AS sent_time,
            UNIX_TIMESTAMP(COALESCE(" . $lastOf("(m.report_id = p.report_id OR m.photo = p.photo OR m.action IN ('hidden', 'restored'))") . ', p.handled_at, p.created_at)) AS done_time
        ' . REVIEWS_FROM . "
        INNER JOIN review_reports p ON p.review_id = r.review_id
        LEFT JOIN customers pc ON p.reporter_type = 'customer' AND pc.customer_id = p.reporter_id
        LEFT JOIN experts pe ON p.reporter_type = 'expert' AND pe.expert_id = p.reporter_id
        WHERE $reports
        UNION ALL SELECT -CAST(r.review_id AS SIGNED), r.review_id, NOT (" . IS_WAITING . '), UNIX_TIMESTAMP(r.review_date),
            UNIX_TIMESTAMP(COALESCE(' . $lastOf('m.report_id IS NULL') . ', r.hidden_at, r.review_date))
        ' . REVIEWS_FROM . ' WHERE (' . IS_WAITING . ' OR ' . IS_UNREPORTED . ") AND $reviews", [...$reportValues, ...$reviewValues]);
}

// The cases that somebody asks for, in their order: first what waits, with the oldest on top, then
// what is done, with the last decision on top. A search looks at both. All of its words have to be in
// the item, the service, a name, the reason or what the report says.
function findReports(mysqli $conn, array $choices): array
{
    $reasons = 'CASE p.reason';
    foreach (REPORT_REASONS as $reason => $words) {
        $reasons .= " WHEN '$reason' THEN '$words'";
    }
    $about = "rq.item_name, s.title, cu.full_name, u.full_name";
    $texts = [
        "CONCAT_WS(' ', $about, pc.full_name, pe.full_name, $reasons END, p.details)",
        "CONCAT_WS(' ', $about, '" . WRITTEN_AGAIN . "')",
    ];
    $where = $values = [];
    foreach (preg_split('/\s+/u', $choices['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
        // Two kinds of apostrophe are the same to somebody who searches
        $where[]  = '%s LIKE ?';
        $values[] = '%' . preg_replace("/['‘’]/u", '_', likeText($word)) . '%';
    }
    [$reports, $reviews] = array_map(fn(string $text): string => str_replace('%s', $text, implode(' AND ', $where ?: ['TRUE'])), $texts);

    $found = reportRows($conn, $reports, $values, $reviews, $values);
    if ($choices['search'] === '') {
        $found = array_filter($found, fn(array $one): bool => (bool) $one['is_done'] === ($choices['show'] === 'done'));
    }
    usort($found, fn(array $a, array $b): int => $a['is_done'] <=> $b['is_done']
        ?: ($a['is_done'] ? [$b['done_time'], $b['id']] <=> [$a['done_time'], $a['id']] : [$a['sent_time'], $a['id']] <=> [$b['sent_time'], $b['id']]));
    return $found;
}

const WRITTEN_AGAIN = 'Written again after it was hidden';

// The one that comes after a case that has just been dealt with, or the first one if it was the last.
// 0 if nothing waits.
function nextReport(mysqli $conn, array $found, int $id): int
{
    $sent    = reportRow($conn, $id)['sent_time'] ?? 0;
    $waiting = array_filter($found, fn(array $one): bool => !$one['is_done'] && $one['id'] !== $id);
    $later   = array_filter($waiting, fn(array $one): bool => [$one['sent_time'], $one['id']] > [$sent, $id]);
    return (reset($later) ?: reset($waiting) ?: ['id' => 0])['id'];
}

function reportRow(mysqli $conn, int $id): ?array
{
    return reportRows($conn, 'p.report_id = ?', [$id], 'r.review_id = ?', [-$id])[0] ?? null;
}

// ---------------------------------------------------------------------
// What is known about them
// ---------------------------------------------------------------------
// Some cases, in this order. Each has its review (reviewsWith) with everything that is hidden, and
//   report    who reported it, when and why, or null
//   title     the reason in words, and "words" are what else the report says
//   photo     the name of the photo it is about, or ''. isHere says whether it is still in the
//             review, and isPhotoHidden whether an admin has hidden it.
//   open_...  how many reports about the review wait, and the names of the photos they are about
//   history   every step about the reviews of this repair, and "last" the one that counts for it now
//   outcome   that in words, '' as long as it waits
//   ways      what an admin can do about it now (REPORT_STEPS), and "asks" which of these they have
//             to confirm
//   seen      a print of all that matters for a decision. A page sends it back.
function reportsOf(mysqli $conn, array $ids): array
{
    if (!$ids) {
        return [];
    }
    $marks   = marksFor($ids);
    $rows    = array_column(reportRows($conn, "p.report_id IN ($marks)", $ids, "-CAST(r.review_id AS SIGNED) IN ($marks)", $ids), null, 'id');
    $reports = array_column(allRows($conn, "SELECT p.report_id, p.reason, p.details, p.photo, p.status, p.closed_by, p.reporter_type, p.reporter_id,
            IF(COALESCE(pc.deleted_at, pe.deleted_at) IS NULL, COALESCE(pc.full_name, pe.full_name), NULL) AS reporter
        FROM review_reports p
        LEFT JOIN customers pc ON p.reporter_type = 'customer' AND pc.customer_id = p.reporter_id
        LEFT JOIN experts pe ON p.reporter_type = 'expert' AND pe.expert_id = p.reporter_id
        WHERE p.report_id IN ($marks)", $ids), null, 'report_id');
    $its     = array_values(array_unique(array_column($rows, 'review_id'))) ?: [0];
    $marks   = marksFor($its);
    $reviews = array_column(reviewsWith($conn, "r.review_id IN ($marks)", $its), null, 'review_id');
    $repairs = array_column(allRows($conn, "SELECT r.review_id, UNIX_TIMESTAMP(rq.completed_at) AS completed_time,
            (SELECT COUNT(*) FROM review_reports p WHERE p.review_id = r.review_id AND p.status = 'pending') AS open_reports,
            (SELECT GROUP_CONCAT(p.photo) FROM review_reports p WHERE p.review_id = r.review_id AND p.status = 'pending') AS open_photos
        FROM reviews r INNER JOIN repair_requests rq ON rq.request_id = r.request_id WHERE r.review_id IN ($marks)", $its), null, 'review_id');
    $history = [];
    foreach (allRows($conn, 'SELECT m.action_id, m.request_id, m.review_id, m.report_id, m.admin_id, m.action, m.photo, m.state_before, m.undoes, a.username,
            UNIX_TIMESTAMP(m.created_at) AS time, m.created_at > CURRENT_TIMESTAMP - INTERVAL ' . UNDO_MINUTES . ' MINUTE AS is_recent, ' . IS_STANDING . " AS is_standing
        FROM review_moderation m LEFT JOIN admins a ON a.admin_id = m.admin_id
        WHERE m.request_id IN (SELECT request_id FROM reviews WHERE review_id IN ($marks)) ORDER BY m.action_id", $its) as $step) {
        $history[$step['request_id']][] = $step;
    }
    // A hidden photo that the customer has taken out and added again has another name now
    $again = [];
    foreach (allRows($conn, "SELECT was.photo, now.photo AS name FROM hidden_photos was
        INNER JOIN hidden_photos now ON now.request_id = was.request_id AND now.file_print = was.file_print AND now.photo <> was.photo
        WHERE was.request_id IN (SELECT request_id FROM reviews WHERE review_id IN ($marks))", $its) as $one) {
        $again[$one['photo']][] = $one['name'];
    }

    return array_map(function (int $id) use ($rows, $reports, $reviews, $repairs, $history, $again): array {
        $review = $reviews[$rows[$id]['review_id']];
        $report = $reports[$id] ?? null;
        $isDone = (bool) $rows[$id]['is_done'];
        $names  = array_map(nameOfPhoto(...), array_filter([$review['before'], ...array_column($review['media'], 'file')]));
        $steps  = $history[$review['request_id']] ?? [];
        $photo  = (string) ($report ? $report['photo'] : nameOfPhoto($review['hidden'][0] ?? photoAddress('')));
        // The same one can have another name by now, and so can the one that the last steps were about
        $known = array_filter($steps, fn(array $step): bool => $step['photo'] !== null && $step['review_id'] === $review['review_id']
            && $step['report_id'] === ($report ? $id : null));
        foreach (in_array($photo, $names, true) ? [] : [$photo, ...array_reverse(array_column($known, 'photo'))] as $name) {
            $now = array_values(array_intersect([$name, ...$again[$name] ?? []], $names))[0] ?? '';
            if ($now !== '') {
                $photo = $now;
                break;
            }
        }
        $isHere        = in_array($photo, $names, true);
        $isPhotoHidden = $isHere && in_array(photoAddress($photo), $review['hidden'], true);
        $isHidden      = (bool) $review['is_hidden'];

        // What an admin reads first. "Something else" says nothing, so a short explanation does it.
        $title   = $report ? REPORT_REASONS[$report['reason']] : ($isPhotoHidden && !$isHidden ? 'A hidden photo was added again' : WRITTEN_AGAIN);
        $details = trim((string) ($report['details'] ?? ''));
        if ($report && $report['reason'] === 'other' && $details !== '' && mb_strlen($details) <= 80 && !str_contains($details, "\n")) {
            [$title, $details] = [rtrim($details, '.'), ''];
        }

        // The last step that counts for this case. What is hidden now comes before anything else.
        $about = array_filter($steps, fn(array $step): bool => $step['is_standing'] && $step['review_id'] === $review['review_id']
            && (in_array($step['action'], ['hidden', 'restored'], true) || ($photo !== '' && $step['photo'] === $photo) || ($report && $step['report_id'] === $id)));
        $wanted = $isHidden ? 'hidden' : ($isPhotoHidden ? 'photo_hidden' : '');
        $last   = end($about) ?: null;
        foreach ($about as $step) {
            $last = $step['action'] === $wanted ? $step : $last;
        }
        $outcome = match (true) {
            $isHidden      => 'Whole review hidden',
            $isPhotoHidden => 'Photo hidden',
            default        => match ($last['action'] ?? ($report['status'] ?? '')) {
                'restored', 'resolved' => 'Review shown again',
                'photo_restored'       => 'Photo shown again',
                'photo_hidden'         => 'Photo hidden',   // and the customer has taken it out since
                default                => $photo === '' ? 'Review kept' : 'Photo kept',
            },
        };

        $ways = $report && !$isDone ? ['keep'] : [];
        array_push($ways, ...match (true) {
            !$report && !$isDone => ['hide', 'show'],
            $isHidden            => $isDone ? ['show'] : [],
            default              => ['hide'],
        });
        if ($isHere && ($isPhotoHidden ? $isDone : $report && !$isHidden)) {
            $ways[] = $isPhotoHidden ? 'show-photo' : 'hide-photo';
        }
        return $rows[$id] + $repairs[$review['review_id']] + [
            'review'        => $review,
            'report'        => $report,
            'title'         => $title,
            'words'         => $details,
            'photo'         => $photo,
            'photos'        => $names,
            'isHere'        => $isHere,
            'isPhotoHidden' => $isPhotoHidden,
            'history'       => $steps,
            'last'          => $isDone ? $last : null,
            'outcome'       => $isDone ? $outcome : '',
            'ways'          => $ways,
            'asks'          => array_intersect($ways, $isDone ? ['hide', 'show', 'show-photo'] : ($report ? ['hide'] : [])),
            'seen'          => md5(json_encode([$isDone, $report['closed_by'] ?? 0, $isHidden, $isPhotoHidden])) . "-{$review['stamp']}",
        ];
    }, array_values(array_filter($ids, fn(int $id): bool => isset($rows[$id], $reviews[$rows[$id]['review_id']]))));
}

// Everything that admin/reviews.php shows for an address
function reportsToShow(mysqli $conn, int $adminId, array $choices): array
{
    if ($choices['next']) {
        $choices = array_merge($choices, ['show' => 'waiting', 'page' => 1]);
        $next    = nextReport($conn, findReports($conn, $choices), $choices['next']);
        // Nothing else waits among what was searched for, so the queue goes on without the search
        if (!$next && $choices['search'] !== '') {
            $choices['search'] = '';
            $next = nextReport($conn, findReports($conn, $choices), $choices['next']);
        }
        $choices = array_merge($choices, ['id' => $next, 'next' => 0]);
    }

    // A case with its own address is in its own list, whatever else the address says
    $case = $choices['id'] ? reportsOf($conn, [$choices['id']])[0] ?? null : null;
    $choices['id'] = $case['id'] ?? 0;
    if ($case && $choices['search'] === '') {
        $choices['show'] = $case['is_done'] ? 'done' : 'waiting';
    }

    $ids   = array_column(findReports($conn, $choices), 'id');
    $place = $case ? array_search($case['id'], $ids, true) : false;
    // The queue reaches at least as far as the one that is open
    $choices['page'] = max(1, min(max($choices['page'], intdiv((int) $place, REPORTS_AT_ONCE) + 1), (int) ceil(count($ids) / REPORTS_AT_ONCE)));
    // A wide window always has one open: the first, if nobody has chosen another
    $case ??= $ids ? reportsOf($conn, [$ids[0]])[0] ?? null : null;
    return [
        'choices' => $choices,
        'rows'    => reportsOf($conn, array_slice($ids, 0, $choices['page'] * REPORTS_AT_ONCE)),
        'total'   => count($ids),
        'place'   => $place === false ? 0 : $place + 1,
        'waiting' => waitingReports($conn),
        'case'    => $case ? $case + ['canUndo' => $case['last'] && whyNotUndone($conn, $adminId, $case, $case['last']) === ''] : null,
    ];
}

// ---------------------------------------------------------------------
// Deciding
// ---------------------------------------------------------------------
// The repair that a case is about. See requestOfReview() for why this comes before a transaction.
function requestOfReport(mysqli $conn, int $id): int
{
    return requestOfReview($conn, $id < 0 ? -$id : allRows($conn, 'SELECT review_id FROM review_reports WHERE report_id = ?', [$id])[0]['review_id'] ?? 0);
}

// A case as it stands now. Nobody else can change its review until the transaction is over.
function lockReport(mysqli $conn, int $requestId, int $id): array
{
    allRows($conn, 'SELECT request_id FROM repair_requests WHERE request_id = ? FOR UPDATE', [$requestId]);
    return reportsOf($conn, [$id])[0]
        ?? throw new Refusal('The customer has deleted it.', 404, ['title' => 'This review is gone', 'isLate' => true, 'state' => 'gone']);
}

// Somebody was faster: another admin, the same one in another tab, or the customer, who has changed
// the review
function refuseIfChanged(array $case, int $adminId, string $seen): void
{
    if ($case['seen'] === $seen) {
        return;
    }
    if (explode('-', $case['seen'])[0] === explode('-', $seen)[0]) {
        throw new Refusal(givenName($case['review']['customer_name']) . ' changed it while you were reading. Look at it again first.',
            409, ['title' => 'This review has changed', 'isLate' => true, 'state' => 'changed']);
    }
    // Without a decision that counts, somebody has just undone one
    $step = $case['last'] ?? (end($case['history']) ?: null);
    [$title, $did] = match (true) {
        !$case['is_done']                       => ['This one waits again', 'undid the decision'],
        $case['outcome'] === 'Photo hidden'     => ['Already hidden', 'hid the photo'],
        (bool) $case['review']['is_hidden']     => ['Already hidden', 'hid the whole review'],
        $case['outcome'] === 'Photo kept'       => ['Already kept', 'kept the photo'],
        $case['outcome'] === 'Review kept'      => ['Already kept', 'kept the review'],
        $case['outcome'] === 'Photo shown again' => ['Already shown again', 'showed the photo again'],
        default                                 => ['Already shown again', 'showed the review again'],
    };
    throw new Refusal(($step['admin_id'] ?? 0) === $adminId ? "You $did in another tab." : "Another admin $did while you were reading.",
        409, ['title' => $title, 'isLate' => true, 'state' => $case['is_done'] ? 'done' : 'changed']);
}

// Keeps what has happened, and returns its number
function recordStep(mysqli $conn, int $adminId, array $case, string $action, ?string $photo, ?int $undoes = null): int
{
    $isHidden = $photo === null ? $case['review']['is_hidden'] : $case['isPhotoHidden'];
    runSql($conn, 'INSERT INTO review_moderation (request_id, review_id, report_id, admin_id, action, photo, state_before, reason, undoes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $case['review']['request_id'], $case['review_id'], $case['report']['report_id'] ?? null, $adminId, $action, $photo,
        $isHidden ? 'hidden' : 'shown', $case['report']['reason'] ?? null, $undoes,
    ]);
    return (int) mysqli_insert_id($conn);
}

// Closes open reports with a decision, and returns how many
function closeReports(mysqli $conn, int $adminId, int $step, string $status, string $which, array $values): int
{
    return mysqli_stmt_affected_rows(runSql($conn, "UPDATE review_reports SET status = ?, is_open = NULL, handled_at = CURRENT_TIMESTAMP, handled_by = ?, closed_by = ?
        WHERE status = 'pending' AND $which", [$status, $adminId, $step, ...$values]));
}

// "5 stars"
function starsInWords(array $review): string
{
    return $review['rating'] . ($review['rating'] === 1 ? ' star' : ' stars');
}

// An admin keeps or hides what a report is about, or shows it again ($way is one of REPORT_STEPS).
// $seen is the print of the case that they have read. The number of the decision is for undoing it.
function decideReport(mysqli $conn, int $adminId, int $id, string $way, string $seen, bool $isConfirmed): array
{
    $action    = REPORT_STEPS[$way];
    $requestId = requestOfReport($conn, $id);
    $unused    = [];
    $done      = savingFiles($conn, function (array &$paths) use ($conn, $adminId, $requestId, $id, $way, $action, $seen, $isConfirmed, &$unused): array {
        $unused   = [];
        $case     = lockReport($conn, $requestId, $id);
        $reviewId = $case['review_id'];
        $isAgain  = !$case['report'] && !$case['is_done'];   // a review that waits because it was written again
        $said     = match ($way) {
            'keep'       => $case['photo'] === '' || !$case['isHere'] ? 'Review kept' : 'Photo kept',
            'hide'       => $isAgain ? 'Review stays hidden' : 'Review hidden',
            'hide-photo' => 'Photo hidden',
            'show'       => $isAgain ? 'Review shown' : 'Review shown again',
            'show-photo' => 'Photo shown again',
        };

        // The answer to a first try can get lost. The second one changes nothing then.
        $latest = end($case['history']);
        if ($latest && $latest['is_standing'] && $latest['is_recent'] && $case['seen'] !== $seen
            && [$latest['admin_id'], $latest['action'], $latest['report_id'], $latest['review_id']] === [$adminId, $action, $case['report']['report_id'] ?? null, $reviewId]) {
            return ['success' => true, 'said' => $said, 'decision' => $latest['action_id']];
        }
        refuseIfChanged($case, $adminId, $seen);
        if (!in_array($way, $case['ways'], true)) {
            throw new Refusal('This can’t be done about this review any more. Please load the page again.', 409);
        }
        if (in_array($way, $case['asks'], true) && !$isConfirmed) {
            throw new Refusal('Please confirm this first.', 422, ['confirm' => $way]);
        }

        $ofPhoto = str_ends_with($way, 'photo') || ($way === 'keep' && $case['photo'] !== '');
        $step    = recordStep($conn, $adminId, $case, $action, $ofPhoto ? $case['photo'] : null);
        $changed = match ($way) {
            'keep' => closeReports($conn, $adminId, $step, 'dismissed', 'report_id = ?', [$id]),
            'hide' => $isAgain ? 1 : mysqli_stmt_affected_rows(runSql($conn, 'UPDATE reviews SET hidden_at = CURRENT_TIMESTAMP WHERE review_id = ? AND hidden_at IS NULL', [$reviewId])),
            'show' => mysqli_stmt_affected_rows(runSql($conn, 'UPDATE reviews SET hidden_at = NULL WHERE review_id = ? AND hidden_at IS NOT NULL', [$reviewId])),
            default => 1,
        };
        if ($changed !== 1) {
            throw new RuntimeException("The decision about case $id changed nothing");
        }
        // What is hidden answers every open report about it, and no other
        if ($way === 'hide') {
            closeReports($conn, $adminId, $step, 'resolved', 'review_id = ?', [$reviewId]);
        } elseif ($way === 'hide-photo') {
            $names = hidePhoto($conn, $requestId, $case['photo'], $paths, $unused);
            closeReports($conn, $adminId, $step, 'resolved', 'review_id = ? AND photo IN (' . marksFor($names) . ')', [$reviewId, ...$names]);
        } elseif ($way === 'show-photo') {
            unhidePhoto($conn, $requestId, $case['photo']);
        }
        return ['success' => true, 'said' => $said, 'decision' => $step];
    });
    deleteUploads($conn, $unused);
    return $done;
}

// ---------------------------------------------------------------------
// Undoing
// ---------------------------------------------------------------------
// Why an admin can't take back a step of a case, or ''
function whyNotUndone(mysqli $conn, int $adminId, array $case, array $step): string
{
    $changed = 'Somebody has dealt with this review again since then.';
    if ($step['admin_id'] !== $adminId) {
        return 'Only the admin who decided can undo it.';
    }
    if (!$step['is_standing'] || $step['review_id'] !== $case['review_id']) {
        return $changed;
    }
    if (!$step['is_recent']) {
        return 'A decision can be undone for ' . UNDO_MINUTES . ' minutes.';
    }
    foreach ($case['history'] as $one) {
        $isLater = $one['action_id'] > $step['action_id'] && $one['is_standing'];
        if ($isLater && (in_array($one['action'], ['hidden', 'restored'], true)
            || ($one['photo'] !== null && $one['photo'] === $step['photo'])
            || ($one['report_id'] !== null && $one['report_id'] === $step['report_id']))) {
            return $changed;
        }
    }
    if ($step['action'] === 'photo_restored' && !in_array($step['photo'], $case['photos'], true)) {
        return givenName($case['review']['customer_name']) . ' has taken the photo out of the review.';
    }
    // What was shown again can have a new report, and nobody has looked at that one yet. And nobody
    // can have two open reports about one review.
    $isReported = match ($step['action']) {
        'restored'       => $case['open_reports'] > 0,
        'photo_restored' => (bool) allRows($conn, "SELECT 1 FROM review_reports WHERE review_id = ? AND photo = ? AND status = 'pending' LIMIT 1", [$case['review_id'], $step['photo']]),
        default          => (bool) allRows($conn, 'SELECT 1 FROM review_reports p INNER JOIN review_reports n
            ON n.review_id = p.review_id AND n.reporter_type = p.reporter_type AND n.reporter_id = p.reporter_id AND n.is_open = TRUE
            WHERE p.closed_by = ? LIMIT 1', [$step['action_id']]),
    };
    return $isReported ? 'There is a new report about it. Please decide about that one.' : '';
}

// Puts everything back to where it was before the decision with this number: what was hidden or
// shown, and the reports that it closed. It stays in the history.
function undoReport(mysqli $conn, int $adminId, int $id, int $decision): array
{
    $requestId = requestOfReport($conn, $id);
    $unused    = [];
    $done      = savingFiles($conn, function (array &$paths) use ($conn, $adminId, $requestId, $id, $decision, &$unused): array {
        $unused = [];
        $case   = lockReport($conn, $requestId, $id);
        $step   = array_column($case['history'], null, 'action_id')[$decision] ?? null;
        $said   = match ($step['action'] ?? '') {
            'restored'       => 'Review hidden again',
            'photo_restored' => 'Photo hidden again',
            default          => 'Waiting again',
        };
        foreach ($case['history'] as $one) {
            if ($one['undoes'] === $decision && $one['admin_id'] === $adminId) {
                return ['success' => true, 'said' => $said];   // by the first try
            }
        }
        $why = $step && in_array($step['action'], REPORT_STEPS, true) ? whyNotUndone($conn, $adminId, $case, $step) : 'This decision isn’t there any more.';
        if ($why !== '') {
            throw new Refusal($why, 409, ['title' => 'Can’t be undone', 'isLate' => true, 'state' => 'changed']);
        }

        recordStep($conn, $adminId, $case, 'undone', $step['photo'], $decision);
        $reviewId = $case['review_id'];
        if ($step['action'] === 'hidden' && $step['state_before'] !== 'hidden') {   // otherwise it just waits again
            runSql($conn, 'UPDATE reviews SET hidden_at = NULL WHERE review_id = ?', [$reviewId]);
        } elseif ($step['action'] === 'restored') {
            // Hidden since the last decision to do so, or since it was written again
            runSql($conn, "UPDATE reviews r SET r.hidden_at = COALESCE((SELECT MAX(m.created_at) FROM review_moderation m
                WHERE m.review_id = r.review_id AND m.action = 'hidden' AND " . IS_STANDING . '), r.review_date) WHERE r.review_id = ?', [$reviewId]);
        } elseif ($step['action'] === 'photo_hidden') {
            unhidePhoto($conn, $requestId, $step['photo']);
        } elseif ($step['action'] === 'photo_restored') {
            hidePhoto($conn, $requestId, $step['photo'], $paths, $unused);
        }
        runSql($conn, "UPDATE review_reports SET status = 'pending', is_open = TRUE, handled_at = NULL, handled_by = NULL, closed_by = NULL WHERE closed_by = ?", [$decision]);
        return ['success' => true, 'said' => $said];
    });
    deleteUploads($conn, $unused);
    return $done;
}
