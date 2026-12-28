<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Mendly</title>
    <meta name="description" content="Join Mendly as a customer or a repair expert and be part of our craft repair community.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/create-account.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/auth-header.php'; ?>

<main class="join">

    <section class="join-form choose">

        <h1>Create Account</h1>
        <h2>How would you like to join?</h2>
        <p class="choose-lead">Choose an account type to get started.</p>

        <!-- Each card is one link, so it opens its form at once -->
        <ul class="choices">
            <li>
                <a class="choice" href="pages/register-customer.php">
                    <span class="choice-icon"><?php echo icon('heart'); ?></span>
                    <span>
                        <strong>Customer</strong>
                        Find a repair expert for an item you love.
                    </span>
                    <?php echo icon('arrow-right'); ?>
                </a>
            </li>
            <li>
                <a class="choice" href="pages/register-expert.php">
                    <span class="choice-icon"><?php echo icon('tools'); ?></span>
                    <span>
                        <strong>Repair Expert</strong>
                        Offer your services and reach new customers.
                    </span>
                    <?php echo icon('arrow-right'); ?>
                </a>
            </li>
        </ul>

        <p class="join-away">
            <a class="text-link" href="index.php"><?php echo icon('arrow-left'); ?> Back to home</a>
        </p>

    </section>

    <!-- A phone doesn't show the photo, and doesn't load it -->
    <aside class="join-side">
        <img
            class="crop-bear"
            src="assets/images/services/plushie-doctor-portrait.jpg"
            srcset="assets/images/services/plushie-doctor-portrait-960.jpg 960w, assets/images/services/plushie-doctor-portrait.jpg 1420w"
            sizes="max(45vw, 92vh - 66px)"
            alt="" width="1420" height="1536" loading="lazy"
        >

        <div class="join-label join-motto sewn">
            <p>Repair, don’t replace.</p>
        </div>
    </aside>

</main>

</body>

</html>
