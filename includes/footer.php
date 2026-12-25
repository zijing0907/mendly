<footer id="main-footer">
    <div class="footer-container">
        <!-- The maker's label: the logo, sewn over the footer's top edge -->
        <div class="footer-label sewn">
            <img src="assets/images/logo.png" alt="Mendly Logo" class="footer-logo" width="400" height="378" loading="lazy">
        </div>

        <p class="footer-tagline">Giving your cherished items a second life with care and craftsmanship.</p>

        <p class="footer-address">
            <?php echo icon('map-pin'); ?> <strong>Mendly Studio</strong><br>
            123, Jalan Bukit Bintang,<br>
            55100 Kuala Lumpur, Malaysia
        </p>

        <div class="footer-links">
            <h4 class="footer-heading">Quick Links</h4>
            <ul>
                <li><a href="index.php">Home</a></li>
                <li><a href="pages/browse-services.php">Repair Services</a></li>
                <li><a href="pages/experts.php">Find Experts</a></li>
                <li><a href="pages/about.php">About Us</a></li>
                <li><a href="pages/contact.php">Contact Us</a></li>
            </ul>
        </div>

        <div class="footer-social">
            <h4 class="footer-heading">Follow Us</h4>
            <div class="social-icons">
                <a href="https://facebook.com" target="_blank" rel="noopener noreferrer" aria-label="Facebook"><?php echo icon('facebook'); ?></a>
                <a href="https://instagram.com" target="_blank" rel="noopener noreferrer" aria-label="Instagram"><?php echo icon('instagram'); ?></a>
                <a href="https://xiaohongshu.com" target="_blank" rel="noopener noreferrer" aria-label="Red Note"><?php echo icon('xiaohongshu'); ?></a>
                <a href="https://x.com" target="_blank" rel="noopener noreferrer" aria-label="X (Twitter)"><?php echo icon('x'); ?></a>
            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <p><span>&copy; 2026 Mendly. All rights reserved.</span> <span>Handcrafted with Care</span></p>
    </div>
</footer>

<!-- Site-wide floating chat widget (only rendered for logged-in users).
     The page that includes this footer closes </body></html> itself. -->
<link rel="stylesheet" href="<?php echo asset('assets/css/chat.css'); ?>">
<?php include __DIR__ . '/chat-widget.php'; ?>

<!-- "Ask Mendly" help panel, for everyone (guests included). Its button is
     in the header (includes/nav.php). -->
<?php include __DIR__ . '/assistant-widget.php'; ?>
