<?php
// A question to an admin who decides something, in the middle of a wide window and at the bottom
// of a phone. What it says, and what its two buttons are called, comes from the script (choose()
// in assets/js/workbench.js). The styles are in assets/css/request-dialogs.css.
?>
<dialog class="sheet work-sheet" id="askSheet" aria-labelledby="askTitle" aria-describedby="askText">
    <div class="sheet-head">
        <h2 id="askTitle"></h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <p id="askText"></p>
        <div class="sheet-actions">
            <button type="button" class="btn btn-main" value="yes"></button>
            <button type="button" class="btn btn-quiet" value="no"></button>
        </div>
    </div>
</dialog>
