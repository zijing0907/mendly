<?php
// Floating chat widget — included as a partial from footer.php on every
// page, so it appears site-wide rather than needing its own URL.
?>
<?php if (currentRole() !== 'guest'): ?>
  <button type="button" id="launcher" aria-label="Open chat"><?php echo icon('message'); ?></button>

  <!-- data-role: chat.js needs it to tell "me" bubbles from "them" bubbles -->
  <div id="popup" role="region" aria-label="Chat" data-role="<?php echo e(currentRole()); ?>">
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
        <!-- Which repair the next message is about, if the two have any together -->
        <div class="about-request" id="aboutRequest" hidden>
          <label for="aboutSelect">About</label>
          <img src="data:," alt="" width="32" height="32" hidden>
          <select id="aboutSelect"></select>
        </div>
        <div class="staged-attachments" id="stagedAttachments"></div>
        <p class="send-error" id="sendError" role="alert" hidden><span></span> <button type="button" class="read-more-btn">Try again</button></p>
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

  <script src="<?php echo asset('assets/js/chat.js'); ?>"></script>
<?php endif; ?>