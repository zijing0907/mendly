<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/auth.php';      // REMEMBER_DAYS

// What a new customer agrees to (pages/register-customer.php links here).
// Every line is something the site really does. If one of these things changes,
// change the line as well.
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms and Privacy | Mendly</title>
    <meta name="description" content="What you agree to when you join Mendly, and what happens to your details.">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/terms.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <div class="page-head">
        <div class="wrap">
            <h1>Terms and Privacy</h1>
            <p class="page-lead">
                Mendly is a student project, so this is short: what you agree to
                when you join, and what happens to your details.
            </p>
        </div>
    </div>

    <section class="wrap terms" id="terms">
        <h2>Terms &amp; Conditions</h2>

        <div class="terms-list">
            <div>
                <h3>The repair is between you and the expert</h3>
                <p>
                    Mendly helps you find a repair expert. You agree on the price,
                    the drop-off, the pickup and the payment with the expert, in the
                    chat. Mendly takes no money.
                </p>
            </div>

            <div>
                <h3>Your account</h3>
                <p>
                    Use your own name and an email address that you can open, and
                    keep your password to yourself.
                </p>
            </div>

            <div>
                <h3>Your requests</h3>
                <p>
                    You can cancel a request as long as it’s pending. Once the
                    expert has accepted it, please ask them in the chat.
                </p>
            </div>

            <div>
                <h3>Photos, messages and reviews</h3>
                <p>
                    Only send photos that you may use. Write honest reviews, and be
                    kind. Violent or sexual photos aren’t allowed.
                </p>
            </div>
        </div>
    </section>

    <section class="wrap terms" id="privacy">
        <h2>Privacy Policy</h2>

        <div class="terms-list">
            <div>
                <h3>What Mendly keeps</h3>
                <p>
                    Your name, email address, phone number, state and city, and a
                    photo of you if you add one. Later also your requests and their
                    photos, your chats, reviews and favourites, and what you write
                    to us on the Contact page. Your password is stored scrambled,
                    so nobody can read it.
                </p>
            </div>

            <div>
                <h3>Who can see it</h3>
                <p>
                    An expert sees your name, your requests to them and your chat
                    with them. Your reviews are public and show your name. Your
                    email address and phone number aren’t shown to experts or to
                    other customers.
                </p>
            </div>

            <div>
                <h3>Cookies</h3>
                <p>
                    One cookie recognises your browser during your visit, for
                    example to keep you logged in. If you tick “Remember me”, a
                    second one does that for <?php echo REMEMBER_DAYS; ?> days.
                    Mendly has no advertising and doesn’t track you.
                </p>
            </div>

            <div>
                <h3>What goes to Google</h3>
                <p>
                    The map on the Contact page comes from Google. If this site’s
                    AI features are switched on, Google’s Gemini answers what you
                    ask “Ask Mendly”, and checks the photos you upload for violent
                    or sexual content.
                </p>
            </div>

            <div>
                <h3>Logging in</h3>
                <p>
                    To stop people from guessing passwords, Mendly notes the email
                    address and the IP address of each login. Old notes are deleted
                    regularly.
                </p>
            </div>

            <div>
                <h3>Changing or deleting it</h3>
                <p>
                    You can change your details in My Account at any time. You can
                    delete your account there too, as long as there are no repair
                    requests in it.
                </p>
            </div>
        </div>
    </section>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>
