<?php
function send_invite_email(string $email, string $token, string $companyName, string $role): bool
{
    $acceptLink = BASE_URL . 'accept-invite.php?token=' . urlencode($token);
    $subject = "You're invited to join {$companyName} on " . APP_NAME;

    $body = '
    <div style="font-family:Arial,sans-serif;max-width:480px;margin:0 auto;">
        <h2 style="color:#1a73e8;">You\'ve been invited</h2>
        <p>You\'ve been invited to join <strong>' . htmlspecialchars($companyName) . '</strong> on ' . APP_NAME . ' as a <strong>' . htmlspecialchars(ucfirst($role)) . '</strong>.</p>
        <p style="margin:24px 0;">
            <a href="' . $acceptLink . '" style="background:#1a73e8;color:#fff;padding:12px 22px;border-radius:6px;text-decoration:none;font-weight:600;">Accept invite</a>
        </p>
        <p style="color:#6b6b6b;font-size:13px;">Or copy this link: ' . $acceptLink . '</p>
        <p style="color:#6b6b6b;font-size:13px;">This link expires in 7 days. If you weren\'t expecting this, you can ignore it.</p>
    </div>';

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: " . APP_NAME . " <no-reply@" . parse_url(BASE_URL, PHP_URL_HOST) . ">\r\n";

    return mail($email, $subject, $body, $headers);
}