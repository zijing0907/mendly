<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/registration.php';

$error     = askedWord('error') ?: null;
$formError = $error !== null
    ? (SIGN_UP_ERRORS[$error] ?? 'Something went wrong. Please try again.')
    : null;

// After an error the details are still there (actions/save-expert.php keeps
// them), so nobody has to type everything again. A browser can't be given the
// photo again, and passwords are never kept.
if ($formError === null) {
    unset($_SESSION['sign_up']);
}
$typed = ($_SESSION['sign_up'] ?? []) + [
    'fullName' => '', 'email' => '', 'phone' => '',
    'businessName' => '', 'experience' => '', 'state' => '', 'city' => '', 'description' => '',
];

// The message stands in the step with its field, but never beyond a step that
// isn't filled in yet
$stepOf = fn (?string $field): int => match ($field) {
    'fullName', 'email', 'phone' => 1,
    'businessPhoto', 'businessName', 'experience', 'state', 'city', 'description' => 2,
    default => 3,
};
$errorStep = min(
    $stepOf(signUpErrorField($error ?? '', $typed)),
    $stepOf(signUpErrorField('missing_fields', $typed))
);
$messageIn = fn (int $step): string => $step === $errorStep ? e($formError) : '';

$maxMegabytes = uploadLimitMB(5);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Repair Expert Registration | Mendly</title>
    <meta name="description" content="Create your repair expert account: reach more customers, showcase your skills and expand your repair business.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/stepper.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register-expert.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/auth-header.php'; ?>

<main class="join">

    <section class="join-form">

        <h1>Repair Expert Registration</h1>

        <?php stepper(['Personal Details', 'Business Profile', 'Account Security']); ?>

        <!-- One form in three steps. Only the last button sends it. The message at the
             top of a step is empty until the server finds a mistake there. -->
        <form
            id="expertRegistrationForm"
            method="post"
            action="actions/save-expert.php"
            enctype="multipart/form-data"
            novalidate
        >
            <?php echo csrfField(); ?>

            <!-- Step 1 -->
            <div class="step" role="group" aria-labelledby="detailsHeading">
                <h2 id="detailsHeading" tabindex="-1">Tell us about yourself</h2>
                <p class="step-lead">Let’s start with your contact details.</p>
                <p class="message message-error" role="alert"><?php echo $messageIn(1); ?></p>

                <div class="form-fields">
                    <?php personalFields($typed, $error === 'duplicate_email' ? $typed['email'] : ''); ?>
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
            <div class="step" role="group" aria-labelledby="businessHeading">
                <h2 id="businessHeading" tabindex="-1">Introduce your business</h2>
                <p class="step-lead">Tell customers what you repair and where to find you.</p>
                <p class="message message-error" role="alert"><?php echo $messageIn(2); ?></p>

                <div class="form-fields is-dense">
                    <!-- The file input lies over the whole card, so a click, the keyboard and a
                         photo dropped on it all work by themselves -->
                    <div class="form-field photo-box">
                        <div class="photo-card">
                            <span class="photo-view"><?php echo icon('camera'); ?></span>
                            <div class="photo-words">
                                <label class="field-label" for="businessPhoto">Business photo <span class="field-optional">(optional)</span></label>
                                <span id="businessPhotoNote" class="field-note">JPG or PNG, up to <?php echo $maxMegabytes; ?> MB</span>
                                <span id="businessPhotoError" class="field-error"></span>
                            </div>
                            <input
                                type="file"
                                id="businessPhoto"
                                name="businessPhoto"
                                accept="image/jpeg, image/png"
                                aria-describedby="businessPhotoNote businessPhotoError"
                                data-max-mb="<?php echo $maxMegabytes; ?>"
                            >
                            <div class="photo-actions">
                                <span class="btn photo-choose" aria-hidden="true">Upload photo</span>
                                <button type="button" class="btn-link text-link photo-remove" hidden>
                                    Remove<span class="visually-hidden"> the business photo</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="businessName">Business or Workshop Name</label>
                        <input
                            type="text"
                            id="businessName"
                            name="businessName"
                            class="field"
                            value="<?php echo e($typed['businessName']); ?>"
                            autocomplete="organization"
                            maxlength="150"
                            placeholder="e.g. Heritage Bookbinding"
                            required
                            aria-describedby="businessNameError"
                        >
                        <span id="businessNameError" class="field-error"></span>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="experience">Years of Experience</label>
                        <span class="select-wrap">
                            <select id="experience" name="experience" class="field" required aria-describedby="experienceError" data-pick>
                                <option value="">Select experience</option>
                                <?php foreach (EXPERIENCE_LABELS as $value => $label): ?>
                                    <option value="<?php echo $value; ?>"<?php echo $value === $typed['experience'] ? ' selected' : ''; ?>><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </span>
                        <span id="experienceError" class="field-error"></span>
                    </div>

                    <?php locationFields($typed['state'], $typed['city']); ?>

                    <div class="form-field">
                        <div class="label-row">
                            <label class="field-label" for="description">Professional Description</label>
                            <span id="descriptionCount" class="field-count" hidden></span>
                        </div>
                        <textarea
                            id="description"
                            name="description"
                            class="field"
                            maxlength="300"
                            placeholder="Describe your skills and the items you repair."
                            required
                            aria-describedby="descriptionNote descriptionCount descriptionError"
                        ><?php echo e($typed['description']); ?></textarea>
                        <span id="descriptionNote" class="field-note">At least 20 characters</span>
                        <span id="descriptionError" class="field-error"></span>
                    </div>
                </div>

                <div class="step-buttons">
                    <button type="button" class="btn step-back"><?php echo icon('arrow-left'); ?> Back</button>
                    <button type="submit" class="btn btn-main step-next" aria-disabled="true">
                        Continue <?php echo icon('arrow-right'); ?>
                    </button>
                </div>
            </div>

            <!-- Step 3 -->
            <div class="step" role="group" aria-labelledby="securityHeading">
                <h2 id="securityHeading" tabindex="-1">Secure your account</h2>
                <p class="step-lead">Choose a password for your Mendly account.</p>
                <p class="message message-error" role="alert"><?php echo $messageIn(3); ?></p>

                <div class="form-fields">
                    <?php securityFields(); ?>
                </div>

                <p class="message join-note">
                    <?php echo icon('info'); ?> Our team will review your profile before it becomes public.
                </p>

                <div class="step-buttons">
                    <button type="button" class="btn step-back"><?php echo icon('arrow-left'); ?> Back</button>
                    <button type="submit" class="btn btn-main" aria-disabled="true" data-busy="Creating account…">
                        Create Expert Account <?php echo icon('arrow-right'); ?>
                    </button>
                </div>
            </div>
        </form>

    </section>

    <!-- The same beside all steps. A phone doesn't show it, and doesn't load it. -->
    <aside class="join-side">
        <img
            src="assets/images/services/book-restoration-portrait.jpg"
            srcset="assets/images/services/book-restoration-portrait-960.jpg 960w, assets/images/services/book-restoration-portrait.jpg 1420w"
            sizes="max(45vw, 92vh - 66px)"
            alt="" width="1420" height="1536" loading="lazy"
        >

        <div class="join-label sewn">
            <h2>Turn your craft<br>into opportunity.</h2>
            <p>Reach customers who value your skills.</p>
        </div>
    </aside>

</main>

<script src="<?php echo asset('assets/js/pick-list.js'); ?>"></script>
<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/stepper.js'); ?>"></script>
<script src="<?php echo asset('assets/js/register-expert.js'); ?>"></script>

</body>
</html>
