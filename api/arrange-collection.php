<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, answerJson()
require_once __DIR__ . '/../includes/lifecycle.php';   // the rules
/** @var mysqli $conn */

// How a finished repair gets back to its owner ("Arrange collection" in Messages and on My
// requests). Both can use it, for their own request. "based_on" is the arrangement that their
// page shows, 0 for none, and "step" what they do with it:
//
//   propose    how they would like it, with a message: the first proposal, or another one in
//              place of the last
//   confirm    the other one's proposal is fine
//   dispatch   the expert has given it to the courier: its name and the tracking number
answerJson(function () use ($conn): array {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new Refusal('This only takes forms.', 405);
    }
    [$role, $userId] = chatUser();
    $requestId = (int) ($_POST['request_id'] ?? 0);
    $basedOn   = (int) ($_POST['based_on'] ?? 0);
    $step      = $_POST['step'] ?? 'propose';
    $check     = function (array $mistakes): void {
        $mistakes = array_filter($mistakes);
        if ($mistakes) {
            throw new Refusal(current($mistakes), 422, ['errors' => $mistakes]);
        }
    };
    $text = fn(string $what, string $empty, int $length): ?string => match (true) {
        $what === ''                 => $empty,
        mb_strlen($what) > $length   => 'Please use up to ' . number_format($length) . ' characters.',
        default                      => null,
    };

    if ($step === 'propose') {
        $method  = sentText('method');
        $date    = sentText('preferred_date');
        $message = sentText('message');
        $key     = sentKey($_POST['send_key'] ?? null);
        if (!isset(COLLECTION_METHODS[$method]) || $key === null) {
            throw new Refusal('Invalid request', 400);
        }
        $check([
            'preferred_date' => $date !== '' && !isComingDate($date) ? 'Please choose today or a later date.' : null,
            'message'        => $text($message, 'Please write a short message.', COLLECTION_LENGTH),
        ]);
        proposeCollection($conn, $role, $userId, $requestId, $basedOn, $method, $date ?: null, $message, $key);
    } elseif ($step === 'confirm') {
        confirmCollection($conn, $role, $userId, $requestId, $basedOn);
    } elseif ($step === 'dispatch') {
        $expertId = sentBy('expert');
        $courier  = sentText('courier_name');
        $number   = sentText('tracking_number');
        $check([
            'courier_name'    => $text($courier, 'Please say which courier has it.', COURIER_LENGTH),
            'tracking_number' => $text($number, 'Please enter the tracking number.', COURIER_LENGTH),
        ]);
        dispatchItem($conn, $expertId, $requestId, $basedOn, $courier, $number);
    } else {
        throw new Refusal('Invalid request', 400);
    }
    return ['success' => true];
});
