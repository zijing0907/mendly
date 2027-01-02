<?php
// The question before somebody logs out. Both headers have it, so every "Log out" of a page opens it
// (assets/js/header.js). The styles are in assets/css/base.css.
?>
<dialog class="logout-dialog" id="logoutDialog" aria-labelledby="logoutTitle" aria-describedby="logoutText">
    <div>
        <button type="button" class="logout-close" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        <img src="assets/images/recovery/teddy-key.webp" alt="" width="980" height="408" loading="lazy">
        <h2 id="logoutTitle">Are you sure you want to log out?</h2>
        <p id="logoutText">You can log back in at any time.</p>
        <div class="logout-buttons">
            <button type="button" class="btn btn-quiet" data-close autofocus>Cancel</button>
            <a href="actions/logout.php" class="btn btn-main">Log out</a>
        </div>
    </div>
</dialog>
