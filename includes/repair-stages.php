<?php
// The six stages of a repair, and how far it is: on My requests (request-card.php) and on
// Requests (expert-request-row.php). Both set the $number of the request, its $state and
// $stage, and $price, which is null if no quote is on record.
?>
<h3 id="progress-<?php echo $number; ?>">Repair progress</h3>
<ol class="stages" role="list" aria-labelledby="progress-<?php echo $number; ?>">
    <?php foreach (REQUEST_STAGES as $i => $name): ?>
        <?php
        // A repair from before there were quotations may have none on record
        [$class, $spoken] = match (true) {
            $i === 1 && $stage > 1 && $price === null  => ['is-unknown', ', not on record'],
            $i < $stage || $state === 'completed'      => ['is-done', ', done'],
            $i === $stage                              => ['is-now', ''],
            default                                    => ['', ''],
        };
        ?>
        <li class="<?php echo $class; ?>"<?php echo $i === $stage ? ' aria-current="step"' : ''; ?>><?php echo $class === 'is-done' ? icon('check') : ''; ?><span><?php echo $name; ?></span><span class="visually-hidden"><?php echo $spoken; ?></span></li>
    <?php endforeach; ?>
</ol>
