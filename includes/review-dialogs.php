<?php
// The review of a repair, on My requests: to write or change it, to read it, and the two
// questions before something gets lost. In the middle of a wide window, and a sheet at the
// bottom of a phone, like the dialogs of a repair (request-dialogs.php).
// assets/js/review-dialogs.js fills them in and sends the form. After includes/reviews.php.
$photoMB = uploadLimitMB(REVIEW_PHOTO_MB);
?>
<!-- 1. To write a review, or to change it -->
<dialog class="sheet slim-sheet review-sheet" id="reviewDialog" aria-labelledby="reviewTitle">
    <div class="sheet-head">
        <h2 id="reviewTitle">Write a review</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <form class="sheet-body soft-fields" id="reviewForm" action="api/submit-review.php" method="post" enctype="multipart/form-data" novalidate>
        <div class="sheet-item"></div>

        <!-- The stars are radio buttons, so the arrow keys choose one too -->
        <fieldset class="rating-field" id="ratingField" role="radiogroup" aria-labelledby="ratingTitle" aria-describedby="rating_error" aria-required="true">
            <legend class="sheet-title" id="ratingTitle">Overall rating</legend>
            <div class="rating-line">
                <div class="rating-stars" id="ratingStars">
                    <?php foreach (RATING_WORDS as $stars => $word): ?>
                        <label>
                            <input type="radio" name="rating" value="<?php echo $stars; ?>" data-word="<?php echo $word; ?>">
                            <?php echo icon('star'); ?>
                            <span class="visually-hidden"><?php echo $stars === 1 ? '1 star' : "$stars stars"; ?>, <?php echo $word; ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p id="ratingWord" aria-hidden="true">Tap to rate</p>
            </div>
            <p class="field-error" id="rating_error" aria-live="polite"></p>
        </fieldset>

        <!-- Asked once there is a rating, in words that fit it -->
        <fieldset class="tag-field" id="tagField" hidden>
            <legend><span class="sheet-title" id="tagQuestion"></span> <span class="field-optional">(optional)</span></legend>
            <div class="tag-pills" id="tagPills">
                <?php foreach (REVIEW_TAGS as $tag): ?>
                    <label><input type="checkbox" name="tags[]" value="<?php echo $tag; ?>"><?php echo icon('check'); ?><span><?php echo $tag; ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="form-field">
            <label class="sheet-title" for="reviewText">Your review</label>
            <textarea class="field" data-counted id="reviewText" name="comment" rows="3" maxlength="<?php echo REVIEW_LENGTH; ?>" placeholder="How did the repair turn out?" required aria-describedby="reviewLeft comment_error"></textarea>
            <p class="field-note" id="reviewLeft" hidden></p>
            <p class="field-error" id="comment_error" aria-live="polite"></p>
        </div>

        <!-- The real file field covers "Add photo" (assets/js/photo-picker.js) -->
        <div class="form-field photo-picker">
            <label for="reviewPhotos"><span class="sheet-title">Photos</span> <span class="field-optional">(optional)</span></label>
            <p class="photo-count"><span class="visually-hidden">Photos added: </span><span data-chosen>0</span> of <?php echo MAX_REVIEW_PHOTOS; ?></p>
            <ul class="photo-tiles" role="list">
                <li class="photo-add">
                    <input type="file" id="reviewPhotos" name="media[]" multiple accept="image/jpeg,image/png" data-max-photos="<?php echo MAX_REVIEW_PHOTOS; ?>" data-max-mb="<?php echo $photoMB; ?>" data-max-total="<?php echo iniBytes(ini_get('post_max_size')); ?>" aria-describedby="reviewPhotoTypes media_error">
                    <?php echo icon('image-plus'); ?>
                    <strong>Add photo</strong>
                </li>
            </ul>
            <p class="photo-types" id="reviewPhotoTypes"><?php echo implode(' or ', REVIEW_PHOTO_TYPES); ?>, up to <?php echo $photoMB; ?> MB each</p>
            <p class="field-error" id="media_error" aria-live="polite"></p>
        </div>

        <!-- Nobody sees a photo of the request unless the customer says so here -->
        <div class="before-field" id="beforeField" hidden>
            <label><input type="checkbox" id="showBefore"> <span>Show my request photo as “Before”</span></label>
            <fieldset id="beforePhotos" hidden><legend class="visually-hidden">Which photo?</legend></fieldset>
        </div>

        <p class="review-where" id="reviewWhere"><span></span> <span data-first-name></span>’s profile.</p>
        <p class="review-where" hidden>Mendly has hidden this review. Only you can see it.</p>
        <p class="message message-error" role="alert" hidden></p>
        <div class="sheet-actions">
            <button type="submit" class="btn btn-main" id="sendReview">Submit review</button>
        </div>
        <button type="button" class="text-button" id="deleteReview" hidden>Delete review</button>
    </form>
</dialog>

<!-- 2. To read it. What it says comes from the card of the request. -->
<dialog class="sheet slim-sheet review-sheet" id="ownReviewDialog" aria-labelledby="ownReviewTitle">
    <div class="sheet-head">
        <h2 id="ownReviewTitle">Your review</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body">
        <div class="sheet-item"></div>
        <div id="ownReview"></div>
        <div class="review-foot">
            <p class="review-where">Shown on <span data-first-name></span>’s profile.</p>
            <p class="review-where" hidden>Mendly has hidden this review. Only you can see it.</p>
            <button type="button" class="btn btn-quiet" id="editReview"><?php echo icon('pencil'); ?> Edit review</button>
        </div>
    </div>
</dialog>

<!-- 3. Before the form is closed with something in it -->
<dialog class="ask-dialog" id="discardDialog" aria-labelledby="discardTitle" aria-describedby="discardText">
    <div>
        <h2 id="discardTitle">Discard your review?</h2>
        <p id="discardText">Your rating, text and photos won’t be saved.</p>
        <div class="ask-buttons">
            <button type="button" class="btn btn-main" data-close autofocus>Keep writing</button>
            <button type="button" class="btn btn-quiet" id="discardReview">Discard</button>
        </div>
    </div>
</dialog>

<!-- 4. Before a review is deleted -->
<dialog class="ask-dialog" id="deleteReviewDialog" aria-labelledby="deleteReviewTitle" aria-describedby="deleteReviewText">
    <form id="deleteReviewForm" action="api/delete-review.php" method="post">
        <h2 id="deleteReviewTitle">Delete your review?</h2>
        <p id="deleteReviewText">Your rating, your review and its photos will be removed. The photos of your repair request stay.</p>
        <p class="message message-error" role="alert" hidden></p>
        <div class="ask-buttons">
            <button type="button" class="btn btn-quiet" data-close autofocus>Keep review</button>
            <button type="submit" class="btn btn-danger">Delete review</button>
        </div>
    </form>
</dialog>
