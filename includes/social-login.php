<?php
// "or continue with": the Google and Apple buttons, for the login page and, if
// wanted, the sign-up pages (with assets/css/social-login.css):
//
//   require_once __DIR__ . '/../includes/social-login.php';
//   <?php socialLogin(); ?\>
//
// Neither login is connected yet. To connect one, put its client ID into .env
// and add the action below, which sends the visitor to Google or Apple. The
// button then appears by itself. Until both are there, visitors don't see it.
// On your own computer SOCIAL_LOGIN_PREVIEW=1 (with APP_ENV=development) shows it
// already, as a button that does nothing.

require_once __DIR__ . '/env.php';   // the settings in .env

const LOGIN_PROVIDERS = [
    'google' => ['name' => 'Google', 'setting' => 'GOOGLE_CLIENT_ID', 'action' => 'actions/login-google.php'],
    'apple'  => ['name' => 'Apple',  'setting' => 'APPLE_CLIENT_ID',  'action' => 'actions/login-apple.php'],
];

function providerConfigured(string $provider): bool
{
    ['setting' => $setting, 'action' => $action] = LOGIN_PROVIDERS[$provider];

    return (getenv($setting) ?: '') !== '' && is_file(dirname(__DIR__) . '/' . $action);
}

// The line of words and the buttons, or nothing at all
function socialLogin(): void
{
    $isPreview = isDevelopment() && getenv('SOCIAL_LOGIN_PREVIEW') === '1';
    $buttons   = '';

    foreach (LOGIN_PROVIDERS as $provider => ['name' => $name, 'action' => $action]) {
        $label = icon($provider) . '<span><span class="visually-hidden">Continue with </span>' . $name . '</span>';

        if (providerConfigured($provider)) {
            $buttons .= '<a class="btn" href="' . e($action) . '">' . $label . '</a>';
        } elseif ($isPreview) {
            $buttons .= '<button type="button" class="btn" aria-disabled="true"'
                . ' title="' . $name . ' isn’t connected yet. Visitors don’t see this button.">' . $label . '</button>';
        }
    }

    if ($buttons !== '') {
        echo '<div class="social" role="group" aria-labelledby="socialTitle">'
            . '<p class="social-title" id="socialTitle">or continue with</p>' . $buttons . '</div>';
    }
}
