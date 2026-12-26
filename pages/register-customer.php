<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/passwords.php';

$errorMessages = [
    'missing_fields'     => 'Please fill in all required fields.',
    'invalid_email'      => 'Please enter a valid email address.',
    'invalid_phone'      => 'Please enter a valid phone number.',
    'duplicate_email'    => 'That email address is already registered. Try signing in instead.',
    'photo_invalid_type' => 'Your photo must be a JPG or PNG file (HEIC and other formats are not supported).',
    'photo_too_large'    => 'Your photo must be smaller than 5MB.',
    'photo_rejected'     => "That photo didn’t pass our safety check (no blood, violence, nudity or other disturbing content). Please choose a different photo.",
    'photo_upload_failed'=> 'We could not save your photo. Please try a different file.',
    'photo_folder_error' => 'The server could not access the photo upload folder. Please tell your dev team (this usually means assets/uploads/ needs to be created or made writable).',
    'server_error'       => 'Something went wrong on our end. Please try again.',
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

    <title>Customer Registration | Mendly</title>
    <meta name="description" content="Join Mendly to discover trusted repair experts, save your favourite services and submit repair requests.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register-customer.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <div class="join-split">

        <section class="join-form">

            <div class="join-intro">
                <p><a class="text-link" href="pages/create-account.php">Back to account type selection</a></p>

                <h1>Customer Registration</h1>

                <p>Fill in your details to create a Mendly customer account.</p>
            </div>

            <form
                id="customerRegistrationForm"
                method="post"
                action="actions/save-customer.php"
                enctype="multipart/form-data"
                novalidate
            >
                <?php echo csrfField(); ?>

                <?php if ($formError): ?>
                    <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                <?php endif; ?>

                <div class="form-fields">

                    <div class="form-field">
                        <span class="field-label" id="avatarTitle">Profile Photo</span>

                        <div class="photo-field">
                            <label for="avatar" class="photo-preview photo-round" id="photoPreview">
                                <span id="photoPlaceholder"><?php echo icon('user'); ?></span>
                            </label>

                            <div>
                                <p>Add a photo so experts can recognize you (optional).</p>

                                <div class="photo-buttons">
                                    <input
                                        type="file"
                                        id="avatar"
                                        name="avatar"
                                        class="file-input"
                                        accept="image/png, image/jpeg"
                                        aria-labelledby="avatarTitle avatarUploadLabel"
                                        aria-describedby="avatarNote avatarError"
                                    >
                                    <label for="avatar" class="btn btn-quiet" id="avatarUploadLabel">Upload Photo</label>
                                    <button type="button" id="removeAvatarBtn" class="btn-link text-link" hidden>Remove</button>
                                </div>

                                <span id="avatarNote" class="field-note">JPG, PNG up to 5MB</span>
                                <span id="avatarError" class="field-error"></span>
                                <p id="avatarSuccess" class="field-ok" role="status"></p>
                            </div>
                        </div>
                    </div>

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

                    <div class="form-row">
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

                        <div class="form-field">
                            <label class="field-label" for="location">Location</label>
                            <input
                                type="text"
                                id="location"
                                name="location"
                                class="field"
                                autocomplete="address-level2"
                                required
                                aria-describedby="locationNote locationError"
                            >
                            <span id="locationNote" class="field-note">Your city or area</span>
                            <span id="locationError" class="field-error"></span>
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

                    <div class="form-field">
                        <label class="check">
                            <input type="checkbox" id="terms" name="terms" required aria-describedby="termsError">
                            <span>I agree to Mendly’s terms and conditions.</span>
                        </label>
                        <span id="termsError" class="field-error"></span>
                    </div>

                </div>

                <button type="submit" class="btn btn-main" aria-disabled="true">Create Customer Account</button>
            </form>

            <p class="join-login">
                Already have an account?
                <a class="text-link" href="pages/login.php">Login</a>
            </p>

        </section>

        <!-- Stays in view beside the form on wide screens -->
        <aside class="join-side">
            <img src="assets/images/services/traditional-wear.jpg" alt="" width="1600" height="1066">

            <div class="join-why sewn">
                <h2>Create Your<br>Customer Account</h2>

                <p>
                    Join Mendly to discover trusted repair experts,
                    save your favourite services and submit repair requests.
                </p>
            </div>
        </aside>

    </div>

    <section class="join-points">
        <div class="wrap points">

            <div>
                <h3>Browse Repair Services</h3>
                <p>
                    Explore different repair categories and find
                    suitable experts.
                </p>
            </div>

            <div>
                <h3>Save Favourites</h3>
                <p>
                    Keep your preferred repair services for future reference.
                </p>
            </div>

            <div>
                <h3>Track Repair Requests</h3>
                <p>
                    View and follow the progress of your submitted requests.
                </p>
            </div>

        </div>
    </section>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/register-customer.js'); ?>"></script>

</body>
</html>
