<?php
// Admin: reviews that somebody has reported, or only one photo of them. A report changes nothing
// until an admin decides here. What waits is on the left, and the one that is open on the right. On
// a small window each has a page of its own. The rules are in includes/reports.php.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/reports.php';
/** @var mysqli $conn */

// This page says who has reported something, and shows what is hidden, so only admins may see it
$adminId   = requireAdmin();
$choices   = reportChoices($_GET);
$toConfirm = '';   // without scripts: what an admin has to confirm first

// --- Keep, hide, show again or undo ----------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int) ($_POST['id'] ?? 0);
    $way    = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $decide = fn(): array => match (true) {
        $way === 'undo'            => undoReport($conn, $adminId, $id, (int) ($_POST['decision'] ?? 0)),
        isset(REPORT_STEPS[$way])  => decideReport($conn, $adminId, $id, $way, sentText('seen'), isset($_POST['confirmed'])),
        default                    => throw new Refusal('Something is missing. Please load the page again.', 400),
    };
    ignore_user_abort(true);   // nothing stops halfway
    if (wantsJson()) {
        answerJson($decide);
    }

    // Without scripts the page loads again
    try {
        $_SESSION['admin_said'] = $decide()['said'];
        $isNext = isset($_POST['waiting']) && $way !== 'undo';
        redirect(reportsUrl($choices, $isNext ? ['id' => 0, 'next' => $id] : ['id' => $id]));
    } catch (RuntimeException $problem) {
        $isRefusal = $problem instanceof Refusal;
        if (!$isRefusal) {
            error_log('Mendly: ' . $problem->getMessage());
        }
        http_response_code($isRefusal ? $problem->getCode() : 500);
        $toConfirm = $isRefusal ? $problem->more['confirm'] ?? '' : '';
        $notice    = $toConfirm ? null : ['toast', $isRefusal ? $problem->getMessage() : 'Something went wrong. Please try again.'];
        $choices['id'] = $id;
    }
} elseif (isset($_SESSION['admin_said'])) {
    $notice = ['toast toast-done', $_SESSION['admin_said']];
    unset($_SESSION['admin_said']);
}

// --- What the page shows ---------------------------------------------------------
try {
    $found = reportsToShow($conn, $adminId, $choices);
    ['choices' => $choices, 'case' => $case] = $found;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $found = null;   // never an empty queue, because that would say that nothing waits
}
$link = fn(array $changes = []): string => reportsUrl($choices, $changes);

// What somebody is asked before the review disappears, or before something is shown again. With
// "instead", the first answer does less than what they wanted (assets/js/reports.js).
$question = function (array $case, string $way): array {
    $expert = $case['review']['expert_name'];
    $stars  = ($case['review']['rating'] === 1 ? 'this ' : 'these ') . starsInWords($case['review']);
    $others = $case['open_reports'] - (int) ($case['report'] && !$case['is_done']);
    $hidden = count($case['review']['hidden']);
    $closes = match (true) {
        $others < 1   => '',
        $others === 1 => ' The other report about it closes too.',
        default       => " The $others other reports about it close too.",
    };
    return match (true) {
        $way === 'show-photo' => [
            'title' => 'Show this photo again?',
            'text'  => $case['review']['is_hidden'] ? 'The review itself stays hidden for now.' : 'Everybody can see it in the review again.',
            'yes'   => 'Show photo again',
            'no'    => 'Go back',
        ],
        $way === 'show' => [
            'title' => 'Show this review again?',
            'text'  => "Everybody can see it again, and $expert gets $stars back." . match ($hidden) { 0 => '', 1 => ' Its hidden photo stays hidden.', default => ' Its hidden photos stay hidden.' },
            'yes'   => 'Show review again',
            'no'    => 'Go back',
        ],
        in_array('hide-photo', $case['ways'], true) => [
            'title'   => 'Hide the whole review?',
            'text'    => "$expert loses $stars, and nobody else sees the review any more. If only the photo is the problem, hiding the photo is enough.$closes",
            'yes'     => 'Hide photo only',
            'no'      => 'Hide whole review',
            'instead' => 'hide-photo',
        ],
        default => [
            'title' => 'Hide this review?',
            'text'  => "$expert loses $stars, and nobody else sees the review any more.$closes",
            'yes'   => 'Hide review',
            'no'    => 'Go back',
        ],
    };
};
$author   = fn(string $name): string => $name === FORMER_CUSTOMER ? 'a former customer' : publicName($name) . ', customer';
$reporter = function (array $case): array {   // who it was, and what they have to do with it
    $report   = $case['report'];
    $isExpert = $report['reporter_type'] === 'expert';
    return [$report['reporter'] ?? '', match (true) {
        !$isExpert                                                 => 'customer',
        $report['reporter_id'] === $case['review']['expert_id']    => 'who did this repair',
        default                                                    => 'another expert',
    }, $isExpert ? 'expert' : 'customer'];
};

if ($found) {
    $isDone = $choices['show'] === 'done';
    $queue  = [
        'title'  => 'Reports',
        'label'  => 'Search by item, reviewer, expert or what the report says',
        'path'   => 'admin/reviews.php',
        'keep'   => $isDone ? ['show' => 'done'] : [],
        'search' => $choices['search'],
        'found'  => $found['total'] ? number_format($found['total']) . ' found' : '',
        'tabs'   => [
            'Waiting ' . number_format($found['waiting']) => [$link(['show' => 'waiting', 'id' => 0, 'page' => 1]), !$isDone],
            'Done' => [$link(['show' => 'done', 'id' => 0, 'page' => 1]), $isDone],
        ],
        'rows'   => array_map(function (array $row) use ($case, $link, $question, $reporter, $author): array {
            [$name, , $role] = $row['report'] ? $reporter($row) : ['', '', ''];
            $again  = array_values(array_intersect(['show', 'show-photo'], $row['ways']))[0] ?? '';
            $common = [
                'id'     => $row['id'],
                'href'   => $link(['id' => $row['id']]),
                'isOpen' => $case && $row['id'] === $case['id'],
                'title'  => $row['review']['item'],
            ];
            if (!$row['is_done']) {
                return $common + [
                    'when'   => waitingTime((int) $row['sent_time']),
                    'isLate' => daysSince((int) $row['sent_time']) > 1,
                    'words'  => $row['title'],
                    'about'  => match (true) {
                        $row['report'] === null => 'By ' . $author($row['review']['customer_name']),
                        $name === ''            => "Reported by a former $role",
                        default                 => "Reported by $name, $role",
                    },
                ];
            }
            return $common + [
                'when'   => dayInShort(malaysianTime('@' . (int) ($row['last']['time'] ?? $row['done_time']))),
                'isLate' => false,
                'words'  => $row['outcome'],
                'about'  => 'By ' . ($row['last']['username'] ?? 'a former admin'),
            ] + ($again === '' ? ['open' => 'Open report'] : ['undo' => [
                'words'  => $again === 'show' ? 'Show review again' : 'Show photo again',
                'action' => $again,
                'fields' => ['id' => $row['id'], 'seen' => $row['seen']],
                'name'   => $row['review']['item'],
                'ask'    => $question($row, $again),
            ]]);
        }, $found['rows']),
        'more'   => count($found['rows']) < $found['total'] ? $link(['page' => $choices['page'] + 1]) : '',
        'empty'  => match (true) {
            $choices['search'] !== '' => [
                'title'  => "No reports about “{$choices['search']}”",
                'text'   => 'Try an item or a name instead.',
                'button' => ['Clear search', $link(['search' => '', 'id' => 0, 'page' => 1])],
            ],
            $isDone => ['title' => 'Nothing done yet', 'text' => 'Reports you decide about will show here.', 'button' => null],
            default => ['title' => 'Nothing waiting', 'text' => 'New reports will show here, oldest first.', 'button' => null],
        },
    ];
}

if ($found && $case) {
    $id       = $case['id'];
    $review   = $case['review'];
    $isOver   = (bool) $case['is_done'];
    $writer   = publicName($review['customer_name']);
    $given    = givenName($review['customer_name']);
    $helper   = firstName($review['expert_name']);
    $stars    = starsInWords($review);
    $ways     = $case['ways'];
    $isPhoto  = in_array('hide-photo', $ways, true);
    $others   = $case['open_reports'] - (int) ($case['report'] && !$isOver);
    $reported = $case['isHere'] ? photoAddress($case['photo']) : '';
    $open     = array_map(photoAddress(...), array_filter(explode(',', (string) $case['open_photos'])));

    // Its photos and videos, the one that this is about first: file => what it says below
    $photos = [];
    foreach ([...($review['before'] === null ? [] : [['file' => $review['before'], 'video' => false]]), ...$review['media']] as $at => $photo) {
        $file  = $photo['file'];
        $what  = $photo['video'] ? 'video' : 'photo';
        $place = $review['before'] === null ? '' : ($at ? 'After' : 'Before');
        $photos[$file] = [
            'video'   => $photo['video'],
            'caption' => implode(', ', array_filter([$place, match (true) {
                in_array($file, $review['hidden'], true) => $place ? 'hidden' : 'Hidden',
                $file === $reported                      => $place ? 'reported' : 'Reported',
                default                                  => '',
            }])) ?: ucfirst($what),
            'note'    => match (true) {
                in_array($file, $review['hidden'], true) => ["This $what is hidden", 'Hidden'],
                in_array($file, $open, true)             => ["Another report is about this $what", 'Another report'],
                default                                  => ["This $what wasn’t reported", 'No report'],
            },
        ];
    }

    $done  = $review['rating'] < 3 ? 'Could be better: ' : 'Liked: ';
    $facts = array_filter([
        "{$given}’s repair with $helper" => $review['item'] . ($case['completed_time'] ? ', completed ' . shortDay((int) $case['completed_time']) : ''),
        'Service'                        => $review['title'] === $review['item'] ? '' : $review['title'],
        'Who sees it'                    => match (true) {
            (bool) $review['is_hidden'] => "Only $given and admins",
            (bool) $review['hidden']    => 'Everybody, without ' . (count($review['hidden']) === 1 ? 'the hidden photo' : 'the hidden photos'),
            default                     => 'Everybody',
        },
        'Also waiting'                   => $others > 0 ? $others . ($others === 1 ? ' other report about it' : ' other reports about it') : '',
    ]);

    $steps = [
        'dismissed'      => ['Review kept', 'Photo kept'],
        'hidden'         => ['Whole review hidden', ''],
        'restored'       => ['Review shown again', ''],
        'photo_hidden'   => ['', 'Photo hidden'],
        'photo_restored' => ['', 'Photo shown again'],
        'undone'         => ['Decision undone', 'Decision undone'],
    ];
    $last = $case['last'];
    $hint = match (true) {
        // [in a wide window, and with less room]
        $isOver                 => array_fill(0, 2, $case['outcome'] . ' by ' . ($last['username'] ?? 'a former admin') . ', ' . dayAndTime((int) ($last['time'] ?? $case['done_time'])) . '.'),
        !$case['report']        => array_fill(0, 2, "Only $given sees it until you decide."),
        $isPhoto                => ["Hiding the photo keeps the review and its $stars.", "The review and its $stars stay."],
        $case['photo'] === ''   => array_fill(0, 2, 'The report closes and the review stays.'),
        $case['isPhotoHidden']  => array_fill(0, 2, 'The photo is hidden already. The report closes and the review stays.'),
        default                 => array_fill(0, 2, "$given has taken the photo out. The report closes and the review stays."),
    };
    // Which buttons there are, the main one last: what it does => what it says
    $buttons = array_intersect_key([
        'keep'       => $isPhoto ? 'Keep photo' : 'Keep review',
        'hide'       => match (true) {
            !$case['report'] && !$isOver => 'Keep hidden',
            $isPhoto                     => 'Hide whole review',
            default                      => 'Hide review',
        },
        'hide-photo' => 'Hide this photo',
        'show'       => $isOver ? 'Show review again' : 'Show review',
        'show-photo' => 'Show photo again',
    ], array_flip($ways));
    if (!$isPhoto && isset($buttons['keep'])) {
        $buttons = array_reverse($buttons, true);
    }
    $main   = $isOver ? '' : array_key_last($buttons);
    $asking = isset($buttons[$toConfirm]) ? $question($case, $toConfirm) : null;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: a sheet at the bottom of a phone reaches around its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Review reports | Mendly Admin</title>
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'lightbox', 'request-dialogs', 'admin', 'workbench', 'reports'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body class="workbench-page" data-login="admin/login.php">

<?php $adminPage = 'reviews'; include __DIR__ . '/../includes/admin-nav.php'; ?>

<?php if (!$found): ?>
    <main class="workbench">
        <div class="empty-card" role="alert">
            <h1>The reports didn’t load</h1>
            <p>Please try again in a moment.</p>
            <a class="btn btn-main" href="<?php echo e($link()); ?>">Try again</a>
        </div>
    </main>
<?php else: ?>
    <main class="workbench<?php echo $choices['id'] ? ' is-case' : ''; ?>" data-address="<?php echo e($link()); ?>" data-admin="<?php echo $adminId; ?>">
        <?php include __DIR__ . '/../includes/workbench-queue.php'; ?>

        <!-- What has just happened (say() in tools.js). It stays until the next step. -->
        <div class="toasts" data-stays>
            <div role="status">
                <?php if (isset($notice)): ?>
                    <div class="<?php echo $notice[0]; ?>"><p><?php echo e($notice[1]); ?></p></div>
                <?php endif; ?>
            </div>
        </div>

        <section class="case" id="case"<?php if ($case): ?> aria-labelledby="caseTitle" data-id="<?php echo $id; ?>"<?php else: ?> hidden<?php endif; ?>>
            <?php if ($case): ?>
                <div class="case-nav">
                    <a class="case-back" href="<?php echo e($link(['id' => 0])); ?>"><?php echo icon('chevron-left'); ?>Reports</a>
                    <?php if ($found['place']): ?>
                        <span><?php echo number_format($found['place']), ' of ', number_format($found['total']); ?></span>
                    <?php endif; ?>
                </div>

                <form class="case-form" method="post" action="<?php echo e($link()); ?>" data-decide data-name="<?php echo e($review['item']); ?>">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                    <!-- What they have read. Nobody decides about something else. -->
                    <input type="hidden" name="seen" value="<?php echo e($case['seen']); ?>">
                    <?php if (!$isOver): ?>
                        <input type="hidden" name="waiting" value="1">
                    <?php elseif ($case['canUndo']): ?>
                        <input type="hidden" name="decision" value="<?php echo $last['action_id']; ?>">
                    <?php endif; ?>
                    <div class="case-panel">
                        <div class="case-body">
                            <h2 id="caseTitle" tabindex="-1"><?php echo e($case['title']); ?></h2>
                            <?php if ($case['report']): ?>
                                <?php [$name, $tie, $role] = $reporter($case); ?>
                                <p class="case-by">Reported by <?php echo $name === '' ? "a former $role" : '<strong>' . e($name) . "</strong>, $tie"; ?>. <?php echo shortDay((int) $case['sent_time']); ?></p>
                            <?php else: ?>
                                <p class="case-by">Written by <?php echo $writer === FORMER_CUSTOMER ? 'a former customer' : '<strong>' . e($writer) . '</strong>, customer'; ?>. <?php echo shortDay((int) $case['sent_time']); ?></p>
                            <?php endif; ?>
                            <?php if ($case['words'] !== ''): ?>
                                <p class="case-words">“<?php echo e($case['words']); ?>”</p>
                            <?php endif; ?>

                            <?php if ($photos): ?>
                                <div class="report-photos<?php echo $reported === '' ? '' : ' is-about-one'; ?>" data-photos>
                                    <?php if ($reported !== ''): ?>
                                        <figure>
                                            <a class="case-photo" href="<?php echo e($reported); ?>" data-caption="<?php echo e($photos[$reported]['caption']); ?>"><img src="<?php echo e($reported); ?>" alt="Enlarge the <?php echo $case['report'] ? 'reported' : 'hidden'; ?> photo"></a>
                                            <?php if ($case['isPhotoHidden']): ?>
                                                <figcaption><?php echo e($given); ?> and admins still see this photo</figcaption>
                                            <?php endif; ?>
                                        </figure>
                                    <?php endif; ?>
                                    <?php if (count($photos) > (int) ($reported !== '')): ?>
                                        <ul class="case-shots" role="list">
                                            <?php foreach ($photos as $file => $photo): ?>
                                                <?php if ($file === $reported) { continue; } ?>
                                                <li>
                                                    <?php if ($photo['video']): ?>
                                                        <video src="<?php echo e($file); ?>#t=0.1" controls playsinline preload="metadata" aria-label="Video of the repair"></video>
                                                    <?php else: ?>
                                                        <a href="<?php echo e($file); ?>" data-caption="<?php echo e($photo['caption']); ?>"><img src="<?php echo e($file); ?>" alt="Enlarge photo: <?php echo e($photo['caption']); ?>" loading="lazy"></a>
                                                    <?php endif; ?>
                                                    <?php if ($reported !== ''): ?>
                                                        <p><span><?php echo $photo['note'][0]; ?></span><span><?php echo $photo['note'][1]; ?></span></p>
                                                    <?php else: ?>
                                                        <p><?php echo e($photo['caption']); ?></p>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <p class="report-review"><strong><?php echo e($review['item']), ', ', $stars; ?>.</strong> <?php if ($review['comment'] !== ''): ?><q><?php echo e($review['comment']); ?></q> <?php endif; ?><?php echo e($writer), ', ', shortDay((int) $review['reviewed_time']), $review['edited_time'] ? ', edited' : ''; ?></p>
                            <?php if ($review['tags']): ?>
                                <p class="case-by"><?php echo $done, e(implode(', ', $review['tags'])); ?></p>
                            <?php endif; ?>
                            <?php if ($review['reply']): ?>
                                <section class="report-reply" aria-labelledby="replyTitle">
                                    <h3 id="replyTitle"><?php echo e($helper); ?>’s reply, <?php echo shortDay($review['reply']['time']); ?></h3>
                                    <p class="case-sent"><?php echo e($review['reply']['text']); ?></p>
                                </section>
                            <?php endif; ?>

                            <dl class="case-facts">
                                <?php foreach ($facts as $label => $value): ?>
                                    <div><dt><?php echo e($label); ?></dt><dd><?php echo e($value); ?></dd></div>
                                <?php endforeach; ?>
                            </dl>

                            <?php if ($case['history']): ?>
                                <section class="case-history" aria-labelledby="historyTitle">
                                    <h3 id="historyTitle">What happened</h3>
                                    <ol>
                                        <?php foreach ($case['history'] as $step): ?>
                                            <li>
                                                <strong><?php echo $steps[$step['action']][(int) ($step['photo'] !== null)], $step['review_id'] === $review['review_id'] ? '' : ' (an earlier review)'; ?></strong>
                                                <span><?php echo e($step['username'] ?? 'a former admin'), ', ', dayAndTime((int) $step['time']); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ol>
                                </section>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="case-decision">
                        <?php if ($asking): // without scripts ?>
                            <input type="hidden" name="confirmed" value="1">
                            <p role="alert"><strong><?php echo e($asking['title']); ?></strong> <?php echo e($asking['text']); ?></p>
                            <div class="case-buttons">
                                <a class="btn btn-quiet" href="<?php echo e($link(['id' => $id])); ?>">Go back</a>
                                <button type="submit" class="btn btn-main" name="action" value="<?php echo $toConfirm; ?>"><?php echo $buttons[$toConfirm]; ?></button>
                            </div>
                        <?php else: ?>
                            <p class="report-hint"><span><?php echo e($hint[0]); ?></span><span><?php echo e($hint[1]); ?></span></p>
                            <div class="case-buttons">
                                <?php if ($case['canUndo']): ?>
                                    <button type="submit" class="btn btn-quiet" name="action" value="undo">Undo decision</button>
                                <?php endif; ?>
                                <?php foreach ($buttons as $way => $words): ?>
                                    <button type="submit" class="btn <?php echo $way === $main ? 'btn-main' : 'btn-quiet'; ?>" name="action" value="<?php echo $way; ?>"<?php echo in_array($way, $case['asks'], true) ? ' data-ask="' . e(json_encode($question($case, $way))) . '"' : ''; ?>><?php echo $words; ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </main>

    <?php include __DIR__ . '/../includes/ask-sheet.php'; ?>
    <?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); ?>

    <?php foreach (['header', 'tools', 'pick-list', 'sheet', 'lightbox', 'workbench', 'reports'] as $script): ?>
        <script src="<?php echo asset("assets/js/$script.js"); ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>

</body>

</html>
