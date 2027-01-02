<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

// Customers only. Without the role check an expert would see the requests
// of whichever customer happens to share their numeric user_id.
$role        = 'customer';
$customerId  = requireRole($role);
$currentPage = 'requests';

require_once __DIR__ . '/../includes/messages.php';   // where a request stands, and what its dialogs show
require_once __DIR__ . '/../includes/reviews.php';    // the reviews of the finished ones

// The tabs, and what each of them says as long as nothing is in it
const REQUEST_TABS = [
    'all'       => ['All', 'No requests yet', 'When something you love needs mending, its quote and its progress will be here.'],
    'active'    => ['Active', 'No active requests', 'Nothing of yours is waiting for a quote or being repaired right now.'],
    'completed' => ['Completed', 'No completed repairs yet', 'Once a repair is finished, you’ll find it here and can review it.'],
    'cancelled' => ['Cancelled', 'No cancelled requests', 'If a request is cancelled, you can still look it up here.'],
];

// The orders: their name in the list, and what the button says
const REQUEST_ORDERS = [
    'action' => ['Action needed first', 'Action first'],
    'newest' => ['Newest first', 'Newest first'],
    'oldest' => ['Oldest first', 'Oldest first'],
];

// The address keeps the tab, the search and the order: ?tab=active&search=bear&sort=newest.
// my-requests.js changes the list without loading the page again, and the address with it.
$asked  = fn(string $name): string => is_string($_GET[$name] ?? null) ? trimmed(mb_scrub($_GET[$name])) : '';
$tab    = isset(REQUEST_TABS[$asked('tab')]) ? $asked('tab') : 'all';
$order  = isset(REQUEST_ORDERS[$asked('sort')]) ? $asked('sort') : 'action';
$search = mb_substr($asked('search'), 0, 100);
$link   = fn(array $change): string => rtrim('pages/my-requests.php?' . http_build_query(array_filter(
    array_merge(['tab' => $tab, 'search' => $search, 'sort' => $order], $change),
    fn(string $value): bool => !in_array($value, ['', 'all', 'action'], true)
)), '?');

$requests = null;   // stays so if they can't be loaded, and the page says that
$reviews  = [];     // the number of the request => its review
try {
    $reviews  = array_column(reviewsWith($conn, 'rq.customer_id = ?', [$customerId]), null, 'request_id');
    $requests = requestsOfCustomer($conn, $customerId);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
}

// Newest and oldest go by the time a request was sent; its number only decides between two of
// the same moment. Action first: a quote to answer, something to collect, everything else that
// is under way, and then what is over, each with the newest first. my-requests.js has the same
// rules.
if ($requests) {
    usort($requests, function (array $a, array $b) use ($order): int {
        $newest = [(int) $b['submitted_time'], $b['request_id']] <=> [(int) $a['submitted_time'], $a['request_id']];
        return match ($order) {
            'newest' => $newest,
            'oldest' => -$newest,
            default  => REQUEST_STATES[$a['state']]['turn'] <=> REQUEST_STATES[$b['state']]['turn'] ?: $newest,
        };
    });
}

// Which of them are shown: those of the tab that have every word of the search in the name of
// the item, the service or the expert. my-requests.js uses the same rule.
$words = preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY);
$cards = [];
foreach ($requests ?? [] as $request) {
    $itsTab   = in_array($request['state'], ['completed', 'cancelled'], true) ? $request['state'] : 'active';
    $itsWords = mb_strtolower("{$request['item_name']} {$request['title']} {$request['expert_name']}");
    $isFound  = array_filter($words, fn(string $word): bool => !str_contains($itsWords, $word)) === [];
    $cards[]  = [$request, $itsTab, $itsWords, $isFound && in_array($tab, ['all', $itsTab], true)];
}
$shown     = count(array_filter(array_column($cards, 3)));
$elsewhere = $tab !== 'all' && array_filter($cards, fn(array $card): bool => array_filter($words, fn(string $word): bool => !str_contains($card[2], $word)) === []);

// ?request=12 opens the details of that one (a link in the chat)
$openId = (int) $asked('request');

// Right after a request was sent (pages/submit-request.php) the page says so, once
$newId = $_SESSION['request_sent'] ?? null;
unset($_SESSION['request_sent']);
$newRequest = array_column($requests ?? [], null, 'request_id')[$newId] ?? null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: the sheets reach around the home line of a phone -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <!-- A screen reader starts with the title, so it says first what has just happened -->
    <title><?php echo $newRequest ? 'Request sent – ' : ''; ?>My requests | Mendly</title>
    <meta name="description" content="Your repair requests: how far they are, and what you can do next.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/home-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/details-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/request-fields.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/lightbox.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/request-dialogs.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/photo-picker.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/reviews.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/review-dialogs.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/my-requests.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details requests">
    <div class="requests-head">
        <div class="requests-title">
            <h1 id="requestsTitle" tabindex="-1">My requests</h1>
            <?php echo heartThread(); ?>
        </div>

        <?php if ($requests): ?>
            <!-- On a phone the button opens the search. The order belongs to the same form, so both
                 work without scripts too. -->
            <button type="button" class="head-button" id="openSearch" aria-label="Search requests" aria-controls="requestSearch" aria-expanded="<?php echo $search !== '' ? 'true' : 'false'; ?>"><?php echo icon('search'); ?></button>
            <form class="request-search" id="requestSearch" role="search" action="pages/my-requests.php">
                <?php echo icon('search'); ?>
                <input type="search" name="search" id="searchWords" value="<?php echo e($search); ?>" maxlength="100" placeholder="Search requests" aria-label="Search your requests by item, service or expert" autocomplete="off" enterkeyhint="search">
                <?php if ($tab !== 'all'): ?>
                    <input type="hidden" name="tab" value="<?php echo $tab; ?>">
                <?php endif; ?>
                <button type="button" id="clearSearch" aria-label="Clear search"<?php echo $search === '' ? ' hidden' : ''; ?>><?php echo icon('close'); ?></button>
            </form>

            <nav class="tabs request-tabs" aria-label="Which requests">
                <?php foreach (REQUEST_TABS as $name => [$title]): ?>
                    <a href="<?php echo e($link(['tab' => $name])); ?>" data-tab="<?php echo $name; ?>"<?php echo $name === $tab ? ' aria-current="true"' : ''; ?>><?php echo $title; ?></a>
                <?php endforeach; ?>
            </nav>

            <!-- The list lies over the words (assets/js/pick-list.js opens it) -->
            <div class="request-order">
                <?php echo icon('arrow-up-down'); ?>
                <span aria-hidden="true"><?php echo REQUEST_ORDERS[$order][1]; ?></span>
                <?php echo icon('chevron-down'); ?>
                <select name="sort" id="requestOrder" form="requestSearch" aria-label="Sort requests" autocomplete="off" data-pick="all">
                    <?php foreach (REQUEST_ORDERS as $name => [$title, $short]): ?>
                        <option value="<?php echo $name; ?>" data-short="<?php echo $short; ?>"<?php echo $name === $order ? ' selected' : ''; ?>><?php echo $title; ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" form="requestSearch" class="btn btn-quiet">Sort</button></noscript>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($newRequest): ?>
        <section class="request-sent" aria-labelledby="requestSent">
            <img src="assets/images/requests/teddy-envelope.webp" alt="" width="335" height="400">
            <div>
                <h2 id="requestSent"><?php echo icon('verified'); ?> Request sent</h2>
                <p><?php echo e($newRequest['first_name']); ?> will review your request and discuss a quote with you.</p>
            </div>
        </section>
    <?php elseif (isset($_GET['cancelled'])): ?>
        <div class="message" role="status"><?php echo icon('verified'); ?> <p>Your request has been cancelled.</p></div>
    <?php elseif (isset($_GET['cancel_error'])): ?>
        <div class="message message-error" role="alert"><?php echo icon('alert-circle'); ?> <p>That request can no longer be cancelled. Its status is shown below.</p></div>
    <?php endif; ?>

    <?php if ($requests): ?>
        <!-- my-requests.js: how many are shown now, and what went wrong with a fresh list -->
        <p class="visually-hidden" id="requestCount" role="status"><?php echo $shown === 1 ? '1 request' : "$shown requests"; ?></p>
        <div class="message message-error" id="refreshError" role="alert" hidden><?php echo icon('alert-circle'); ?> <p>We couldn’t load the latest state of your requests. <button type="button">Try again</button></p></div>
    <?php endif; ?>

    <!-- After an answer or a cancellation, my-requests.js puts the new list in the place of this one -->
    <div class="request-list" id="requestList">
        <?php if ($requests === null): ?>
            <div class="empty-note" role="alert">
                <h2>We couldn’t load your requests</h2>
                <p>Nothing is lost. Please try again in a moment.</p>
                <a href="<?php echo e($link([])); ?>" class="btn btn-main">Try again</a>
            </div>
        <?php else: ?>
            <?php foreach ($cards as [$request, $itsTab, $itsWords, $isShown]): ?>
                <?php include __DIR__ . '/../includes/request-card.php'; ?>
            <?php endforeach; ?>

            <!-- Why nothing is shown: the search, or else the tab -->
            <?php if ($requests): ?>
                <div class="empty-note" data-nothing="search"<?php echo $shown || $search === '' ? ' hidden' : ''; ?>>
                    <h2>No requests match “<span id="searchedFor"><?php echo e($search); ?></span>”</h2>
                    <p>Try the name of the item, the service or the expert.</p>
                    <a href="<?php echo e($link(['search' => ''])); ?>" class="btn btn-quiet" data-clear>Clear search</a>
                    <a href="<?php echo e($link(['tab' => 'all'])); ?>" class="btn btn-quiet" data-everywhere<?php echo $elsewhere ? '' : ' hidden'; ?>>Search all requests</a>
                </div>
            <?php endif; ?>
            <?php foreach ($requests ? REQUEST_TABS : ['all' => REQUEST_TABS['all']] as $name => [, $title, $text]): ?>
                <div class="empty-note" data-nothing="<?php echo $name; ?>"<?php echo $shown || $search !== '' && $requests || $name !== $tab && $requests ? ' hidden' : ''; ?>>
                    <h2><?php echo $title; ?></h2>
                    <p><?php echo $text; ?></p>
                    <?php if ($name === 'all' || $name === 'active'): ?>
                        <a href="pages/browse-services.php" class="btn btn-main">Browse repair services</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if ($requests): ?>
        <?php include __DIR__ . '/../includes/request-dialogs.php'; ?>
        <?php include __DIR__ . '/../includes/review-dialogs.php'; ?>

        <!-- Before a request is cancelled -->
        <dialog class="ask-dialog" id="cancelDialog" aria-labelledby="cancelTitle" aria-describedby="cancelText">
            <form id="cancelForm" method="dialog">
                <h2 id="cancelTitle">Cancel this request?</h2>
                <p id="cancelText"></p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="ask-buttons">
                    <button type="button" class="btn btn-quiet" data-close autofocus>Keep request</button>
                    <button type="submit" class="btn btn-danger">Cancel request</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</main>

<?php if ($requests): ?>
    <?php include __DIR__ . '/../includes/calendar.php'; ?>
    <div class="toasts"><div role="status"></div></div>
    <?php echo iconTemplate(['message', 'shopping-bag', 'close', 'chevron-left', 'chevron-right']); // for the dialogs and the photos ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php if ($requests): ?>
    <script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/pick-list.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/sheet.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/date-picker.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/lightbox.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/photo-picker.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/request-dialogs.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/review-dialogs.js'); ?>"></script>
<?php endif; ?>
<script src="<?php echo asset('assets/js/my-requests.js'); ?>"></script>

</body>

</html>
