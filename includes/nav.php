<?php
// Site navigation, included by includes/header.php. Links change with the
// visitor's role: guests and customers browse services, experts manage
// their own listings and incoming requests.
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
?>

<!-- 1. Desktop primary navigation -->
<nav id="primary-nav" aria-label="Main">
    <ul class="primary-nav-list">
        <li><a href="index.php"<?php echo $navActive('home'); ?>>Home</a></li>
        <?php foreach ($mainLinks as [$href, $label, $key]): ?>
            <li><a href="<?php echo $href; ?>"<?php echo $navActive($key); ?>><?php echo $label; ?></a></li>
        <?php endforeach; ?>
        <li><a href="pages/about.php"<?php echo $navActive('about'); ?>>About Us</a></li>
        <li><a href="pages/contact.php"<?php echo $navActive('contact'); ?>>Contact</a></li>
    </ul>
</nav>

<!-- 2. "Ask Mendly" button, on every screen size. It opens the help panel in
     includes/assistant-widget.php; assets/js/assistant.js connects the two. -->
<button id="assistantLauncher" class="assistant-launcher" type="button" aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('message'); ?> Ask Mendly</button>

<!-- 3. Desktop account area (top right) -->
<div class="header-right">
    <?php if ($isLoggedIn): ?>
        <div class="profile-dropdown-wrapper">
            <button type="button" class="avatar-btn" id="avatarBtn" aria-label="User Menu" aria-controls="profileDropdown" aria-expanded="false">
                <?php if (!empty($_SESSION['avatar'])): ?>
                    <img src="<?php echo e($_SESSION['avatar']); ?>" alt="User Avatar" class="user-avatar">
                <?php else: ?>
                    <span class="user-avatar user-avatar-initial"><?php echo e(strtoupper(substr($displayName, 0, 1))); ?></span>
                <?php endif; ?>
            </button>

            <div class="profile-dropdown-menu" id="profileDropdown">
                <div class="dropdown-header">
                    <strong><?php echo e($displayName); ?></strong>
                    <small class="dropdown-role"><?php echo e(ucfirst($role)); ?></small>
                </div>
                <hr>
                <?php foreach ($accountLinks as [$href, $label]): ?>
                    <a href="<?php echo e($href); ?>"><?php echo $label; ?></a>
                <?php endforeach; ?>
                <hr>
                <a href="actions/logout.php" class="logout-link">Log Out</a>
            </div>
        </div>
    <?php else: ?>
        <a href="pages/login.php" class="btn btn-quiet">Login / Register</a>
    <?php endif; ?>
</div>

<!-- 4. Burger button (tablet / mobile only) -->
<button type="button" id="burger-menu" aria-label="Toggle Menu" aria-controls="mobileDrawer" aria-expanded="false">
    <span class="bar"></span>
    <span class="bar"></span>
    <span class="bar"></span>
</button>

<!-- 5. Slide-out drawer (tablet / mobile only). Clicking the overlay or
     pressing Escape closes it. -->
<div class="mobile-drawer-overlay" id="drawerOverlay"></div>

<div class="mobile-drawer" id="mobileDrawer" role="dialog" aria-modal="true" aria-label="Menu">
    <div class="drawer-header">
        <h3>Menu</h3>
        <button type="button" class="close-drawer-btn" id="closeDrawerBtn" aria-label="Close Menu"><?php echo icon('close'); ?></button>
    </div>

    <ul class="drawer-links">
        <li><a href="index.php">Home</a></li>
        <?php foreach ($mainLinks as [$href, $label]): ?>
            <li><a href="<?php echo $href; ?>"><?php echo $label; ?></a></li>
        <?php endforeach; ?>
        <li><a href="pages/about.php">About Us</a></li>
        <li><a href="pages/contact.php">Contact</a></li>
    </ul>

    <hr class="drawer-divider">

    <div class="drawer-account-section">
        <?php if ($isLoggedIn): ?>
            <span class="drawer-section-title">My account (<?php echo e($role); ?>)</span>
            <ul class="drawer-links">
                <?php foreach ($accountLinks as [$href, $label]): ?>
                    <li><a href="<?php echo e($href); ?>"><?php echo $label; ?></a></li>
                <?php endforeach; ?>
                <li><a href="actions/logout.php" class="btn-logout">Log Out</a></li>
            </ul>
        <?php else: ?>
            <a href="pages/login.php" class="btn btn-quiet btn-drawer-login">Login / Register</a>
        <?php endif; ?>
    </div>
</div>
