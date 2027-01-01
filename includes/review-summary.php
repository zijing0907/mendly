<?php
// The rating of an expert or a service: all public reviews, whatever the filters say. Part of
// pages/expert-review.php, from reviewPart().
?>
<div class="rating-score">
    <strong><?php echo number_format($rating['average'], 1); ?></strong>
    <div><?php echo starRating($rating['average']); ?><p><?php echo reviewCount($rating['count']); ?></p></div>
</div>
<?php
if ($rating['count'] >= MANY_REVIEWS) {
    // The same stars once more: all of them again
    $ratingChosen = $choices['stars'];
    $ratingUrl    = fn(int $stars): string => reviewsUrl($scope, $choices, ['stars' => $stars === $choices['stars'] ? 0 : $stars]);
    include __DIR__ . '/rating-bars.php';
}
