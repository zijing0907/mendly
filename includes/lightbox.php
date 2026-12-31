<?php
// Photos in full screen, on Service Details and My requests (assets/js/lightbox.js,
// assets/css/lightbox.css). The page sets $lightbox: the "name" of what they show, its
// "photos" (file => caption, which may be empty), and "more" for the corner at the top right.
// The page goes on after this with its own variables, so all of these begin with $photo.
['name' => $photoName, 'photos' => $photoFiles, 'more' => $photoMore] = $lightbox + ['more' => ''];
$photoCount = count($photoFiles);
?>
<dialog class="lightbox" aria-label="Photos of <?php echo e($photoName); ?>">
    <div class="lightbox-top">
        <button type="button" data-close aria-label="Close" autofocus><?php echo icon('close'); ?></button>
        <?php if ($photoCount > 1): ?>
            <p role="status"><span class="visually-hidden">Photo </span><span data-number>1</span> <span aria-hidden="true">/</span><span class="visually-hidden">of</span> <?php echo $photoCount; ?></p>
        <?php endif; ?>
        <?php echo $photoMore; ?>
    </div>
    <div class="lightbox-track" data-track<?php echo $photoCount > 1 ? ' tabindex="0" role="group" aria-label="Photos"' : ''; ?>>
        <?php foreach ($photoFiles as $photoFile => $photoCaption): ?>
            <figure>
                <img src="<?php echo e($photoFile); ?>" alt="<?php echo e($photoCaption === '' ? $photoName : ''); ?>" loading="lazy">
                <?php if ($photoCaption !== ''): ?>
                    <figcaption><?php echo e($photoCaption); ?></figcaption>
                <?php endif; ?>
            </figure>
        <?php endforeach; ?>
    </div>
    <?php if ($photoCount > 1): ?>
        <button type="button" class="lightbox-step previous" data-step="-1" aria-label="Previous photo"><?php echo icon('chevron-left'); ?></button>
        <button type="button" class="lightbox-step next" data-step="1" aria-label="Next photo"><?php echo icon('chevron-right'); ?></button>
        <ul class="photo-strip" role="list">
            <?php foreach (array_keys($photoFiles) as $photoAt => $photoFile): ?>
                <li><button type="button" data-photo aria-label="Photo <?php echo $photoAt + 1; ?><?php echo $photoFiles[$photoFile] !== '' ? ': ' . e($photoFiles[$photoFile]) : ''; ?>" aria-current="<?php echo $photoAt ? 'false' : 'true'; ?>"><img src="<?php echo e($photoFile); ?>" alt="" width="294" height="214" loading="lazy"></button></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</dialog>
