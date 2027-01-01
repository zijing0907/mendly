<?php
// Admin: reviews that somebody has reported.
//
// A report changes nothing until an admin decides here: dismiss it, or hide the review. A hidden
// review is gone from every page, count and rating, and only its customer still sees it. It can be
// shown again. Who reported it stays between them and the database. Who decided what, and when, is
// kept (review_moderation, see includes/moderation.php).
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/moderation.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

const REPORT_STATUSES = ['pending' => 'Pending', 'dismissed' => 'Dismissed', 'resolved' => 'Resolved'];
const DECISIONS = [
    'dismissed' => 'Report dismissed. The review stays public.',
    'hidden'    => 'The review is hidden, and its stars no longer count.',
    'restored'  => 'The review is public again, and its stars count.',
];
$given  = $_POST['status'] ?? $_GET['status'] ?? '';
$status = is_string($given) && isset(REPORT_STATUSES[$given]) ? $given : 'pending';

// --- Dismiss, hide or show again ---------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = is_string($_POST['decision'] ?? null) ? $_POST['decision'] : '';
    $reportId = (int) ($_POST['report_id'] ?? 0) ?: null;
    $isDone   = isset(DECISIONS[$action]) && moderate($conn, (int) $_SESSION['admin_id'], $action, (int) ($_POST['review_id'] ?? 0), $reportId);
    header("Location: reviews.php?status=$status&done=" . ($isDone ? $action : 'no'));
    exit;
}

// --- List ----------------------------------------------------------------------
$reports = reportsWith($conn, $status);
$waiting = waitingReports($conn);
$done    = is_string($_GET['done'] ?? null) ? $_GET['done'] : '';
$when    = fn(int $time): string => date('d M Y, H:i', $time);

// A form with one button. Every decision is confirmed first (assets/js/confirm.js).
$decide = function (array $report, string $action, string $words, string $question, string $look) use ($status): string {
    return '<form method="post" action="reviews.php" data-confirm="' . e($question) . '">' . csrfField()
        . '<input type="hidden" name="status" value="' . $status . '">'
        . '<input type="hidden" name="review_id" value="' . (int) $report['review_id'] . '">'
        . '<input type="hidden" name="report_id" value="' . (int) $report['report_id'] . '">'
        . '<input type="hidden" name="decision" value="' . $action . '">'
        . '<button type="submit" class="btn ' . $look . '">' . $words . '</button></form>';
};
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Reports | Mendly Admin</title>
    <link rel="stylesheet" href="../<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/admin.css'); ?>">
</head>

<body>

    <?php $adminPage = 'reviews'; include __DIR__ . '/../includes/admin-nav.php'; ?>

    <main>
        <div class="page-head page-head-app admin-head has-tabs">
            <div class="wrap">
                <h1>Review Reports</h1>
                <p class="page-lead">A reported review stays public until you hide it here.</p>

                <nav class="tabs" aria-label="Status of the reports">
                    <?php foreach (REPORT_STATUSES as $value => $label): ?>
                        <a href="reviews.php?status=<?php echo $value; ?>" <?php echo $value === $status ? 'class="active" aria-current="page"' : ''; ?>><?php echo $label; ?><?php echo $value === 'pending' && $waiting ? " ($waiting)" : ''; ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </div>

        <div class="wrap admin-body">
            <?php if (isset(DECISIONS[$done])): ?>
                <div class="message" role="status"><?php echo icon('check-circle'); ?> <p><?php echo DECISIONS[$done]; ?></p></div>
            <?php elseif ($done !== ''): ?>
                <div class="message message-error" role="alert"><p>Nothing was changed: somebody has decided this already, or the review is gone.</p></div>
            <?php endif; ?>

            <?php if (!$reports): ?>
                <p class="empty-note"><?php echo $status === 'pending' ? 'No reports are waiting.' : 'No ' . $status . ' reports yet.'; ?></p>
            <?php endif; ?>

            <?php foreach ($reports as $report): ?>
                <?php
                $review   = $report['review'];
                $isHidden = (bool) $review['is_hidden'];
                $photos   = $review['media'];
                if ($review['before'] !== null) {
                    array_unshift($photos, ['file' => $review['before'], 'video' => false]);
                }
                ?>
                <article class="applicant reported">
                    <div class="applicant-words">
                        <h2><?php echo $report['reason'] ? REPORT_REASONS[$report['reason']] : ($status === 'pending' ? 'Written again after it was hidden' : 'Hidden without a report'); ?></h2>

                        <ul class="applicant-facts">
                            <li class="with-icon"><?php echo icon('clock'); ?> <?php echo $report['reason'] ? 'Reported ' : 'Since '; ?><?php echo $when((int) ($report['reported_time'] ?? $report['time'])); ?></li>
                            <?php if ($report['reason']): ?>
                                <li class="with-icon"><?php echo icon('user'); ?> By <?php echo $report['reporter_type'] === 'expert' ? 'an expert' : 'a customer'; ?></li>
                            <?php endif; ?>
                            <li><span class="status-badge status-<?php echo $status; ?>"><?php echo REPORT_STATUSES[$status]; ?></span>
                                <?php if ($isHidden): ?><span class="status-badge status-inactive">Review hidden</span><?php endif; ?></li>
                        </ul>

                        <?php if ($report['details']): ?>
                            <p class="reported-words"><?php echo nl2br(e($report['details'])); ?></p>
                        <?php endif; ?>

                        <h3>Review by <?php echo e($review['customer_name']); ?>, <?php echo $when((int) $review['reviewed_time']); ?></h3>
                        <p><?php echo starRating($review['rating']); ?> <?php echo e($review['item']); ?>, repaired by <?php echo e($review['expert_name']); ?></p>
                        <?php if ($review['tags']): ?>
                            <p><?php echo e(implode(', ', $review['tags'])); ?></p>
                        <?php endif; ?>
                        <?php if ($review['comment'] !== ''): ?>
                            <p class="reported-words"><?php echo nl2br(e($review['comment'])); ?></p>
                        <?php endif; ?>
                        <?php if ($photos): ?>
                            <ul class="reported-photos">
                                <?php foreach ($photos as $number => $photo): ?>
                                    <li>
                                        <?php if ($photo['video']): ?>
                                            <video src="../<?php echo e($photo['file']); ?>" controls playsinline preload="metadata" aria-label="Video of the review"></video>
                                        <?php else: ?>
                                            <a href="../<?php echo e($photo['file']); ?>" target="_blank" rel="noopener"><img src="../<?php echo e($photo['file']); ?>" alt="Open photo <?php echo $number + 1; ?> of the review" loading="lazy"></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($review['reply']): ?>
                            <h3>Reply from <?php echo e($review['expert_name']); ?></h3>
                            <p class="reported-words"><?php echo nl2br(e($review['reply']['text'])); ?></p>
                        <?php endif; ?>

                        <?php if ($report['history']): ?>
                            <h3>What was decided</h3>
                            <ul>
                                <?php foreach ($report['history'] as $one): ?>
                                    <li><?php echo ['dismissed' => 'Report dismissed', 'hidden' => 'Review hidden', 'restored' => 'Review shown again'][$one['action']]; ?> by <?php echo e($one['username'] ?? 'an admin'); ?>, <?php echo $when((int) $one['time']); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>

                    <div class="applicant-decision">
                        <?php
                        if ($status === 'pending' && $report['report_id']) {
                            echo $decide($report, 'dismissed', 'Dismiss report', $isHidden ? 'Dismiss this report? The review stays hidden.' : 'Dismiss this report? The review stays public.', 'btn-quiet');
                        }
                        if ($isHidden) {
                            echo $decide($report, 'restored', 'Restore review', 'Show this review to everybody again?', 'btn-main');
                            if ($status === 'pending' && !$report['report_id']) {
                                echo $decide($report, 'hidden', 'Keep hidden', 'Keep this review hidden?', 'btn-danger');
                            }
                        } else {
                            echo $decide($report, 'hidden', 'Hide review', 'Hide this review? It disappears from every page, and its stars no longer count.', 'btn-danger');
                        }
                        ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </main>

    <script src="../<?php echo asset('assets/js/confirm.js'); ?>"></script>
</body>

</html>
