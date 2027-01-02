<?php
// Who is visiting, and the links that go with it (includes/home-header.php and the account menu
// in it). Each link has the $currentPage that it leads to, so the menus can mark where we are.
require_once __DIR__ . '/helpers.php';

$isLoggedIn = isset($_SESSION['user_id']);
$role       = currentRole();

// Attributes for a menu link: marks the page we are on, for the eye and for screen readers. The
// header marks the part of the site, such as "My services" ($currentPage). The account menu and
// the phone's menu have a link for some pages in it, such as "Add a service" ($accountPage).
$currentPage ??= '';
$accountPage ??= $currentPage;
$navActive     = fn(string $page): string => $page !== '' && $page === $currentPage ? ' aria-current="page"' : '';
$menuActive    = fn(string $page): string => $page !== '' && $page === $accountPage ? ' aria-current="page"' : '';

if ($role === 'expert') {
    $mainLinks = [
        ['pages/dashboard.php',          'Dashboard',   'dashboard'],
        ['pages/my-requests-expert.php', 'Requests',    'expert_requests'],
        ['pages/messages.php',           'Messages',    'messages'],
        ['pages/my-services.php',        'My services', 'my_services'],
        ['pages/my-reviews.php',         'Reviews',     'reviews'],
    ];
    $accountLinks = [
        ['pages/profile.php',            'Profile',          'account'],
        ['pages/my-services.php',        'My services',      'my_services'],
        ['pages/add-service.php',        'Add a service',    'add_service'],
        ['pages/my-requests-expert.php', 'Service requests', 'expert_requests'],
        ['pages/my-reviews.php',         'My reviews',       'reviews'],
        ['pages/contact.php',            'Contact us',       'contact'],
    ];
} else {
    // "Repair services" opens the crafts, so it isn't here
    $mainLinks = [
        ['pages/experts.php', 'Find experts', 'find-experts'],
        ...($isLoggedIn ? [['pages/messages.php', 'Messages', 'messages']] : []),
        ['pages/about.php',   'About us',     'about'],
        ['pages/contact.php', 'Contact us',   'contact'],
    ];
    $accountLinks = [
        ['pages/profile.php',     'Profile',     'account'],
        ['pages/my-requests.php', 'My requests', 'requests'],
        ['pages/wishlist.php',    'Saved',       'saved'],
        ['pages/my-requests.php?tab=completed', 'Write a review', ''],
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
