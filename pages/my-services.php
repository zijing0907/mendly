<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Expert dashboard for their own service listings: see every listing with
// its request count, edit it, take it off Browse Services (inactive), or
// delete it outright if no customer has requested it yet. They can also stop
// taking new requests for a while.
require_once __DIR__ . '/../includes/db.php';

$expertId    = requireRole('expert');
$currentPage = 'my_services';

$sql = "SELECT s.service_id, s.title, s.description, s.starting_price, s.estimated_duration,
               s.status, s.created_at, c.category_name,
               COALESCE(
                 (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1),
                 c.image_path
               ) AS thumbnail,
               (SELECT COUNT(*) FROM repair_requests rq WHERE rq.service_id = s.service_id) AS total_requests,
               (SELECT COUNT(*) FROM repair_requests rq
                 WHERE rq.service_id = s.service_id
                   AND rq.status NOT IN ('Completed', 'Cancelled')) AS open_requests
        FROM services s
        INNER JOIN categories c ON s.category_id = c.category_id
        WHERE s.expert_id = ?
        ORDER BY s.status = 'active' DESC, s.created_at DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $expertId);
mysqli_stmt_execute($stmt);
$services = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

$approval = expertApproval($conn, $expertId);

$isApproved = $approval['approval_status'] === 'approved';
$isOpen     = (bool) $approval['accepting_requests'];
$notLiveYet = 'Customers will see it once your account is approved.';

$messages = [
    'added'       => ['success', 'Service added. ' . ($isApproved ? 'It is now live on Browse Services.' : $notLiveYet)],
    'updated'     => ['success', 'Service updated.'],
    'activated'   => ['success', $isApproved ? 'Service is live again on Browse Services.' : 'Service is active again. ' . $notLiveYet],
    'deactivated' => ['success', 'Service hidden from Browse Services. Existing requests are unaffected.'],
    'deleted'     => ['success', 'Service deleted.'],
    'has_requests' => ['error', 'This service has repair requests linked to it, so it can’t be deleted. Deactivate it instead to hide it from customers.'],
    'not_found'   => ['error', 'That service could not be found.'],
    'paused'      => ['success', 'New requests are paused. Your open requests go on as usual.'],
    'resumed'     => ['success', 'Customers can send you requests again.'],
    'not_saved'   => ['error', 'We couldn’t save that. Please try again.'],
];
$flash = $messages[$_GET['msg'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Services | Mendly</title>
    <meta name="description" content="Manage the repair services customers can find and request.">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/my-services.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main>

        <div class="page-head page-head-app">
            <div class="wrap services-head">
                <div>
                    <nav class="breadcrumb" aria-label="Breadcrumb">
                        <ol>
                            <li><a href="index.php">Home</a></li>
                            <li aria-current="page">My Services</li>
                        </ol>
                    </nav>
                    <h1>My Services</h1>
                    <p class="page-lead">Manage the repair services customers can find and request.</p>
                </div>
                <a href="pages/add-service.php" class="btn btn-main"><?php echo icon('plus'); ?> Add a Service</a>
            </div>
        </div>

        <div class="wrap services">

            <?php if ($approval['approval_status'] === 'pending'): ?>
                <div class="message">
                    <?php echo icon('clock'); ?>
                    <p>
                        <strong>Your expert profile is being reviewed.</strong>
                        You can set up your services now. Customers will see them once the Mendly team approves
                        your account, usually within 1-2 working days.
                    </p>
                </div>
            <?php elseif ($approval['approval_status'] === 'rejected'): ?>
                <div class="message message-error">
                    <?php echo icon('shield'); ?>
                    <p>
                        <strong>Your expert application wasn’t approved.</strong>
                        <?php if (!empty($approval['rejection_reason'])): ?>
                            Reason: <?php echo e($approval['rejection_reason']); ?>.
                        <?php endif; ?>
                        Your services stay hidden from customers. If you think this is a mistake, please
                        <a href="pages/contact.php">contact us</a>.
                    </p>
                </div>
            <?php endif; ?>

            <?php if ($flash): ?>
                <?php $isError = $flash[0] === 'error'; ?>
                <div class="message <?php echo $isError ? 'message-error' : ''; ?>" role="<?php echo $isError ? 'alert' : 'status'; ?>">
                    <?php echo icon($isError ? 'alert-circle' : 'check-circle'); ?>
                    <p><?php echo e($flash[1]); ?></p>
                </div>
            <?php endif; ?>

            <?php if (!$services): ?>
                <div class="empty-note">
                    <h2>You haven’t listed any services yet.</h2>
                    <p><a href="pages/add-service.php" class="text-link">Add your first one</a> so customers can find you.</p>
                </div>
            <?php else: ?>
                <?php if ($isApproved): ?>
                    <div class="services-open">
                        <p>
                            <strong><?php echo $isOpen ? 'You’re taking new requests.' : 'New requests are paused.'; ?></strong>
                            <?php echo $isOpen ? 'Need a break? You can pause them.' : 'Customers see that on your profile. They can still message you about a repair.'; ?>
                        </p>
                        <form method="post" action="actions/service-action.php">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="<?php echo $isOpen ? 'pause' : 'resume'; ?>">
                            <button type="submit" class="btn-link text-link"><?php echo $isOpen ? 'Pause new requests' : 'Take requests again'; ?></button>
                        </form>
                        <a href="pages/expert-profile.php?id=<?php echo $expertId; ?>" class="text-link">View my profile</a>
                    </div>
                <?php endif; ?>

                <table class="table service-table">
                    <thead>
                        <tr>
                            <th scope="col" colspan="2">Service</th>
                            <th scope="col">Starting Price</th>
                            <th scope="col">Estimated Duration</th>
                            <th scope="col">Requests</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="visually-hidden">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($services as $service): ?>
                            <?php
                            $id       = (int) $service['service_id'];
                            $isActive = $service['status'] === 'active';
                            $total    = (int) $service['total_requests'];
                            $open     = (int) $service['open_requests'];
                            ?>
                            <tr class="<?php echo $isActive ? '' : 'is-inactive'; ?>">
                                <td class="service-photo">
                                    <img src="<?php echo e($service['thumbnail'] ?: 'assets/images/logo.png'); ?>" alt="<?php echo e($service['title']); ?>" loading="lazy">
                                </td>
                                <td class="service-words">
                                    <h2><?php echo e($service['title']); ?></h2>
                                    <p class="service-category"><?php echo e($service['category_name']); ?></p>
                                    <p><?php echo nl2br(e($service['description'])); ?></p>
                                </td>
                                <td class="service-price" data-label="Starting Price">RM <?php echo number_format((float) $service['starting_price'], 2); ?></td>
                                <td class="service-time" data-label="Estimated Duration"><?php echo e($service['estimated_duration']); ?></td>
                                <td class="service-requests" data-label="Requests">
                                    <span><?php echo $total; ?> request<?php echo $total === 1 ? '' : 's'; ?></span>
                                    <?php if ($open > 0): ?>
                                        <span>(<a href="pages/my-requests-expert.php"><?php echo $open; ?> open</a>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="service-status" data-label="Status">
                                    <span class="status-badge <?php echo $isActive ? 'status-active' : 'status-inactive'; ?>"><?php echo $isActive ? 'Active' : 'Inactive'; ?></span>
                                </td>
                                <td class="service-actions">
                                    <a href="pages/add-service.php?id=<?php echo $id; ?>" class="btn btn-quiet">Edit<span class="visually-hidden">&nbsp;<?php echo e($service['title']); ?></span></a>

                                    <?php if ($isActive): ?>
                                        <a href="pages/service-details.php?id=<?php echo $id; ?>" class="text-link">View listing<span class="visually-hidden">: <?php echo e($service['title']); ?></span></a>
                                    <?php endif; ?>

                                    <form method="post" action="actions/service-action.php">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="service_id" value="<?php echo $id; ?>">
                                        <input type="hidden" name="action" value="<?php echo $isActive ? 'deactivate' : 'activate'; ?>">
                                        <button type="submit" class="btn-link text-link"><?php echo $isActive ? 'Deactivate' : 'Activate'; ?><span class="visually-hidden">&nbsp;<?php echo e($service['title']); ?></span></button>
                                    </form>

                                    <?php if ($total === 0): ?>
                                        <form method="post" action="actions/service-action.php" data-confirm="Delete this service permanently?">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="service_id" value="<?php echo $id; ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button type="submit" class="btn-link text-link text-link-danger">Delete<span class="visually-hidden">&nbsp;<?php echo e($service['title']); ?></span></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

        </div>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?php echo asset('assets/js/confirm.js'); ?>"></script>

</body>

</html>
