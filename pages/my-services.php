<?php
require_once __DIR__ . '/../includes/helpers.php';        // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services.php';       // the services of an expert
require_once __DIR__ . '/../includes/availability.php';   // whether they take new requests
require_once __DIR__ . '/../includes/experts.php';        // profileUrl()
/** @var mysqli $conn */

// What an expert offers. Each service can be changed (pages/add-service.php), hidden, shown again,
// or deleted as long as nobody has ever requested it. Whatever changes meanwhile shows by itself:
// assets/js/my-services.js takes #services from this page again.
$expertId    = requireRole('expert');
$currentPage = 'my_services';

try {
    $account  = allRows($conn, 'SELECT approval_status, rejection_reason, accepting_requests FROM experts WHERE expert_id = ?', [$expertId])[0];
    $services = myServices($conn, $expertId);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $services = null;   // never an empty list, because that would say there is nothing
}

$isLive = $services !== null && $account['approval_status'] === 'approved';
$isOpen = $isLive && $account['accepting_requests'];
$seeIt  = fn(array $service): string => 'pages/service-details.php?id=' . $service['service_id'];
$edit   = fn(array $service): string => 'pages/add-service.php?id=' . $service['service_id'];

// What has just happened on the form (actions/save-service.php), or without scripts here
// (actions/service-action.php). The page says it once, and with scripts at the bottom of the
// window. It never says that customers see something which they don't.
$news   = is_string($_GET['msg'] ?? null) ? $_GET['msg'] : '';
$about  = array_column($services ?? [], null, 'service_id')[(int) ($_GET['service'] ?? 0)] ?? null;
$notice = match ($news) {
    'added', 'activated' => match (true) {
        !$isLive                    => 'Saved. Customers will see it once your profile is approved.',
        !empty($about['is_hidden']) => 'Changes saved',
        default                     => 'Customers can now see it',
    },
    'updated'      => 'Changes saved',
    'deactivated'  => 'Service hidden',
    'deleted'      => 'Service deleted',
    'paused'       => 'New requests are paused.',
    'resumed'      => 'You’re taking new requests.',
    'has_requests' => 'This service has had a request, so it can’t be deleted. You can hide it instead.',
    'not_found'    => 'This service isn’t there any more.',
    'not_saved'    => 'That didn’t work. Please try again.',
    default        => '',
};
$isDone = !in_array($news, ['has_requests', 'not_found', 'not_saved'], true);
$seeNew = $news === 'added' && $isLive && $about && !$about['is_hidden'] ? $seeIt($about) : '';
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
    <title>My services | Mendly</title>
    <meta name="description" content="The repairs you offer on Mendly.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'details-shared', 'request-dialogs', 'expert-shared', 'my-services'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details expert-page">
    <?php if ($notice !== ''): ?>
        <p class="work-status" id="notice"<?php echo $isDone ? ' data-done' : ''; ?>><?php echo $notice; ?><?php if ($seeNew !== ''): ?> <a href="<?php echo $seeNew; ?>">See it</a><?php endif; ?></p>
    <?php endif; ?>

    <div id="services">
        <?php if (!$services): ?>
            <h1 tabindex="-1">My services</h1>
            <?php if ($services === null): ?>
                <div class="work-note">
                    <h2>Your services didn’t load</h2>
                    <p>Nothing is lost. Check your connection, then try again.</p>
                    <div class="note-buttons">
                        <a class="btn btn-main" href="pages/my-services.php">Try again</a>
                    </div>
                </div>
            <?php else: ?>
                <?php echo accountNotice($account); ?>
                <div class="work-note">
                    <h2>Add your first service</h2>
                    <p>Customers find you by the work you list. You’ll need a price and one photo.</p>
                    <div class="note-buttons">
                        <a class="btn btn-main" href="pages/add-service.php">Add a service</a>
                    </div>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="services-head">
                <h1 tabindex="-1">My services</h1>
                <?php echo $isLive ? availabilityButton($isOpen) : ''; ?>
                <a class="btn btn-main" href="pages/add-service.php"><?php echo icon('plus'); ?> Add a service</a>
                <?php if ($isLive && !$isOpen): ?>
                    <p class="services-break"><?php echo BREAK_WORDS; ?></p>
                <?php endif; ?>
                <a class="details-link" href="<?php echo e(profileUrl($expertId)); ?>"><span>See my page<span class="on-wide"> as a customer</span></span></a>
            </div>
            <?php echo accountNotice($account); ?>

            <ul class="service-list" role="list"<?php echo $isLive ? ' data-live' : ''; ?>>
                <?php foreach ($services as $service): ?>
                    <?php [$id, $name, $open] = [$service['service_id'], e($service['title']), $service['open_requests']]; ?>
                    <li class="service<?php echo $service['is_hidden'] ? ' is-hidden' : ''; ?>" id="service-<?php echo $id; ?>" data-service="<?php echo $id; ?>" data-open="<?php echo $open; ?>" data-all="<?php echo $service['all_requests']; ?>">
                        <img src="<?php echo e($service['photo']); ?>" alt="" width="476" height="324" loading="lazy">
                        <div class="service-words">
                            <h2><?php echo $name; ?></h2>
                            <p class="service-category"><?php echo e($service['category_name']); ?></p>
                            <p class="service-terms"><?php echo e($service['terms']); ?></p>
                        </div>
                        <div class="service-state">
                            <?php if ($service['is_hidden']): ?>
                                <p class="badge">Hidden</p>
                            <?php endif; ?>
                            <?php if ($open): ?>
                                <a class="details-link" href="pages/my-requests-expert.php?service=<?php echo $id; ?>&amp;status=open"><span><?php echo $open; ?> open request<?php echo $open === 1 ? '' : 's'; ?><span class="visually-hidden"> for <?php echo $name; ?></span></span></a>
                            <?php elseif (!$service['is_hidden']): ?>
                                <p class="service-none"><?php echo $service['all_requests'] ? 'No open requests' : 'No requests yet'; ?></p>
                            <?php endif; ?>
                        </div>
                        <a class="btn btn-quiet" href="<?php echo $edit($service); ?>"><span>Edit<span class="visually-hidden"> <?php echo $name; ?></span></span></a>
                        <button type="button" class="service-more" aria-haspopup="dialog" aria-label="More for <?php echo $name; ?>"><?php echo icon('ellipsis'); ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <?php if ($services !== null): ?>
        <!-- 1. What can be done with a service: beside its button, or a sheet on a phone -->
        <dialog class="sheet work-sheet service-menu" id="serviceMenu" aria-labelledby="menuTitle">
            <div class="sheet-head">
                <h2 id="menuTitle">Service</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <ul class="sheet-body" role="list" tabindex="-1">
                <li><a id="seeService" href="pages/my-services.php"><?php echo icon('eye'); ?> <span><b>See it as a customer</b></span></a></li>
                <li><button type="button" id="hideService"><?php echo icon('eye-off'); ?> <span><b>Hide from customers</b> <small></small></span></button></li>
                <li><button type="button" id="showService"><?php echo icon('eye'); ?> <span><b>Show to customers</b> <small>Customers can find it again.</small></span></button></li>
                <li><button type="button" id="deleteService" aria-haspopup="dialog"><?php echo icon('trash'); ?> <span><b>Delete service</b> <small></small></span></button></li>
            </ul>
        </dialog>

        <!-- 2. Gone for good, or not -->
        <dialog class="sheet work-sheet" id="deleteSheet" aria-labelledby="deleteTitle" aria-describedby="deleteText">
            <div class="sheet-head">
                <h2 id="deleteTitle">Delete this service?</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <form class="sheet-body" id="deleteForm" method="dialog">
                <p id="deleteText"></p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <button type="submit" class="btn btn-main">Delete service</button>
                    <button type="button" class="btn btn-quiet" data-close>Keep service</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>

    <!-- 3. Taking new requests, or a break -->
    <?php echo $isLive ? availabilitySheet() : ''; ?>
</main>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/sheet.js'); ?>"></script>
<script src="<?php echo asset('assets/js/availability.js'); ?>"></script>
<script src="<?php echo asset('assets/js/my-services.js'); ?>"></script>

</body>

</html>
