<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

$waitMinutes   = max(1, (int) ($_GET['wait'] ?? 15));
$errorMessages = [
    'missing_email' => 'Please enter your email address.',
    'too_many'      => "Too many reset requests for that email. Please wait {$waitMinutes} minute"
        . ($waitMinutes === 1 ? '' : 's') . ' and try again.',
];

$formError = $errorMessages[$_GET['error'] ?? ''] ?? null;
$linkGenerated = isset($_GET['sent']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | Mendly</title>
    <meta name="description" content="Forgot your Mendly password? Enter your email and we’ll help you get back in.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/login.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forgot-password.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main class="sign-in sign-in-oat">

        <img class="sign-in-photo" src="assets/images/services/clothing-alteration.jpg" alt="" width="1600" height="1068">

        <section class="sign-in-label sewn">

            <form id="forgotPasswordForm" method="post" action="actions/send-reset-link.php" novalidate>
                <?php echo csrfField(); ?>

                <h1>Forgot Password</h1>

                <?php if ($linkGenerated): ?>

                    <?php if (!empty($_SESSION['reset_link_preview'])): ?>
                        <h2 class="form-step">Reset Link Generated</h2>

                        <div class="reset-link-box">
                            <p>
                                Here’s your reset link
                                <span class="reset-link-note">(shown here instead of emailed, for demo purposes):</span>
                            </p>

                            <a class="text-link" href="<?php echo e($_SESSION['reset_link_preview']); ?>"><?php echo e($_SESSION['reset_link_preview']); ?></a>
                        </div>

                        <?php unset($_SESSION['reset_link_preview']); ?>
                    <?php else: ?>
                        <h2 class="form-step">Check Your Email</h2>

                        <p role="status">
                            If an account exists for that email, we’ve sent it a link to reset your password.
                            The link expires in 30 minutes.
                        </p>
                    <?php endif; ?>

                    <p class="sign-in-more">
                        <a class="text-link" href="pages/forgot-password.php">Send another link</a>
                        <a class="text-link" href="pages/login.php">Back to Login</a>
                    </p>

                <?php else: ?>

                    <p class="form-intro"><strong>Reset Your Password.</strong> Enter your email and we’ll help you get back in.</p>

                    <?php if ($formError): ?>
                        <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                    <?php endif; ?>

                    <div class="form-field">
                        <label class="field-label" for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="field"
                            autocomplete="email"
                            required
                            aria-describedby="emailError">
                        <span id="emailError" class="field-error"></span>
                    </div>

                    <button type="submit" class="btn btn-main" aria-disabled="true">Send Reset Link</button>

                    <p class="sign-in-more">
                        <span>Remembered your password? <a class="text-link" href="pages/login.php">Back to Login</a></span>
                    </p>

                <?php endif; ?>
            </form>

        </section>

        <section class="sign-in-intro">
            <h2>Repair,<br>Don’t Replace.</h2>

            <p>
                Mendly connects you with skilled craft repair experts
                who bring treasured items back to life.
            </p>

            <div class="points">
                <div>
                    <h3>Find Trusted Experts</h3>
                    <p>Discover specialists in niche repair services.</p>
                </div>

                <div>
                    <h3>Quality &amp; Care</h3>
                    <p>Every repair is completed with care and precision.</p>
                </div>

                <div>
                    <h3>Sustainable Choice</h3>
                    <p>Repair more, waste less and keep items longer.</p>
                </div>
            </div>
        </section>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/forgot-password.js'); ?>"></script>

</body>

</html>
