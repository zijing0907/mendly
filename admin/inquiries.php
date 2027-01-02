<?php
// Admin: what people write through the Contact page, and what admins do about it. What waits is
// on the left, and the one that is open on the right. On a small window each has a page of its
// own. The rules are in includes/inquiries.php.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/inquiries.php';
/** @var mysqli $conn */

// This page shows what people wrote, with their names and emails, so only admins may see it
$adminId = requireAdmin();
$choices = inquiryChoices($_GET);
$isMail  = mailConfigured();
$mistake = '';   // what is wrong with the reply

// --- Reply, resolve, undo or reopen ------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id     = (int) ($_POST['id'] ?? 0);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $decide = function () use ($conn, $adminId, $id, $action): array {
        $key      = is_string($_POST['send_key'] ?? null) ? $_POST['send_key'] : '';
        $decision = (int) ($_POST['decision'] ?? 0);
        return match ($action) {
            'reply'   => sendReply($conn, $adminId, $id, sentText('reply'), $key),
            'confirm' => confirmReply($conn, $adminId, $id, sentText('reply'), $key),
            'resolve' => resolveInquiry($conn, $adminId, $id),
            'undo'    => reopenInquiry($conn, $adminId, $id, 'undone', $decision),
            'reopen'  => reopenInquiry($conn, $adminId, $id, 'reopened', $decision),
            default   => throw new Refusal('Something is missing. Please load the page again.', 400),
        };
    };

    // An email server can take its time. Nobody else waits for it, and nothing stops halfway.
    if ($action === 'reply') {
        session_write_close();
        ignore_user_abort(true);
        set_time_limit(150);
    }
    if (wantsJson()) {
        answerJson($decide);
    }

    // Without scripts the page loads again. If something was wrong, what was written is still there.
    try {
        $said = $decide()['said'];
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['admin_said'] = $said;
        redirect(inquiriesUrl($choices, in_array($action, ['undo', 'reopen'], true) ? ['id' => $id] : ['id' => 0, 'next' => $id]));
    } catch (RuntimeException $problem) {
        $isRefusal = $problem instanceof Refusal;
        if (!$isRefusal) {
            error_log('Mendly: ' . $problem->getMessage());
        }
        http_response_code($isRefusal ? $problem->getCode() : 500);
        $mistake = $isRefusal ? $problem->more['errors']['reply'] ?? '' : '';
        $notice  = ['toast', $isRefusal ? $problem->getMessage() : 'Something went wrong. Please try again.'];
        $choices['id'] = $id;
    }
} elseif (isset($_SESSION['admin_said'])) {
    $notice = ['toast toast-done', $_SESSION['admin_said']];
    unset($_SESSION['admin_said']);
}

// --- What the page shows -------------------------------------------------------
try {
    $found = inquiriesToShow($conn, $choices);
    ['choices' => $choices, 'case' => $case] = $found;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $found = null;   // never an empty queue, because that would say that nothing waits
}
$link = fn(array $changes = []): string => inquiriesUrl($choices, $changes);

if ($found) {
    $isDone  = $choices['show'] === 'done';
    $subject = $choices['type'] ? strtolower(INQUIRY_SUBJECTS[$choices['type']]) : '';
    $isOpen  = fn(array $row): bool => $case && $row['inquiry_id'] === $case['inquiry_id'];
    $queue   = [
        'title'  => 'Inquiries',
        'label'  => 'Search by name, email, message or inquiry number',
        'path'   => 'admin/inquiries.php',
        'keep'   => array_filter(['show' => $isDone ? 'done' : '', 'type' => $choices['type']]),
        'search' => $choices['search'],
        'found'  => $found['total'] ? number_format($found['total']) . ' found' : '',
        'tabs'   => [
            'Waiting ' . number_format($found['waiting']) => [$link(['show' => 'waiting', 'id' => 0, 'page' => 1]), !$isDone],
            'Done' => [$link(['show' => 'done', 'id' => 0, 'page' => 1]), $isDone],
        ],
        'filter' => ['name' => 'type', 'label' => 'Subject', 'value' => $choices['type'], 'options' => ['' => 'All subjects'] + INQUIRY_SUBJECTS],
        'rows'   => array_map(fn(array $row): array => [
            'id'     => $row['inquiry_id'],
            'href'   => $link(['id' => $row['inquiry_id']]),
            'isOpen' => $isOpen($row),
            'title'  => $row['full_name'],
            'words'  => excerpt($row['message'], $choices['search']),
        ] + ($row['is_done'] ? [
            'when'   => $row['resolved_time'] ? dayInShort(malaysianTime('@' . $row['resolved_time'])) : '',
            'isLate' => false,
            'about'  => ['sent' => 'Replied by email', 'confirmed' => 'Replied from an email app'][$row['outcome'] ?? ''] ?? 'Marked as resolved',
            'undo'   => [
                'words'  => 'Reopen',
                'action' => 'reopen',
                'fields' => ['id' => $row['inquiry_id'], 'decision' => $row['decision']],
                'name'   => firstName($row['full_name']),
            ],
        ] : [
            'when'   => waitingTime($row['sent_time']),
            'isLate' => daysSince($row['sent_time']) > 1,
            'about'  => ucfirst(strtolower(implode(', ', array_filter([$row['user_type'], $row['subject_type']])))),
        ]), $found['rows']),
        'more'   => count($found['rows']) < $found['total'] ? $link(['page' => $choices['page'] + 1]) : '',
        'empty'  => match (true) {
            $choices['search'] !== '' => [
                'title'  => 'No ' . ($subject ?: 'inquiries') . " about “{$choices['search']}”",
                'text'   => 'Try a name or email instead.',
                'button' => ['Clear search', $link(['search' => '', 'id' => 0, 'page' => 1])],
            ],
            $subject !== '' => [
                'title'  => $isDone ? "No $subject done yet" : "No $subject waiting",
                'text'   => $isDone ? 'Those you resolve will show here.' : 'New ones will show here, oldest first.',
                'button' => ['Show all subjects', $link(['type' => '', 'id' => 0, 'page' => 1])],
            ],
            $isDone => ['title' => 'Nothing done yet', 'text' => 'Inquiries you resolve will show here.', 'button' => null],
            default => ['title' => 'Nothing waiting', 'text' => 'New inquiries will show here, oldest first.', 'button' => null],
        },
    ];
}

if ($found && $case) {
    $name    = firstName($case['full_name']);
    $kind    = $case['subject_type'] ?: 'Message';
    $message = trim($case['message']);
    // A short message is its own heading
    $isShort = mb_strlen($message) <= 120 && !str_contains($message, "\n");
    $hint    = match (true) {
        (bool) $case['is_done'] => 'Reopening puts it back in Waiting.',
        $isMail                 => "$name gets this reply by email.",
        default                 => 'Opens your email app with this reply filled in.',
    };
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
    <title>Inquiries | Mendly Admin</title>
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'request-dialogs', 'admin', 'workbench'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body class="workbench-page" data-login="admin/login.php">

<?php $adminPage = 'inquiries'; include __DIR__ . '/../includes/admin-nav.php'; ?>

<?php if (!$found): ?>
    <main class="workbench">
        <div class="empty-card" role="alert">
            <h1>The inquiries didn’t load</h1>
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

        <section class="case" id="case"<?php if ($case): ?> aria-labelledby="caseTitle" data-id="<?php echo $case['inquiry_id']; ?>"<?php else: ?> hidden<?php endif; ?>>
            <?php if ($case): ?>
                <div class="case-nav">
                    <a class="case-back" href="<?php echo e($link(['id' => 0])); ?>"><?php echo icon('chevron-left'); ?>Inquiries</a>
                    <?php if ($found['place']): ?>
                        <span><?php echo number_format($found['place']), ' of ', number_format($found['total']); ?></span>
                    <?php endif; ?>
                </div>

                <form class="case-form" method="post" action="<?php echo e($link()); ?>" data-decide data-name="<?php echo e($name); ?>" novalidate>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="id" value="<?php echo $case['inquiry_id']; ?>">
                    <div class="case-panel">
                        <div class="case-body">
                            <h2 id="caseTitle" tabindex="-1"><?php echo e($isShort ? $message : "$kind from {$case['full_name']}"); ?></h2>
                            <p class="case-by">
                                <?php if ($isShort): ?><strong><?php echo e($case['full_name']); ?></strong>, <?php endif; ?>
                                <?php echo e($isShort ? strtolower($case['user_type']) : $case['user_type']); ?>. Sent <?php echo shortDay($case['sent_time']); ?>
                            </p>
                            <?php if (!$isShort): ?>
                                <p class="case-words"><?php echo e($message); ?></p>
                            <?php endif; ?>

                            <dl class="case-facts">
                                <div><dt>Email</dt><dd><?php echo e($case['email']); ?></dd></div>
                                <div><dt>Subject</dt><dd><?php echo e($kind); ?></dd></div>
                                <div><dt>Inquiry</dt><dd>#<?php echo $case['inquiry_id']; ?></dd></div>
                            </dl>

                            <?php if ($case['history'] || $case['is_done']): ?>
                                <section class="case-history" aria-labelledby="historyTitle">
                                    <h3 id="historyTitle">What happened</h3>
                                    <?php if (!$case['history']): ?>
                                        <p>Resolved before Mendly kept who did it and when.</p>
                                    <?php endif; ?>
                                    <ol>
                                        <?php foreach ($case['history'] as $step): ?>
                                            <li>
                                                <strong><?php echo e($step['what']); ?></strong>
                                                <span><?php echo e($step['username'] ?? 'a former admin'), ', ', dayAndTime($step['time']); ?></span>
                                                <?php if ($step['text'] !== ''): ?>
                                                    <p class="case-sent"><?php echo e($step['text']); ?></p>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ol>
                                </section>
                            <?php endif; ?>

                            <?php if (!$case['is_done']): ?>
                                <!-- The same key again means the same reply, so it is never sent twice -->
                                <input type="hidden" name="send_key" value="<?php echo bin2hex(random_bytes(16)); ?>">
                                <div class="case-field<?php echo $mistake ? ' is-wrong' : ''; ?>">
                                    <label for="reply">Your reply</label>
                                    <textarea class="field" id="reply" name="reply" rows="4" maxlength="<?php echo INQUIRY_REPLY_LENGTH; ?>" required aria-describedby="caseHint replyError" autocomplete="off" data-draft><?php echo e(sentText('reply')); ?></textarea>
                                    <p class="field-error" id="replyError" aria-live="polite"><?php echo e($mistake); ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="case-decision">
                        <p id="caseHint"><?php echo e($hint); ?></p>
                        <div class="case-buttons">
                            <?php if ($case['is_done']): ?>
                                <input type="hidden" name="decision" value="<?php echo $case['decision']; ?>">
                                <button type="submit" class="btn btn-quiet" name="action" value="reopen">Reopen inquiry</button>
                            <?php else: ?>
                                <button type="submit" class="btn btn-quiet" name="action" value="resolve">Mark as resolved</button>
                                <?php if ($isMail): ?>
                                    <button type="submit" class="btn btn-main" name="action" value="reply"><?php echo icon('mail'); ?>Send reply &amp; resolve</button>
                                <?php else: ?>
                                    <!-- The script puts the reply into the email (inquiries.js) -->
                                    <a class="btn btn-main" id="sendByEmail" href="mailto:<?php echo e(str_replace('%40', '@', rawurlencode($case['email'])) . '?subject=' . rawurlencode(replySubject($case))); ?>"><?php echo icon('mail'); ?>Send by email</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </main>

    <?php include __DIR__ . '/../includes/ask-sheet.php'; ?>

    <?php foreach (['header', 'tools', 'pick-list', 'sheet', 'workbench', 'inquiries'] as $script): ?>
        <script src="<?php echo asset("assets/js/$script.js"); ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>

</body>

</html>
