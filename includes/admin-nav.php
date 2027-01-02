<?php
// The bar at the top of every admin page. Set $adminPage before including. On small windows its
// links are in a menu below it (assets/js/admin.js). The numbers say how much waits.
require_once __DIR__ . '/admin.php';

$adminCounts = adminCounts($GLOBALS['conn']);
$adminLinks  = ['inquiries' => 'Inquiries', 'experts' => 'Expert applications', 'reviews' => 'Review reports'];
?>
<header class="admin-bar">
    <strong class="admin-name">Mendly Admin</strong>

    <button type="button" id="adminMenuButton" aria-label="Menu" aria-expanded="false" aria-controls="adminMenu">
        <?php echo icon('menu'), icon('close'); ?>
    </button>

    <div class="admin-menu" id="adminMenu">
        <nav aria-label="Admin">
            <ul>
                <?php foreach ($adminLinks as $adminLink => $adminWords): ?>
                    <li>
                        <a href="<?php echo e(url("admin/$adminLink.php")); ?>"<?php echo ($adminPage ?? '') === $adminLink ? ' aria-current="page"' : ''; ?>>
                            <?php echo $adminWords; ?>
                            <span><?php echo number_format($adminCounts[$adminLink]); ?><span class="visually-hidden"> waiting</span></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <p class="admin-user">
            <span><span class="visually-hidden">Signed in as </span><?php echo e($_SESSION['admin_username'] ?? 'admin'); ?></span>
            <a href="<?php echo e(url('admin/logout.php')); ?>">Log out</a>
        </p>
    </div>
</header>
<script src="<?php echo url(asset('assets/js/admin.js')); ?>" defer></script>
