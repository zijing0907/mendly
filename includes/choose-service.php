<?php
// "Choose a service", on the profile of an expert and on Request a repair, where the service can
// be changed: a dialog, or a sheet on a phone (assets/css/choose-service.css). It needs
// $services from servicesOf(), the number of the one that is $chosen at first, and the $expert.
//
// It only leads on to the form, or to a question about the service, and nothing is sent yet.
// assets/js/expert-profile.js and submit-request.js open it.
$chooseFirst = e(firstName($expert['full_name']));
?>
<dialog class="sheet slim-sheet choose-sheet" id="chooseSheet" aria-labelledby="chooseTitle">
    <div class="sheet-head">
        <h2 id="chooseTitle">Choose a service</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <form class="sheet-body" id="chooseForm" action="pages/submit-request.php">
        <p class="choose-who"><?php echo e(implode(' · ', array_filter([$expert['full_name'], $expert['city'] ?: $expert['state']]))); ?></p>
        <input type="hidden" name="from" value="expert">
        <fieldset role="radiogroup" aria-labelledby="chooseTitle">
            <?php foreach ($services as $service): ?>
                <label>
                    <img src="<?php echo e($service['photo']); ?>" alt="" width="152" height="128" loading="lazy">
                    <span><b><?php echo e($service['title']); ?></b> <small><?php echo e($service['terms']); ?></small></span>
                    <input type="radio" class="radio" name="service" value="<?php echo $service['service_id']; ?>"<?php echo $service['service_id'] === $chosen ? ' checked autofocus' : ''; ?>>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <p class="choose-note" data-for="request"><?php echo $chooseFirst; ?> will confirm the final price.</p>
        <p class="choose-note" data-for="message" hidden><?php echo $chooseFirst; ?> will see which service you’re asking about.</p>
        <p class="message message-error" role="alert" hidden></p>
        <div class="sheet-actions">
            <button type="submit" class="btn btn-main">Continue <?php echo icon('arrow-right'); ?></button>
        </div>
    </form>
</dialog>
