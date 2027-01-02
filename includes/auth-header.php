<?php
// The small header of the sign-up pages: the logo and the way to the login page,
// without the menu. The login page has it too, but with $headerLink = 'home', and
// then it leads back to the home page. With 'home-short', for the password recovery,
// that link is only "Home" on a phone. All other pages use includes/home-header.php.
$headerLink ??= 'login';
?>
<header class="auth-header">
    <a href="index.php" class="auth-logo">
        <img src="assets/images/logo-wide.png" alt="Mendly, home page" width="669" height="168">
    </a>

    <?php if ($headerLink === 'home'): ?>
        <a class="text-link auth-home" href="index.php"><?php echo icon('arrow-left'); ?> Back to home</a>
    <?php elseif ($headerLink === 'home-short'): ?>
        <a class="text-link auth-home" href="index.php">
            <?php echo icon('arrow-left'); ?>
            <span class="auth-home-long">Back to home</span>
            <span class="auth-home-short">Home</span>
        </a>
    <?php else: ?>
        <p class="auth-login">
            <span>Already have an account?</span>
            <a class="btn" href="pages/login.php">Log in</a>
        </p>
    <?php endif; ?>
</header>
