<?php
// Who is visiting, and the links that go with it. Both headers use them:
// includes/nav.php and includes/home-header.php.
require_once __DIR__ . '/helpers.php';

$isLoggedIn = isset($_SESSION['user_id']);
$role       = currentRole();

// Attributes for a menu link: marks the page we are on, for the eye
// (.active) and for screen readers (aria-current)
$navActive = fn(string $page): string => (isset($currentPage) && $currentPage === $page)
    ? ' class="active" aria-current="page"'
    : '';

if ($role === 'expert') {
    $mainLinks = [
        ['pages/dashboard.php',          'Dashboard',   'dashboard'],
        ['pages/my-requests-expert.php', 'Requests',    'expert_requests'],
        ['pages/messages.php',           'Messages',    'messages'],
        ['pages/my-services.php',        'My Services', 'my_services'],
        ['pages/expert-review.php?expert_id=' . (int) $_SESSION['user_id'], 'Reviews', 'reviews'],
    ];
    $accountLinks = [
        ['pages/profile.php',            'Profile'],
        ['pages/my-services.php',        'My Services'],
        ['pages/add-service.php',        'Add a Service'],
        ['pages/my-requests-expert.php', 'Service Requests'],
        ['pages/expert-review.php?expert_id=' . (int) $_SESSION['user_id'], 'My Reviews'],
    ];
} else {
    $mainLinks = [
        ['pages/browse-services.php', 'Repair Services', 'services'],
        ['pages/experts.php',         'Experts',         'experts'],
        ...($isLoggedIn ? [['pages/messages.php', 'Messages', 'messages']] : []),
    ];
    $accountLinks = [
        ['pages/profile.php',     'Profile'],
        ['pages/my-requests.php', 'My Requests'],
        ['pages/wishlist.php',    'Favorites'],
        ['pages/my-requests.php?tab=completed', 'Write a Review'],
    ];
}

$displayName = $_SESSION['full_name'] ?? 'User';

// Beside "Messages": how many conversations have something new. unread.js keeps it up to date.
// The header is on every page, so a query that fails doesn't stop it. A page mustn't close the
// connection before its header.
$unreadCount = $isLoggedIn ? (function (string $role): string {
    require_once __DIR__ . '/chat.php';
    try {
        $number = unreadConversations($GLOBALS['conn'], $role, (int) $_SESSION['user_id']);
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        $number = 0;
    }
    return ' <span class="unread-count" data-unread' . ($number ? '' : ' hidden') . "><b>$number</b><span class=\"visually-hidden\"> unread</span></span>";
})($role) : '';
$linkText = fn(string $label, string $page): string => $label . ($page === 'messages' ? $unreadCount : '');
