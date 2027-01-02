<?php
// The header of every page with a menu: the wide logo, the links of whoever is visiting
// (nav-links.php), "Ask Mendly" and the account. Guests and customers have the crafts in a menu,
// experts only the links to their work. Sign-up and login have includes/auth-header.php.
require __DIR__ . '/nav-links.php';
require_once __DIR__ . '/search.php';   // CRAFTS

// On a tablet or phone the menu has what the footer has too
$drawerLinks = array_merge($mainLinks, $role === 'expert' ? [['pages/about.php', 'About us', 'about'], ['pages/contact.php', 'Contact us', 'contact']] : []);
array_splice($drawerLinks, -2, 0, [['index.php#how-it-works', 'How it works', '']]);
?>

<header class="main-header home-header<?php echo $role === 'expert' ? ' expert-header' : ''; ?>">
    <div class="header-container">
        <a href="index.php" class="home-logo">
            <img src="assets/images/logo-wide.png" alt="Mendly, home page" width="669" height="168">
        </a>

        <!-- 1. The pages (wide screens) -->
        <nav class="home-nav" aria-label="Main">
            <ul>
                <?php if ($role !== 'expert'): ?>
                    <li><a href="index.php"<?php echo $navActive('home'); ?>>Home</a></li>
                    <li class="crafts-menu">
                        <button type="button" id="craftsButton" aria-expanded="false" aria-controls="craftsMenu"<?php echo $navActive('services'); ?>>Repair services <?php echo icon('chevron-down'); ?></button>
                        <div class="crafts-panel" id="craftsMenu" hidden>
                            <ul>
                                <?php foreach (CRAFTS as $id => $craft): ?>
                                    <li><a href="pages/browse-services.php?category[]=<?php echo $id; ?>"><?php echo e($craft['label']); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                            <a href="pages/browse-services.php" class="view-all">View all services <?php echo icon('arrow-right'); ?></a>
                        </div>
                    </li>
                <?php endif; ?>
                <?php foreach ($mainLinks as [$href, $label, $key]): ?>
                    <li><a href="<?php echo $href; ?>"<?php echo $navActive($key); ?>><?php echo $linkText($label, $key); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <!-- 2. "Ask Mendly" opens the help panel (includes/assistant-widget.php).
             A phone has it in the menu. -->
        <button id="assistantLauncher" class="assistant-launcher" type="button" aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('sparkles'); ?> <span>Ask Mendly</span></button>

        <!-- 3. The account (wide screens) -->
        <div class="header-right">
            <?php if ($isLoggedIn): ?>
                <?php include __DIR__ . '/account-menu.php'; ?>
            <?php else: ?>
                <a href="pages/login.php" class="home-login">Log in</a>
                <a href="pages/create-account.php" class="btn btn-main">Sign up</a>
            <?php endif; ?>
        </div>

        <!-- 4. Tablet and phone: the button of the menu -->
        <button type="button" id="burger-menu" aria-label="Open menu" aria-controls="mobileDrawer" aria-expanded="false">
            <span class="bar"></span>
            <span class="bar"></span>
            <span class="bar"></span>
        </button>
    </div>

    <!-- 5. The menu (tablet and phone). Its X, the shade behind it and Escape
         close it, see assets/js/header.js. -->
    <div class="mobile-drawer-overlay" id="drawerOverlay"></div>

    <div class="mobile-drawer" id="mobileDrawer" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="drawer-header">
            <h3>Menu</h3>
            <button type="button" class="close-drawer-btn" id="closeDrawerBtn" aria-label="Close menu"><?php echo icon('close'); ?></button>
        </div>

        <ul class="drawer-links">
            <?php if ($role !== 'expert'): ?>
                <li><a href="index.php"<?php echo $menuActive('home'); ?>>Home</a></li>
                <li>
                    <button type="button" id="drawerCraftsButton" aria-expanded="false" aria-controls="drawerCrafts"<?php echo $menuActive('services'); ?>>Repair services <?php echo icon('chevron-down'); ?></button>
                    <ul class="drawer-crafts" id="drawerCrafts" hidden>
                        <?php foreach (CRAFTS as $id => $craft): ?>
                            <li><a href="pages/browse-services.php?category[]=<?php echo $id; ?>"><?php echo e($craft['label']); ?></a></li>
                        <?php endforeach; ?>
                        <li><a href="pages/browse-services.php">All services</a></li>
                    </ul>
                </li>
            <?php endif; ?>
            <?php foreach ($drawerLinks as [$href, $label, $key]): ?>
                <li><a href="<?php echo $href; ?>"<?php echo $menuActive($key); ?>><?php echo $linkText($label, $key); ?></a></li>
            <?php endforeach; ?>
            <li><button type="button" class="drawer-ask" data-open-assistant aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('sparkles'); ?> Ask Mendly</button></li>
        </ul>

        <hr class="drawer-divider">

        <?php if ($isLoggedIn): ?>
            <span class="drawer-section-title">My account (<?php echo e($role); ?>)</span>
            <ul class="drawer-links">
                <?php foreach ($accountLinks as [$href, $label, $key]): ?>
                    <?php if (!in_array($href, array_column($drawerLinks, 0), true)): // not twice ?>
                        <li><a href="<?php echo e($href); ?>"<?php echo $menuActive($key); ?>><?php echo $label; ?></a></li>
                    <?php endif; ?>
                <?php endforeach; ?>
                <li><a href="actions/logout.php">Log out</a></li>
            </ul>
        <?php else: ?>
            <div class="drawer-account">
                <a href="pages/login.php" class="btn btn-quiet">Log in</a>
                <a href="pages/create-account.php" class="btn btn-main">Sign up</a>
            </div>
        <?php endif; ?>
    </div>
</header>
<script src="<?php echo asset('assets/js/header.js'); ?>"></script>
<?php if ($isLoggedIn): ?>
    <?php include __DIR__ . '/logout-dialog.php'; ?>
    <script src="<?php echo asset('assets/js/unread.js'); ?>"></script>
<?php endif; ?>
