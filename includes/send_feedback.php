<?php
// includes/send_feedback.php
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $name = isset($_POST['name']) ? strip_tags(trim($_POST['name'])) : '';
    $rawMessage = isset($_POST['message']) ? trim($_POST['message']) : '';

    // Basic validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid email format']);
        exit;
    }

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Name cannot be empty']);
        exit;
    }

    if (empty($rawMessage)) {
        echo json_encode(['status' => 'error', 'message' => 'Message cannot be empty']);
        exit;
    }

    $cfg = getMailerConfig();
    $fromName = $cfg['from_name'] ?: 'CPT League Player Feedback';
    $toEmail = trim((string) ($_ENV['FEEDBACK_TO_EMAIL'] ?? $_SERVER['FEEDBACK_TO_EMAIL'] ?? '')) ?: 'mpvignesh2107@gmail.com';

    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $safeMessage = nl2br(htmlspecialchars($rawMessage, ENT_QUOTES, 'UTF-8'));

    $bodyContent = "I am {$safeName}<br><br>";
    $bodyContent .= "Email: {$safeEmail}<br><br>";
    $bodyContent .= "Message:<br>{$safeMessage}";

    $sent = sendSmtpEmail([
        'to' => $toEmail,
        'replyToEmail' => $email,
        'replyToName' => $name,
        'fromName' => $fromName,
        'subject' => 'CPT League Player Suggestion / Problem',
        'htmlBody' => $bodyContent,
        'altBody' => "I am {$name}\n\nEmail: {$email}\n\nMessage:\n{$rawMessage}",
        'context' => 'send_feedback',
    ]);

    if ($sent) {
        echo json_encode(['status' => 'success', 'message' => 'Message sent successfully']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Message could not be sent. Please try again later.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?>