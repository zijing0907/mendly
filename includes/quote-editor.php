<?php
// The form for a quote (pages/messages.php, for experts). In a wide window it stands beside
// the conversation, in the place of the list. On a phone it is a sheet over the conversation.
// assets/js/quote-editor.js fills it in, keeps what is typed as a draft, and sends it.
const QUOTE_TIMES = ['1–2 days', '3–5 days', '1 week', '1–2 weeks', '2–3 weeks', '3–4 weeks', '1–2 months'];
?>
<dialog class="sheet slim-sheet quote-editor" id="quoteEditor" aria-labelledby="editorTitle">
    <div class="sheet-head">
        <h2 id="editorTitle" tabindex="-1">Create quote</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <div class="sheet-item"></div>
        <div class="editor-state" id="editorState" role="status"></div>

        <form class="soft-fields" id="quoteForm" method="post" action="api/send-quotation.php" novalidate data-rows="<?php echo QUOTATION_ITEMS; ?>" data-letters="<?php echo QUOTATION_LENGTHS['description']; ?>">
            <!-- The version that this page knows: the server refuses the form if there is a newer one -->
            <input type="hidden" name="request_id">
            <input type="hidden" name="based_on">

            <fieldset>
                <legend class="sheet-title">Repair breakdown</legend>
                <ul class="quote-rows" id="quoteRows" role="list"></ul>
                <button type="button" class="add-row" id="addRow"><?php echo icon('circle-plus'); ?> Add item</button>
            </fieldset>

            <p class="quote-total"><span>Total quote</span> <strong id="quoteSum"></strong></p>

            <div class="form-field">
                <label class="field-label" for="repairTime">Estimated repair time</label>
                <span class="select-wrap">
                    <select class="field" id="repairTime" aria-describedby="repairTimeError">
                        <option value="">Choose a time</option>
                        <?php foreach (QUOTE_TIMES as $time): ?>
                            <option><?php echo $time; ?></option>
                        <?php endforeach; ?>
                        <option value="own">Something else</option>
                    </select>
                </span>
                <input class="field" type="text" id="ownTime" maxlength="<?php echo QUOTATION_LENGTHS['estimated_duration']; ?>" placeholder="For example 10 days" aria-label="Estimated repair time in your words" aria-describedby="repairTimeError" autocomplete="off" enterkeyhint="next" hidden>
                <p class="field-error" id="repairTimeError" aria-live="polite"></p>
            </div>

            <div class="form-field">
                <label class="field-label" for="quoteNote">Note to <span data-first-name></span> <span class="field-optional">(optional)</span></label>
                <textarea class="field" id="quoteNote" name="note" rows="2" maxlength="<?php echo QUOTATION_LENGTHS['note']; ?>"></textarea>
            </div>

            <p class="draft-state" id="draftState"></p>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main"><?php echo icon('plane'); ?> Send quote</button>
            </div>
            <p class="quote-note" id="quoteHint"></p>
            <button type="button" class="text-button" data-close>Close</button>
        </form>
    </div>
</dialog>
