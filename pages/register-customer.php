<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/registration.php';

$error     = askedWord('error') ?: null;
$formError = $error !== null
    ? (SIGN_UP_ERRORS[$error] ?? 'Something went wrong. Please try again.')
    : null;

// After an error the details are still there (actions/save-customer.php keeps
// them), so nobody has to type everything again. Passwords are never kept.
if ($formError === null) {
    unset($_SESSION['sign_up']);
}
$typed = ($_SESSION['sign_up'] ?? []) + ['fullName' => '', 'email' => '', 'phone' => '', 'state' => '', 'city' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Registration | Mendly</title>
    <meta name="description" content="Join Mendly to discover trusted repair experts, save the services you like and submit repair requests.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/stepper.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/auth-header.php'; ?>

<main class="join">

    <section class="join-form">

        <h1>Customer Registration</h1>

        <?php stepper(['Personal Details', 'Account Security']); ?>

        <!-- One form in two steps. Only the last button sends it. -->
        <form
            id="customerRegistrationForm"
            method="post"
            action="actions/save-customer.php"
            novalidate
        >
            <?php echo csrfField(); ?>

            <!-- Step 1 -->
            <div class="step" role="group" aria-labelledby="detailsHeading">
                <h2 id="detailsHeading" tabindex="-1">Tell us about yourself</h2>
                <p class="step-lead">Let’s start with your contact details.</p>

                <?php if ($formError): ?>
                    <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                <?php endif; ?>

                <div class="form-fields">
                    <?php personalFields($typed, $error === 'duplicate_email' ? $typed['email'] : ''); ?>

                    <?php locationFields($typed['state'], $typed['city']); ?>
                </div>

                <button type="submit" class="btn btn-main step-next" aria-disabled="true">
                    Continue <?php echo icon('arrow-right'); ?>
                </button>

                <p class="join-away">
                    <a class="text-link" href="pages/create-account.php">
                        <?php echo icon('arrow-left'); ?> Back to account selection
                    </a>
                </p>
            </div>

            <!-- Step 2 -->
            <div class="step" role="group" aria-labelledby="securityHeading">
                <h2 id="securityHeading" tabindex="-1">Secure your account</h2>
                <p class="step-lead">Choose a password for your Mendly account.</p>

                <div class="form-fields">
                    <?php securityFields(); ?>
                </div>

                <div class="step-buttons">
                    <button type="button" class="btn step-back"><?php echo icon('arrow-left'); ?> Back</button>
                    <button type="submit" class="btn btn-main" aria-disabled="true" data-busy="Creating account…">
                        Create Account <?php echo icon('arrow-right'); ?>
                    </button>
                </div>
            </div>
        </form>

    </section>

    <!-- The same beside both steps. A phone doesn't show it, and doesn't load it. -->
    <aside class="join-side">
        <img class="crop-left" src="assets/images/services/traditional-wear.jpg" alt="" width="1600" height="1066" loading="lazy">

        <div class="join-label sewn">
            <h2>Give your favourites<br>a second life.</h2>
            <p>Find trusted repair experts near you.</p>
        </div>
    </aside>

</main>

<script src="<?php echo asset('assets/js/pick-list.js'); ?>"></script>
<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/stepper.js'); ?>"></script>
<script src="<?php echo asset('assets/js/register-customer.js'); ?>"></script>

</body>
</html>
