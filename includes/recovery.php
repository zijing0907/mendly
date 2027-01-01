<?php
// The way back into an account without its password, in four steps. This is what all
// its pages share: a bear, a heading, a few words, and room for what there is to do.
// pages/forgot-password.php has steps 1 and 2, and the link in the email leads to
// steps 3 and 4 in pages/reset-password.php. The look is in assets/css/recovery.css.
// The link that confirms a new email leads to such a page too (pages/confirm-email.php).

// What the bear holds in each picture. All four are drawn at the same size.
function bearPicture(string $bear): string
{
    return asset("assets/images/recovery/teddy-$bear.webp");
}

// From the top of the page to the words below the heading. $nextBear is the one on the
// page that comes next: the browser fetches it early, so it's there at once. Nothing
// comes in with a movement if $isStill, because only a detail of the page is new.
function recoveryStart(
    string $bear,
    string $nextBear,
    string $heading,
    string $words = '',
    bool $isStill = false,
    string $about = 'Forgot your Mendly password? Enter your email and we’ll help you get back in.'
): void {
    $headerLink = 'home-short';
    ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo $heading; ?> | Mendly</title>
    <meta name="description" content="<?php echo $about; ?>">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-form.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/recovery.css'); ?>">
    <link rel="prefetch" as="image" href="<?php echo bearPicture($nextBear); ?>">

    <!-- From one of these pages to the next, the bears fade into each other. In a
         stylesheet of its own, Chrome often finds this too late. -->
    <style>
        @media (prefers-reduced-motion: no-preference) {
            @view-transition {
                navigation: auto;
            }
        }
    </style>
</head>

<body>

<?php include __DIR__ . '/auth-header.php'; ?>

<main class="join-form auth-form recovery">

    <div class="recovery-bear">
        <img src="<?php echo bearPicture($bear); ?>" alt="" width="980" height="408" decoding="sync" fetchpriority="high">
    </div>

    <div class="recovery-body<?php echo $isStill ? ' is-still' : ''; ?>">
        <h1><?php echo $heading; ?></h1>

        <?php if ($words !== ''): ?>
            <p class="recovery-words"><?php echo $words; ?></p>
        <?php endif; ?>

    <?php
}

function backToLogin(): void
{
    ?>
        <p class="recovery-back">
            <a class="text-link" href="pages/login.php"><?php echo icon('arrow-left'); ?> Back to log in</a>
        </p>
    <?php
}

// The end of the page. A link that doesn't work any more isn't a step, so there is no $step.
function recoveryEnd(?int $step = null): void
{
    ?>
    </div>

    <?php if ($step): ?>
        <p class="recovery-step">Step <?php echo $step; ?> of 4</p>
    <?php endif; ?>

</main>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/recovery.js'); ?>"></script>

</body>

</html>
    <?php
}
