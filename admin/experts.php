<?php
// Admin: experts who want to offer their repairs on Mendly. Customers don't see them until an admin
// approves them here. What waits is on the left, and the one that is open on the right. On a small
// window each has a page of its own. The rules are in includes/applications.php.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/applications.php';
/** @var mysqli $conn */

// This page shows contact details and what isn't public yet, so only admins may see it
$adminId = requireAdmin();
$choices = applicationChoices($_GET);
$wrong   = ['action' => '', 'note' => '', 'mistake' => ''];   // what an admin wrote, and what is wrong with it

// --- Approve, reject, ask for details or undo ----------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int) ($_POST['id'] ?? 0);
    $seen   = (int) ($_POST['seen'] ?? 0);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $decide = fn(): array => match ($action) {
        'approve' => decideApplication($conn, $adminId, $id, 'approved', $seen),
        'reject'  => decideApplication($conn, $adminId, $id, 'rejected', $seen, sentText('note')),
        'ask'     => askForDetails($conn, $adminId, $id, $seen, sentText('note')),
        'undo'    => undoDecision($conn, $adminId, $id, (int) ($_POST['decision'] ?? 0)),
        default   => throw new Refusal('Something is missing. Please load the page again.', 400),
    };

    // An email server can take its time. Nobody else waits for it, and nothing stops halfway.
    session_write_close();
    ignore_user_abort(true);
    set_time_limit(150);
    if (wantsJson()) {
        answerJson($decide);
    }

    // Without scripts the page loads again. If something was wrong, what was written is still there.
    try {
        $said = $decide()['said'];
        session_start();
        $_SESSION['admin_said'] = $said;
        redirect(applicationsUrl($choices, in_array($action, ['approve', 'reject'], true) ? ['id' => 0, 'next' => $id] : ['id' => $id]));
    } catch (RuntimeException $problem) {
        $isRefusal = $problem instanceof Refusal;
        if (!$isRefusal) {
            error_log('Mendly: ' . $problem->getMessage());
        }
        http_response_code($isRefusal ? $problem->getCode() : 500);
        $mistake = $isRefusal ? $problem->more['errors']['note'] ?? '' : '';
        $wrong   = ['action' => $action, 'note' => sentText('note'), 'mistake' => $mistake];
        $notice  = $mistake ? null : ['toast', $isRefusal ? $problem->getMessage() : 'Something went wrong. Please try again.'];
        $choices['id'] = $id;
    }
} elseif (isset($_SESSION['admin_said'])) {
    $notice = ['toast toast-done', $_SESSION['admin_said']];
    unset($_SESSION['admin_said']);
}

// --- What the page shows -------------------------------------------------------
try {
    $found = applicationsToShow($conn, $adminId, $choices);
    ['choices' => $choices, 'case' => $case] = $found;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $found = null;   // never an empty queue, because that would say that nothing waits
}
$link = fn(array $changes = []): string => applicationsUrl($choices, $changes);

if ($found) {
    $isDone = $choices['show'] === 'done';
    $queue  = [
        'title'  => 'Applications',
        'label'  => 'Search by name, business, service, place or email',
        'path'   => 'admin/experts.php',
        'keep'   => $isDone ? ['show' => 'done'] : [],
        'search' => $choices['search'],
        'found'  => $found['total'] ? number_format($found['total']) . ' found' : '',
        'tabs'   => [
            'Waiting ' . number_format($found['waiting']) => [$link(['show' => 'waiting', 'id' => 0, 'page' => 1]), !$isDone],
            'Done' => [$link(['show' => 'done', 'id' => 0, 'page' => 1]), $isDone],
        ],
        'rows'   => array_map(fn(array $row): array => [
            'id'     => $row['expert_id'],
            'href'   => $link(['id' => $row['expert_id']]),
            'isOpen' => $case && $row['expert_id'] === $case['expert_id'],
            'title'  => $row['full_name'],
        ] + ($row['is_done'] ? [
            'when'   => dayInShort(malaysianTime('@' . $row['decided_time'])),
            'isLate' => false,
            'words'  => $row['approval_status'] === 'approved' ? 'Approved' : 'Rejected' . ($row['rejection_reason'] ? ': ' . excerpt($row['rejection_reason']) : ''),
            'about'  => $row['admin'] ? "By {$row['admin']}" : $row['place'],
        ] + ($row['canUndo'] ? ['undo' => [
            'words'  => $row['approval_status'] === 'approved' ? 'Undo approval' : 'Undo rejection',
            'action' => 'undo',
            'fields' => ['id' => $row['expert_id'], 'decision' => $row['step']],
            'name'   => firstName($row['full_name']),
        ]] : []) : [
            'when'   => waitingTime($row['sent_time']),
            'isLate' => daysSince($row['sent_time']) > 1 && $row['details'] !== 'asked',   // then it's the expert's turn
            'words'  => $row['about'],
            'about'  => implode('. ', array_filter([$row['place'], ['asked' => 'Waiting for details', 'answered' => 'Details sent'][$row['details'] ?? ''] ?? ''])),
        ]), $found['rows']),
        'more'   => count($found['rows']) < $found['total'] ? $link(['page' => $choices['page'] + 1]) : '',
        'empty'  => match (true) {
            $choices['search'] !== '' => [
                'title'  => "No applications about “{$choices['search']}”",
                'text'   => 'Try a name or email instead.',
                'button' => ['Clear search', $link(['search' => '', 'id' => 0, 'page' => 1])],
            ],
            $isDone => ['title' => 'Nothing done yet', 'text' => 'Applications you decide about will show here.', 'button' => null],
            default => ['title' => 'Nothing waiting', 'text' => 'New applications will show here, oldest first.', 'button' => null],
        },
    ];
}

$name = '';
if ($found && $case) {
    $id         = $case['expert_id'];
    $name       = firstName($case['full_name']);
    $status     = $case['approval_status'];
    $isAsked    = $case['details'] === 'asked';
    $services   = $case['services'];
    $onlyOne    = count($services) === 1 ? $services[0] : null;
    $isHidden   = $services && !array_filter($services, fn(array $one): bool => !$one['is_hidden']);
    $lowest     = $services ? min(array_column($services, 'starting_price')) : 0;
    $price      = fn($amount): string => $amount > 0 ? 'From ' . ringgit((float) $amount) : 'On request';
    $photoCount = count($case['photos']);
    $photos     = $case['photos'] + ($case['has_photo'] ? ["api/expert-photo.php?id=$id" => 'Business photo'] : []);
    $cover      = array_key_first($photos);
    $points     = array_filter([
        // label => [the value, is it a longer text, is it missing]
        'About their work' => [trim((string) $case['description']) ?: 'Not given', true, trim((string) $case['description']) === ''],
        'What’s included'  => $onlyOne && trim((string) $onlyOne['description']) !== '' ? [trim($onlyOne['description']), true, false] : null,
        'Price'            => $services ? [$price($lowest), false, false] : null,
        'Category'         => $onlyOne ? [$onlyOne['category_name'], false, false] : null,
        'Services'         => $onlyOne ? null : [count($services) ?: 'None yet', false, !$services],
        'Experience'       => [yearsOfWork($case) ?: 'Not given', false, yearsOfWork($case) === ''],
        'Business'         => $case['business_name'] !== $case['about'] ? [$case['business_name'], false, false] : null,
    ]);

    // A decision from before Mendly kept who made it
    $history = $case['history'];
    if ($case['is_done'] && $case['admin'] === '') {
        $history[] = ['action' => $status, 'note' => $case['rejection_reason'], 'time' => $case['decided_time'], 'username' => null, 'photos' => [], 'action_id' => 0, 'admin_id' => null];
    }
    $steps = ['asked' => 'Asked for details', 'answered' => "$name sent details", 'approved' => 'Approved', 'rejected' => 'Rejected', 'undone' => 'Decision undone'];
    $by    = fn(array $step): string => $step['action'] === 'answered' || !$step['action_id'] ? '' : ($step['username'] ?? 'a former admin') . ', ';
    $asked = lastDetails($history);
    $hint  = match (true) {
        (bool) $case['is_done'] => ucfirst($status) . ($case['admin'] ? " by {$case['admin']}" : '') . ', ' . dayAndTime($case['decided_time']) . '.',
        $isAsked                => 'You can still decide. ' . "$name was asked for details " . dayInShort(malaysianTime("@{$asked['time']}")) . '.',
        !$services              => "$name can add services after you approve, too.",
        $isHidden               => "$name has hidden their services. They stay hidden after you approve.",
        default                 => 'Customers see their services once you approve.',
    };
}

// What an admin writes before these two. %s is the first name.
$sheets = [
    'ask'    => ['title' => 'Ask %s for details', 'text' => 'They keep their place in the queue.', 'label' => 'What do you need?', 'most' => DETAILS_LENGTH, 'yes' => 'Send to %s', 'no' => 'Cancel'],
    'reject' => ['title' => 'Reject %s?', 'text' => '%s will see your reason.', 'label' => 'Reason', 'most' => REJECTION_LENGTH, 'yes' => 'Reject application', 'no' => 'Go back'],
];
$withName = fn(string $words): string => str_replace('%s', '<span data-first>' . e($name) . '</span>', e($words));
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
    <title>Expert applications | Mendly Admin</title>
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'lightbox', 'request-dialogs', 'admin', 'workbench', 'applications'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body class="workbench-page" data-login="admin/login.php">

<?php $adminPage = 'experts'; include __DIR__ . '/../includes/admin-nav.php'; ?>

<?php if (!$found): ?>
    <main class="workbench">
        <div class="empty-card" role="alert">
            <h1>The applications didn’t load</h1>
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
                <?php ob_start(); // it comes first as long as it is about what an admin has asked for ?>
                <?php if ($history): ?>
                    <section class="case-history" aria-labelledby="historyTitle">
                        <h3 id="historyTitle">What happened</h3>
                        <ol>
                            <?php foreach ($history as $step): ?>
                                <li>
                                    <strong><?php echo e($steps[$step['action']]); ?></strong>
                                    <span><?php echo e($by($step)), dayAndTime($step['time']); ?></span>
                                    <?php if ((string) $step['note'] !== ''): ?>
                                        <p class="case-sent"><?php echo e($step['note']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($step['photos']): ?>
                                        <ul class="case-shots" role="list" data-photos>
                                            <?php foreach ($step['photos'] as $at => $photo): ?>
                                                <li><a href="api/application-photo.php?id=<?php echo $photo; ?>"><img src="api/application-photo.php?id=<?php echo $photo; ?>" alt="Photo <?php echo $at + 1; ?> from <?php echo e($name); ?>" loading="lazy"></a></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </section>
                <?php endif; ?>
                <?php $happened = ob_get_clean(); ?>

                <div class="case-nav">
                    <a class="case-back" href="<?php echo e($link(['id' => 0])); ?>"><?php echo icon('chevron-left'); ?>Applications</a>
                    <?php if ($found['place']): ?>
                        <span><?php echo number_format($found['place']), ' of ', number_format($found['total']); ?></span>
                    <?php endif; ?>
                </div>

                <form class="case-form" method="post" action="<?php echo e($link()); ?>" data-decide data-name="<?php echo e($name); ?>">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                    <!-- What has happened up to now. Nobody decides without the latest. -->
                    <input type="hidden" name="<?php echo $case['is_done'] ? 'decision' : 'seen'; ?>" value="<?php echo $case['step']; ?>">
                    <div class="case-panel">
                        <div class="case-body">
                            <h2 id="caseTitle" tabindex="-1"><?php echo e($case['about']); ?></h2>
                            <p class="case-by"><strong><?php echo e($case['full_name']); ?></strong><?php echo $case['place'] ? ', ' . e($case['place']) : ''; ?>. Applied <?php echo shortDay($case['sent_time']); ?></p>

                            <?php echo !$case['is_done'] && $asked ? $happened : ''; ?>

                            <div class="case-columns">
                                <?php if ($photos): ?>
                                    <figure class="case-photos" data-photos>
                                        <a class="case-photo" href="<?php echo e($cover); ?>" data-caption="<?php echo e($photos[$cover]); ?>"><img src="<?php echo e($cover); ?>" alt="Photo 1: <?php echo e($photos[$cover]); ?>"></a>
                                        <?php if (count($photos) > 1): ?>
                                            <ul class="case-shots" role="list">
                                                <?php foreach (array_slice($photos, 1, null, true) as $file => $caption): ?>
                                                    <li><a href="<?php echo e($file); ?>" data-caption="<?php echo e($caption); ?>"><img src="<?php echo e($file); ?>" alt="Photo: <?php echo e($caption); ?>" loading="lazy"></a></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                        <figcaption><?php echo $photoCount
                                            ? "Their work, $photoCount photo" . ($photoCount === 1 ? '' : 's') . ($case['has_photo'] ? ', and their business photo' : '')
                                            : 'Their business photo. None of their work yet.'; ?></figcaption>
                                    </figure>
                                <?php else: ?>
                                    <p class="case-photos no-photos">No photos yet</p>
                                <?php endif; ?>

                                <dl class="case-points">
                                    <?php foreach ($points as $label => [$value, $isLong, $isMissing]): ?>
                                        <div<?php echo $isLong ? ' class="is-long"' : ''; ?>><dt><?php echo $label; ?></dt><dd<?php echo $isMissing ? ' class="is-missing"' : ''; ?>><?php echo e($value); ?></dd></div>
                                    <?php endforeach; ?>
                                </dl>
                            </div>

                            <?php if (count($services) > 1): ?>
                                <section class="case-services" aria-labelledby="servicesTitle">
                                    <h3 id="servicesTitle">Their services</h3>
                                    <ul role="list">
                                        <?php foreach ($services as $service): ?>
                                            <li>
                                                <strong><?php echo e($service['title']); ?></strong>
                                                <b><?php echo e($price($service['starting_price'])); ?></b>
                                                <span><?php echo e($service['category_name'] . ($service['is_hidden'] ? ", hidden by $name" : '')); ?></span>
                                                <?php if (trim((string) $service['description']) !== ''): ?>
                                                    <p><?php echo e(trim($service['description'])); ?></p>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </section>
                            <?php endif; ?>

                            <?php echo $case['is_done'] || !$asked ? $happened : ''; ?>

                            <details class="case-contact">
                                <summary>Contact details <?php echo icon('chevron-down'); ?></summary>
                                <dl class="case-facts">
                                    <div><dt>Email</dt><dd><?php echo e($case['email']); ?></dd></div>
                                    <div><dt>Phone</dt><dd><?php echo e($case['phone']); ?></dd></div>
                                    <div><dt>Place</dt><dd><?php echo e(placeName($case)); ?></dd></div>
                                </dl>
                            </details>
                        </div>
                    </div>

                    <div class="case-decision">
                        <p id="caseHint"><?php echo e($hint); ?></p>
                        <div class="case-buttons">
                            <?php if ($case['is_done']): ?>
                                <?php if ($case['canUndo']): ?>
                                    <button type="submit" class="btn btn-quiet" name="action" value="undo"><?php echo $status === 'approved' ? 'Undo approval' : 'Undo rejection'; ?></button>
                                <?php endif; ?>
                                <?php if ($status === 'approved'): ?>
                                    <a class="btn btn-quiet" href="<?php echo e(profileUrl($id)); ?>">See <?php echo e($name); ?>’s page</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <button type="submit" class="btn btn-quiet" name="action" value="reject">Reject</button>
                                <button type="submit" class="btn btn-quiet" name="action" value="ask"<?php echo $isAsked ? ' disabled' : ''; ?>><?php echo $isAsked ? 'Details asked for' : 'Ask for details'; ?></button>
                                <button type="submit" class="btn btn-main" name="action" value="approve">Approve <?php echo e($name); ?></button>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <!-- What an admin writes to the expert. The script fills in who it is about. Without scripts
             the one that was pressed is open. -->
        <?php foreach ($sheets as $action => $sheet): ?>
            <?php $isOpen = $case && !$case['is_done'] && $wrong['action'] === $action; ?>
            <dialog class="sheet work-sheet note-sheet" data-note="<?php echo $action; ?>" aria-labelledby="<?php echo $action; ?>NoteTitle" aria-describedby="<?php echo $action; ?>NoteText"<?php echo $isOpen ? ' open' : ''; ?>>
                <div class="sheet-head">
                    <h2 id="<?php echo $action; ?>NoteTitle"><?php echo $withName($sheet['title']); ?></h2>
                    <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
                </div>
                <form class="sheet-body" method="post" action="<?php echo e($link()); ?>" novalidate>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="id" value="<?php echo $case ? $id : 0; ?>">
                    <input type="hidden" name="seen" value="<?php echo $case ? $case['step'] : 0; ?>">
                    <input type="hidden" name="action" value="<?php echo $action; ?>">
                    <p id="<?php echo $action; ?>NoteText"><?php echo $withName($sheet['text']); ?></p>
                    <div class="case-field<?php echo $isOpen && $wrong['mistake'] ? ' is-wrong' : ''; ?>">
                        <label for="<?php echo $action; ?>Note"><?php echo $sheet['label']; ?></label>
                        <textarea class="field" id="<?php echo $action; ?>Note" name="note" rows="2" maxlength="<?php echo $sheet['most']; ?>" required autofocus autocomplete="off" aria-describedby="<?php echo $action; ?>Error <?php echo $action; ?>Left"><?php echo $isOpen ? e($wrong['note']) : ''; ?></textarea>
                        <p class="field-error" id="<?php echo $action; ?>Error" aria-live="polite"><?php echo $isOpen ? e($wrong['mistake']) : ''; ?></p>
                        <p class="field-note" id="<?php echo $action; ?>Left" hidden></p>
                    </div>
                    <div class="sheet-actions">
                        <button type="submit" class="btn btn-main"><?php echo $withName($sheet['yes']); ?></button>
                        <button type="button" class="btn btn-quiet" data-close><?php echo $sheet['no']; ?></button>
                    </div>
                </form>
            </dialog>
        <?php endforeach; ?>
    </main>

    <?php include __DIR__ . '/../includes/ask-sheet.php'; ?>
    <?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); ?>

    <?php foreach (['header', 'tools', 'pick-list', 'sheet', 'lightbox', 'workbench', 'applications'] as $script): ?>
        <script src="<?php echo asset("assets/js/$script.js"); ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>

</body>

</html>
