<?php
// "Ask Mendly" help panel, included on every page by footer.php. The button
// that opens it is in the header (includes/nav.php), so it never sits on top
// of the page. Behaviour is in assets/js/assistant.js, answers come from
// api/assistant.php.
?>
<link rel="stylesheet" href="<?php echo asset('assets/css/assistant.css'); ?>">

<section id="assistantPanel" class="assistant-panel" aria-label="Mendly help assistant" hidden>
    <header class="assistant-header">
        <div>
            <strong>Mendly Helper</strong>
            <small>Finds the right repair service for you</small>
        </div>
        <button type="button" class="assistant-close" id="assistantClose" aria-label="Close helper"><?php echo icon('close'); ?></button>
    </header>

    <div class="assistant-messages" id="assistantMessages" role="group" aria-label="Messages" aria-live="polite" tabindex="0">
        <div class="assistant-msg assistant-msg-bot">Hi! Tell me what needs fixing and I’ll point you to the right repair expert. I can also explain how requests, prices and pickup work.</div>
    </div>

    <div class="assistant-suggestions" id="assistantSuggestions">
        <button type="button">My bag strap broke</button>
        <button type="button">Can you fix an old teddy bear?</button>
        <button type="button">How do I request a repair?</button>
    </div>

    <form class="assistant-form" id="assistantForm">
        <label for="assistantInput" class="visually-hidden">Your question</label>
        <input id="assistantInput" type="text" maxlength="500" autocomplete="off" placeholder="Ask about a repair...">
        <button type="submit" aria-label="Send"><?php echo icon('send'); ?></button>
    </form>
    <p class="assistant-note">Answers can be wrong, so please check the service page before you book.</p>
</section>

<script src="<?php echo asset('assets/js/assistant.js'); ?>"></script>
