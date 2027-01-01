<?php
// Some reviews of an expert or a service. Part of pages/expert-review.php, from reviewPart().
$canAct = true;
foreach ($reviews as $review) {
    include __DIR__ . '/public-review.php';
}
