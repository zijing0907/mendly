<?php
// Everything about a new password, in one place: sign-up, My Account and
// password resets all ask here. Logging in never asks for the rules, so a
// password from before a rule keeps working.
//
// The rules:
//   - at least 8 characters, as on most sites. NIST SP 800-63B-4 (July 2025) asks
//     for 15 where the password is all a login asks for. So the next rule matters
//     more here, and so does the pause after 5 wrong tries (login-guard.php).
//   - nothing that a stranger tries first: "password", "12345", your own name
//   - no "one capital, one number, one sign". NIST forbids that, because it only
//     leads everybody to the same "Password1!"
//   - the message says what is wrong and what to do about it

// The password of every account in database/mendly-data.sql. It is public, so an admin can only
// log in with it on somebody's own computer (admin/login.php). A real admin comes from
// database/create-admin.php.
const DEMO_PASSWORD = 'ChangeMe!2026';

const PASSWORD_MIN_LENGTH = 8;

// bcrypt (see hashPassword) reads no further, so the rest would not count.
// These are bytes: a letter takes one, a Chinese character three.
const PASSWORD_MAX_BYTES = 72;

// What has to be left without everything that is easy to guess
const PASSWORD_MIN_REST = 6;

// The passwords that most people choose are the first ones a stranger tries.
// They may be a part of a longer password, but they don't count.
const COMMON_PASSWORDS = [
    'password', 'letmein', 'welcome', 'login', 'admin', 'administrator', 'changeme', 'secret', 'trustno1', 'whatever',
    'iloveyou', 'loveyou', 'loveme', 'lovely', 'beautiful', 'sweetheart', 'happiness', 'bestfriend', 'princess',
    'babygirl', 'sunshine', 'butterfly', 'chocolate', 'strawberry', 'teddybear', 'hellokitty', 'monkey', 'dragon',
    'shadow', 'master', 'killer', 'football', 'baseball', 'basketball', 'volleyball', 'badminton', 'liverpool',
    'manchester', 'chelsea', 'arsenal', 'barcelona', 'realmadrid', 'ronaldo', 'superman', 'batman', 'spiderman',
    'starwars', 'pokemon', 'naruto', 'minecraft', 'mustang', 'samsung', 'google', 'facebook', 'computer', 'internet',
    'michael', 'jennifer', 'jessica', 'michelle', 'nicole', 'daniel', 'jordan', 'ashley', 'charlie', 'thomas', 'andrew',
    'joshua', 'matthew', 'anthony', 'justin', 'alexander', 'elizabeth', 'christian', 'malaysia', 'singapore', 'indonesia',
    'sayang', 'cinta', 'rahsia', 'katalaluan', 'bismillah', 'alhamdulillah', 'assalamualaikum', 'insyaallah',
    'terimakasih', 'mendly', 'drowssap', 'trustno', '1029384756', '4815162342', '1a2b3c4d', 'a1s2d3f4', 'qawsedrf', 'azsxdcfv',
];

// Words that are fine beside another one, but not alone: "orange12" is one of the first
// guesses, "orange boat" isn't
const COMMON_WORDS = <<<'WORDS'
    summer winter spring autumn sunday monday friday holiday rainbow sunset sunrise flower orange purple yellow
    silver golden green black white cherry banana apple apples peanut coconut pumpkin pepper ginger cheese cookie
    cookies coffee chicken pizza candy honey vanilla cinnamon caramel cupcake popcorn noodles cocacola pepsi kitten
    kitty puppy bunny tiger tigers rabbit monster turtle panda penguin dolphin elephant leopard panther eagle falcon
    phoenix raven wolves wolverine scorpion spider snake horse unicorn dinosaur goldfish hamster cricket hunter
    ranger rangers cowboy warrior knight soldier captain pirate wizard vampire zombie assassin ninja samurai hacker
    gamer player winner champion legend genius doctor teacher driver engineer musicman dancer soccer hockey tennis
    bowling karate fishing racing golfer softball ferrari porsche corvette mercedes cadillac toyota honda yamaha
    suzuki kawasaki nissan subaru perodua proton diamond platinum crystal emerald sapphire treasure money angel
    angels heaven spirit magic mystery destiny freedom forever eternity infinity victory passion courage justice
    wisdom serenity paradise lover lovers kisses cuddles darling truelove friends family mother father brother
    sister daddy mommy thankyou goodluck goodtime happy happyday smiley lucky hello testing tester access matrix
    windows microsoft nintendo playstation playtime software keyboard laptop printer server network system online
    digital enter simple random nothing everything anything someone stupid loser trouble danger darkness midnight
    twilight moonlight starlight stardust galaxy universe planet jupiter saturn thunder storm lightning blizzard
    hurricane tornado volcano mountain island forest garden ocean river america canada england london paris berlin
    tokyo japan korea australia california florida texas hawaii newyork chicago boston vegas scotland thailand
    vietnam portugal brazil juventus everton tottenham warcraft starcraft doraemon godzilla garfield pikachu snoopy
    mickey minnie tigger scooby simpsons gandalf sherlock hannibal spartan gladiator excalibur metallica slipknot
    nirvana beatles eminem blackpink bangtan samantha stephanie melissa amanda andrea angela hannah maggie natalie
    natasha sabrina sandra sarah sophie victoria veronica vanessa virginia william richard robert patrick brandon
    benjamin christopher gabriel jackson jeremy jason kevin steven vincent vladimir alexandra austin tyler taylor
    merdeka selangor johor penang melaka sabah sarawak bintang bahagia kucing harimau durian rendang sambal abang
    kakak ibuku ayahku keluarga sahabat selamat bolasepak harimaumalaya manutd maverick bigdaddy marlboro dolphins
    metallic creative airborne brooklyn blink snowball explorer guinness michigan carolina snickers poohbear
    spitfire westside security scarface stargate cherokee passport bulldogs wildcats logitech motorola patriots
    colorado valentin spiderma pearljam predator panthers cardinal loverboy electric darkside wolfpack hercules
    pussycat airplane chocolat stingray firebird zeppelin greenday hellfire fireball darkstar pavilion swimming
    precious icecream swordfish rockstar airforce bluebird wrangler longhorn atlantis lonewolf valentina babydoll
    WORDS;

// Three neighbours in one of these are a pattern, forwards or backwards: the
// alphabet, the numbers, and the keys beside or below each other
const PASSWORD_ROWS = [
    '012345678901', '00112233445566778899', '147258369', '159357', '159753', 'abcdefghijklmnopqrstuvwxyz',
    'a1b2c3d4e5f6g7h8i9', 'qwertyuiop', 'asdfghjkl', 'zxcvbnm', 'qweasdzxc', 'qwaszx', '1q2w3e4r5t6y7u8i9o0p',
    'q1w2e3r4t5y6u7i8o9p0', '1qaz2wsx3edc4rfv5tgb6yhn7ujm8ik9ol0p', '!@#$%^&*()',
];

// "P@ssw0rd" is still "password". An l looks like a 1, so both are read as an i.
const LOOKALIKES = [
    '@' => 'a', '4' => 'a', '3' => 'e', '1' => 'i', '!' => 'i', 'l' => 'i', '0' => 'o', '5' => 's', '$' => 's', '7' => 't',
];

// What can be wrong. The page shows the same words while somebody types.
const PASSWORD_ERROR_MESSAGES = [
    'short_password'    => 'Your password needs at least ' . PASSWORD_MIN_LENGTH . ' characters.',
    'long_password'     => 'Your password can have ' . PASSWORD_MAX_BYTES . ' characters at most.',
    'common_password'   => 'Many people use passwords like this. Please add a word or two.',
    'pattern_password'  => 'Patterns like 12345 are easy to guess. Please add a word or two.',
    'personal_password' => 'Your name and email are easy to guess. Please add a word or two.',
    'password_mismatch' => 'Passwords do not match.',
];

// Which of these is wrong with a new password? null when it's fine. $about is
// what we know about the person: name, business and email.
// The page uses the same rule (checkPassword in assets/js/forms.js).
function newPasswordError(string $password, array $about): ?string
{
    $length = mb_strlen($password);
    $why    = easyParts($password, implode(' ', $about));
    $rest   = count(array_keys($why, ''));
    $easy   = count($why) - $rest;

    // Mostly easy to guess? Then this comes first: more of the same won't help.
    $isMostlyEasy = $easy >= 6 && $easy > $rest;
    if ($rest < PASSWORD_MIN_REST && ($isMostlyEasy || $length >= PASSWORD_MIN_LENGTH)) {
        $sizes = [];
        foreach (['common_password', 'pattern_password', 'personal_password'] as $code) {
            $sizes[$code] = count(array_keys($why, $code));
        }
        arsort($sizes);
        return array_key_first($sizes);
    }

    if ($length < PASSWORD_MIN_LENGTH) {
        return 'short_password';
    }
    return strlen($password) > PASSWORD_MAX_BYTES ? 'long_password' : null;
}

// Goes through a password character by character: why is this one easy to guess?
// '' means that it isn't.
// The page has the same function (easyParts in assets/js/forms.js).
function easyParts(string $password, string $about): array
{
    // A longer one is refused anyway
    $typed = array_map('mb_strtolower', mb_str_split(mb_substr($password, 0, PASSWORD_MAX_BYTES)));
    $plain = array_map('plainLetter', $typed);
    $why   = array_fill(0, count($typed), '');

    $mark = function (int $start, int $length, string $code) use (&$why) {
        for ($i = $start; $i < $start + $length; $i++) {
            $why[$i] = $why[$i] ?: $code;
        }
    };
    $markWords = function (array $words, string $code) use ($plain, $mark) {
        foreach ($words as $word) {
            $word = array_map('plainLetter', mb_str_split($word));
            foreach (array_keys($plain) as $i) {
                if (array_slice($plain, $i, count($word)) === $word) {
                    $mark($i, count($word), $code);
                }
            }
        }
    };

    $markWords(COMMON_PASSWORDS, 'common_password');

    // The only word, whatever numbers and signs are around it
    $isLetter = fn(string $one): bool => preg_match('/^\p{L}/u', $one) === 1;
    if (str_contains(' ' . commonWords() . ' ', ' ' . implode('', array_filter($typed, $isLetter)) . ' ')) {
        foreach (array_keys(array_filter($typed, $isLetter)) as $i) {
            $mark($i, 1, 'common_password');
        }
    }

    // Three at a time: "123" or "qwe", "aaa", and what was there before
    $rows = passwordRows();
    $seen = [];
    for ($i = 0; $i < count($typed) - 2; $i++) {
        $three = $typed[$i] . $typed[$i + 1] . $typed[$i + 2];
        if (str_contains($rows, $three) || $three === str_repeat($typed[$i], 3) || isset($seen[$three])) {
            $mark($i, 3, 'pattern_password');
        }
        $seen[$three] = true;

        // A year, because "word + year" is the next thing to try
        if (preg_match('/^(19|20)\d\d$/', implode('', array_slice($typed, $i, 4)))) {
            $mark($i, 4, 'pattern_password');
        }
    }

    // "Emily Tan" and "emily99@gmail.com": Emily, Tan, gmail, com
    preg_match_all('/[\p{L}\p{M}]{3,}|\p{N}{3,}/u', $about, $words);
    $markWords($words[0] ?? [], 'personal_password');

    return $why;
}

function plainLetter(string $letter): string
{
    $letter = mb_strtolower($letter);
    return LOOKALIKES[$letter] ?? $letter;
}

// With one space between them
function commonWords(): string
{
    return preg_replace('/\s+/', ' ', trim(COMMON_WORDS));
}

// All rows in one text, then backwards. Nobody can type a new line into a
// password, so nothing matches across the end of a row.
function passwordRows(): string
{
    $rows = implode("\n", PASSWORD_ROWS);
    return $rows . "\n" . strrev($rows);
}

// The same rules for the page (data-rules, see checkPassword in assets/js/forms.js)
function passwordRules(): string
{
    return (string) json_encode([
        'minLength' => PASSWORD_MIN_LENGTH,
        'maxBytes'  => PASSWORD_MAX_BYTES,
        'minRest'   => PASSWORD_MIN_REST,
        'words'     => COMMON_PASSWORDS,
        'alone'     => commonWords(),
        'rows'      => passwordRows(),
        'signs'     => LOOKALIKES,
        'messages'  => PASSWORD_ERROR_MESSAGES,
    ]);
}

// A new password, and the same once more: for sign-up, My Account and Reset
// Password. Section 6 in forms.js brings the list and the strength to life.
// $about is only needed where the form doesn't ask for the name and email itself.
// $look is 'full' in My Account. 'short' is for Reset Password: the list in fewer
// words, and nothing about the second password until it's the same. 'quiet' is for
// the sign-up pages with their little room: the short list too, but at first there
// is only one line of help, and the rest opens when somebody comes to the field.
function newPasswordFields(
    string $name,
    string $label,
    array $about = [],
    string $look = 'full',
    ?string $confirmLabel = null
): void {
    $isQuiet = $look === 'quiet';
    $isShort = $look !== 'full';
    $min   = PASSWORD_MIN_LENGTH;
    $tip   = 'Two or three random words work well.';
    $lines = [
        'length'   => "At least $min characters",
        'common'   => $isShort ? 'Avoid common passwords' : 'Not common, like “password” or “12345”',
        'personal' => $isShort ? 'Different from your name and email' : 'Not your name or email',
    ];

    $confirm = 'confirm' . ucfirst($name);
    ?>
    <div class="form-field<?php echo $isQuiet ? ' is-quiet' : ''; ?>">
        <label class="field-label" for="<?php echo $name; ?>"><?php echo $label; ?></label>
        <div class="password-wrap">
            <input
                type="password"
                id="<?php echo $name; ?>"
                name="<?php echo $name; ?>"
                class="field"
                autocomplete="new-password"
                minlength="<?php echo $min; ?>"
                required
                aria-describedby="<?php echo "{$name}Rules {$name}Note {$name}Error"; ?>"
                data-rules="<?php echo e(passwordRules()); ?>"
                data-about="<?php echo e(implode(' ', $about)); ?>"
            >
            <?php echo eyeButton(); ?>
        </div>
        <p class="strength" hidden>
            <span></span><span></span><span></span><span></span>
            <b>Strength</b>
        </p>
        <ul id="<?php echo $name; ?>Rules" class="password-rules">
            <?php foreach ($lines as $rule => $line): ?>
                <li data-rule="<?php echo $rule; ?>"><span class="visually-hidden">Not yet:</span> <?php echo $line; ?></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($isQuiet): ?>
            <span id="<?php echo $name; ?>Note" class="field-note" data-tip="<?php echo $tip; ?>">Use at least <?php echo $min; ?> characters.</span>
        <?php else: ?>
            <span id="<?php echo $name; ?>Note" class="field-note"><?php echo $tip; ?></span>
        <?php endif; ?>
        <span id="<?php echo $name; ?>Error" class="field-error"></span>
    </div>

    <div class="form-field">
        <label class="field-label" for="<?php echo $confirm; ?>"><?php echo $confirmLabel ?? "Confirm $label"; ?></label>
        <div class="password-wrap">
            <input
                type="password"
                id="<?php echo $confirm; ?>"
                name="<?php echo $confirm; ?>"
                class="field"
                autocomplete="new-password"
                required
                aria-describedby="<?php echo "{$confirm}Note {$confirm}Error"; ?>"
            >
            <?php echo eyeButton(); ?>
        </div>
        <span
            id="<?php echo $confirm; ?>Note"
            class="field-note"
            role="status"
            data-different="<?php echo $look === 'short' ? '' : 'Not the same yet.'; ?>"
        ></span>
        <span id="<?php echo $confirm; ?>Error" class="field-error"></span>
    </div>
    <?php
}

// The eye at the end of every password field. It's there once forms.js runs.
function eyeButton(): string
{
    return '<button type="button" aria-label="Show password" hidden>' . icon('eye') . icon('eye-off') . '</button>';
}

// How a password is stored: slowly on purpose, so that nobody can try millions
// of guesses if the database ever leaks. The cost is fixed because PHP's own
// default depends on its version (12 instead of 10 from PHP 8.4 on), and then
// checking a password would not take equally long for every account.
const PASSWORD_COST = 10;

function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => PASSWORD_COST]);
}
