<?php
// Site navigation, included by includes/header.php. Links change with the
// visitor's role: guests and customers browse services, experts manage
// their own listings and incoming requests (includes/nav-links.php). In a wide
// window experts only have their own links: Home is the logo, and the footer
// has the other two.
require __DIR__ . '/nav-links.php';
?>

<!-- 1. Desktop primary navigation -->
<nav id="primary-nav" aria-label="Main">
    <ul class="primary-nav-list">
        <?php if ($role !== 'expert'): ?>
            <li><a href="index.php"<?php echo $navActive('home'); ?>>Home</a></li>
        <?php endif; ?>
        <?php foreach ($mainLinks as [$href, $label, $key]): ?>
            <li><a href="<?php echo $href; ?>"<?php echo $navActive($key); ?>><?php echo $linkText($label, $key); ?></a></li>
        <?php endforeach; ?>
        <?php if ($role !== 'expert'): ?>
            <li><a href="pages/about.php"<?php echo $navActive('about'); ?>>About Us</a></li>
            <li><a href="pages/contact.php"<?php echo $navActive('contact'); ?>>Contact</a></li>
        <?php endif; ?>
    </ul>
</nav>

<!-- 2. "Ask Mendly" button, on every screen size. It opens the help panel in
     includes/assistant-widget.php; assets/js/assistant.js connects the two. -->
<button id="assistantLauncher" class="assistant-launcher" type="button" aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('sparkles'); ?> Ask Mendly</button>

<!-- 3. Desktop account area (top right) -->
<div class="header-right">
    <?php if ($isLoggedIn): ?>
        <?php include __DIR__ . '/account-menu.php'; ?>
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
        <?php foreach ($mainLinks as [$href, $label, $key]): ?>
            <li><a href="<?php echo $href; ?>"><?php echo $linkText($label, $key); ?></a></li>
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
