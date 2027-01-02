<?php
// The form for a quote, for experts: on Requests in the middle of the window, and in Messages
// beside the conversation, in the place of the list. On a phone it is a sheet on both.
// assets/js/quote-editor.js fills it in, keeps what is typed as a draft, and sends it. After
// request-dialogs.php.
const QUOTE_TIMES = ['1–2 days', '2–3 days', '3–5 days', '1 week', '1–2 weeks', '2–3 weeks', '3–4 weeks', '1–2 months'];
?>
<dialog class="sheet quote-editor" id="quoteEditor" aria-labelledby="editorTitle">
    <div class="sheet-head">
        <h2 id="editorTitle" tabindex="-1">Write quote</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <!-- It hasn't arrived, or something has changed in the meantime -->
        <div class="editor-trouble" id="editorTrouble" role="alert"></div>
        <div class="sheet-item"></div>
        <div class="editor-state" id="editorState" role="status"></div>

        <form class="soft-fields" id="quoteForm" method="post" action="api/send-quotation.php" novalidate data-rows="<?php echo QUOTATION_ITEMS; ?>" data-letters="<?php echo QUOTATION_LENGTHS['description']; ?>">
            <!-- The version that this page knows: the server refuses the form if there is a newer one -->
            <input type="hidden" name="request_id">
            <input type="hidden" name="based_on">

            <fieldset>
                <legend class="field-label">What you’ll do</legend>
                <ul class="quote-rows" id="quoteRows" role="list"></ul>
                <button type="button" class="add-row" id="addRow"><?php echo icon('plus'); ?> Add another</button>
            </fieldset>

            <p class="quote-total"><span>Total</span> <strong id="quoteSum" aria-live="polite"></strong></p>

            <div class="form-field">
                <label class="field-label" for="repairTime">How long it will take</label>
                <span class="select-wrap">
                    <select class="field" id="repairTime" aria-describedby="repairTimeError repairTimeNote" data-pick>
                        <option value="">Choose a time</option>
                        <?php foreach (QUOTE_TIMES as $time): ?>
                            <option><?php echo $time; ?></option>
                        <?php endforeach; ?>
                        <option value="own">Something else</option>
                    </select>
                </span>
                <input class="field" type="text" id="ownTime" maxlength="<?php echo QUOTATION_LENGTHS['estimated_duration']; ?>" placeholder="For example 10 days" aria-label="How long it will take, in your words" aria-describedby="repairTimeError repairTimeNote" autocomplete="off" enterkeyhint="next" hidden>
                <p class="field-error" id="repairTimeError" aria-live="polite"></p>
                <p class="time-note" id="repairTimeNote"></p>
            </div>

            <div class="form-field">
                <label class="field-label" for="quoteNote">Note to <span data-first-name></span> <span class="field-optional">(optional)</span></label>
                <textarea class="field" id="quoteNote" name="note" rows="2" maxlength="<?php echo QUOTATION_LENGTHS['note']; ?>"></textarea>
            </div>

            <p class="draft-state" id="draftState" role="status"></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main">Send quote</button>
            </div>
            <p class="editor-no">Can’t take this one? <button type="button" class="details-link" id="editorNo"><span>Decline request</span></button></p>
        </form>
    </div>
</dialog>

<!-- Before it is closed with something in it that the customer hasn't got -->
<dialog class="sheet work-sheet" id="keepDialog" aria-labelledby="keepTitle" aria-describedby="keepText">
    <div class="sheet-head">
        <h2 id="keepTitle">Keep this quote?</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <form class="sheet-body" id="keepForm" method="dialog">
        <p id="keepText">You haven’t sent it to <span data-first-name></span> yet.</p>
        <p class="message message-error" role="alert" hidden></p>
        <div class="sheet-actions">
            <button type="submit" class="btn btn-main">Keep as draft</button>
            <button type="button" class="btn btn-quiet" id="deleteDraft">Delete quote</button>
        </div>
    </form>
</dialog>
