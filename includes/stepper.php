<?php
// How far somebody is in a form of several steps: a circle for each step,
// joined by stitches. For two steps, three or more:
//
//   stepper(['Personal Details', 'Account Security']);
//
// The form needs one <div class="step"> for each name. assets/js/stepper.js
// shows one of them at a time and lets a click on a circle go back to its step.
// assets/css/stepper.css draws the circles.

function stepper(array $names): void
{
    ?>
    <ol class="stepper" role="list" aria-label="Steps">
        <?php foreach ($names as $i => $name): ?>
            <li<?php echo $i === 0 ? ' aria-current="step"' : ''; ?>>
                <button type="button" disabled>
                    <span class="stepper-mark"><?php echo $i + 1; ?></span>
                    <span class="visually-hidden"></span>
                    <span class="stepper-name"><?php echo e($name); ?></span>
                </button>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
}
