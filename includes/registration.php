<?php
// What the two sign-up pages share (pages/register-customer.php and
// pages/register-expert.php): the fields of the first and the last step, and the
// messages after an error. The layout is in assets/css/register.css, and the
// circles above the form are in includes/stepper.php.

require_once __DIR__ . '/passwords.php';
require_once __DIR__ . '/locations.php';
require_once __DIR__ . '/stepper.php';

// What the page says when the server refuses something (?error=...)
const SIGN_UP_ERRORS = [
    'missing_fields'   => 'Please fill in all required fields.',
    'invalid_name'     => INVALID_NAME_MESSAGE,
    'invalid_email'    => 'Please enter a valid email address.',
    'invalid_phone'    => 'Please enter a Malaysian phone number after +60, for example 12 345 6789.',
    'invalid_location' => INVALID_LOCATION_MESSAGE,
    'missing_terms'    => 'Please agree to the Terms & Conditions and the Privacy Policy.',
    'duplicate_email'  => 'That email address is already registered. Try signing in instead.',
    'server_error'     => 'Something went wrong on our end. Please try again.',

    // Only a repair expert has a business
    'invalid_business'    => INVALID_BUSINESS_NAME_MESSAGE,
    'invalid_experience'  => INVALID_EXPERIENCE_MESSAGE,
    'invalid_description' => INVALID_DESCRIPTION_MESSAGE,
    'photo_invalid_type'  => 'Your photo must be a JPG or PNG file (HEIC and other formats are not supported).',
    'photo_too_large'     => 'Your photo must be smaller than 5MB.',
    'photo_rejected'      => 'That photo didn’t pass our safety check (no blood, violence, nudity or other disturbing content). Please choose a different photo.',
    'photo_upload_failed' => 'We could not save your photo. Please try a different file.',
] + PASSWORD_ERROR_MESSAGES;

// Which field each of these is about. The password's own messages are about the
// password, and a server error is about none.
const SIGN_UP_ERROR_FIELDS = [
    'invalid_name'        => 'fullName',
    'invalid_email'       => 'email',
    'duplicate_email'     => 'email',
    'invalid_phone'       => 'phone',
    'photo_invalid_type'  => 'businessPhoto',
    'photo_too_large'     => 'businessPhoto',
    'photo_rejected'      => 'businessPhoto',
    'photo_upload_failed' => 'businessPhoto',
    'invalid_business'    => 'businessName',
    'invalid_experience'  => 'experience',
    'invalid_location'    => 'state',
    'invalid_description' => 'description',
    'password_mismatch'   => 'confirmPassword',
    'missing_terms'       => 'terms',
];

// The field that an error is about, so the form can open at the right step.
// $details are the ones that were sent, in the order of the form.
function signUpErrorField(string $error, array $details): ?string
{
    if ($error === 'missing_fields') {
        return array_search('', $details, true) ?: 'password';
    }
    return SIGN_UP_ERROR_FIELDS[$error] ?? (isset(PASSWORD_ERROR_MESSAGES[$error]) ? 'password' : null);
}

// Is there an account with this email, of a customer or an expert?
function isEmailTaken(mysqli $conn, string $email): bool
{
    return allRows($conn, 'SELECT 1 FROM customers WHERE email = ? UNION ALL SELECT 1 FROM experts WHERE email = ?', [$email, $email]) !== [];
}

// Saves a new account. Returns what is wrong, as in SIGN_UP_ERRORS, or '' if all is well. The
// email is looked up once more: the same form can have been sent twice at the same moment.
function createAccount(mysqli $conn, string $table, array $columns): string
{
    try {
        reserveEmail($conn, $columns['email']);
        if (isEmailTaken($conn, $columns['email'])) {
            return 'duplicate_email';
        }
        runSql($conn, "INSERT INTO $table (" . implode(', ', array_keys($columns)) . ') VALUES (' . marksFor($columns) . ')', array_values($columns));
        return '';
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        return $problem->getCode() === 1062 ? 'duplicate_email' : 'server_error';
    }
}

// Step 1: who somebody is and how to reach them. $typed is what they typed before
// an error. $takenEmail is the address that the server has just refused.
function personalFields(array $typed, string $takenEmail = ''): void
{
    ?>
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
            data-taken="<?php echo e($takenEmail); ?>"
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
                aria-describedby="phoneCode phoneError"
            >
        </div>
        <span id="phoneError" class="field-error"></span>
    </div>
    <?php
}

// The last step: a password, the same once more, and the terms
function securityFields(): void
{
    ?>
    <!-- Tells a password manager to save the email as the login name.
         forms.js copies it here; it isn't sent. -->
    <input type="text" autocomplete="username" hidden>

    <?php newPasswordFields('password', 'Password', [], 'quiet'); ?>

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
    <?php
}
