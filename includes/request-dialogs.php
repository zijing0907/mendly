<?php
// The dialogs of My requests (pages/my-requests.php): in the middle of a wide window, and a
// sheet at the bottom of a phone. my-requests.js fills in the words and sends what is chosen.
?>
<!-- 1. Review quote. The card has what comes into it. -->
<dialog class="sheet" id="quoteDialog" aria-labelledby="quoteTitle">
    <div class="sheet-head">
        <h2 id="quoteTitle">Review quote</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <div class="sheet-item"></div>
        <div id="quoteParts"></div>
    </div>
</dialog>

<!-- 2. Before a quote is declined -->
<dialog class="ask-dialog" id="declineDialog" aria-labelledby="declineTitle" aria-describedby="declineText">
    <form class="soft-fields" id="declineForm" method="dialog">
        <h2 id="declineTitle">Decline this quote?</h2>
        <p id="declineText"><span data-first-name></span> can send you a new one. Your request stays open.</p>
        <div class="form-field">
            <label class="field-label" for="declineReason">What should be different? <span class="field-optional">(optional)</span></label>
            <textarea class="field" id="declineReason" name="reason" rows="2" maxlength="<?php echo QUOTATION_LENGTHS['decline_reason']; ?>"></textarea>
        </div>
        <p class="message message-error" role="alert" hidden></p>
        <div class="ask-buttons">
            <button type="button" class="btn btn-quiet" data-close autofocus>Keep quote</button>
            <button type="submit" class="btn btn-main">Decline quote</button>
        </div>
    </form>
</dialog>

<!-- 3. Arrange collection -->
<dialog class="sheet" id="collectionDialog" aria-labelledby="collectionTitle">
    <div class="sheet-head">
        <h2 id="collectionTitle">Arrange collection</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <form class="sheet-body soft-fields" id="collectionForm" action="api/arrange-collection.php" method="post" novalidate>
        <div class="sheet-item"></div>

        <fieldset class="form-field collection-method">
            <legend class="sheet-title">How would you like to get it back?</legend>
            <div class="choice-cards">
                <?php foreach (COLLECTION_METHODS as $method => [$name, $picture]): ?>
                    <label>
                        <?php echo icon($picture); ?>
                        <span><?php echo $name; ?></span>
                        <input type="radio" name="method" value="<?php echo $method; ?>"<?php echo $method === 'pick_up' ? ' checked' : ''; ?>>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <!-- The same date field as on Request a repair (assets/js/date-picker.js) -->
        <div class="form-field">
            <label for="preferred_date" class="field-label" id="dateLabel"><span id="dateWords">Preferred pickup date</span> <span class="field-optional">(optional)</span></label>
            <div class="date-field">
                <input type="date" class="field" id="preferred_date" name="preferred_date" min="<?php echo malaysianTime()->format('Y-m-d'); ?>" max="9999-12-31" aria-describedby="preferred_date_error">
                <button type="button" class="field" id="openCalendar" aria-haspopup="dialog" aria-expanded="false" aria-labelledby="dateLabel dateInWords" aria-describedby="preferred_date_error" hidden><span id="dateInWords">Select a date</span> <?php echo icon('calendar'); ?></button>
            </div>
            <p class="field-error" id="preferred_date_error" aria-live="polite"></p>
        </div>

        <div class="form-field">
            <label for="collectionMessage" class="field-label">Message to <span data-first-name></span></label>
            <textarea class="field" id="collectionMessage" name="message" rows="4" maxlength="<?php echo COLLECTION_LENGTH; ?>" required aria-describedby="message_error"></textarea>
            <p class="field-error" id="message_error" aria-live="polite"></p>
        </div>

        <ul class="collection-notes" role="list">
            <li><?php echo icon('message'); ?> <span id="chatNote"></span></li>
            <li><?php echo icon('info'); ?> <span id="paymentNote"></span></li>
        </ul>

        <p class="message message-error" role="alert" hidden></p>
        <div class="sheet-actions">
            <button type="submit" class="btn btn-main"><span>Send to <span data-first-name></span></span> <?php echo icon('arrow-right'); ?></button>
        </div>
    </form>
</dialog>

<!-- 4. Before a request is cancelled -->
<dialog class="ask-dialog" id="cancelDialog" aria-labelledby="cancelTitle" aria-describedby="cancelText">
    <form id="cancelForm" method="dialog">
        <h2 id="cancelTitle">Cancel this request?</h2>
        <p id="cancelText"></p>
        <p class="message message-error" role="alert" hidden></p>
        <div class="ask-buttons">
            <button type="button" class="btn btn-quiet" data-close autofocus>Keep request</button>
            <button type="submit" class="btn btn-main">Cancel request</button>
        </div>
    </form>
</dialog>
