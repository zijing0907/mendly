<?php
// A conversation: who it is with, what it is about, its messages, and the field to write in.
// Messages (pages/messages.php) and Service Details (pages/service-details.php) have one, and
// assets/js/conversation.js fills it in. The page sets $leaveWords, what the arrow at its top
// says, and may set $leaveName, the word beside that arrow while a quote is written, and
// $headLinks, what stands at the other end of that line.
?>
<section class="conversation" id="conversation" aria-labelledby="personName" hidden>
    <header class="conversation-head">
        <button type="button" class="conversation-back" data-leave aria-label="<?php echo $leaveWords; ?>"><?php echo icon('arrow-left'); ?><span><?php echo $leaveName ?? ''; ?></span></button>
        <div class="conversation-face" data-face></div>
        <div class="conversation-person">
            <h2 id="personName" tabindex="-1"></h2>
            <p class="verified" data-verified hidden><?php echo icon('badge-check'); ?> Verified expert</p>
        </div>
        <?php echo $headLinks ?? ''; ?>
    </header>

    <!-- What it is about: a request, or a service -->
    <div data-about></div>

    <div class="conversation-middle">
        <div class="conversation-log" role="log" aria-label="Messages" tabindex="0" data-log></div>
        <button type="button" class="to-latest" data-latest hidden><span></span> <?php echo icon('arrow-down'); ?></button>
    </div>

    <!-- What an expert can do next -->
    <div class="conversation-next" data-next></div>

    <p class="connection-note" role="status" data-connection></p>
    <p class="conversation-over" data-over hidden>This <?php echo currentRole() === 'expert' ? 'customer' : 'expert'; ?> isn’t on Mendly any more. Your messages stay here.</p>
    <form class="composer" data-composer>
        <div class="composer-photo" data-staged hidden></div>
        <input type="file" accept="<?php echo implode(',', array_keys(CHAT_FILES)); ?>" data-max="<?php echo CHAT_FILE_MB; ?>" hidden data-file>
        <button type="button" class="composer-attach" data-attach aria-label="Add a photo or video"><?php echo icon('image'); ?></button>
        <textarea rows="1" maxlength="<?php echo MESSAGE_LENGTH; ?>" aria-label="Your message" aria-describedby="messageProblem" autocomplete="off" enterkeyhint="send"></textarea>
        <button type="submit" class="composer-send" aria-label="Send"><?php echo icon('plane'); ?></button>
        <p class="field-error" id="messageProblem" role="alert" data-problem></p>
    </form>
</section>

<?php echo iconTemplate(['message', 'chevron-right', 'arrow-right', 'check', 'check-check', 'alert-circle', 'refresh-cw', 'pencil', 'close', 'chevron-left']); ?>
