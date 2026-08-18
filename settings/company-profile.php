<?php
/**
 * SCHEMA / HELPER ASSUMPTIONS — adjust to match your actual codebase:
 *
 *  users table:        id, name, email, password_hash, company_id, role ('admin'|'member'), created_at
 *  companies table:    id, name, address, phone, email, logo_path,
 *                       currency, date_format, invoice_prefix, tax_rate, fiscal_year_start_month,
 *                       accent_color (hex string), density ('comfortable'|'compact')
 *                       (all of the above except id/name/address/phone/email/logo_path are new columns —
 *                       add them via migration if missing)
 *  invitations table:  id, company_id, email, role, token, invited_by, created_at, accepted_at (nullable)
 *
 *  Helper expected but not defined here: send_invite_email($email, $token, $companyName, $role)
 *  — wire this to your existing mail layer. It's called but safely no-ops if undefined.
 */

ob_start();

require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$companyId = $user['company_id'];

// Only admins manage settings. Adjust the role check if your roles differ.
if (($user['role'] ?? 'member') !== 'admin') {
    flash('error', 'You do not have access to Settings.');
    redirect('dashboard/index.php');
}

$stmt = db()->prepare('SELECT * FROM companies WHERE id = ?');
$stmt->execute([$companyId]);
$company = $stmt->fetch();

$error = '';
$activeTab = 'company';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $formType = $_POST['form_type'] ?? '';
    $activeTab = match ($formType) {
        'invite', 'update_role', 'remove_user', 'resend_invite', 'cancel_invite' => 'users',
        'preferences' => 'preferences',
        'appearance' => 'appearance',
        default => 'company',
    };

    if ($formType === 'company') {
        $name = trim($_POST['name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $logoPath = $company['logo_path'];

        if (!$name) {
            $error = 'Company name is required.';
        } else {
            if (!empty($_FILES['logo']['name'])) {
                $allowed = ['image/png', 'image/jpeg', 'image/webp'];
                $mime = mime_content_type($_FILES['logo']['tmp_name']);
                if (in_array($mime, $allowed, true) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
                    $filename = 'company_' . $companyId . '_' . time() . '.' . $ext;
                    $dest = __DIR__ . '/../uploads/company_logo/' . $filename;
                    if (move_uploaded_file($_FILES['logo']['tmp_name'], $dest)) {
                        $logoPath = 'uploads/company_logo/' . $filename;
                    }
                } else {
                    $error = 'Logo must be a PNG, JPEG, or WEBP image.';
                }
            }

            if (!$error) {
                db()->prepare('UPDATE companies SET name=?, address=?, phone=?, email=?, logo_path=? WHERE id=?')
                    ->execute([$name, $address, $phone, $email, $logoPath, $companyId]);
                flash('success', 'Company profile updated.');
                redirect('settings/company-profile.php#company');
            }
        }
    } elseif ($formType === 'preferences') {
        $currency = trim($_POST['currency'] ?? 'USD');
        $dateFormat = trim($_POST['date_format'] ?? 'Y-m-d');
        $invoicePrefix = trim($_POST['invoice_prefix'] ?? '');
        $taxRate = $_POST['tax_rate'] !== '' ? (float) $_POST['tax_rate'] : 0;
        $fiscalStart = (int) ($_POST['fiscal_year_start_month'] ?? 1);

        db()->prepare('UPDATE companies SET currency=?, date_format=?, invoice_prefix=?, tax_rate=?, fiscal_year_start_month=? WHERE id=?')
            ->execute([$currency, $dateFormat, $invoicePrefix, $taxRate, $fiscalStart, $companyId]);
        flash('success', 'Preferences updated.');
        redirect('settings/company-profile.php#preferences');
    } elseif ($formType === 'appearance') {
        $accentColor = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['accent_color'] ?? '') ? $_POST['accent_color'] : '#1a73e8';
        $density = in_array($_POST['density'] ?? '', ['comfortable', 'compact'], true) ? $_POST['density'] : 'comfortable';

        db()->prepare('UPDATE companies SET accent_color=?, density=? WHERE id=?')
            ->execute([$accentColor, $density, $companyId]);
        flash('success', 'Appearance updated.');
        redirect('settings/company-profile.php#appearance');
    } elseif ($formType === 'invite') {
        $inviteEmail = trim($_POST['invite_email'] ?? '');
        $inviteRole = in_array($_POST['invite_role'] ?? '', ['admin', 'member'], true) ? $_POST['invite_role'] : 'member';

        if (!filter_var($inviteEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address to invite.';
        } else {
            $existing = db()->prepare('SELECT id FROM users WHERE email = ? AND company_id = ?');
            $existing->execute([$inviteEmail, $companyId]);
            $pending = db()->prepare('SELECT id FROM invitations WHERE email = ? AND company_id = ? AND accepted_at IS NULL');
            $pending->execute([$inviteEmail, $companyId]);

            if ($existing->fetch()) {
                $error = 'That person is already a member.';
            } elseif ($pending->fetch()) {
                $error = 'An invite is already pending for that email.';
            } else {
                $token = bin2hex(random_bytes(32));
                db()->prepare('INSERT INTO invitations (company_id, email, role, token, invited_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
                    ->execute([$companyId, $inviteEmail, $inviteRole, $token, $user['id']]);
                if (function_exists('send_invite_email')) {
                    send_invite_email($inviteEmail, $token, $company['name'] ?? APP_NAME, $inviteRole);
                }
                flash('success', 'Invite sent to ' . $inviteEmail . '.');
                redirect('settings/company-profile.php#users');
            }
        }
    } elseif ($formType === 'resend_invite') {
        $inviteId = (int) ($_POST['invite_id'] ?? 0);
        $inv = db()->prepare('SELECT * FROM invitations WHERE id = ? AND company_id = ? AND accepted_at IS NULL');
        $inv->execute([$inviteId, $companyId]);
        if ($invite = $inv->fetch()) {
            $token = bin2hex(random_bytes(32));
            db()->prepare('UPDATE invitations SET token=?, created_at=NOW() WHERE id=?')->execute([$token, $inviteId]);
            if (function_exists('send_invite_email')) {
                send_invite_email($invite['email'], $token, $company['name'] ?? APP_NAME, $invite['role']);
            }
            flash('success', 'Invite resent.');
        }
        redirect('settings/company-profile.php#users');
    } elseif ($formType === 'cancel_invite') {
        $inviteId = (int) ($_POST['invite_id'] ?? 0);
        db()->prepare('DELETE FROM invitations WHERE id = ? AND company_id = ?')->execute([$inviteId, $companyId]);
        flash('success', 'Invite cancelled.');
        redirect('settings/company-profile.php#users');
    } elseif ($formType === 'update_role') {
        $memberId = (int) ($_POST['user_id'] ?? 0);
        $newRole = in_array($_POST['role'] ?? '', ['admin', 'member'], true) ? $_POST['role'] : 'member';

        if ($memberId === (int) $user['id']) {
            $error = "You can't change your own role.";
        } else {
            $check = db()->prepare('SELECT id FROM users WHERE id = ? AND company_id = ?');
            $check->execute([$memberId, $companyId]);
            if ($check->fetch()) {
                db()->prepare('UPDATE users SET role=? WHERE id=? AND company_id=?')
                    ->execute([$newRole, $memberId, $companyId]);
                flash('success', 'Role updated.');
            }
        }
        redirect('settings/company-profile.php#users');
    } elseif ($formType === 'remove_user') {
        $memberId = (int) ($_POST['user_id'] ?? 0);

        if ($memberId === (int) $user['id']) {
            $error = "You can't remove yourself.";
        } else {
            db()->prepare('DELETE FROM users WHERE id = ? AND company_id = ?')->execute([$memberId, $companyId]);
            flash('success', 'User removed.');
            redirect('settings/company-profile.php#users');
        }
    }
}

$membersStmt = db()->prepare('SELECT id, name, email, role, created_at FROM users WHERE company_id = ? ORDER BY created_at ASC');
$membersStmt->execute([$companyId]);
$members = $membersStmt->fetchAll();

$invitesStmt = db()->prepare('SELECT id, email, role, created_at FROM invitations WHERE company_id = ? AND accepted_at IS NULL ORDER BY created_at DESC');
$invitesStmt->execute([$companyId]);
$pendingInvites = $invitesStmt->fetchAll();

$successMsg = flash('success');
$flashError = flash('error');
$companyName = $company['name'] ?? APP_NAME;
$pageTitle = 'Settings';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));

$currencies = ['USD' => 'USD — US Dollar', 'EUR' => 'EUR — Euro', 'GBP' => 'GBP — British Pound', 'UGX' => 'UGX — Ugandan Shilling', 'KES' => 'KES — Kenyan Shilling', 'NGN' => 'NGN — Nigerian Naira'];
$dateFormats = ['Y-m-d' => '2026-08-15', 'd/m/Y' => '15/08/2026', 'm/d/Y' => '08/15/2026', 'd M Y' => '15 Aug 2026'];
$months = ['1' => 'January', '2' => 'February', '3' => 'March', '4' => 'April', '5' => 'May', '6' => 'June', '7' => 'July', '8' => 'August', '9' => 'September', '10' => 'October', '11' => 'November', '12' => 'December'];
$accentPresets = ['#1a73e8' => 'Blue', '#7c3aed' => 'Violet', '#0d9488' => 'Teal', '#e11d48' => 'Rose', '#ea580c' => 'Orange', '#16a34a' => 'Green'];
$currentAccent = $company['accent_color'] ?? '#1a73e8';
$currentDensity = $company['density'] ?? 'comfortable';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@600;700;800&family=JetBrains+Mono:wght@400;500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
  html, body { width: 100%; height: 100%; border-radius: 0 !important; box-shadow: none !important; background: none; }

  :root {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --brand-blue-dark: #1558b0;
    --brand-blue-tint: #e8f0fe;
    --brand-orange: #ffa726;
    --brand-orange-tint: #fff4e2;
    --success: #1e9e6a;
    --success-tint: #e5f6ee;
    --danger: #d64545;
    --danger-tint: #fbe9e9;
    --line: #dde6f5;
    --radius: 12px;
    --sidebar-w: 240px;
  }

  /* ---------- APPEARANCE: accent, density ---------- */
  :root {
    --brand-blue: <?= e($currentAccent) ?>;
    --brand-blue-dark: <?= e($currentAccent) ?>;
    --brand-blue-tint: color-mix(in srgb, <?= e($currentAccent) ?> 12%, white);
  }

  html[data-density="compact"] .card,
  html[data-density="compact"] .member-row,
  html[data-density="compact"] .field {
    padding-top: .6rem;
    padding-bottom: .6rem;
  }

  body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; background: var(--bg); color: var(--ink); }
  a { color: inherit; text-decoration: none; }

  .app-shell {
    display: flex; align-items: stretch;
    position: fixed; inset: 0;
    background: var(--bg); overflow-y: auto;
    margin: 0 !important; padding: 0 !important;
    scrollbar-width: none; -ms-overflow-style: none;
  }
  .app-shell::-webkit-scrollbar { display: none; }

  /* ---------- SIDEBAR ---------- */
  .sidebar {
    width: var(--sidebar-w);
    background: var(--surface);
    border-right: 1px solid var(--line);
    border-radius: 0 !important;
    box-shadow: none !important;
    margin: 0 !important;
    display: flex;
    flex-direction: column;
    position: fixed;
    top: 0 !important; left: 0 !important; bottom: 0;
    align-self: stretch;
    transform: translateX(-100%);
    transition: transform .2s ease;
    z-index: 40;
    overflow-y: auto;
    scrollbar-width: none; -ms-overflow-style: none;
  }
  .sidebar::-webkit-scrollbar { display: none; }
  .sidebar.open { transform: translateX(0); }
  .sidebar__brand { display: flex; align-items: center; padding: 1.15rem 1.2rem; border-bottom: 1px solid var(--line); }
  .brand-logo { max-height: 34px; max-width: 100%; object-fit: contain; display: block; }
  .sidebar__nav { padding: .75rem; display: flex; flex-direction: column; gap: .15rem; flex: 1; }
  .nav-link {
    display: flex; align-items: center; gap: .65rem;
    padding: .6rem .75rem; border-radius: 8px;
    color: var(--ink-soft); font-size: .89rem; font-weight: 500;
    position: relative; transition: background .12s ease, color .12s ease;
  }
  .nav-link:hover { background: var(--bg); color: var(--ink); }
  .nav-link.active { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .nav-link.active::before {
    content: ""; position: absolute; left: -0.75rem; top: 50%;
    transform: translateY(-50%); width: 3px; height: 18px;
    border-radius: 0 3px 3px 0; background: var(--brand-blue);
  }
  .sidebar__profile { display: flex; align-items: center; gap: .65rem; padding: 1rem 1.2rem; border-top: 1px solid var(--line); }
  .sidebar__profile:hover { background: var(--bg); }
  .profile-avatar {
    width: 34px; height: 34px; border-radius: 50%; background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .82rem; flex-shrink: 0;
  }
  .profile-meta { min-width: 0; }
  .profile-name { font-size: .85rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .profile-sub { font-size: .74rem; color: var(--ink-soft); }

  /* ---------- MOBILE TOPBAR ---------- */
  .topbar {
    display: flex; align-items: center; gap: .75rem;
    padding: .85rem 1.1rem; background: var(--surface);
    border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 20;
  }
  .topbar__brand { display: flex; align-items: center; }
  .topbar__brand .brand-logo { max-height: 28px; }
  .topbar__right { margin-left: auto; display: flex; align-items: center; gap: .6rem; }
  .topbar__avatar {
    width: 32px; height: 32px; border-radius: 50%; background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .8rem; flex-shrink: 0;
  }
  .topbar__menu { background: none; border: none; cursor: pointer; padding: .3rem; display: inline-flex; color: var(--ink); }
  .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(30,35,40,.35); z-index: 30; }
  .sidebar-overlay.open { display: block; }

  /* ---------- MAIN ---------- */
  .main { flex: 1; width: 100%; min-width: 0; }
  .content { max-width: 880px; margin: 0 auto; padding: 1.75rem 1.25rem 3rem; }
  .page-heading { font-family: 'Sora', sans-serif; font-weight: 700; font-size: 1.5rem; margin: 0 0 .2rem; }
  .page-sub { color: var(--ink-soft); font-size: .9rem; margin: 0 0 1.4rem; }

  .alert { padding: .7rem .9rem; border-radius: 8px; margin-bottom: 1.1rem; font-size: .86rem; }
  .alert--error { background: var(--danger-tint); color: var(--danger); border: 1px solid rgba(214,69,69,0.2); }
  .alert--success { background: var(--success-tint); color: var(--success); border: 1px solid rgba(30,158,106,0.2); }

  /* ---------- TABS ---------- */
  .tabs {
    display: flex; gap: .25rem;
    border-bottom: 1px solid var(--line);
    margin-bottom: 1.4rem;
    overflow-x: auto;
    scrollbar-width: none; -ms-overflow-style: none;
  }
  .tabs::-webkit-scrollbar { display: none; }
  .tab-btn {
    display: inline-flex; align-items: center; gap: .45rem;
    padding: .7rem 1rem; font-size: .87rem; font-weight: 600;
    color: var(--ink-soft); background: none; border: none; cursor: pointer;
    border-bottom: 2px solid transparent; white-space: nowrap;
    transition: color .12s ease, border-color .12s ease;
  }
  .tab-btn:hover { color: var(--ink); }
  .tab-btn.active { color: var(--brand-blue); border-bottom-color: var(--brand-blue); }
  .tab-panel { display: none; }
  .tab-panel.active { display: block; }

  /* ---------- CARDS / FORM ---------- */
  .card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 1.4rem; margin-bottom: 1.1rem; }
  .card-heading { font-family: 'Sora', sans-serif; font-weight: 700; font-size: 1rem; margin-bottom: .2rem; }
  .card-subheading { color: var(--ink-soft); font-size: .82rem; margin-bottom: 1.2rem; }

  .field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.05rem 1rem; }
  .field { margin-bottom: 1.05rem; }
  .field-grid .field, .field:last-child { margin-bottom: 0; }
  .field label {
    font-size: .74rem; font-weight: 600; text-transform: uppercase;
    letter-spacing: .06em; color: var(--ink-soft); margin-bottom: .4rem; display: block;
  }
  .field-input, select.field-input {
    width: 100%; padding: .68rem .8rem; border-radius: 8px;
    border: 1px solid var(--line); font-size: .95rem; background: var(--bg);
    font-family: inherit; color: var(--ink); transition: border-color .15s ease, background .15s ease;
  }
  .field-input:focus {
    outline: none; border-color: var(--brand-blue); background: var(--surface);
    box-shadow: 0 0 0 3px rgba(26, 115, 232, 0.14);
  }
  .field-hint { font-size: .78rem; color: var(--ink-soft); margin-top: .35rem; }
  input[type="file"] { width: 100%; font-size: .85rem; color: var(--ink-soft); padding: .5rem 0; }
  .logo-preview { height: 56px; display: block; border-radius: 8px; border: 1px solid var(--line); padding: .3rem; background: var(--bg); }

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .68rem 1.3rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .9rem;
    cursor: pointer; transition: background .15s ease;
  }
  .btn:hover { background: var(--brand-blue-dark); }
  .btn--sm { padding: .45rem .85rem; font-size: .82rem; }
  .btn--secondary { background: var(--surface); color: var(--ink); border: 1px solid var(--line); }
  .btn--secondary:hover { background: var(--bg); }
  .btn--danger { background: var(--danger); color: #fff; }
  .btn--danger:hover { background: #b83a3a; }
  .btn--text-danger { background: none; border: none; color: var(--danger); font-weight: 600; font-size: .82rem; cursor: pointer; padding: .3rem .4rem; }
  .btn--text-danger:hover { text-decoration: underline; }
  .btn--text { background: none; border: none; color: var(--brand-blue); font-weight: 600; font-size: .82rem; cursor: pointer; padding: .3rem .4rem; }
  .btn--text:hover { text-decoration: underline; }

  /* ---------- MEMBERS LIST ---------- */
  .member-row {
    display: flex; align-items: center; gap: .8rem;
    padding: .85rem 0;
    border-bottom: 1px solid var(--line);
  }
  .member-row:last-child { border-bottom: none; }
  .member-avatar {
    width: 38px; height: 38px; border-radius: 50%; background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .9rem; flex-shrink: 0;
    font-family: 'Sora', sans-serif;
  }
  .member-avatar.pending { background: var(--brand-orange); }
  .member-info { min-width: 0; flex: 1; }
  .member-name { font-size: .9rem; font-weight: 600; display: flex; align-items: center; gap: .5rem; }
  .member-email { font-size: .8rem; color: var(--ink-soft); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .member-actions { display: flex; align-items: center; gap: .5rem; flex-shrink: 0; }

  .badge {
    display: inline-flex; align-items: center; padding: .18rem .55rem;
    border-radius: 999px; font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em;
  }
  .badge--admin { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .badge--member { background: var(--bg); color: var(--ink-soft); }
  .badge--pending { background: var(--brand-orange-tint); color: #b5710d; }

  .role-select {
    padding: .35rem .55rem; border-radius: 6px; border: 1px solid var(--line);
    font-size: .8rem; font-family: inherit; background: var(--surface); color: var(--ink);
  }

  .invite-form { display: flex; gap: .7rem; align-items: flex-end; flex-wrap: wrap; }
  .invite-form .field { flex: 1; min-width: 200px; margin-bottom: 0; }
  .invite-form .field--role { flex: 0 0 140px; min-width: 140px; }

  .empty-state { color: var(--ink-soft); font-size: .85rem; padding: .5rem 0; }

  /* ---------- APPEARANCE ---------- */
  .accent-row { display: flex; align-items: center; gap: .7rem; flex-wrap: wrap; }
  .accent-swatch {
    position: relative; width: 34px; height: 34px; border-radius: 50%;
    cursor: pointer; border: 2px solid transparent;
  }
  .accent-swatch input { position: absolute; inset: 0; opacity: 0; margin: 0; cursor: pointer; }
  .accent-swatch__fill { position: absolute; inset: 3px; border-radius: 50%; }
  .accent-swatch input:checked ~ .accent-swatch__fill { inset: 2px; box-shadow: 0 0 0 2px var(--surface), 0 0 0 4px currentColor; }
  .accent-swatch--custom { border: 1.5px dashed var(--line); display: flex; align-items: center; justify-content: center; overflow: hidden; }
  .accent-swatch--custom input[type="color"] { position: absolute; inset: 0; opacity: 0; cursor: pointer; padding: 0; border: none; }

  .density-toggle {
    display: flex; border: 1px solid var(--line); border-radius: 8px; overflow: hidden; width: fit-content;
  }
  .density-toggle label {
    padding: .55rem 1rem; font-size: .84rem; font-weight: 600; color: var(--ink-soft);
    cursor: pointer; position: relative;
  }
  .density-toggle input { position: absolute; opacity: 0; }
  .density-toggle label:not(:last-child) { border-right: 1px solid var(--line); }
  .density-toggle input:checked + span { color: var(--brand-blue); }
  .density-toggle label:has(input:checked) { background: var(--brand-blue-tint); }

  .appearance-preview {
    border: 1px solid var(--line); border-radius: 10px; padding: 1rem 1.1rem;
    background: var(--bg); margin-top: 1.3rem;
    display: flex; align-items: center; gap: .9rem;
  }
  .appearance-preview__dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
  .appearance-preview__text { font-size: .82rem; color: var(--ink-soft); }

  /* ---------- CONFIRM CARD (replaces native confirm()) ---------- */
  .confirm-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(30,35,40,.45);
    z-index: 100;
    align-items: center; justify-content: center;
    padding: 1.25rem;
  }
  .confirm-overlay.open { display: flex; }
  .confirm-card {
    background: var(--surface);
    border-radius: var(--radius);
    padding: 1.4rem;
    width: 100%;
    max-width: 360px;
    box-shadow: 0 12px 32px rgba(20,25,35,.18);
  }
  .confirm-card__icon {
    width: 40px; height: 40px; border-radius: 50%;
    background: var(--danger-tint); color: var(--danger);
    display: flex; align-items: center; justify-content: center;
    margin-bottom: .9rem;
  }
  .confirm-card__title { font-family: 'Sora', sans-serif; font-weight: 700; font-size: 1.02rem; margin-bottom: .35rem; }
  .confirm-card__message { font-size: .87rem; color: var(--ink-soft); margin-bottom: 1.3rem; line-height: 1.45; }
  .confirm-card__actions { display: flex; gap: .6rem; justify-content: flex-end; }

  /* ---------- MOBILE: shrink everything down a notch ---------- */
  @media (max-width: 640px) {
    .content { padding: 1.1rem .9rem 2.2rem; }

    .page-heading { font-size: 1.15rem; margin: 0 0 .15rem; }
    .page-sub { font-size: .78rem; margin: 0 0 .9rem; }

    .alert { padding: .55rem .7rem; font-size: .78rem; margin-bottom: .85rem; }

    .tabs { gap: .1rem; margin-bottom: 1rem; }
    .tab-btn { padding: .55rem .7rem; font-size: .78rem; gap: .3rem; }

    .card { padding: 1rem; margin-bottom: .85rem; }
    .card-heading { font-size: .92rem; }
    .card-subheading { font-size: .76rem; margin-bottom: .9rem; }

    .field-grid { gap: .8rem .8rem; }
    .field { margin-bottom: .8rem; }
    .field label { font-size: .68rem; margin-bottom: .3rem; }
    .field-input, select.field-input { padding: .55rem .7rem; font-size: .85rem; }
    .field-hint { font-size: .72rem; }
    input[type="file"] { font-size: .78rem; }
    .logo-preview { height: 44px; }

    .btn { padding: .55rem 1.05rem; font-size: .82rem; }
    .btn--sm { padding: .4rem .7rem; font-size: .76rem; }

    .invite-form { gap: .55rem; }
    .invite-form .field { min-width: 0; }
    .invite-form .field--role { flex-basis: 100%; }
    .invite-form .btn { width: 100%; justify-content: center; }

    .member-row { padding: .65rem 0; gap: .6rem; }
    .member-avatar { width: 32px; height: 32px; font-size: .78rem; }
    .member-name { font-size: .82rem; gap: .35rem; }
    .member-email { font-size: .73rem; }
    .badge { font-size: .6rem; padding: .14rem .45rem; }
    .role-select { font-size: .74rem; padding: .3rem .45rem; }
    .btn--text, .btn--text-danger { font-size: .76rem; padding: .25rem .3rem; }

    .empty-state { font-size: .78rem; }

    .accent-swatch { width: 28px; height: 28px; }
    .density-toggle label { padding: .45rem .8rem; font-size: .78rem; }
    .appearance-preview { padding: .8rem .9rem; gap: .7rem; margin-top: 1rem; }
    .appearance-preview__text { font-size: .76rem; }

    .confirm-card { padding: 1.1rem; }
    .confirm-card__title { font-size: .92rem; }
    .confirm-card__message { font-size: .8rem; margin-bottom: 1rem; }
  }

  @media (max-width: 600px) {
    .field-grid { grid-template-columns: 1fr; }
    .invite-form { flex-direction: column; align-items: stretch; }
    .invite-form .field, .invite-form .field--role { min-width: 0; }
    .member-row { flex-wrap: wrap; }
    .member-actions { width: 100%; justify-content: flex-end; margin-top: .4rem; }
    .confirm-card__actions { flex-direction: column-reverse; }
    .confirm-card__actions .btn { width: 100%; justify-content: center; }
  }

  @media (min-width: 860px) {
    .sidebar { transform: translateX(0); position: sticky; top: 0 !important; height: 100vh; }
    .topbar { display: none; }
    .sidebar-overlay { display: none !important; }
  }

  @media (prefers-reduced-motion: reduce) {
    .btn, .sidebar, .nav-link, .tab-btn { transition: none; }
  }
</style>
</head>
<body>

<div class="app-shell">

  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <aside class="sidebar" id="sidebar">
    <div class="sidebar__brand">
      <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
    </div>
    <nav class="sidebar__nav">
      <a href="<?= BASE_URL ?>dashboard/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/><rect x="14" y="3" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/><rect x="3" y="14" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/><rect x="14" y="14" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="2"/></svg>
        Dashboard
      </a>
      <a href="<?= BASE_URL ?>receipts/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        Receipts
      </a>
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        Invoices
      </a>
      <a href="<?= BASE_URL ?>cashbooks/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
        Cash Books
      </a>
      <a href="<?= BASE_URL ?>analytics/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M4 20V10M12 20V4M20 20v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        Analytics
      </a>
      <a href="<?= BASE_URL ?>settings/company-profile.php" class="nav-link active">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/><path d="M19.4 15a1.7 1.7 0 00.34 1.87l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.7 1.7 0 00-1.87-.34 1.7 1.7 0 00-1 1.55V21a2 2 0 11-4 0v-.09a1.7 1.7 0 00-1-1.55 1.7 1.7 0 00-1.87.34l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.7 1.7 0 00.34-1.87 1.7 1.7 0 00-1.55-1H3a2 2 0 110-4h.09a1.7 1.7 0 001.55-1 1.7 1.7 0 00-.34-1.87l-.06-.06a2 2 0 112.83-2.83l.06.06a1.7 1.7 0 001.87.34H9a1.7 1.7 0 001-1.55V3a2 2 0 114 0v.09a1.7 1.7 0 001 1.55 1.7 1.7 0 001.87-.34l.06-.06a2 2 0 112.83 2.83l-.06.06a1.7 1.7 0 00-.34 1.87V9a1.7 1.7 0 001.55 1H21a2 2 0 110 4h-.09a1.7 1.7 0 00-1.55 1z" stroke="currentColor" stroke-width="1.5"/></svg>
        Settings
      </a>
    </nav>
    <a href="<?= BASE_URL ?>settings/profile.php" class="sidebar__profile">
      <div class="profile-avatar"><?= e($initial) ?></div>
      <div class="profile-meta">
        <div class="profile-name"><?= e($user['name'] ?? '') ?></div>
        <div class="profile-sub">View profile</div>
      </div>
    </a>
  </aside>

  <div class="main">
    <div class="topbar">
      <div class="topbar__brand">
        <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>" class="brand-logo">
      </div>
      <div class="topbar__right">
        <a href="<?= BASE_URL ?>settings/profile.php" class="topbar__avatar" aria-label="View profile"><?= e($initial) ?></a>
        <button class="topbar__menu" id="menuToggle" type="button" aria-label="Toggle menu" aria-expanded="false" aria-controls="sidebar">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </div>
    </div>

    <div class="content">
      <h1 class="page-heading">Settings</h1>
      <p class="page-sub"><?= e($companyName) ?> &middot; company, team, and system preferences</p>

      <?php if ($successMsg): ?><div class="alert alert--success"><?= e($successMsg) ?></div><?php endif; ?>
      <?php if ($flashError): ?><div class="alert alert--error"><?= e($flashError) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert--error"><?= e($error) ?></div><?php endif; ?>

      <div class="tabs" role="tablist">
        <button class="tab-btn" data-tab="company" type="button" role="tab">Company Profile</button>
        <button class="tab-btn" data-tab="users" type="button" role="tab">User Access</button>
        <button class="tab-btn" data-tab="preferences" type="button" role="tab">Preferences</button>
        <button class="tab-btn" data-tab="appearance" type="button" role="tab">Appearance</button>
      </div>

      <!-- ===================== COMPANY PROFILE ===================== -->
      <div class="tab-panel" id="panel-company" data-panel="company">
        <div class="card">
          <div class="card-heading">Company Profile</div>
          <div class="card-subheading">Logo, name, and contact details shown on receipts and invoices.</div>

          <form method="post" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form_type" value="company">

            <?php if (!empty($company['logo_path'])): ?>
              <div class="field">
                <label>Current logo</label>
                <img src="<?= BASE_URL . e($company['logo_path']) ?>" alt="Logo" class="logo-preview">
              </div>
            <?php endif; ?>

            <div class="field">
              <label for="logo">Upload new logo</label>
              <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp">
            </div>

            <div class="field-grid">
              <div class="field">
                <label for="name">Company name</label>
                <input class="field-input" id="name" name="name" value="<?= e($company['name'] ?? '') ?>" required>
              </div>
              <div class="field">
                <label for="address">Address</label>
                <input class="field-input" id="address" name="address" value="<?= e($company['address'] ?? '') ?>">
              </div>
              <div class="field">
                <label for="phone">Phone</label>
                <input class="field-input" id="phone" name="phone" value="<?= e($company['phone'] ?? '') ?>">
              </div>
              <div class="field">
                <label for="email">Email</label>
                <input class="field-input" type="email" id="email" name="email" value="<?= e($company['email'] ?? '') ?>">
              </div>
            </div>

            <div style="margin-top:1.3rem;">
              <button class="btn" type="submit">Save changes</button>
            </div>
          </form>
        </div>
      </div>

      <!-- ===================== USER ACCESS ===================== -->
      <div class="tab-panel" id="panel-users" data-panel="users">

        <div class="card">
          <div class="card-heading">Invite someone</div>
          <div class="card-subheading">They'll get an email with a link to join <?= e($companyName) ?>.</div>

          <form method="post" class="invite-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form_type" value="invite">
            <div class="field">
              <label for="invite_email">Email address</label>
              <input class="field-input" type="email" id="invite_email" name="invite_email" placeholder="name@company.com" required>
            </div>
            <div class="field field--role">
              <label for="invite_role">Role</label>
              <select class="field-input" id="invite_role" name="invite_role">
                <option value="member">Member</option>
                <option value="admin">Admin</option>
              </select>
            </div>
            <button class="btn" type="submit">Send invite</button>
          </form>
        </div>

        <?php if ($pendingInvites): ?>
        <div class="card">
          <div class="card-heading">Pending invites</div>
          <div class="card-subheading">Not yet accepted.</div>

          <?php foreach ($pendingInvites as $invite): ?>
            <div class="member-row">
              <div class="member-avatar pending"><?= e(strtoupper(substr($invite['email'], 0, 1))) ?></div>
              <div class="member-info">
                <div class="member-name">
                  <?= e($invite['email']) ?>
                  <span class="badge badge--pending">Pending</span>
                </div>
                <div class="member-email">Invited as <?= e(ucfirst($invite['role'])) ?></div>
              </div>
              <div class="member-actions">
                <form method="post" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="form_type" value="resend_invite">
                  <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                  <button class="btn--text" type="submit">Resend</button>
                </form>
                <form method="post" style="display:inline;"
                      class="js-confirm-form"
                      data-confirm-title="Cancel this invite?"
                      data-confirm-message="<?= e($invite['email']) ?> won't be able to use this invite link anymore. You can always invite them again later.">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="form_type" value="cancel_invite">
                  <input type="hidden" name="invite_id" value="<?= (int) $invite['id'] ?>">
                  <button class="btn--text-danger" type="submit">Cancel</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="card">
          <div class="card-heading">Team members</div>
          <div class="card-subheading"><?= count($members) ?> <?= count($members) === 1 ? 'person has' : 'people have' ?> access to <?= e($companyName) ?>.</div>

          <?php if (!$members): ?>
            <div class="empty-state">No members yet.</div>
          <?php endif; ?>

          <?php foreach ($members as $member): ?>
            <div class="member-row">
              <div class="member-avatar"><?= e(strtoupper(substr($member['name'] ?: $member['email'], 0, 1))) ?></div>
              <div class="member-info">
                <div class="member-name">
                  <?= e($member['name'] ?: $member['email']) ?>
                  <?php if ((int) $member['id'] === (int) $user['id']): ?><span class="badge badge--member">You</span><?php endif; ?>
                </div>
                <div class="member-email"><?= e($member['email']) ?></div>
              </div>
              <div class="member-actions">
                <?php if ((int) $member['id'] === (int) $user['id']): ?>
                  <span class="badge <?= $member['role'] === 'admin' ? 'badge--admin' : 'badge--member' ?>"><?= e(ucfirst($member['role'])) ?></span>
                <?php else: ?>
                  <form method="post" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="form_type" value="update_role">
                    <input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>">
                    <select class="role-select" name="role" onchange="this.form.submit()">
                      <option value="member" <?= $member['role'] === 'member' ? 'selected' : '' ?>>Member</option>
                      <option value="admin" <?= $member['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                  </form>
                  <form method="post" style="display:inline;"
                        class="js-confirm-form"
                        data-confirm-title="Remove this person?"
                        data-confirm-message="<?= e($member['name'] ?: $member['email']) ?> will lose access to <?= e($companyName) ?> immediately.">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="form_type" value="remove_user">
                    <input type="hidden" name="user_id" value="<?= (int) $member['id'] ?>">
                    <button class="btn--text-danger" type="submit">Remove</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- ===================== PREFERENCES ===================== -->
      <div class="tab-panel" id="panel-preferences" data-panel="preferences">
        <div class="card">
          <div class="card-heading">System Preferences</div>
          <div class="card-subheading">Defaults used across receipts, invoices, and reports.</div>

          <form method="post" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form_type" value="preferences">

            <div class="field-grid">
              <div class="field">
                <label for="currency">Currency</label>
                <select class="field-input" id="currency" name="currency">
                  <?php foreach ($currencies as $code => $label): ?>
                    <option value="<?= e($code) ?>" <?= ($company['currency'] ?? 'USD') === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="date_format">Date format</label>
                <select class="field-input" id="date_format" name="date_format">
                  <?php foreach ($dateFormats as $fmt => $example): ?>
                    <option value="<?= e($fmt) ?>" <?= ($company['date_format'] ?? 'Y-m-d') === $fmt ? 'selected' : '' ?>><?= e($example) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="invoice_prefix">Invoice number prefix</label>
                <input class="field-input" id="invoice_prefix" name="invoice_prefix" value="<?= e($company['invoice_prefix'] ?? 'INV-') ?>" placeholder="INV-">
                <div class="field-hint">e.g. INV-0001</div>
              </div>
              <div class="field">
                <label for="tax_rate">Default tax rate (%)</label>
                <input class="field-input" type="number" step="0.01" min="0" max="100" id="tax_rate" name="tax_rate" value="<?= e($company['tax_rate'] ?? '0') ?>">
              </div>
              <div class="field">
                <label for="fiscal_year_start_month">Fiscal year starts</label>
                <select class="field-input" id="fiscal_year_start_month" name="fiscal_year_start_month">
                  <?php foreach ($months as $num => $label): ?>
                    <option value="<?= e($num) ?>" <?= (string) ($company['fiscal_year_start_month'] ?? '1') === (string) $num ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div style="margin-top:1.3rem;">
              <button class="btn" type="submit">Save preferences</button>
            </div>
          </form>
        </div>
      </div>

      <!-- ===================== APPEARANCE ===================== -->
      <div class="tab-panel" id="panel-appearance" data-panel="appearance">
        <div class="card">
          <div class="card-heading">Appearance</div>
          <div class="card-subheading">How <?= e(APP_NAME) ?> looks for everyone at <?= e($companyName) ?>.</div>

          <form method="post" id="appearanceForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="form_type" value="appearance">

            <div class="field">
              <label>Accent color</label>
              <div class="accent-row">
                <?php foreach ($accentPresets as $hex => $label): ?>
                  <span class="accent-swatch" style="color: <?= e($hex) ?>;" title="<?= e($label) ?>">
                    <input type="radio" name="accent_color" value="<?= e($hex) ?>" <?= strcasecmp($currentAccent, $hex) === 0 ? 'checked' : '' ?>>
                    <span class="accent-swatch__fill" style="background: <?= e($hex) ?>;"></span>
                  </span>
                <?php endforeach; ?>
                <label class="accent-swatch accent-swatch--custom" title="Custom color" style="color: <?= e($currentAccent) ?>;">
                  <input type="color" id="customAccentPicker" value="<?= e($currentAccent) ?>">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" style="pointer-events:none;"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </label>
                <input type="hidden" name="accent_color" id="accentColorHidden" value="<?= e($currentAccent) ?>">
              </div>
              <div class="field-hint">Used for buttons, links, and highlights across the app.</div>
            </div>

            <div class="field">
              <label>Density</label>
              <div class="density-toggle">
                <label>
                  <input type="radio" name="density" value="comfortable" <?= $currentDensity === 'comfortable' ? 'checked' : '' ?>>
                  <span>Comfortable</span>
                </label>
                <label>
                  <input type="radio" name="density" value="compact" <?= $currentDensity === 'compact' ? 'checked' : '' ?>>
                  <span>Compact</span>
                </label>
              </div>
              <div class="field-hint">Compact reduces spacing in tables and lists to fit more on screen.</div>
            </div>

            <div class="appearance-preview">
              <span class="appearance-preview__dot" id="appearancePreviewDot" style="background: <?= e($currentAccent) ?>;"></span>
              <span class="appearance-preview__text">This color will be used for primary buttons and active states.</span>
            </div>

            <div style="margin-top:1.3rem;">
              <button class="btn" type="submit">Save appearance</button>
            </div>
          </form>
        </div>
      </div>

    </div>
  </div>

</div>

<!-- ===================== CONFIRM CARD (replaces native confirm()) ===================== -->
<div class="confirm-overlay" id="confirmOverlay">
  <div class="confirm-card" role="alertdialog" aria-modal="true" aria-labelledby="confirmTitle" aria-describedby="confirmMessage">
    <div class="confirm-card__icon">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </div>
    <div class="confirm-card__title" id="confirmTitle">Are you sure?</div>
    <div class="confirm-card__message" id="confirmMessage"></div>
    <div class="confirm-card__actions">
      <button type="button" class="btn btn--secondary" id="confirmCancelBtn">Cancel</button>
      <button type="button" class="btn btn--danger" id="confirmProceedBtn">Yes, continue</button>
    </div>
  </div>
</div>

<script>
  document.addEventListener('click', function (e) {
    var toggleBtn = e.target.closest('#menuToggle');
    var overlayEl = e.target.closest('#sidebarOverlay');
    if (!toggleBtn && !overlayEl) return;

    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var menuToggle = document.getElementById('menuToggle');
    if (!sidebar || !overlay || !menuToggle) return;

    if (toggleBtn) {
      e.preventDefault();
      var isOpen = sidebar.classList.toggle('open');
      overlay.classList.toggle('open', isOpen);
      menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      return;
    }
    if (overlayEl) {
      sidebar.classList.remove('open');
      overlay.classList.remove('open');
      menuToggle.setAttribute('aria-expanded', 'false');
    }
  });

  // Tabs: driven by URL hash so links (e.g. #users) and redirects after
  // a form submit land on the right tab. Falls back to server-computed
  // activeTab when a validation error re-renders the page without a redirect.
  (function () {
    var tabButtons = Array.prototype.slice.call(document.querySelectorAll('.tab-btn'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('.tab-panel'));
    var serverActiveTab = <?= json_encode($activeTab) ?>;

    function setTab(name) {
      tabButtons.forEach(function (btn) {
        btn.classList.toggle('active', btn.dataset.tab === name);
      });
      panels.forEach(function (panel) {
        panel.classList.toggle('active', panel.dataset.panel === name);
      });
    }

    tabButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        window.location.hash = btn.dataset.tab;
        setTab(btn.dataset.tab);
      });
    });

    var initial = (window.location.hash || '').replace('#', '') || serverActiveTab || 'company';
    if (!['company', 'users', 'preferences', 'appearance'].includes(initial)) initial = 'company';
    setTab(initial);
  })();

  // Appearance tab: swatch radios and the custom color picker both feed a
  // single hidden accent_color field so the form only submits one value.
  (function () {
    var form = document.getElementById('appearanceForm');
    if (!form) return;

    var presetRadios = Array.prototype.slice.call(form.querySelectorAll('.accent-swatch input[type="radio"]'));
    var customPicker = document.getElementById('customAccentPicker');
    var hiddenField = document.getElementById('accentColorHidden');
    var previewDot = document.getElementById('appearancePreviewDot');

    function updateAccent(hex) {
      hiddenField.value = hex;
      if (previewDot) previewDot.style.background = hex;
    }

    presetRadios.forEach(function (radio) {
      radio.addEventListener('change', function () {
        updateAccent(radio.value);
      });
    });

    if (customPicker) {
      customPicker.addEventListener('input', function () {
        presetRadios.forEach(function (r) { r.checked = false; });
        updateAccent(customPicker.value);
      });
    }
  })();

  // Confirm card: replaces native confirm() popups for destructive actions
  // (cancel invite, remove user). Any form with class="js-confirm-form"
  // and data-confirm-title / data-confirm-message attributes is intercepted;
  // the form only submits once the user taps "Yes, continue" in the card.
  (function () {
    var overlay = document.getElementById('confirmOverlay');
    var titleEl = document.getElementById('confirmTitle');
    var messageEl = document.getElementById('confirmMessage');
    var cancelBtn = document.getElementById('confirmCancelBtn');
    var proceedBtn = document.getElementById('confirmProceedBtn');
    var pendingForm = null;

    function openConfirm(form) {
      pendingForm = form;
      titleEl.textContent = form.dataset.confirmTitle || 'Are you sure?';
      messageEl.textContent = form.dataset.confirmMessage || 'This action cannot be undone.';
      overlay.classList.add('open');
      proceedBtn.focus();
    }

    function closeConfirm() {
      overlay.classList.remove('open');
      pendingForm = null;
    }

    document.querySelectorAll('.js-confirm-form').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        openConfirm(form);
      });
    });

    cancelBtn.addEventListener('click', closeConfirm);
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) closeConfirm();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && overlay.classList.contains('open')) closeConfirm();
    });

    proceedBtn.addEventListener('click', function () {
      if (pendingForm) {
        var formToSubmit = pendingForm;
        closeConfirm();
        formToSubmit.submit();
      }
    });
  })();
</script>

</body>
</html>
<?php
echo ltrim(ob_get_clean());