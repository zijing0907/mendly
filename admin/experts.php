<?php
// Admin: review new repair experts before customers can see them.
//
// New expert sign-ups start as 'pending' (actions/save-expert.php). Their
// services stay hidden from Browse Services, the Experts page and the AI
// helper until an admin approves them here. Approving also gives them the
// Verified badge; rejecting records a reason that the expert sees on their
// My Services page. If email is configured, the expert is emailed either way.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/admin.php';     // requireAdmin()
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/experts.php';   // yearsOfWork()

requireAdmin();

// --- Approve / reject --------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $expertId = (int) ($_POST['expert_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $reason   = mb_substr(trim($_POST['reason'] ?? ''), 0, 255);

    if (!in_array($decision, ['approve', 'reject'], true) || $expertId <= 0) {
        header('Location: experts.php');
        exit;
    }

    $lookup = mysqli_prepare($conn, "SELECT full_name, email FROM experts WHERE expert_id = ? AND approval_status = 'pending'");
    mysqli_stmt_bind_param($lookup, 'i', $expertId);
    mysqli_stmt_execute($lookup);
    $expert = mysqli_fetch_assoc(mysqli_stmt_get_result($lookup));

    if ($expert) {
        if ($decision === 'approve') {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE experts SET approval_status = 'approved', verified = TRUE,
                        rejection_reason = NULL, reviewed_at = NOW()
                 WHERE expert_id = ? AND approval_status = 'pending'"
            );
            mysqli_stmt_bind_param($stmt, 'i', $expertId);
            $subject = 'Your Mendly expert account is approved';
            $body    = "Hi {$expert['full_name']},\n\nGood news: your Mendly expert profile has been approved. "
                . "Your services are now visible to customers.\n\nManage them here: " . appUrl('pages/my-services.php')
                . "\n\n- The Mendly team\n";
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE experts SET approval_status = 'rejected', verified = FALSE,
                        rejection_reason = ?, reviewed_at = NOW()
                 WHERE expert_id = ? AND approval_status = 'pending'"
            );
            $reasonOrNull = $reason !== '' ? $reason : null;
            mysqli_stmt_bind_param($stmt, 'si', $reasonOrNull, $expertId);
            $subject = 'About your Mendly expert application';
            $body    = "Hi {$expert['full_name']},\n\nThank you for applying to Mendly. Unfortunately we couldn't approve "
                . "your expert profile this time." . ($reason !== '' ? "\n\nReason: {$reason}" : '')
                . "\n\nIf you have questions, reply through our Contact page: " . appUrl('pages/contact.php')
                . "\n\n- The Mendly team\n";
        }
        mysqli_stmt_execute($stmt);

        if (mysqli_stmt_affected_rows($stmt) === 1 && mailConfigured()) {
            sendMail($expert['email'], $subject, $body);
        }
    }

    header('Location: experts.php?done=' . ($decision === 'approve' ? 'approved' : 'rejected'));
    exit;
}

// --- Lists ---------------------------------------------------------------------
$pending = mysqli_fetch_all(mysqli_query(
    $conn,
    "SELECT expert_id, full_name, email, phone, state, city, business_name, repairing_since, experience, years_experience, description,
            photo_path, photo_path_mime, created_at
     FROM experts WHERE approval_status = 'pending' ORDER BY created_at"
), MYSQLI_ASSOC);

// Services each pending expert has set up so far
$servicesByExpert = [];
if ($pending) {
    $result = mysqli_query(
        $conn,
        "SELECT s.expert_id, s.title, s.starting_price, c.category_name
         FROM services s
         INNER JOIN categories c ON c.category_id = s.category_id
         INNER JOIN experts e ON e.expert_id = s.expert_id
         WHERE e.approval_status = 'pending'
         ORDER BY s.service_id"
    );
    foreach (mysqli_fetch_all($result, MYSQLI_ASSOC) as $row) {
        $servicesByExpert[$row['expert_id']][] = $row;
    }
}

$recent = mysqli_fetch_all(mysqli_query(
    $conn,
    "SELECT full_name, business_name, approval_status, rejection_reason, reviewed_at
     FROM experts WHERE reviewed_at IS NOT NULL ORDER BY reviewed_at DESC LIMIT 10"
), MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Experts to Review | Mendly Admin</title>
    <link rel="stylesheet" href="../<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/admin.css'); ?>">
</head>

<body>

    <?php $adminPage = 'experts'; include __DIR__ . '/../includes/admin-nav.php'; ?>

    <main>
        <div class="page-head page-head-app admin-head">
            <div class="wrap">
                <h1>Experts to Review</h1>
                <p class="page-lead">New experts stay hidden from customers until they’re approved here.</p>
            </div>
        </div>

        <div class="wrap admin-body">
            <?php if (isset($_GET['done'])): ?>
                <div class="message" role="status">
                    <?php echo icon('check-circle'); ?>
                    <p>Expert <?php echo $_GET['done'] === 'approved' ? 'approved: their services are now live.' : 'rejected.'; ?></p>
                </div>
            <?php endif; ?>

            <?php if (!$pending): ?>
                <p class="empty-note">No experts are waiting for review.</p>
            <?php endif; ?>

            <?php foreach ($pending as $expert): ?>
                <?php
                $id       = (int) $expert['expert_id'];
                $photo    = imageDataUri($expert['photo_path'], $expert['photo_path_mime']);
                $services = $servicesByExpert[$id] ?? [];
                ?>
                <article class="applicant">
                    <?php if ($photo): ?>
                        <img class="avatar" src="<?php echo e($photo); ?>" alt="Business photo">
                    <?php else: ?>
                        <span class="avatar initials-avatar" aria-hidden="true"><?php echo e(nameInitials($expert['full_name'])); ?></span>
                    <?php endif; ?>

                    <div class="applicant-words">
                        <h2><?php echo e($expert['business_name'] ?: $expert['full_name']); ?></h2>

                        <ul class="applicant-facts">
                            <li class="with-icon"><?php echo icon('user'); ?> <?php echo e($expert['full_name']); ?></li>
                            <li class="with-icon"><?php echo icon('mail'); ?> <?php echo e($expert['email']); ?></li>
                            <li class="with-icon"><?php echo icon('map-pin'); ?> <?php echo e(placeName($expert)); ?></li>
                            <li class="with-icon"><?php echo icon('phone'); ?> <?php echo e($expert['phone']); ?></li>
                            <li class="with-icon"><?php echo icon('award'); ?> <?php echo e(yearsOfWork($expert)); ?> experience</li>
                            <li class="with-icon"><?php echo icon('clock'); ?> Signed up <?php echo date('d M Y', strtotime($expert['created_at'])); ?></li>
                        </ul>

                        <?php if ($expert['description']): ?>
                            <p><?php echo nl2br(e($expert['description'])); ?></p>
                        <?php endif; ?>

                        <?php if ($services): ?>
                            <h3>Services set up so far</h3>
                            <ul class="applicant-services">
                                <?php foreach ($services as $service): ?>
                                    <li><?php echo e($service['title']); ?> (<?php echo e($service['category_name']); ?>), from RM<?php echo number_format((float) $service['starting_price'], 0); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p>No services set up yet.</p>
                        <?php endif; ?>
                    </div>

                    <div class="applicant-decision">
                        <form method="post" action="experts.php">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="expert_id" value="<?php echo $id; ?>">
                            <input type="hidden" name="decision" value="approve">
                            <button type="submit" class="btn btn-main">Approve</button>
                        </form>

                        <form method="post" action="experts.php" data-confirm="Reject this expert?">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="expert_id" value="<?php echo $id; ?>">
                            <input type="hidden" name="decision" value="reject">
                            <div class="form-field">
                                <label class="field-label" for="reason<?php echo $id; ?>">Reason for rejecting</label>
                                <input class="field" type="text" id="reason<?php echo $id; ?>" name="reason" maxlength="255" aria-describedby="reasonNote<?php echo $id; ?>">
                                <span class="field-note" id="reasonNote<?php echo $id; ?>">Shown to the expert</span>
                            </div>
                            <button type="submit" class="btn btn-danger">Reject</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if ($recent): ?>
                <section class="decisions">
                    <h2>Recent decisions</h2>
                    <table class="table decision-table">
                        <thead>
                            <tr><th>Expert</th><th>Decision</th><th>Reason</th><th>When</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent as $row): ?>
                                <tr>
                                    <td class="decision-expert">
                                        <strong><?php echo e($row['business_name'] ?: $row['full_name']); ?></strong>
                                        <?php if ($row['business_name'] !== ''): ?>
                                            <span><?php echo e($row['full_name']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="decision-made"><span class="status-badge status-<?php echo e($row['approval_status']); ?>"><?php echo e(ucfirst($row['approval_status'])); ?></span></td>
                                    <td class="decision-reason" data-label="Reason"><?php echo e($row['rejection_reason'] ?: '-'); ?></td>
                                    <td class="decision-when" data-label="When"><?php echo date('d M Y, H:i', strtotime($row['reviewed_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <script src="../<?php echo asset('assets/js/confirm.js'); ?>"></script>
</body>

</html>
