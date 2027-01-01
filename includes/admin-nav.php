<?php
// Bar at the top of every admin page. Set $adminPage before including.
$pendingStmt = mysqli_query($GLOBALS['conn'], "SELECT COUNT(*) AS total FROM experts WHERE approval_status = 'pending'");
$pendingExperts = $pendingStmt ? (int) mysqli_fetch_assoc($pendingStmt)['total'] : 0;
require_once __DIR__ . '/moderation.php';
$pendingReports = waitingReports($GLOBALS['conn']);
$adminPage = $adminPage ?? '';
$current = 'class="active" aria-current="page"';
?>
<header class="admin-bar">
    <div class="wrap">
        <strong class="admin-name">Mendly Admin</strong>

        <nav class="tabs tabs-light" aria-label="Admin menu">
            <a href="inquiries.php" <?php echo $adminPage === 'inquiries' ? $current : ''; ?>>Inquiries</a>
            <a href="experts.php" <?php echo $adminPage === 'experts' ? $current : ''; ?>>
                Experts to review
                <?php if ($pendingExperts > 0): ?>
                    <span class="admin-count"><?php echo $pendingExperts; ?></span>
                <?php endif; ?>
            </a>
            <a href="reviews.php" <?php echo $adminPage === 'reviews' ? $current : ''; ?>>
                Review reports
                <?php if ($pendingReports > 0): ?>
                    <span class="admin-count"><?php echo $pendingReports; ?></span>
                <?php endif; ?>
            </a>
        </nav>

        <p class="admin-user">
            <span>Signed in as <strong><?php echo e($_SESSION['admin_username'] ?? 'admin'); ?></strong></span>
            <a class="text-link text-link-light" href="logout.php">Log out</a>
        </p>
    </div>
</header>
