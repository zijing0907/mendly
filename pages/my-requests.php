<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

// Customers only. Without the role check an expert would see the requests
// of whichever customer happens to share their numeric user_id.
$customerId = requireRole('customer');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';     // prices and durations in words
require_once __DIR__ . '/../includes/requests.php';   // the handover, dates and photos of a request

// Every request of this customer, the newest first, with the review if there is one. An
// expert can only be written to while they are approved, or in a chat that is there already
// (see api/chat-send.php).
$requests = searchRows($conn, "SELECT rq.*, UNIX_TIMESTAMP(rq.request_date) AS sent_at, r.review_id,
        s.title, s.category_id, s.starting_price, s.estimated_duration,
        s.status = 'active' AND u.approval_status = 'approved' AS is_offered,
        u.expert_id, u.full_name, u.city, u.state,
        u.approval_status = 'approved' OR EXISTS (
            SELECT 1 FROM conversations WHERE customer_id = rq.customer_id AND expert_id = u.expert_id
        ) AS can_write,
        (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS service_photo,
        c.image_path AS category_photo
    FROM repair_requests rq
    INNER JOIN services s ON s.service_id = rq.service_id
    INNER JOIN experts u ON u.expert_id = s.expert_id
    INNER JOIN categories c ON c.category_id = s.category_id
    LEFT JOIN reviews r ON r.request_id = rq.request_id
    WHERE rq.customer_id = ?
    ORDER BY rq.request_id DESC", [$customerId]);

// The photos the customer sent, for all requests in one query. A file may be gone.
$photosOf = [];
$sent = searchRows($conn, 'SELECT ri.request_id, ri.image_path
    FROM request_images ri
    INNER JOIN repair_requests rq ON rq.request_id = ri.request_id
    WHERE rq.customer_id = ?
    ORDER BY ri.display_order, ri.image_id', [$customerId]);
foreach ($sent as $photo) {
    if (is_file(__DIR__ . '/../' . $photo['image_path'])) {
        $photosOf[$photo['request_id']][] = $photo['image_path'];
    }
}

// Right after a request was sent (pages/submit-request.php) the page says so, once
$newId = $_SESSION['request_sent'] ?? null;
unset($_SESSION['request_sent']);
$newRequest = array_column($requests, null, 'request_id')[$newId] ?? null;

$firstNameOf = fn(array $request): string => strtok($request['full_name'], ' ') ?: $request['full_name'];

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <!-- A screen reader starts with the title, so it says first what has just happened -->
    <title><?php echo $newRequest ? 'Request sent – ' : ''; ?>My requests | Mendly</title>
    <meta name="description" content="Your repair requests: how far they are, and what you can do next.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/home-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/details-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/my-requests.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details requests">
    <h1>My requests</h1>

    <?php if ($newRequest): ?>
        <section class="request-sent" aria-labelledby="requestSent">
            <img src="assets/images/requests/teddy-envelope.webp" alt="" width="335" height="400">
            <div>
                <h2 id="requestSent"><?php echo icon('verified'); ?> Request sent</h2>
                <p><?php echo e($firstNameOf($newRequest)); ?> will review your request and discuss a quote with you.</p>
            </div>
        </section>
    <?php elseif (isset($_GET['cancelled'])): ?>
        <div class="message" role="status"><?php echo icon('verified'); ?> <p>Your request has been cancelled.</p></div>
    <?php elseif (isset($_GET['cancel_error'])): ?>
        <div class="message message-error" role="alert"><?php echo icon('alert-circle'); ?> <p>That request can no longer be cancelled. Its status is shown below.</p></div>
    <?php endif; ?>

    <?php foreach ($requests as $request): ?>
        <?php
        $number    = (int) $request['request_id'];
        $firstName = $firstNameOf($request);
        $status    = trim($request['status'] ?? '') ?: 'Pending';
        $step      = array_search($status, $steps, true);
        $isOpen    = $step !== false && $status !== 'Completed';
        $photos    = $photosOf[$number] ?? [];
        $handover  = HANDOVER_METHODS[$request['handover_method'] ?? ''][0] ?? null;
        $quote     = $request['quoted_price'];

        // What is folded away. Whatever the customer or the expert left empty isn't there.
        $more = array_filter([
            'Brand'              => $request['brand'],
            'Preferred date'     => isset($request['preferred_date']) ? dateInWords($request['preferred_date']) : null,
            'Notes'              => $request['additional_notes'],
            'Expert’s location'  => placeName($request),
            'Estimated duration' => durationText($request['estimated_duration']),
        ], fn(?string $text): bool => trim((string) $text) !== '');
        ?>
        <article class="request-card" aria-labelledby="request-<?php echo $number; ?>">
            <header class="card-head">
                <h2 id="request-<?php echo $number; ?>"><?php echo e($request['item_name']); ?></h2>
                <p>Submitted <?php echo sentWhen((int) $request['sent_at']); ?></p>
                <?php if ($status === 'Pending' && $quote === null): ?>
                    <p class="status-badge status-waiting"><?php echo icon('clock'); ?> Awaiting quote</p>
                <?php else: ?>
                    <p class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $status)); ?>"><?php echo e($status); ?></p>
                <?php endif; ?>
            </header>

            <?php if ($isOpen && $step > 0): ?>
                <ol class="progress" aria-label="Progress of this repair">
                    <?php foreach ($steps as $i => $name): ?>
                        <li <?php echo $i < $step ? 'class="done"' : ($i === $step ? 'aria-current="step"' : ''); ?>><span><?php echo $name; ?></span></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <!-- The customer's own photo, or else that of the service -->
            <img
                class="card-photo"
                src="<?php echo e($photos[0] ?? servicePhoto($request['service_photo'], $request['category_photo'], $request['title'])); ?>"
                alt="<?php echo $photos ? 'Your photo of the item' : ''; ?>"
                loading="lazy">

            <div class="card-service">
                <h3><?php echo e($request['title']); ?></h3>
                <p><?php echo e($request['full_name']); ?></p>
            </div>

            <dl class="card-rows">
                <div>
                    <dt>Starting price</dt>
                    <dd><?php echo $request['starting_price'] > 0 ? ringgit((float) $request['starting_price']) : 'On request'; ?></dd>
                </div>
                <?php if ($quote !== null): ?>
                    <div>
                        <dt>Quoted price</dt>
                        <dd><?php echo ringgit((float) $quote); ?></dd>
                    </div>
                <?php endif; ?>
                <?php if ($handover !== null): ?>
                    <div>
                        <dt>Handover</dt>
                        <dd><?php echo $handover; ?></dd>
                    </div>
                <?php endif; ?>
            </dl>

            <div class="card-words">
                <h3>Your request</h3>
                <p><?php echo nl2br(e($request['repair_description'])); ?></p>

                <?php if ($more || $photos): ?>
                    <details>
                        <summary><span>More details<span class="visually-hidden"> about <?php echo e($request['item_name']); ?></span></span> <?php echo icon('chevron-down'); ?></summary>
                        <dl>
                            <?php foreach ($more as $title => $text): ?>
                                <dt><?php echo $title; ?></dt>
                                <dd><?php echo nl2br(e($text)); ?></dd>
                            <?php endforeach; ?>
                            <?php if ($photos): ?>
                                <dt>Your photos</dt>
                                <dd>
                                    <ul class="card-photos" role="list">
                                        <?php foreach ($photos as $i => $photo): ?>
                                            <li><a href="<?php echo e($photo); ?>" target="_blank" rel="noopener"><img src="<?php echo e($photo); ?>" alt="Photo <?php echo $i + 1; ?> of <?php echo count($photos); ?>, opens in a new tab" loading="lazy"></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </dd>
                            <?php endif; ?>
                        </dl>
                    </details>
                <?php endif; ?>
            </div>

            <div class="card-actions">
                <?php if ($status === 'Completed'): ?>
                    <a href="pages/review.php" class="btn <?php echo $request['review_id'] ? 'btn-quiet' : 'btn-main'; ?>"><?php echo $request['review_id'] ? 'View your review' : 'Write a review'; ?></a>
                <?php endif; ?>

                <?php if ($request['can_write']): ?>
                    <!-- chat.js opens the conversation with this expert -->
                    <button type="button" class="btn <?php echo $isOpen ? 'btn-main' : 'btn-quiet'; ?>" data-expert-id="<?php echo (int) $request['expert_id']; ?>" data-expert-name="<?php echo e($request['full_name']); ?>"><?php echo icon('message'); ?> <span>Message <?php echo e($firstName); ?></span></button>
                <?php endif; ?>

                <?php if ($request['is_offered']): ?>
                    <a href="pages/service-details.php?id=<?php echo (int) $request['service_id']; ?>" class="btn btn-quiet">View service<span class="visually-hidden">: <?php echo e($request['title']); ?></span></a>
                <?php endif; ?>

                <?php if ($status === 'Pending'): ?>
                    <!-- my-requests.js asks first -->
                    <form method="post" action="actions/cancel-request.php" class="cancel-form" data-item="<?php echo e($request['item_name']); ?>" data-expert="<?php echo e($firstName); ?>">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="request_id" value="<?php echo $number; ?>">
                        <button type="submit">Cancel request<span class="visually-hidden">: <?php echo e($request['item_name']); ?></span></button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>

    <?php if (!$requests): ?>
        <div class="empty-note">
            <h2>No Repair Requests Found</h2>
            <p>You haven’t submitted any repair requests yet.</p>
            <a href="pages/browse-services.php" class="btn btn-main">Browse Repair Services</a>
        </div>
    <?php endif; ?>

    <!-- my-requests.js fills in the words -->
    <dialog id="cancelDialog" class="cancel-dialog" aria-labelledby="cancelTitle" aria-describedby="cancelText">
        <h2 id="cancelTitle">Cancel this request?</h2>
        <p id="cancelText"></p>
        <div>
            <button type="button" class="btn btn-quiet" id="keepRequest" autofocus>Keep request</button>
            <button type="button" class="btn btn-main" id="cancelRequest">Cancel request</button>
        </div>
    </dialog>
</main>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/my-requests.js'); ?>"></script>

</body>

</html>
