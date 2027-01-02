<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), csrfToken()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/contact.php';
/** @var mysqli $conn */
$currentPage = 'contact';

// How it went, without scripts (actions/process-inquiry.php). The page says it once.
$note = $_SESSION['contact_note'] ?? [];
unset($_SESSION['contact_note']);
$errors = $note['errors'] ?? [];
$sentTo = $note['sent'] ?? '';
$values = ($note['typed'] ?? []) + inquiryStart($conn) + ['full_name' => '', 'email' => '', 'subject_type' => '', 'message' => ''];

// The way to the repair itself: whom to write to, and the page for it. The login leads on to it.
[$question, $wayOut, $way] = match (currentRole()) {
    'expert'   => ['Need to reach a customer?', 'Open your messages', 'pages/messages.php'],
    'customer' => ['Need a repair update?', 'Message your expert', 'pages/messages.php'],
    default    => ['Need a repair update?', 'Message your expert', 'pages/login.php?then=messages'],
};

$directions = 'https://www.google.com/maps/dir/?' . http_build_query([
    'api'         => 1,
    'destination' => '123, Jalan Bukit Bintang, 55100 Kuala Lumpur, Malaysia',
]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us | Mendly</title>
    <meta name="description" content="Have a question about Mendly? Send us a message, call, or visit our studio in Kuala Lumpur.">
    <!-- Fetch the fonts early so the headline doesn't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'forms', 'request-fields', 'contact'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="contact">

    <div class="contact-hero">
        <div class="contact-row">
            <header class="contact-intro">
                <p class="eyebrow">Get in touch</p>
                <h1>How can we help?</h1>
                <p>Have a question about Mendly? <span>We’re here to help.</span></p>
            </header>

            <div class="contact-bear">
                <svg viewBox="0 0 326 300" aria-hidden="true" focusable="false"><path d="M13 295C60 284 120 222 173 178C205 152 236 118 234 78C232 44 212 27 190 27C156 27 128 54 129 92C130 128 150 158 173 178C214 208 268 212 320 196"/></svg>
                <img
                    src="assets/images/contact/bear-letter.webp"
                    srcset="assets/images/contact/bear-letter-360.webp 360w, assets/images/contact/bear-letter.webp 724w"
                    sizes="(max-width: 1024px) 31vw, 325px"
                    alt=""
                    width="724"
                    height="836"
                    fetchpriority="high"
                >
            </div>

            <ul class="contact-ways" role="list">
                <li>
                    <a href="mailto:support@mendly.my"><span><?php echo icon('mail'); ?></span> <small>Email</small> <strong>support@mendly.my</strong></a>
                </li>
                <li>
                    <a href="tel:+60321234567"><span><?php echo icon('phone'); ?></span> <small>Call</small> <strong>+60 3-2123 4567</strong></a>
                </li>
                <li>
                    <a href="https://wa.me/60123456789" target="_blank" rel="noopener noreferrer"><span><?php echo icon('whatsapp'); ?></span> <small>WhatsApp</small> <strong>+60 12-345 6789</strong><i class="visually-hidden"> (opens in a new tab)</i></a>
                </li>
            </ul>

            <div class="contact-expert">
                <?php echo icon('message'); ?>
                <p><?php echo $question; ?> <a href="<?php echo $way; ?>"><?php echo $wayOut, ' ', icon('arrow-right'); ?></a></p>
            </div>

            <section class="contact-card<?php echo $sentTo ? ' is-sent' : ''; ?>" id="write" aria-labelledby="writeTitle">
                <form class="soft-fields" id="contactForm" action="actions/process-inquiry.php" method="POST">
                    <?php echo csrfField(); ?>
                    <h2 id="writeTitle">Send us a message</h2>

                    <div class="contact-pair">
                        <div class="form-field">
                            <label class="field-label" for="full_name">Full name</label>
                            <input class="field" type="text" id="full_name" name="full_name" value="<?php echo e($values['full_name']); ?>" placeholder="Enter your full name" autocomplete="name" maxlength="100" required aria-describedby="nameError">
                            <span class="field-error" id="nameError"><?php echo e($errors['full_name'] ?? ''); ?></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="email">Email address</label>
                            <input class="field" type="email" id="email" name="email" value="<?php echo e($values['email']); ?>" placeholder="Enter your email address" autocomplete="email" maxlength="100" required aria-describedby="emailError">
                            <span class="field-error" id="emailError"><?php echo e($errors['email'] ?? ''); ?></span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="subject_type">What’s this about?</label>
                        <span class="select-wrap">
                            <select class="field" id="subject_type" name="subject_type" required aria-describedby="topicError" data-pick>
                                <option value="">Select a topic</option>
                                <?php foreach (INQUIRY_TOPICS as $topic): ?>
                                    <option value="<?php echo $topic; ?>"<?php echo $values['subject_type'] === $topic ? ' selected' : ''; ?>><?php echo $topic; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </span>
                        <span class="field-error" id="topicError"><?php echo e($errors['subject_type'] ?? ''); ?></span>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="message">Message</label>
                        <div class="letter">
                            <textarea class="field" id="message" name="message" placeholder="How can we help?" required aria-describedby="messageLimit messageError" data-most="<?php echo INQUIRY_LENGTH; ?>"><?php echo e($values['message']); ?></textarea>
                            <span class="letter-count" id="letterCount" aria-hidden="true"><?php echo mb_strlen($values['message']), '/', INQUIRY_LENGTH; ?></span>
                            <span class="visually-hidden" id="messageLimit">Up to <?php echo number_format(INQUIRY_LENGTH); ?> characters</span>
                        </div>
                        <span class="field-error" id="messageError"><?php echo e($errors['message'] ?? ''); ?></span>
                    </div>

                    <p class="contact-reply">We’ll reply by email.</p>

                    <!-- contact.js shows it when the message couldn't be saved -->
                    <div class="contact-failed" id="notSent" role="alert"<?php echo empty($note['failed']) ? ' hidden' : ''; ?>>
                        <?php echo icon('alert-circle'); ?>
                        <p><strong>Your message wasn’t sent.</strong> Your message is still here. Please try again.</p>
                        <button type="button" id="tryAgain">Try again</button>
                    </div>

                    <button type="submit" class="btn btn-main" data-ready data-busy="Sending…"><?php echo icon('send'); ?> Send message</button>
                </form>

                <!-- In place of the form, once the message is saved -->
                <div class="contact-sent" id="sent"<?php echo $sentTo ? '' : ' hidden'; ?>>
                    <svg viewBox="0 0 96 96" aria-hidden="true" focusable="false"><circle cx="48" cy="48" r="46"/><circle class="seam" cx="48" cy="48" r="38"/><path d="M31 49.5 43 61.5 66 36.5"/></svg>
                    <h2 id="sentTitle" tabindex="-1">Message sent</h2>
                    <p>Thanks for getting in touch. We’ll reply to your email.</p>
                    <p><strong id="sentTo"><?php echo e($sentTo); ?></strong></p>
                    <div>
                        <a href="pages/contact.php#write" class="btn btn-main" id="writeAgain">Send another message</a>
                        <a href="index.php" class="btn btn-quiet">Back to home</a>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <section class="contact-row studio" aria-labelledby="studioTitle">
        <img src="assets/images/contact/map.svg" alt="" width="1348" height="426" loading="lazy">
        <div>
            <h2 id="studioTitle">Mendly Studio</h2>
            <p><?php echo icon('map-pin'); ?> <span>123, Jalan Bukit Bintang, <br>55100 Kuala&nbsp;Lumpur, Malaysia</span></p>
            <p><?php echo icon('clock'); ?> <span>Mon–Sat, 9 am–6 pm <small>Closed on Sundays and public holidays.</small></span></p>
            <a href="<?php echo e($directions); ?>" class="btn btn-quiet" target="_blank" rel="noopener noreferrer">Get directions <?php echo icon('arrow-up-right'); ?><span class="visually-hidden">(opens in a new tab)</span></a>
        </div>
    </section>
</main>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach (['pick-list', 'forms', 'tools', 'contact'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>
</body>

</html>
