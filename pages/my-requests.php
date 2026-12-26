<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

$pageTitle = "My Repair Requests";

require_once __DIR__ . '/../includes/db.php';

// Customers only. Without the role check an expert would see the requests
// of whichever customer happens to share their numeric user_id.
$customerID = requireRole('customer');

// Every repair request this customer has made, newest first, with the
// review (if any) so completed jobs can link straight to it.
$sql = "
    SELECT 
        rq.request_id,
        rq.item_name,
        rq.brand,
        rq.repair_description,
        rq.additional_notes,
        rq.quoted_price,
        rq.status,
        rq.request_date,
        s.service_id,
        s.title AS service_title,
        s.starting_price,
        e.full_name AS expert_name,
        e.business_name,
        r.review_id,
        COALESCE(
            (
                SELECT image_path
                FROM service_images
                WHERE service_id = s.service_id
                ORDER BY display_order ASC
                LIMIT 1
            ),
            c.image_path
        ) AS service_thumbnail
    FROM repair_requests rq
    INNER JOIN services s ON rq.service_id = s.service_id
    INNER JOIN experts e ON s.expert_id = e.expert_id
    INNER JOIN categories c ON s.category_id = c.category_id
    LEFT JOIN reviews r ON r.request_id = rq.request_id
    WHERE rq.customer_id = ?
    ORDER BY rq.request_id DESC
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $customerID);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

$requests = [];
while ($row = mysqli_fetch_assoc($result)) {
    $requests[] = $row;
}

// The five steps of a repair, in order. A cancelled request is on none of them.
$steps = ['Pending', 'Accepted', 'In Progress', 'Ready for Collection', 'Completed'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?> | Mendly</title>
    <meta name="description" content="Track and manage your submitted repair service requests.">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/my-requests.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main>

        <div class="page-head page-head-app">
            <div class="wrap">
                <h1>My Repair Requests</h1>
                <p class="page-lead">Track and manage your submitted repair service requests.</p>
            </div>
        </div>

        <div class="wrap requests">

            <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
                <div class="message" role="status">
                    <?php echo icon('check-circle'); ?>
                    <p><strong>Success!</strong> Your repair request has been submitted. The expert will review it shortly.</p>
                </div>
            <?php elseif (isset($_GET['cancelled'])): ?>
                <div class="message" role="status">
                    <?php echo icon('check-circle'); ?>
                    <p>Your request has been cancelled.</p>
                </div>
            <?php elseif (isset($_GET['cancel_error'])): ?>
                <div class="message message-error" role="alert">
                    <?php echo icon('alert-circle'); ?>
                    <p>That request can no longer be cancelled: the expert has already started on it.</p>
                </div>
            <?php endif; ?>

            <?php if (!empty($requests)): ?>
                <?php foreach ($requests as $req): ?>
                    <?php
                    $status      = trim($req['status'] ?? '') ?: 'Pending';
                    $statusClass = 'status-' . strtolower(str_replace(' ', '-', $status));
                    $step        = array_search($status, $steps, true);
                    $isOpen      = $step !== false && $status !== 'Completed';
                    $photo       = $req['service_thumbnail'] ?? '';
                    $thumbnail   = is_file(__DIR__ . '/../' . $photo) ? $photo : 'assets/images/logo.png';
                    $createdDate = date('M d, Y', strtotime($req['request_date']));
                    ?>
                    <article class="request">
                        <img
                            src="<?php echo htmlspecialchars($thumbnail); ?>"
                            alt="<?php echo htmlspecialchars($req['service_title']); ?>"
                            class="request-photo"
                            loading="lazy">

                        <div class="request-head">
                            <h2>
                                <?php echo htmlspecialchars($req['item_name']); ?>
                                <?php if (!empty($req['brand'])): ?>
                                    <span>(<?php echo htmlspecialchars($req['brand']); ?>)</span>
                                <?php endif; ?>
                            </h2>
                            <p>Submitted on <?php echo $createdDate; ?></p>
                        </div>

                        <p class="request-status">
                            <span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($status); ?></span>
                        </p>

                        <div class="request-body">
                            <?php if ($isOpen): ?>
                                <ol class="progress" aria-label="Progress of this repair">
                                    <?php foreach ($steps as $i => $name): ?>
                                        <li <?php echo $i < $step ? 'class="done"' : ($i === $step ? 'aria-current="step"' : ''); ?>><span><?php echo $name; ?></span></li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>

                            <div class="request-job">
                                <h3><?php echo htmlspecialchars($req['service_title']); ?></h3>
                                <p>Handled by <strong><?php echo htmlspecialchars($req['expert_name']); ?></strong></p>

                                <dl class="request-prices">
                                    <div>
                                        <dt>Starting Price</dt>
                                        <dd>RM <?php echo number_format($req['starting_price'], 2); ?></dd>
                                    </div>
                                    <?php if ($req['quoted_price'] !== null): ?>
                                        <div>
                                            <dt>Quoted</dt>
                                            <dd>RM <?php echo number_format($req['quoted_price'], 2); ?></dd>
                                        </div>
                                    <?php endif; ?>
                                </dl>
                            </div>

                            <dl class="request-words">
                                <dt>Problem Description</dt>
                                <dd><?php echo nl2br(htmlspecialchars($req['repair_description'])); ?></dd>

                                <?php if (!empty($req['additional_notes'])): ?>
                                    <dt>Additional Notes</dt>
                                    <dd><?php echo nl2br(htmlspecialchars($req['additional_notes'])); ?></dd>
                                <?php endif; ?>
                            </dl>
                        </div>

                        <div class="request-actions">
                            <?php if ($status === 'Completed'): ?>
                                <a href="pages/review.php" class="btn <?php echo $req['review_id'] ? 'btn-quiet' : 'btn-main'; ?>"><?php echo $req['review_id'] ? 'View your review' : 'Write a review'; ?></a>
                            <?php elseif ($status === 'Pending'): ?>
                                <form method="post" action="actions/cancel-request.php" data-confirm="Cancel this repair request?">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="request_id" value="<?php echo (int) $req['request_id']; ?>">
                                    <button type="submit" class="btn btn-danger">Cancel request</button>
                                </form>
                            <?php endif; ?>

                            <a href="pages/service-details.php?id=<?php echo (int) $req['service_id']; ?>" class="text-link">View service<span class="visually-hidden">: <?php echo htmlspecialchars($req['service_title']); ?></span></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-note">
                    <h2>No Repair Requests Found</h2>
                    <p>You haven’t submitted any repair requests yet.</p>
                    <a href="pages/browse-services.php" class="btn btn-main">Browse Repair Services</a>
                </div>
            <?php endif; ?>

        </div>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?php echo asset('assets/js/confirm.js'); ?>"></script>

</body>

</html>
