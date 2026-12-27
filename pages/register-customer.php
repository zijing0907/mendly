<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/passwords.php';
require_once __DIR__ . '/../includes/locations.php';
require_once __DIR__ . '/../includes/stepper.php';

$errorMessages = [
    'missing_fields'   => 'Please fill in all required fields.',
    'invalid_name'     => INVALID_NAME_MESSAGE,
    'invalid_email'    => 'Please enter a valid email address.',
    'invalid_phone'    => 'Please enter a Malaysian phone number after +60, for example 12 345 6789.',
    'invalid_location' => INVALID_LOCATION_MESSAGE,
    'missing_terms'    => 'Please agree to the Terms & Conditions and the Privacy Policy.',
    'duplicate_email'  => 'That email address is already registered. Try signing in instead.',
    'server_error'     => 'Something went wrong on our end. Please try again.',
] + PASSWORD_ERROR_MESSAGES;

$formError = isset($_GET['error'])
    ? ($errorMessages[$_GET['error']] ?? 'Something went wrong. Please try again.')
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
    <meta name="description" content="Join Mendly to discover trusted repair experts, save your favourite services and submit repair requests.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/stepper.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register-customer.css'); ?>">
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
                    <div class="form-field">
                        <label class="field-label" for="fullName">Full Name</label>
                        <input
                            type="text"
                            id="fullName"
                            name="fullName"
                            class="field"
                            value="<?php echo e($typed['fullName']); ?>"
                            autocomplete="name"
                            maxlength="100"
                            placeholder="Enter your full name"
                            required
                            aria-describedby="fullNameError"
                        >
                        <span id="fullNameError" class="field-error"></span>
                    </div>

                    <!-- data-taken: the address that the server has just refused -->
                    <div class="form-field">
                        <label class="field-label" for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="field"
                            value="<?php echo e($typed['email']); ?>"
                            autocomplete="email"
                            placeholder="you@example.com"
                            required
                            aria-describedby="emailError"
                            data-taken="<?php echo ($_GET['error'] ?? '') === 'duplicate_email' ? e($typed['email']) : ''; ?>"
                        >
                        <span id="emailError" class="field-error"></span>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="phone">Phone Number</label>
                        <div class="phone-wrap">
                            <span id="phoneCode">+60</span>
                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                class="field"
                                value="<?php echo e($typed['phone']); ?>"
                                autocomplete="tel-national"
                                placeholder="12 345 6789"
                                required
                                aria-describedby="phoneCode phoneNote phoneError"
                            >
                        </div>
                        <span id="phoneNote" class="field-note">9 or 10 digits after +60, or 8 for a landline</span>
                        <span id="phoneError" class="field-error"></span>
                    </div>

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
                    <!-- Tells a password manager to save the email as the login name.
                         forms.js copies it here; it isn't sent. -->
                    <input type="text" autocomplete="username" hidden>

                    <?php newPasswordFields('password', 'Password', [], true); ?>

                    <div class="form-field">
                        <label class="check">
                            <input type="checkbox" id="terms" name="terms" required aria-describedby="termsError">
                            <span>
                                I agree to Mendly’s
                                <a class="text-link" href="pages/terms.php" target="_blank">Terms &amp; Conditions</a> and
                                <a class="text-link" href="pages/terms.php#privacy" target="_blank">Privacy Policy</a>.
                            </span>
                        </label>
                        <span id="termsError" class="field-error"></span>
                    </div>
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
        <img src="assets/images/services/traditional-wear.jpg" alt="" width="1600" height="1066" loading="lazy">

        <div class="join-label sewn">
            <h2>Give your favourites<br>a second life.</h2>
            <p>Find trusted repair experts near you.</p>
        </div>
    </aside>

</main>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/stepper.js'); ?>"></script>
<script src="<?php echo asset('assets/js/register-customer.js'); ?>"></script>

</body>
</html>
