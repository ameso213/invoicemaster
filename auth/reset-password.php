<?php
require_once __DIR__ . '/../config/config.php';

$token = $_GET['token'] ?? '';
$error = '';

$stmt = db()->prepare('SELECT id FROM users WHERE reset_token = ? AND reset_token_expires > NOW()');
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    $error = 'This reset link is invalid or has expired.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $password = $_POST['password'] ?? '';
    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        db()->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_token_expires = NULL WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        flash('success', 'Password updated. Please log in.');
        redirect('auth/login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset password · <?= APP_NAME ?></title>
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
    margin-bottom: 0;
  }
  .alert--error {
    background: #fdecea;
    color: var(--danger);
    border: 1px solid #f6c6c1;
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

  .auth-box__back {
    text-align: center;
    margin-top: 1.2rem;
    font-size: .84rem;
    color: var(--ink-soft);
  }
</style>
</head>
<body>
  <div class="auth-box">
    <div class="auth-box__brand">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
    </div>
    <h1>Choose a new password</h1>
    <p class="auth-box__sub">Enter a new password for your account.</p>

    <?php if ($error): ?>
      <div class="alert alert--error"><?= e($error) ?></div>
      <div class="auth-box__back"><a href="<?= BASE_URL ?>auth/forgot-password.php">Request a new reset link</a></div>
    <?php else: ?>
      <form method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="form-group">
          <label for="password">New password</label>
          <input class="input" type="password" id="password" name="password" required minlength="6">
        </div>
        <button class="btn" type="submit">Update password</button>
      </form>
      <div class="auth-box__back"><a href="<?= BASE_URL ?>auth/login.php">Back to login</a></div>
    <?php endif; ?>
  </div>
</body>
</html>