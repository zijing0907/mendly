<?php
// The question before something that was typed gets lost (assets/js/leave-guard.js). The page sets
// $leaveWords, what happens then.
?>
<dialog class="sheet work-sheet" id="leaveSheet" aria-labelledby="leaveTitle" aria-describedby="leaveText">
    <div class="sheet-head">
        <h2 id="leaveTitle">Leave without saving?</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <p id="leaveText"><?php echo $leaveWords; ?></p>
        <div class="sheet-actions">
            <button type="button" class="btn btn-main" data-close>Keep editing</button>
            <button type="button" class="btn btn-quiet" id="leaveNow">Leave without saving</button>
        </div>
    </div>
</dialog>
