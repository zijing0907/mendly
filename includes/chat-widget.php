<?php
// Floating chat widget — included as a partial from footer.php on every
// page, so it appears site-wide rather than needing its own URL.
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

// The widget needs to know whether the logged-in person is a customer or
// an expert, so chat.js can tell "me" bubbles from "them" bubbles.
$currentRole   = isset($_SESSION['user_id']) ? ($_SESSION['role'] ?? null) : null;
$currentUserId = $_SESSION['user_id'] ?? null;
?>
<?php if ($currentRole): ?>
  <button type="button" id="launcher" aria-label="Open chat"><?php echo icon('message'); ?></button>

  <div id="popup" role="region" aria-label="Chat">
    <div class="header">
      <strong>Chat</strong>
      <button type="button" id="minimize" aria-label="Minimise chat"><?php echo icon('chevron-down'); ?></button>
    </div>
    <div class="body">
      <div class="list">
        <input id="search" placeholder="Search name" aria-label="Search name">
        <div class="list-items" id="listItems"></div>
      </div>
      <div class="conversation">
        <div class="conv-header" id="convHeader"></div>
        <div class="messages" id="convMessages" role="group" aria-label="Messages" tabindex="0"></div>
        <div class="staged-attachments" id="stagedAttachments"></div>
        <div class="composer">
          <button id="attachBtn" class="icon-btn attach-btn" aria-label="Attach media" type="button">+</button>
          <input type="file" id="attachInput" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4" multiple hidden>
          <textarea id="composerInput" rows="1" placeholder="Type message here" aria-label="Type message here"></textarea>
          <button id="sendBtn" class="icon-btn send-btn" aria-label="Send" type="button">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">
              <path d="M2 21l21-9L2 3v7l15 2-15 2z" />
            </svg>
          </button>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Tells chat.js which side of each message ("customer"/"expert") is "me".
    const CURRENT_ROLE = <?php echo json_encode($currentRole); ?>;
    const CURRENT_USER_ID = <?php echo json_encode($currentUserId); ?>;
  </script>
  <script src="<?php echo asset('assets/js/chat.js'); ?>"></script>
<?php endif; ?>