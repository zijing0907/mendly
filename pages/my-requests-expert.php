<?php
require_once __DIR__ . '/../includes/helpers.php';           // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/expert-requests.php';   // the list, and what a row says
/** @var mysqli $conn */

// Every repair request of an expert: what it is, when it is needed, and what comes next. Quotes
// are written here as well, and repairs moved on. The customer hears of each step in Messages.
$role        = 'expert';   // for the dialogs
$expertId    = requireRole($role);
$currentPage = 'expert_requests';

// The address keeps the tab, the search and the order: ?tab=quotes&search=dress&sort=due.
// my-requests-expert.js changes them without loading the page again, and takes the list from
// it. ?request=12 opens the details of that one, wherever it stands: a link on the Dashboard or
// in Messages. ?service=7&status=open shows the open ones of a service instead of a tab: the
// number of them on My services leads there.
$asked  = fn(string $name): string => is_string($_GET[$name] ?? null) ? trimmed(mb_scrub($_GET[$name])) : '';
$openId = (int) $asked('request');
$only   = !$openId && $asked('status') === 'open' ? (int) $asked('service') : 0;
$tab    = !$openId && isset(WORK_TABS[$asked('tab')]) ? $asked('tab') : 'all';
$search = $openId ? '' : mb_substr($asked('search'), 0, 100);
$order  = isset(WORK_ORDERS[$asked('sort')]) ? $asked('sort') : 'action';

try {
    $requests = requestsOfExpert($conn, $expertId);
    $service  = $only ? allRows($conn, 'SELECT service_id, title FROM services WHERE service_id = ? AND expert_id = ?', [$only, $expertId])[0] ?? null : null;
    $tab      = $service ? 'open' : $tab;
    $its      = array_filter($requests, fn(array $request): bool => !$service || $request['service_id'] === $service['service_id']);
    $chosen   = chosenRequests($its, $tab, $search, $order);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $requests = $chosen = $service = null;   // never an empty list, because that would say there are none
}
$filter = $service ? ['service' => $service['service_id'], 'status' => 'open'] : ['tab' => $tab];
$link   = fn(array $change): string => rtrim('pages/my-requests-expert.php?' . http_build_query(array_filter(
    array_merge(isset($change['tab']) ? [] : $filter, ['search' => $search, 'sort' => $order], $change),
    fn(string|int $value): bool => !in_array($value, ['', 'all', 'action'], true)
)), '?');
$repairs = count(chosenRequests($requests ?? [], 'active', '', 'newest'));
$shown   = count($chosen ?? []);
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
    <title>Repair requests | Mendly</title>
    <meta name="description" content="Your repair requests: write quotes, and move repairs on.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'home-shared', 'details-shared', 'request-fields', 'lightbox', 'request-dialogs', 'quote-editor', 'my-requests', 'my-requests-expert'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details requests work-requests">
    <div class="requests-head">
        <div class="requests-title">
            <h1 id="requestsTitle" tabindex="-1">Repair requests</h1>
        </div>

        <!-- On a phone the button opens the search. The order belongs to the same form, so both
             work without scripts too. -->
        <button type="button" class="head-button" id="openSearch" aria-label="Search requests" aria-controls="requestSearch" aria-expanded="<?php echo $search !== '' ? 'true' : 'false'; ?>"><?php echo icon('search'); ?></button>
        <form class="request-search" id="requestSearch" role="search" action="pages/my-requests-expert.php">
            <?php echo icon('search'); ?>
            <input type="search" name="search" id="searchWords" value="<?php echo e($search); ?>" maxlength="100" placeholder="Search items or customers" aria-label="Search requests by item or customer" autocomplete="off" enterkeyhint="search">
            <?php foreach ($tab === 'all' ? [] : $filter as $name => $value): ?>
                <input type="hidden" name="<?php echo $name; ?>" value="<?php echo $value; ?>">
            <?php endforeach; ?>
            <button type="button" id="clearSearch" aria-label="Clear search"<?php echo $search === '' ? ' hidden' : ''; ?>><?php echo icon('close'); ?></button>
        </form>

        <nav class="tabs request-tabs" aria-label="Which requests">
            <?php foreach (WORK_TABS as $name => $title): ?>
                <a href="<?php echo e($link(['tab' => $name])); ?>" data-tab="<?php echo $name; ?>"<?php echo $name === $tab ? ' aria-current="true"' : ''; ?>><?php echo $title; ?></a>
            <?php endforeach; ?>
        </nav>

        <!-- The list lies over the words (assets/js/pick-list.js opens it) -->
        <div class="request-order">
            <?php echo icon('arrow-up-down'); ?>
            <span aria-hidden="true"><?php echo WORK_ORDERS[$order]; ?></span>
            <?php echo icon('chevron-down'); ?>
            <select name="sort" id="requestOrder" form="requestSearch" aria-label="Sort requests" autocomplete="off" data-pick="all">
                <?php foreach (WORK_ORDERS as $name => $title): ?>
                    <option value="<?php echo $name; ?>"<?php echo $name === $order ? ' selected' : ''; ?>><?php echo $title; ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" form="requestSearch" class="btn btn-quiet">Sort</button></noscript>
        </div>
    </div>

    <?php if ($service): ?>
        <p class="only-service" id="onlyService" data-service="<?php echo $service['service_id']; ?>"><span>Open requests for <strong><?php echo e($service['title']); ?></strong></span> <a class="details-link" href="pages/my-requests-expert.php"><span>Show all requests</span></a></p>
    <?php endif; ?>

    <p class="visually-hidden" id="requestCount" role="status"></p>

    <!-- It didn't load, or not again -->
    <div class="empty-note" id="loadError" role="alert"<?php echo $requests === null ? '' : ' hidden'; ?>>
        <h2>Your requests didn’t load</h2>
        <p>Nothing is lost. Check your connection, then try again.</p>
        <a class="btn btn-main" href="<?php echo e($link([])); ?>">Try again</a>
    </div>

    <!-- my-requests-expert.js takes this part from the page again, whenever something is chosen
         or has changed -->
    <div class="request-list" id="requestList" data-words="<?php echo $shown === 1 ? '1 request' : "$shown requests"; ?>">
        <?php if ($chosen): ?>
            <div class="request-rows">
                <?php foreach ($chosen as $request): ?>
                    <?php include __DIR__ . '/../includes/expert-request-row.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php elseif ($requests === []): ?>
            <div class="empty-note">
                <h2>No requests yet</h2>
                <p>Customers choose you by the photos and prices on your services, so check those first.</p>
                <a class="btn btn-main" href="pages/my-services.php">Check my services</a>
            </div>
        <?php elseif ($requests && $search !== ''): ?>
            <div class="empty-note">
                <h2>No requests for “<?php echo e($search); ?>”</h2>
                <p>Try the customer’s name or a shorter word.</p>
                <a class="btn btn-main" href="<?php echo e($link(['search' => ''])); ?>" data-clear>Clear search</a>
                <?php if (chosenRequests($requests, 'all', $search, $order)): ?>
                    <a class="btn btn-quiet" href="<?php echo e($link(['tab' => 'all'])); ?>" data-go="all">Search all requests</a>
                <?php endif; ?>
            </div>
        <?php elseif ($requests && $service): ?>
            <div class="empty-note">
                <h2>No open requests</h2>
                <p>New requests for this service will show here.</p>
            </div>
        <?php elseif ($requests && $tab === 'quotes'): ?>
            <div class="empty-note">
                <h2>No quotes to write</h2>
                <p>New requests will show here.<?php echo $repairs ? ' You have ' . countInWords($repairs) . ($repairs === 1 ? ' repair' : ' repairs') . ' to work on.' : ''; ?></p>
                <?php if ($repairs): ?>
                    <a class="btn btn-main" href="<?php echo e($link(['tab' => 'active'])); ?>" data-go="active">See active repairs</a>
                <?php endif; ?>
            </div>
        <?php elseif ($requests && $tab === 'active'): ?>
            <div class="empty-note">
                <h2>No active repairs</h2>
                <p>Once a customer accepts your quote, the repair will show here.</p>
            </div>
        <?php elseif ($requests): ?>
            <div class="empty-note">
                <h2>Nothing closed yet</h2>
                <p>Completed, cancelled and declined requests will show here.</p>
            </div>
        <?php endif; ?>
    </div>

    <?php
    include __DIR__ . '/../includes/request-dialogs.php';
    include __DIR__ . '/../includes/quote-editor.php';
    ?>
</main>

<?php include __DIR__ . '/../includes/calendar.php'; ?>
<div class="toasts"><div role="status"></div></div>
<?php echo iconTemplate(['message', 'close', 'chevron-left', 'chevron-right', 'alert-circle', 'trash', ...array_column(REQUEST_STATES, 'icon')]); // for the dialogs and the photos ?>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach (['tools', 'pick-list', 'forms', 'sheet', 'date-picker', 'lightbox', 'request-dialogs', 'quote-editor', 'my-requests-expert'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
