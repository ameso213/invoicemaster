<?php
require_once __DIR__ . '/../config/config.php';

$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');

    $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    // Always show the same message, whether or not the email exists.
    if ($user) {
        $token = bin2hex(random_bytes(32));
        db()->prepare('UPDATE users SET reset_token = ?, reset_token_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?')
            ->execute([$token, $user['id']]);

        // TODO: send $token via email/SMS. For local dev, log it.
        error_log("Password reset token for {$email}: {$token}");
    }

    $notice = 'If that email is registered, a reset link has been sent.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot password · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=JetBrains+Mono:wght@400;500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  :root {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --brand-blue-dark: #1558b0;
    --brand-blue-tint: #e8f0fe;
    --brand-orange: #ffa726;
    --success: #1e9e6a;
    --danger: #d64545;
    --line: #dde6f5;
    --radius: 12px;
  }

  * { box-sizing: border-box; }

  body {
    margin: 0;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: var(--bg);
    color: var(--ink);
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    padding: 1rem;
  }
  a { color: var(--brand-blue); text-decoration: none; }
  a:hover { text-decoration: underline; }

  .auth-box {
    width: 100%;
    max-width: 380px;
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 2rem;
  }
  .auth-box__brand {
    display: flex;
    justify-content: center;
    margin-bottom: 1.4rem;
  }
  .brand-logo { max-height: 32px; max-width: 100%; object-fit: contain; display: block; }

  .auth-box h1 {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.2rem;
    margin: 0 0 .3rem;
    text-align: center;
  }
  .auth-box__sub {
    color: var(--ink-soft);
    font-size: .87rem;
    text-align: center;
    margin: 0 0 1.5rem;
  }

  .form-group { margin-bottom: 1.1rem; }
  .form-group label {
    display: block;
    font-size: .82rem;
    font-weight: 600;
    color: var(--ink);
    margin-bottom: .4rem;
  }
  .input {
    width: 100%;
    padding: .6rem .8rem;
    border-radius: 8px;
    border: 1px solid var(--line);
    background: var(--bg);
    font-family: 'Inter', sans-serif;
    font-size: .87rem;
    color: var(--ink);
  }
  .input:focus { outline: none; border-color: var(--brand-blue); background: var(--surface); }

  .alert {
    padding: .75rem 1rem;
    border-radius: 8px;
    font-size: .87rem;
    font-weight: 500;
    margin-bottom: 1.1rem;
  }
  .alert--success {
    background: #e6f6ee;
    color: var(--success);
    border: 1px solid #bfe8d3;
  }

  .btn {
    display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
    width: 100%;
    padding: .65rem 1.1rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .87rem;
    cursor: pointer; transition: background .15s ease;
    margin-top: .4rem;
  }
  .btn:hover { background: var(--brand-blue-dark); }

  .auth-links {
    text-align: center;
    margin-top: 1.2rem;
    font-size: .85rem;
    color: var(--ink-soft);
  }
</style>
</head>
<body>
  <div class="auth-box">
    <div class="auth-box__brand">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
    </div>
    <h1>Reset your password</h1>
    <p class="auth-box__sub">Enter your email and we'll send you a reset link.</p>

    <?php if ($notice): ?><div class="alert alert--success"><?= e($notice) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div class="form-group">
        <label for="email">Email</label>
        <input class="input" type="email" id="email" name="email" required>
      </div>
      <button class="btn" type="submit">Send reset link</button>
    </form>
    <div class="auth-links"><a href="login.php">Back to login</a></div>
  </div>
</body>
</html>