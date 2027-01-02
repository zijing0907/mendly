<?php
// The profile picture and its menu, for whoever is logged in. Part of the header
// (includes/home-header.php); the links come from includes/nav-links.php.
?>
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
        <?php foreach ($accountLinks as [$href, $label, $key]): ?>
            <a href="<?php echo e($href); ?>"<?php echo $menuActive($key); ?>><?php echo $label; ?></a>
        <?php endforeach; ?>
        <hr>
        <a href="actions/logout.php" class="logout-link">Log out</a>
    </div>
</div>
