<?php
// The dialogs of a repair, on Messages, My requests and Requests: a quote, how the item gets
// back to its owner, and for experts the next step, or their no. They are in the middle of a
// wide window, and a sheet at the bottom of a phone. assets/js/request-dialogs.js fills them in
// and sends what is chosen. The page sets $role, and has the calendar (calendar.php) too. In
// Messages ($isInChat) a photo of the finished repair can go with the news that it is ready.
$isExpert = $role === 'expert';

// Who delivers parcels in Malaysia. An expert can also name another one.
const COURIERS = ['Pos Laju', 'J&T Express', 'Ninja Van', 'DHL eCommerce', 'SPX Express', 'City-Link Express', 'GDEX', 'Flash Express'];
?>
<!-- 1. A quote: to review it, or to look it up -->
<dialog class="sheet slim-sheet" id="quoteDialog" aria-labelledby="quoteTitle">
    <div class="sheet-head">
        <h2 id="quoteTitle">Review quote</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <div class="sheet-item"></div>
        <div id="quoteParts"></div>
    </div>
</dialog>

<?php if (!$isExpert): ?>
    <!-- Before a quote is declined -->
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
<?php endif; ?>

<!-- 2. Arrange collection: how it would suit one of the two, with a message to the other one -->
<dialog class="sheet" id="collectionDialog" aria-labelledby="collectionTitle">
    <div class="sheet-head">
        <h2 id="collectionTitle">Arrange collection</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <form class="sheet-body soft-fields" id="collectionForm" action="api/arrange-collection.php" method="post" novalidate>
        <div class="sheet-item"></div>

        <fieldset class="form-field collection-method">
            <legend class="sheet-title"><?php echo $isExpert ? 'How should <span data-first-name></span> get it back?' : 'How would you like to get it back?'; ?></legend>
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

<!-- 3. What they have arranged -->
<dialog class="sheet slim-sheet" id="planDialog" aria-labelledby="planTitle">
    <div class="sheet-head">
        <h2 id="planTitle">Arrangement</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <div class="sheet-item"></div>
        <div id="planParts"></div>
    </div>
</dialog>

<?php if ($isExpert): ?>
    <!-- 4. The courier has it, or its details were wrong -->
    <dialog class="sheet work-sheet" id="courierDialog" aria-labelledby="courierTitle">
        <div class="sheet-head">
            <h2 id="courierTitle"></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <form class="sheet-body soft-fields" id="courierForm" method="dialog" novalidate>
            <div class="form-field">
                <label class="field-label" for="courierList">Courier</label>
                <span class="select-wrap">
                    <select class="field" id="courierList" aria-describedby="courier_name_error" data-pick>
                        <option value="">Choose a courier</option>
                        <?php foreach (COURIERS as $courier): ?>
                            <option><?php echo e($courier); ?></option>
                        <?php endforeach; ?>
                        <option value="own">Another courier</option>
                    </select>
                </span>
                <input class="field" type="text" id="courier_name" maxlength="<?php echo COURIER_LENGTH; ?>" placeholder="Name of the courier" aria-label="Name of the courier" aria-describedby="courier_name_error" autocomplete="off" enterkeyhint="next" hidden>
                <p class="field-error" id="courier_name_error" aria-live="polite"></p>
            </div>
            <div class="form-field">
                <label class="field-label" for="tracking_number">Tracking number</label>
                <input class="field" type="text" id="tracking_number" maxlength="<?php echo COURIER_LENGTH; ?>" placeholder="From your receipt" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="tracking_number_note tracking_number_error">
                <p class="field-note" id="tracking_number_note"><span data-first-name></span> will get this too.</p>
                <p class="field-error" id="tracking_number_error" aria-live="polite"></p>
            </div>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main"></button>
            </div>
        </form>
    </dialog>

    <!-- 5. The next step of the repair -->
    <dialog class="sheet work-sheet" id="stepDialog" aria-labelledby="stepTitle" aria-describedby="stepText">
        <div class="sheet-head">
            <h2 id="stepTitle"></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <form class="sheet-body soft-fields" id="stepForm" method="dialog">
            <p id="stepText"></p>
            <?php if ($isInChat ?? false): ?>
                <div class="form-field step-photo" data-result>
                    <div class="composer-photo" id="stepPreview" hidden></div>
                    <input type="file" class="visually-hidden" id="stepPhoto" accept="<?php echo implode(',', array_keys(CHAT_FILES)); ?>" data-max="<?php echo CHAT_FILE_MB; ?>" aria-describedby="step_photo_error">
                    <label class="btn btn-quiet" for="stepPhoto"><?php echo icon('image'); ?> Show the result <span class="field-optional">(optional)</span></label>
                    <p class="field-error" id="step_photo_error" aria-live="polite"></p>
                </div>
                <div class="form-field" data-result>
                    <label class="field-label" for="stepWords">Message to <span data-first-name></span> <span class="field-optional">(optional)</span></label>
                    <textarea class="field" id="stepWords" name="text" rows="2" maxlength="<?php echo MESSAGE_LENGTH; ?>"></textarea>
                </div>
            <?php endif; ?>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main"></button>
                <button type="button" class="btn btn-quiet" id="stepLater" data-close>Not yet</button>
                <a class="btn btn-quiet" id="stepTalk" href="pages/messages.php"><span>Not yet, message <span data-first-name></span></span></a>
            </div>
        </form>
    </dialog>

    <!-- 6. Their no, with a reason for the customer -->
    <dialog class="sheet work-sheet" id="refuseDialog" aria-labelledby="refuseTitle" aria-describedby="refuseText">
        <div class="sheet-head">
            <h2 id="refuseTitle"></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <form class="sheet-body soft-fields" id="refuseForm" method="dialog" novalidate>
            <p id="refuseText"></p>
            <div class="form-field">
                <label class="field-label" for="refuseReason">Reason <span class="field-optional">(<span data-first-name></span> will see this)</span></label>
                <textarea class="field" id="refuseReason" rows="2" maxlength="<?php echo REASON_LENGTH; ?>" required aria-describedby="reason_error"></textarea>
                <p class="field-error" id="reason_error" aria-live="polite"></p>
            </div>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main"></button>
                <button type="button" class="btn btn-quiet" id="refuseBack" data-close></button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
