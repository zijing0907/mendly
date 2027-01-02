<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/auth.php';      // REMEMBER_DAYS

// What a new customer or repair expert agrees to (both sign-up pages link here).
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
    <link rel="stylesheet" href="<?php echo asset('assets/css/home-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/terms.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main>

    <div class="wrap terms-head">
        <h1>Terms and Privacy</h1>
        <p>
            Mendly is a student project, so this is short: what you agree to
            when you join, and what happens to your details.
        </p>
    </div>

    <section class="wrap terms" id="terms">
        <h2>Terms &amp; Conditions</h2>

        <div class="terms-list">
            <div>
                <h3>The repair is between the customer and the expert</h3>
                <p>
                    Mendly only brings the two together. You agree on the price with
                    a quote, and on the drop-off, the pickup and the payment with
                    each other, in the chat. Mendly takes no money.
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
                    You can cancel a request until you accept a quote. After that,
                    please ask the expert in the chat.
                </p>
            </div>

            <div>
                <h3>Photos, messages and reviews</h3>
                <p>
                    Only send photos that you may use. Write honest reviews, and be
                    kind. Violent or sexual photos aren’t allowed.
                </p>
            </div>

            <div>
                <h3>For repair experts: your profile</h3>
                <p>
                    Only write what is true about your skills and your experience.
                    The Mendly team reviews every new profile, and customers can’t
                    see you or your services until it’s approved. If it isn’t, My
                    Services tells you so, with the reason if the team gave one.
                </p>
            </div>

            <div>
                <h3>For repair experts: your repairs</h3>
                <p>
                    Only offer repairs that you can do. The price of a service is
                    where it starts, so send the customer a quote for the final
                    price, and begin only when they have accepted it. Take good care
                    of their item, and keep the status of the request up to date,
                    because they follow it.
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
                    photos, your chats and reviews, the services and experts you
                    save, and what you write to us on the Contact page. For a repair expert, also the
                    business name, years of experience, description, services with
                    their prices and photos, and what the team decided about the
                    profile. Your password is stored scrambled, so nobody can read
                    it.
                </p>
            </div>

            <div>
                <h3>Who can see it</h3>
                <p>
                    An expert sees your name, your requests to them and your chat
                    with them. Your reviews are public, with a short form of your
                    name, such as Emily T., the item that was repaired and the
                    photos you add. A photo of your request is shown there only if
                    you agree. Your email address and phone number aren’t shown to
                    experts or to other customers.
                </p>
            </div>

            <div>
                <h3>For repair experts: what is public</h3>
                <p>
                    Once your profile is approved, everyone can see your name,
                    business name, photo, years of experience, description, state
                    and city, your services, and the reviews of your repairs. What
                    you change later is public at once. Your email address and phone
                    number aren’t shown to customers. The Mendly team sees them when
                    it reviews your profile.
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
                    or sexual content. To suggest a repair, it also gets the public
                    services, with the name, state and city of each expert.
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
                    You can change your details in My account at any time. You can
                    delete your account there too, as soon as no repair is open.
                    Experts keep their repair records, chats and reviews, without
                    your name. Your reviews can be changed and deleted on My
                    requests.
                </p>
            </div>

            <div>
                <h3>For repair experts: deleting your account</h3>
                <p>
                    You can do that as soon as you have no open repair and no open
                    request. Your profile, contact details, photos and services are
                    removed. Your customers keep their requests, with the quotes,
                    chats and reviews that belong to them, but these say “Former
                    expert” instead of your name.
                </p>
            </div>
        </div>
    </section>

</main>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>
</body>
</html>
