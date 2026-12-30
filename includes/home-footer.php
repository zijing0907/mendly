<?php
// The footer of the home page, Browse Services and Service Details: one low row on wide
// screens. All other pages use includes/footer.php. Both bring the chat and "Ask Mendly".
?>
<footer class="home-footer">
    <div class="home-footer-row">
        <a href="index.php" class="home-footer-logo"><img src="assets/images/logo-wide-light.webp" alt="Mendly, home page" width="669" height="168" loading="lazy"></a>
        <p>&copy; <?php echo date('Y'); ?> Mendly</p>

        <nav aria-labelledby="footerExplore">
            <h2 id="footerExplore">Explore</h2>
            <ul>
                <li><a href="pages/browse-services.php">Repair services</a></li>
                <li><a href="pages/experts.php">Find experts</a></li>
                <li><a href="pages/about.php">About us</a></li>
            </ul>
        </nav>

        <nav aria-labelledby="footerSupport">
            <h2 id="footerSupport">Support</h2>
            <ul>
                <li><a href="index.php#how-it-works">How it works</a></li>
                <li><a href="pages/contact.php">Contact us</a></li>
            </ul>
        </nav>

        <div class="home-footer-social">
            <h2>Follow us</h2>
            <div class="social-icons">
                <a href="https://instagram.com" target="_blank" rel="noopener noreferrer" aria-label="Instagram"><?php echo icon('instagram'); ?></a>
                <a href="https://facebook.com" target="_blank" rel="noopener noreferrer" aria-label="Facebook"><?php echo icon('facebook'); ?></a>
                <a href="https://xiaohongshu.com" target="_blank" rel="noopener noreferrer" aria-label="Red Note"><?php echo icon('xiaohongshu'); ?></a>
                <a href="https://x.com" target="_blank" rel="noopener noreferrer" aria-label="X (Twitter)"><?php echo icon('x'); ?></a>
            </div>
        </div>
    </div>
</footer>

<link rel="stylesheet" href="<?php echo asset('assets/css/chat.css'); ?>">
<?php include __DIR__ . '/chat-widget.php'; ?>
<?php include __DIR__ . '/assistant-widget.php'; ?>
