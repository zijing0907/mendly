<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/passwords.php';

$errorMessages = [
    'missing_fields'      => 'Please fill in all required fields.',
    'invalid_email'       => 'Please enter a valid email address.',
    'invalid_phone'       => 'Please enter a valid phone number.',
    'duplicate_email'     => 'That email address is already registered. Try signing in instead.',
    'photo_invalid_type'  => 'Your photo must be a JPG or PNG file (HEIC and other formats are not supported).',
    'photo_too_large'     => 'Your photo must be smaller than 5MB.',
    'photo_rejected'      => "That photo didn’t pass our safety check (no blood, violence, nudity or other disturbing content). Please choose a different photo.",
    'photo_upload_failed' => 'We could not save your photo. Please try a different file.',
    'photo_folder_error'  => 'The server could not access the photo upload folder. Please tell your dev team (this usually means assets/uploads/ needs to be created or made writable).',
    'server_error'        => 'Something went wrong on our end. Please try again.',
] + PASSWORD_ERROR_MESSAGES;

$formError = isset($_GET['error'])
    ? ($errorMessages[$_GET['error']] ?? 'Something went wrong. Please try again.')
    : null;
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
    <link rel="stylesheet" href="<?php echo asset('assets/css/register-expert.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <div class="expert-head">
        <div class="expert-head-words">
            <p><a class="text-link text-link-light" href="pages/create-account.php">Back to Account Type</a></p>

            <h1>Repair Expert Registration</h1>

            <p class="page-lead">Create your expert account to get started.</p>
        </div>

        <img src="assets/images/services/book-restoration.jpg" alt="" width="1600" height="893">
    </div>

    <div class="expert-layout">

        <section class="expert-form sewn">

            <form
                id="expertRegistrationForm"
                method="post"
                action="actions/save-expert.php"
                enctype="multipart/form-data"
                novalidate
            >
                <?php echo csrfField(); ?>

                <?php if ($formError): ?>
                    <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                <?php endif; ?>

                <div class="form-fields">

                    <div class="form-field">
                        <span class="field-label" id="businessPhotoTitle">Profile / Business Photo</span>

                        <div class="photo-field">
                            <label for="businessPhoto" class="photo-preview" id="photoPreview">
                                <span id="photoPlaceholder"><?php echo icon('image'); ?></span>
                            </label>

                            <div>
                                <p>Upload a photo of your business or workshop.</p>

                                <div class="photo-buttons">
                                    <input
                                        type="file"
                                        id="businessPhoto"
                                        name="businessPhoto"
                                        class="file-input"
                                        accept="image/png, image/jpeg"
                                        aria-labelledby="businessPhotoTitle businessPhotoUploadLabel"
                                        aria-describedby="businessPhotoNote businessPhotoError"
                                    >
                                    <label for="businessPhoto" class="btn btn-quiet" id="businessPhotoUploadLabel">Upload Photo</label>
                                    <button type="button" id="removeBusinessPhotoBtn" class="btn-link text-link" hidden>Remove</button>
                                </div>

                                <span id="businessPhotoNote" class="field-note">JPG, PNG up to 5MB</span>
                                <span id="businessPhotoError" class="field-error"></span>
                                <p id="businessPhotoSuccess" class="field-ok" role="status"></p>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="fullName">Full Name</label>
                            <input
                                type="text"
                                id="fullName"
                                name="fullName"
                                class="field"
                                autocomplete="name"
                                required
                                aria-describedby="fullNameError"
                            >
                            <span id="fullNameError" class="field-error"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="businessName">Business or Workshop Name</label>
                            <input
                                type="text"
                                id="businessName"
                                name="businessName"
                                class="field"
                                autocomplete="organization"
                                required
                                aria-describedby="businessNameError"
                            >
                            <span id="businessNameError" class="field-error"></span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="email">Email Address</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                class="field"
                                autocomplete="email"
                                required
                                aria-describedby="emailError"
                            >
                            <span id="emailError" class="field-error"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="phone">Phone Number</label>
                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                class="field"
                                autocomplete="tel"
                                placeholder="Example: 0123456789"
                                required
                                aria-describedby="phoneError"
                            >
                            <span id="phoneError" class="field-error"></span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="password">Password</label>
                            <div class="password-wrap">
                                <input
                                    type="password"
                                    id="password"
                                    name="password"
                                    class="field"
                                    autocomplete="new-password"
                                    required
                                    aria-describedby="passwordNote passwordError"
                                    <?php echo newPasswordRules(); ?>
                                >
                                <button type="button" id="showPassword" aria-label="Show password">Show</button>
                            </div>
                            <span id="passwordNote" class="field-note">At least <?php echo PASSWORD_MIN_LENGTH; ?> characters</span>
                            <span id="passwordError" class="field-error"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="confirmPassword">Confirm Password</label>
                            <div class="password-wrap">
                                <input
                                    type="password"
                                    id="confirmPassword"
                                    name="confirmPassword"
                                    class="field"
                                    autocomplete="new-password"
                                    required
                                    aria-describedby="confirmPasswordError"
                                >
                                <button type="button" id="showConfirmPassword" aria-label="Show confirmed password">Show</button>
                            </div>
                            <span id="confirmPasswordError" class="field-error"></span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="experience">Years of Experience</label>
                            <span class="select-wrap">
                                <select id="experience" name="experience" class="field" required aria-describedby="experienceError">
                                    <option value="">Select experience</option>
                                    <option value="0-1">Less than 1 year</option>
                                    <option value="1-3">1 – 3 years</option>
                                    <option value="3-5">3 – 5 years</option>
                                    <option value="5-10">5 – 10 years</option>
                                    <option value="10+">10+ years</option>
                                </select>
                            </span>
                            <span id="experienceError" class="field-error"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="location">Business Location</label>
                            <input
                                type="text"
                                id="location"
                                name="location"
                                class="field"
                                autocomplete="address-level2"
                                placeholder="City, State or Country"
                                required
                                aria-describedby="locationError"
                            >
                            <span id="locationError" class="field-error"></span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="description">Short Professional Description</label>
                        <textarea
                            id="description"
                            name="description"
                            class="field"
                            rows="4"
                            maxlength="300"
                            required
                            aria-describedby="descriptionNote descriptionError"
                        ></textarea>
                        <div class="field-below">
                            <div>
                                <span id="descriptionNote" class="field-note">Tell customers about your skills, experience and services.</span>
                                <span id="descriptionError" class="field-error"></span>
                            </div>
                            <span class="field-count"><span id="characterCount">0</span>/300</span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="check">
                            <input type="checkbox" id="terms" name="terms" required aria-describedby="termsError">
                            <span>I agree to Mendly’s Terms and Conditions and Privacy Policy.</span>
                        </label>
                        <span id="termsError" class="field-error"></span>
                    </div>

                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-main" aria-disabled="true">Create Repair Expert Account</button>

                    <p>
                        Already have an account?
                        <a class="text-link" href="pages/login.php">Sign In</a>
                    </p>
                </div>
            </form>

        </section>

        <aside class="expert-why">
            <h2>Repair,<br>Don’t Replace.</h2>

            <p>
                Mendly connects you with trusted repair experts who
                bring new life to the items you love.
            </p>

            <div class="perks">
                <div>
                    <?php echo icon('shield'); ?>
                    <h3>Grow Your Business</h3>
                    <p>Reach more customers and expand your repair business.</p>
                </div>

                <div>
                    <?php echo icon('star'); ?>
                    <h3>Showcase Your Skills</h3>
                    <p>Highlight your expertise and build trust with your work.</p>
                </div>

                <div>
                    <?php echo icon('leaf'); ?>
                    <h3>Sustainable Impact</h3>
                    <p>Be part of a community that values repair and reduces waste.</p>
                </div>
            </div>
        </aside>

    </div>

    <!-- Four small patches sewn into one strip -->
    <div class="wrap">
        <div class="trust-strip">

            <div class="trust-item">
                <?php echo icon('lock'); ?>
                <h3>Secure &amp; Private</h3>
                <p>Your data is always protected.</p>
            </div>

            <div class="trust-item sewn">
                <?php echo icon('check-circle'); ?>
                <h3>Verified Community</h3>
                <p>Only trusted experts.</p>
            </div>

            <div class="trust-item sewn">
                <?php echo icon('heart'); ?>
                <h3>Support Local</h3>
                <p>Empowering independent craftspeople.</p>
            </div>

            <div class="trust-item sewn">
                <?php echo icon('headphones'); ?>
                <h3>Help &amp; Support</h3>
                <p>We’re here to help you.</p>
            </div>

        </div>
    </div>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/register-expert.js'); ?>"></script>

</body>
</html>
