<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

// Customers and experts have the same page, each with their own conversations
$role   = currentRole() === 'expert' ? 'expert' : 'customer';
$userId = requireRole($role);

require_once __DIR__ . '/../includes/messages.php';   // the list, and what is new

// The address keeps the tab, the search and the conversation that is open:
// ?tab=unread&search=bear&request=5 (or service=2, conversation=7). messages.js changes them
// without loading the page again, and gets the list with it, so it is there at once.
$asked  = fn(string $name): string => is_string($_GET[$name] ?? null) ? trimmed(mb_scrub($_GET[$name])) : '';
$tab    = $asked('tab') === 'unread' ? 'unread' : 'all';
$search = mb_substr($asked('search'), 0, 100);
$open   = '';
foreach (['request', 'service', 'conversation'] as $kind) {
    if ($open === '' && ctype_digit($asked($kind))) {
        $open = "$kind-" . (int) $asked($kind);
    }
}

try {
    $rows  = conversationList($conn, $role, $userId, $search, $tab === 'unread', $open);
    $start = ['rows' => $rows, 'stamp' => stampOf($rows)];
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $start = null;   // messages.js asks again, and says so if it still doesn't work
}

$currentPage = 'messages';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- The page gets smaller when a phone shows its keyboard, so the field stays above it -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
    <title>Messages | Mendly</title>
    <meta name="description" content="Your conversations about repairs and services on Mendly.">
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
    <link rel="stylesheet" href="<?php echo asset('assets/css/conversation.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/messages.css'); ?>">
    <?php if ($role === 'expert'): ?>
        <link rel="stylesheet" href="<?php echo asset('assets/css/quote-editor.css'); ?>">
    <?php endif; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details messages" data-owner="<?php echo "$role-$userId"; ?>" data-start="<?php echo e(json_encode($start, JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
    <section class="inbox" id="inbox" aria-labelledby="inboxTitle">
        <div class="inbox-title">
            <h1 id="inboxTitle" tabindex="-1">Messages</h1>
            <?php echo heartThread('527 3 290 40'); ?>
        </div>

        <form class="inbox-search" id="inboxSearch" role="search" action="pages/messages.php">
            <?php echo icon('search'); ?>
            <input type="search" name="search" value="<?php echo e($search); ?>" maxlength="100" placeholder="Search messages" aria-label="Search your messages by person, item, service or words" autocomplete="off" enterkeyhint="search">
            <button type="button" id="clearSearch" aria-label="Clear search"<?php echo $search === '' ? ' hidden' : ''; ?>><?php echo icon('close'); ?></button>
        </form>

        <nav class="tabs inbox-tabs" aria-label="Which messages">
            <a href="pages/messages.php" data-tab="all"<?php echo $tab === 'all' ? ' aria-current="true"' : ''; ?>>All</a>
            <a href="pages/messages.php?tab=unread" data-tab="unread"<?php echo $tab === 'unread' ? ' aria-current="true"' : ''; ?>>Unread <span class="unread-count" data-unread hidden><b>0</b></span></a>
        </nav>

        <p class="connection-note" role="status" data-connection></p>
        <ul class="inbox-list" id="inboxList" role="list" aria-label="Conversations"></ul>
        <div class="inbox-note" id="inboxNote"></div>
        <noscript><p class="inbox-note">Please turn on JavaScript to read and write messages.</p></noscript>
    </section>

    <?php
    $leaveWords = 'Back to all messages';
    $leaveName  = 'Messages';
    include __DIR__ . '/../includes/conversation.php';
    $isInChat = true;
    include __DIR__ . '/../includes/request-dialogs.php';
    if ($role === 'expert') {
        include __DIR__ . '/../includes/quote-editor.php';
    }
    ?>
</main>

<?php include __DIR__ . '/../includes/calendar.php'; ?>
<div class="toasts"><div role="status"></div></div>
<?php
// What the cards in a conversation need, beside what every conversation has
echo iconTemplate(['file-text', 'file-plus', 'clock', 'check-circle', 'wrench', 'shopping-bag', 'store', 'package', 'verified', 'circle-x', 'star', 'trash']);
?>
<?php include __DIR__ . '/../includes/assistant-widget.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/pick-list.js'); ?>"></script>
<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/sheet.js'); ?>"></script>
<script src="<?php echo asset('assets/js/date-picker.js'); ?>"></script>
<script src="<?php echo asset('assets/js/lightbox.js'); ?>"></script>
<script src="<?php echo asset('assets/js/conversation.js'); ?>"></script>
<script src="<?php echo asset('assets/js/request-dialogs.js'); ?>"></script>
<script src="<?php echo asset('assets/js/request-cards.js'); ?>"></script>
<?php if ($role === 'expert'): ?>
    <script src="<?php echo asset('assets/js/quote-editor.js'); ?>"></script>
<?php endif; ?>
<script src="<?php echo asset('assets/js/messages.js'); ?>"></script>

</body>

</html>
