<?php
// The header of the home page, Browse Services, Service Details, Request a repair, My requests
// and the Dashboard: the wide logo, the crafts in a menu, and "Log in" beside "Sign up". Experts
// have their own links instead of the crafts. All other pages use includes/header.php.
// Both have the same links for each role (nav-links.php) and the same account menu.
require __DIR__ . '/nav-links.php';
require_once __DIR__ . '/search.php';   // CRAFTS
?>

<header class="main-header home-header<?php echo $role === 'expert' ? ' expert-header' : ''; ?>">
    <div class="header-container">
        <a href="index.php" class="home-logo">
            <img src="assets/images/logo-wide.png" alt="Mendly, home page" width="669" height="168">
        </a>

        <!-- 1. The pages (wide screens) -->
        <nav class="home-nav" aria-label="Main">
            <ul>
                <?php if ($role === 'expert'): ?>
                    <?php foreach ($mainLinks as [$href, $label, $key]): ?>
                        <li><a href="<?php echo $href; ?>"<?php echo $navActive($key); ?>><?php echo $linkText(ucfirst(strtolower($label)), $key); ?></a></li>
                    <?php endforeach; ?>
                <?php else: ?>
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
                    <li><a href="pages/experts.php"<?php echo $navActive('find-experts'); ?>>Find experts</a></li>
                <?php endif; ?>
                <?php if ($role === 'customer'): ?>
                    <li><a href="pages/messages.php"<?php echo $navActive('messages'); ?>>Messages<?php echo $unreadCount; ?></a></li>
                <?php endif; ?>
                <?php if ($role !== 'expert'): // theirs is full, and the footer has both ?>
                    <li><a href="pages/about.php"<?php echo $navActive('about'); ?>>About us</a></li>
                    <li><a href="pages/contact.php"<?php echo $navActive('contact'); ?>>Contact us</a></li>
                <?php endif; ?>
            </ul>
        </nav>

        <!-- 2. "Ask Mendly" opens the help panel (includes/assistant-widget.php).
             A phone has it in the menu. -->
        <button id="assistantLauncher" class="assistant-launcher" type="button" aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('sparkles'); ?> Ask Mendly</button>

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
            <?php if ($role === 'expert'): ?>
                <?php foreach ($mainLinks as [$href, $label, $key]): ?>
                    <li><a href="<?php echo $href; ?>"><?php echo $linkText(ucfirst(strtolower($label)), $key); ?></a></li>
                <?php endforeach; ?>
                <li><a href="index.php#how-it-works">How it works</a></li>
            <?php else: ?>
                <li><a href="index.php">Home</a></li>
                <li>
                    <button type="button" id="drawerCraftsButton" aria-expanded="false" aria-controls="drawerCrafts">Repair services <?php echo icon('chevron-down'); ?></button>
                    <ul class="drawer-crafts" id="drawerCrafts" hidden>
                        <?php foreach (CRAFTS as $id => $craft): ?>
                            <li><a href="pages/browse-services.php?category[]=<?php echo $id; ?>"><?php echo e($craft['label']); ?></a></li>
                        <?php endforeach; ?>
                        <li><a href="pages/browse-services.php">All services</a></li>
                    </ul>
                </li>
                <li><a href="pages/experts.php">Find experts</a></li>
            <?php endif; ?>
            <?php if ($role === 'customer'): ?>
                <li><a href="pages/messages.php">Messages<?php echo $unreadCount; ?></a></li>
            <?php endif; ?>
            <li><a href="pages/about.php">About us</a></li>
            <li><a href="pages/contact.php">Contact us</a></li>
            <li><button type="button" class="drawer-ask" data-open-assistant aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('sparkles'); ?> Ask Mendly</button></li>
        </ul>

        <hr class="drawer-divider">

        <?php if ($isLoggedIn): ?>
            <span class="drawer-section-title">My account (<?php echo e($role); ?>)</span>
            <ul class="drawer-links">
                <?php foreach ($accountLinks as [$href, $label]): ?>
                    <li><a href="<?php echo e($href); ?>"><?php echo $label; ?></a></li>
                <?php endforeach; ?>
                <li><a href="actions/logout.php">Log Out</a></li>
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
