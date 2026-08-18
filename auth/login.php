<?php
require_once __DIR__ . '/../config/config.php';

if (is_logged_in()) {
    redirect('dashboard/index.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        redirect('dashboard/index.php');
    } else {
        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log in · <?= APP_NAME ?></title>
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
    max-width: 360px;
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
    margin: 0 0 1.2rem;
    text-align: center;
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

  .auth-links {
    text-align: center;
    margin-top: 1.2rem;
    font-size: .85rem;
    color: var(--ink-soft);
    display: flex;
    justify-content: center;
    gap: .5rem;
    flex-wrap: wrap;
  }
</style>
</head>
<body>
  <div class="auth-box">
    <div class="auth-box__brand">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
    </div>
    <h1><?= e(APP_NAME) ?></h1>
    <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div class="form-group">
        <label for="email">Email</label>
        <input class="input" type="email" id="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input class="input" type="password" id="password" name="password" required>
      </div>
      <button class="btn" type="submit">Log in</button>
    </form>
    <div class="auth-links">
      <a href="forgot-password.php">Forgot password?</a>
      <span>&middot;</span>
      <a href="register.php">Create account</a>
    </div>
  </div>
</body>
</html>