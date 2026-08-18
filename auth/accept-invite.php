<?php
require_once __DIR__ . '/config/config.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$stmt = db()->prepare('SELECT * FROM invitations WHERE token = ? AND accepted_at IS NULL');
$stmt->execute([$token]);
$invite = $stmt->fetch();

if (!$invite) {
    die('This invite link is invalid or has already been used.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$name || strlen($password) < 8) {
        $error = 'Enter your name and a password of at least 8 characters.';
    } else {
        $existing = db()->prepare('SELECT id FROM users WHERE email = ?');
        $existing->execute([$invite['email']]);
        if ($existing->fetch()) {
            $error = 'An account with this email already exists. Please log in instead.';
        } else {
            db()->prepare('INSERT INTO users (company_id, name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
                ->execute([$invite['company_id'], $name, $invite['email'], password_hash($password, PASSWORD_DEFAULT), $invite['role']]);
            db()->prepare('UPDATE invitations SET accepted_at = NOW() WHERE id = ?')->execute([$invite['id']]);
            flash('success', 'Account created — you can now log in.');
            redirect('login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Accept Invite · <?= APP_NAME ?></title>
<style>
  body { font-family: Arial, sans-serif; background: #eef3fc; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
  .card { background: #fff; padding: 2rem; border-radius: 12px; max-width: 380px; width: 100%; box-shadow: 0 2px 10px rgba(0,0,0,.06); }
  h1 { font-size: 1.3rem; margin: 0 0 .3rem; }
  p.sub { color: #6b6b6b; font-size: .9rem; margin: 0 0 1.3rem; }
  label { font-size: .8rem; font-weight: 600; color: #6b6b6b; display: block; margin-bottom: .3rem; }
  input { width: 100%; padding: .6rem .75rem; border: 1px solid #dde6f5; border-radius: 8px; margin-bottom: 1rem; font-size: .95rem; box-sizing: border-box; }
  button { width: 100%; padding: .7rem; background: #1a73e8; color: #fff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; }
  .error { background: #fbe9e9; color: #d64545; padding: .6rem .8rem; border-radius: 8px; font-size: .85rem; margin-bottom: 1rem; }
</style>
</head>
<body>
  <div class="card">
    <h1>Join <?= e($invite['email']) ?>'s team</h1>
    <p class="sub">You've been invited as <?= e(ucfirst($invite['role'])) ?>. Set your name and password to accept.</p>
    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <label for="name">Full name</label>
      <input id="name" name="name" required>
      <label for="password">Password</label>
      <input id="password" name="password" type="password" minlength="8" required>
      <button type="submit">Accept invite</button>
    </form>
  </div>
</body>
</html>