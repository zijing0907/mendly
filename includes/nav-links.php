<?php
// Who is visiting, and the links that go with it. Both headers use them:
// includes/nav.php, and includes/home-header.php (home page, Browse Services, Service Details).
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
        ['pages/my-services.php',        'My Services',      'my_services'],
        ['pages/my-requests-expert.php', 'Service Requests', 'expert_requests'],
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
    ];
    $accountLinks = [
        ['pages/profile.php',     'Profile'],
        ['pages/my-requests.php', 'My Requests'],
        ['pages/wishlist.php',    'Favorites'],
        ['pages/review.php',      'Write a Review'],
    ];
}

$displayName = $_SESSION['full_name'] ?? 'User';
