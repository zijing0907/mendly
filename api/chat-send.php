<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/chat.php';
/** @var mysqli $conn */

// Sends a message, as JSON: {"text": "...", "conversation_id": 7}, or a "target_id" (the
// other one's number) in place of the conversation if there may be none yet. "request_id" is
// the repair it is about, if it is about one. "send_key" makes another try safe: a message
// with the same key is only saved once (see saveMessage).

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
  http_response_code(401);
  echo json_encode(['error' => 'Not logged in']);
  exit;
}

$userId = (int) $_SESSION['user_id'];
$role   = $_SESSION['role'] === 'expert' ? 'expert' : 'customer';

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$text           = is_string($input['text'] ?? null) ? trim($input['text']) : '';
$conversationId = (int) ($input['conversation_id'] ?? 0);
$targetId       = (int) ($input['target_id'] ?? 0); // only needed when starting a brand-new conversation
$requestId      = (int) ($input['request_id'] ?? 0);

if ($text === '') {
  http_response_code(400);
  echo json_encode(['error' => 'Message text required']);
  exit;
}

if ($conversationId) {
  // Sending into an existing conversation — confirm the user actually owns it.
  $ownerCol = $role === 'customer' ? 'customer_id' : 'expert_id';
  $checkStmt = prepareOrFail($conn, "SELECT customer_id, expert_id FROM conversations WHERE conversation_id = ? AND $ownerCol = ?");
  mysqli_stmt_bind_param($checkStmt, 'ii', $conversationId, $userId);
  mysqli_stmt_execute($checkStmt);
  $checkResult = mysqli_stmt_get_result($checkStmt);
  if (!($pair = mysqli_fetch_assoc($checkResult))) {
    http_response_code(403);
    echo json_encode(['error' => 'Not your conversation']);
    exit;
  }
  ['customer_id' => $customerId, 'expert_id' => $expertId] = $pair;
} else {
  // Starting a new conversation. A customer can write to any approved expert
  // (e.g. "message this expert" from a service page), an expert only to a
  // customer who sent them a repair request: otherwise anybody who signs up
  // as an expert could write to every customer and see their names.
  if (!$targetId) {
    http_response_code(400);
    echo json_encode(['error' => 'conversation_id or target_id required']);
    exit;
  }
  $customerId = $role === 'customer' ? $userId : $targetId;
  $expertId   = $role === 'expert'   ? $userId : $targetId;

  if ($role === 'customer') {
    $allowedStmt = prepareOrFail($conn, "SELECT expert_id FROM experts WHERE expert_id = ? AND approval_status = 'approved'");
    mysqli_stmt_bind_param($allowedStmt, 'i', $expertId);
  } else {
    $allowedStmt = prepareOrFail($conn, "SELECT rq.request_id FROM repair_requests rq
                                           JOIN services s ON s.service_id = rq.service_id
                                          WHERE rq.customer_id = ? AND s.expert_id = ? LIMIT 1");
    mysqli_stmt_bind_param($allowedStmt, 'ii', $customerId, $expertId);
  }
  mysqli_stmt_execute($allowedStmt);
  if (!mysqli_fetch_assoc(mysqli_stmt_get_result($allowedStmt))) {
    // The same answer for an account that doesn't exist, so it says nothing about who does
    http_response_code(403);
    echo json_encode(['error' => $role === 'customer'
      ? 'This expert is not available'
      : 'You can only write to customers who sent you a request']);
    exit;
  }
}

// A message can only be about a repair that the two have together
if ($requestId && !isTheirRequest($conn, $requestId, (int) $customerId, (int) $expertId)) {
  http_response_code(403);
  echo json_encode(['error' => 'Not your request']);
  exit;
}

answerJson(fn(): array => inTransaction($conn, function () use ($conn, $conversationId, $customerId, $expertId, $role, $userId, $text, $requestId, $input): array {
  // Reuses the existing conversation if this pair already has one.
  $conversationId = $conversationId ?: conversationOf($conn, (int) $customerId, (int) $expertId);
  [$messageId] = saveMessage($conn, $conversationId, [
    'sender_type' => $role,
    'sender_id'   => $userId,
    'text'        => $text,
    'request_id'  => $requestId ?: null,
    'send_key'    => sentKey($input['send_key'] ?? null),
  ]);
  return [
    'conversation_id' => $conversationId,
    'message_id'      => $messageId,
    'sent_at'         => date('c'),
  ];
}));
