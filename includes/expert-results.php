<?php
// The experts on Find experts, or what to do when nobody was found. The page shows it at first,
// and api/experts.php sends it again when something changes. It needs $results, see
// expertResults() in experts.php.
['choices' => $choices, 'experts' => $experts, 'others' => $others] = $results;
?>
<?php if ($experts): ?>
    <ul class="experts" role="list">
        <?php foreach ($experts as $number => $expert): ?>
            <?php
            ['expert_id' => $id, 'full_name' => $name] = $expert;
            $years = yearsOfWork($expert);
            $place = $expert['city'] ?: $expert['state'];   // beside the name on a wide screen, beside the years on a phone
            ?>
            <li class="expert" data-expert="<?php echo $id; ?>" data-name="<?php echo e($name); ?>">
                <h2><a href="pages/browse-services.php?expert=<?php echo $id; ?>"><?php echo e($expert['service']); ?><span class="visually-hidden"> by <?php echo e($name); ?></span></a></h2>
                <img class="expert-photo" src="<?php echo e($expert['photo']); ?>" alt="" width="720" height="480"<?php echo $number < 3 ? '' : ' loading="lazy"'; ?>>
                <p class="expert-who"><?php echo e($name); ?><?php if ($place): ?><span class="on-wide">, <?php echo e($place); ?></span><?php endif; ?><?php if ($expert['verified']): ?> <span class="expert-verified"><?php echo icon('verified'); ?><span class="visually-hidden">Verified expert</span></span><?php endif; ?></p>
                <p class="expert-years"><?php if ($place): ?><span class="on-phone"><?php echo e($place); ?><?php echo $years ? ', ' : ''; ?></span><?php endif; ?><?php if ($years): ?><?php echo e($years); ?><span class="on-wide"> of experience</span><?php endif; ?></p>
                <?php if ($expert['reviews']): ?>
                    <p class="expert-rating"><a href="pages/expert-review.php?expert_id=<?php echo $id; ?>"><?php echo icon('star', 'icon-fill'); ?> <span class="visually-hidden">Rated </span><strong><?php echo number_format((float) $expert['stars'], 1); ?></strong><span class="visually-hidden"> out of 5</span> <span>(<?php echo number_format($expert['reviews']); ?><span class="visually-hidden"><?php echo $expert['reviews'] === 1 ? ' review' : ' reviews'; ?></span>)</span></a></p>
                <?php else: ?>
                    <p class="expert-rating">No reviews yet</p>
                <?php endif; ?>
                <?php if (currentRole() !== 'expert'): // only customers can save somebody, and a visitor can log in ?>
                    <button type="submit" form="saveForm" name="<?php echo $expert['saved'] ? 'unsave' : 'save'; ?>" value="<?php echo $id; ?>" class="expert-heart" aria-pressed="<?php echo $expert['saved'] ? 'true' : 'false'; ?>" aria-label="Save <?php echo e($name); ?>"><?php echo icon('heart'); ?></button>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php else: ?>
    <?php [$title, $text] = nobodyFound($choices, $others); ?>
    <div class="experts-note">
        <h2 tabindex="-1"><?php echo e($title); ?></h2>
        <p><?php echo e($text); ?></p>
        <button type="button" class="btn btn-main" data-open-assistant aria-controls="assistantPanel" aria-expanded="false">Ask Mendly</button>
        <?php if ($others): ?>
            <a class="btn btn-quiet" href="<?php echo e(expertsUrl($choices, ['search' => '', 'category' => ''])); ?>">See all experts</a>
        <?php endif; ?>
    </div>
<?php endif; ?>
