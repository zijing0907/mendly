<?php
// In the two dialogs that report a review (pages/expert-review.php and pages/my-reviews.php): is it
// about the whole review, or only about one photo? The script adds the photos that the review has
// (assets/js/report-photos.js). Without any there is nothing to choose.
?>
<div class="report-about" role="radiogroup" aria-labelledby="reportAbout" hidden>
    <p id="reportAbout">What is it about?</p>
    <div>
        <label><input type="radio" name="photo" value="" checked> <span>The whole review</span></label>
    </div>
</div>
