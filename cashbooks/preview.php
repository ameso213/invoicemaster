<?php
// Buffer everything so we can strip any accidental leading whitespace/BOM
// coming from config.php or other includes — that whitespace can push the
// sidebar/app-shell out of position or trip quirks-mode rendering even
// though the CSS itself correctly pins the sidebar off-canvas.
ob_start();

require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$companyId = $user['company_id'];

// True when this request came from the index.php modal via fetch().
$isModal = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch';

$id = (int) ($_GET['id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM cashbooks WHERE id = ? AND company_id = ?');
$stmt->execute([$id, $companyId]);
$entry = $stmt->fetch();

if (!$entry) {
    if ($isModal) {
        echo '<h2 class="modal-title">Entry not found</h2><p style="color:var(--ink-soft);font-size:.87rem;">This cash book entry no longer exists.</p>';
        echo ltrim(ob_get_clean());
        exit;
    }
    flash('error', 'Cash book entry not found.');
    redirect('cashbooks/index.php');
}

// Renders the preview — the exact letterhead cash book ledger sheet (same
// header/logo/contact block, DEBIT/CREDIT columns and divider bar as the
// printed statement) populated with this one entry's data on its correct
// side, everything else left blank exactly like a real unfilled ledger
// page. All CSS is scoped under a unique #cbv-<id> wrapper so it can't
// collide with anything else on the page, and the fixed 1280px sheet is
// scaled down to fit the modal card via the same scale-to-fit technique
// used on the full cash book statement page. The <script> at the bottom
// only runs because index.php's modal loader re-executes scripts found in
// fetched fragments.
function render_preview_fragment(array $entry): void
{
    $uid = 'cbv' . (int) $entry['id'];
    $isDebit = $entry['type'] === 'in';
    $pageNo = str_pad(substr($entry['number'], -3), 3, '0', STR_PAD_LEFT);

    $companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
    $companyStmt->execute([$entry['company_id']]);
    $companyName = $companyStmt->fetch()['name'] ?? APP_NAME;

    $rowDate = e(date('d/m/y', strtotime($entry['entry_date'])));
    $rowDesc = e($entry['description']);
    $rowFolio = e(substr($entry['number'], -4));
    $rowCash = money((float) $entry['amount']);
    $blankRows = 17; // total 18 rows on the sheet, matching the printed layout
    ?>
    <h2 class="modal-title">Cash Entry <?= e($entry['number']) ?></h2>

    <style>
      /* Widen the modal card just for this preview so the ledger has room
         to breathe; #modalBox (an id selector) outranks the .modal-box
         class rule in index.php, and this rule disappears the moment the
         modal is closed or another fragment replaces this one. Scrollbar
         hiding for #modalBox itself now lives in index.php, applying to
         every modal, so it isn't repeated here. */
      #modalBox { max-width: 1300px; }

      #<?= $uid ?>-wrap {
        max-width: 100%;
        overflow-x: auto;
        overflow-y: hidden;
        margin: 0 auto 1rem;
        scrollbar-width: none;
        -ms-overflow-style: none;
      }
      #<?= $uid ?>-wrap::-webkit-scrollbar { display: none; }
      #<?= $uid ?> {
        width: 1280px;
        background: #ffffff;
        margin: 0 auto;
        padding: 18px 22px 30px 22px;
        border: 1px solid var(--line);
        border-radius: 10px;
        box-shadow: 0 1px 4px rgba(0,0,0,.06);
        font-family: 'Times New Roman', Times, serif;
        color: #222;
        transform-origin: top left;
      }
      #<?= $uid ?> .cbv-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        border-bottom: 2px dashed #999;
        padding-bottom: 10px;
        margin-bottom: 6px;
      }
      #<?= $uid ?> .cbv-logo-block { width: 220px; }
      #<?= $uid ?> .cbv-logo-block img { max-width: 260px; max-height: 110px; object-fit: contain; display: block; }
      #<?= $uid ?> .cbv-logo-tagline { font-size: 12px; font-weight: 600; margin-top: 4px; font-family: Arial, sans-serif; }
      #<?= $uid ?> .cbv-title-block { flex: 1; text-align: center; padding-top: 6px; }
      #<?= $uid ?> .cbv-badge {
        display: inline-block;
        background: #111;
        color: #fff;
        padding: 8px 30px;
        font-size: 28px;
        font-weight: bold;
        letter-spacing: 2px;
        font-family: 'Georgia', serif;
        margin-bottom: 8px;
      }
      #<?= $uid ?> .cbv-tagline { font-style: italic; font-weight: bold; font-size: 14px; margin-top: 4px; line-height: 1.3; color: #1f5fa8; }
      #<?= $uid ?> .cbv-contact { width: 280px; font-size: 12px; border-left: 1px solid #333; padding-left: 14px; margin-top: 6px; }
      #<?= $uid ?> .cbv-contact div { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
      #<?= $uid ?> .cbv-icon {
        display: inline-flex; align-items: center; justify-content: center;
        width: 22px; height: 22px; flex: 0 0 22px; border-radius: 50%;
        border: 1.5px solid #1a5bb8; color: #1a5bb8;
      }
      #<?= $uid ?> .cbv-icon svg { width: 12px; height: 12px; fill: none; stroke: #1a5bb8; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
      #<?= $uid ?> .cbv-subheader { display: flex; justify-content: space-between; align-items: center; margin: 4px 0 6px 0; }
      #<?= $uid ?> .cbv-debit-label { font-size: 22px; font-weight: bold; letter-spacing: 1px; }
      #<?= $uid ?> .cbv-page-no { color: #b23b1f; font-size: 20px; font-weight: bold; margin-left: 40px; }
      #<?= $uid ?> .cbv-left-sub { display: flex; align-items: baseline; }
      #<?= $uid ?> .cbv-credit-label { font-size: 22px; font-weight: bold; letter-spacing: 2px; }
      #<?= $uid ?> table { width: 100%; border-collapse: collapse; table-layout: fixed; }
      #<?= $uid ?> th, #<?= $uid ?> td { border: 1px solid #333; height: 26px; font-size: 12px; text-align: center; padding: 0 4px; }
      #<?= $uid ?> th { font-family: 'Georgia', serif; font-weight: bold; font-size: 13px; padding: 6px 4px; }
      #<?= $uid ?> col.cbv-date { width: 6%; }
      #<?= $uid ?> col.cbv-particulars { width: 27%; }
      #<?= $uid ?> col.cbv-folio { width: 6%; }
      #<?= $uid ?> col.cbv-discount { width: 8%; }
      #<?= $uid ?> col.cbv-cash { width: 8%; }
      #<?= $uid ?> col.cbv-divider { width: 6px; }
      #<?= $uid ?> td.cbv-divider, #<?= $uid ?> th.cbv-divider { background: #222; border: none; padding: 0; }
      #<?= $uid ?> tbody td { height: 34px; }
      #<?= $uid ?> tbody td.cbv-particulars-cell { text-align: left; white-space: normal; }
      #<?= $uid ?> tbody td.cbv-cash-cell { font-family: 'Courier New', monospace; }
    </style>

    <div id="<?= $uid ?>-wrap">
      <div id="<?= $uid ?>">

        <div class="cbv-header">
          <div class="cbv-logo-block">
            <img src="<?= BASE_URL ?>assets/images/logo.png" alt="<?= e(APP_NAME) ?>">
            <div class="cbv-logo-tagline">Building Tomorrow's Solutions Today</div>
          </div>

          <div class="cbv-title-block">
            <div class="cbv-badge">CASH BOOK</div>
            <div class="cbv-tagline">
              Computer Systems, Development , Managment, Maintenance<br>
              Administration And Conslutive Support
            </div>
          </div>

          <div class="cbv-contact">
            <div><span class="cbv-icon"><svg viewBox="0 0 24 24"><path d="M4 3h4l2 5-2.5 1.5a11 11 0 0 0 5 5L14 12l5 2v4a2 2 0 0 1-2 2c-8 0-15-7-15-15a2 2 0 0 1 2-2z"/></svg></span> +256 773 078860&nbsp;&nbsp;+256 783261162</div>
            <div><span class="cbv-icon"><svg viewBox="0 0 24 24"><path d="M12 21s7-6.5 7-12a7 7 0 0 0-14 0c0 5.5 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg></span> Mug House One, Kanjokya Street, Kamwokya, Kampala district</div>
            <div><span class="cbv-icon"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="1.5"/><path d="M3 6l9 7 9-7"/></svg></span> codecatalystug@gmail.com<br>info@codecatalystug.com</div>
          </div>
        </div>

        <div class="cbv-subheader">
          <div class="cbv-left-sub">
            <span class="cbv-debit-label">DEBIT</span>
            <span class="cbv-page-no"><?= e($pageNo) ?></span>
          </div>
          <span class="cbv-credit-label">CREDIT</span>
        </div>

        <table>
          <colgroup>
            <col class="cbv-date"><col class="cbv-particulars"><col class="cbv-folio"><col class="cbv-discount"><col class="cbv-cash">
            <col class="cbv-divider">
            <col class="cbv-date"><col class="cbv-particulars"><col class="cbv-folio"><col class="cbv-discount"><col class="cbv-cash">
          </colgroup>
          <thead>
            <tr>
              <th>DATE</th><th>PARTICULARS</th><th>FOLIO</th><th>DISCOUNT<br>ALLOWED</th><th>CASH</th>
              <th class="cbv-divider"></th>
              <th>DATE</th><th>PARTICULARS</th><th>FOLIO</th><th>DISCOUNT<br>RECEIVED</th><th>CASH</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><?= $isDebit ? $rowDate : '' ?></td>
              <td class="cbv-particulars-cell"><?= $isDebit ? $rowDesc : '' ?></td>
              <td><?= $isDebit ? $rowFolio : '' ?></td>
              <td></td>
              <td class="cbv-cash-cell"><?= $isDebit ? $rowCash : '' ?></td>
              <td class="cbv-divider"></td>
              <td><?= !$isDebit ? $rowDate : '' ?></td>
              <td class="cbv-particulars-cell"><?= !$isDebit ? $rowDesc : '' ?></td>
              <td><?= !$isDebit ? $rowFolio : '' ?></td>
              <td></td>
              <td class="cbv-cash-cell"><?= !$isDebit ? $rowCash : '' ?></td>
            </tr>
            <?php for ($i = 0; $i < $blankRows; $i++): ?>
            <tr><td></td><td></td><td></td><td></td><td></td><td class="cbv-divider"></td><td></td><td></td><td></td><td></td><td></td></tr>
            <?php endfor; ?>
          </tbody>
        </table>

      </div>
    </div>

    <div class="form-actions">
        <a class="btn" href="<?= BASE_URL ?>documents/pdf_generator.php?type=cashbook&id=<?= (int) $entry['id'] ?>">Download PDF</a>
        <a class="btn btn--ghost" href="form.php?id=<?= (int) $entry['id'] ?>" data-modal="form.php?id=<?= (int) $entry['id'] ?>">Edit entry</a>
        <button type="button" class="btn btn--ghost" onclick="window.__cashbookModalClose && window.__cashbookModalClose()">Close</button>
    </div>

    <script>
      (function () {
        var wrap = document.getElementById('<?= $uid ?>-wrap');
        var sheet = document.getElementById('<?= $uid ?>');
        if (!wrap || !sheet) return;

        function fit() {
          sheet.style.transform = 'none';
          var natural = sheet.offsetWidth;
          var naturalHeight = sheet.offsetHeight;
          var available = wrap.clientWidth;
          // Never shrink below 0.85 so the entry data stays clearly
          // readable — on very narrow modals the sheet may then be
          // slightly wider than the wrap, which is fine since the wrap
          // scrolls horizontally (its scrollbar is hidden via CSS above).
          var scale = Math.min(1, Math.max(0.85, available / natural));
          sheet.style.transform = 'scale(' + scale + ')';
          wrap.style.height = (naturalHeight * scale) + 'px';
        }

        fit();
        window.addEventListener('resize', fit);
      })();
    </script>
    <?php
}

// ---------- MODAL FRAGMENT (fetch request opening the modal) ----------
if ($isModal) {
    render_preview_fragment($entry);
    // Flush and stop — no sidebar/topbar/doctype needed inside the modal.
    echo ltrim(ob_get_clean());
    exit;
}

$pageTitle = 'Cash Entry ' . $entry['number'];
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));

$companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$companyName = $companyStmt->fetch()['name'] ?? APP_NAME;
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
  /* Hard reset — guards against any global/framework CSS leaking margin,
     padding, radius or shadow onto this page, and keeps the sidebar from
     ever rendering "open" or misaligned on first paint. */
  *, *::before, *::after {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }
  html, body {
    width: 100%;
    height: 100%;
    border-radius: 0 !important;
    box-shadow: none !important;
    background: none;
  }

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
    --sidebar-w: 240px;
  }

  body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: var(--bg);
    color: var(--ink);
  }
  a { color: inherit; text-decoration: none; }

  .app-shell {
    display: flex;
    align-items: stretch;
    position: fixed;
    inset: 0;
    background: var(--bg);
    overflow-y: auto;
    margin: 0 !important;
    padding: 0 !important;
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  .app-shell::-webkit-scrollbar { display: none; }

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
    top: 0 !important;
    left: 0 !important;
    bottom: 0;
    align-self: stretch;
    transform: translateX(-100%);
    transition: transform .2s ease;
    z-index: 40;
    overflow-y: auto;
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  .sidebar::-webkit-scrollbar { display: none; }
  .sidebar.open { transform: translateX(0); }

  .sidebar__brand {
    display: flex;
    align-items: center;
    padding: 1.15rem 1.2rem;
    border-bottom: 1px solid var(--line);
  }
  .brand-logo { max-height: 34px; max-width: 100%; object-fit: contain; display: block; }

  .sidebar__nav { padding: .75rem; display: flex; flex-direction: column; gap: .15rem; flex: 1; }
  .nav-link {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: .6rem .75rem;
    border-radius: 8px;
    color: var(--ink-soft);
    font-size: .89rem;
    font-weight: 500;
  }
  .nav-link:hover { background: var(--bg); color: var(--ink); }
  .nav-link.active { background: var(--brand-blue-tint); color: var(--brand-blue); }

  .sidebar__profile {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: 1rem 1.2rem;
    border-top: 1px solid var(--line);
  }
  .sidebar__profile:hover { background: var(--bg); }
  .profile-avatar {
    width: 34px; height: 34px; border-radius: 50%;
    background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: .82rem; flex-shrink: 0;
  }
  .profile-meta { min-width: 0; }
  .profile-name {
    font-size: .85rem; font-weight: 600;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .profile-sub { font-size: .74rem; color: var(--ink-soft); }

  .topbar {
    display: flex;
    align-items: center;
    gap: .75rem;
    padding: .85rem 1.1rem;
    background: var(--surface);
    border-bottom: 1px solid var(--line);
    position: sticky;
    top: 0;
    z-index: 20;
  }
  .topbar__brand { display: flex; align-items: center; }
  .topbar__brand .brand-logo { max-height: 28px; }
  .topbar__right { margin-left: auto; display: flex; align-items: center; gap: .6rem; }
  .topbar__avatar {
    width: 32px; height: 32px; border-radius: 50%;
    background: var(--brand-blue); color: #fff;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: .8rem; flex-shrink: 0;
  }
  .topbar__menu {
    background: none; border: none; cursor: pointer; padding: .3rem;
    display: inline-flex; color: var(--ink);
  }

  .sidebar-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(30,35,40,.35);
    z-index: 30;
  }
  .sidebar-overlay.open { display: block; }

  .main { flex: 1; width: 100%; min-width: 0; }
  .content {
    max-width: 720px;
    margin: 0 auto;
    padding: 1.5rem 1.25rem 3rem;
  }
  .greeting {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.4rem;
    margin: 0 0 .2rem;
  }
  .subgreeting { color: var(--ink-soft); font-size: .9rem; margin: 0 0 1.5rem; }

  .card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.2rem 1.3rem;
  }

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .5rem .9rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .82rem;
    cursor: pointer; transition: background .15s ease; white-space: nowrap;
  }
  .btn:hover { background: var(--brand-blue-dark); }
  .btn--ghost { background: transparent; color: var(--brand-blue); border: 1px solid var(--line); }
  .btn--ghost:hover { background: var(--brand-blue-tint); }

  .amount-in { color: var(--success); }
  .amount-out { color: var(--danger); }
  .amount-balance { font-family: 'JetBrains Mono', monospace; }

  .preview-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .9rem 1.2rem; margin-bottom: 1rem; }
  .preview-field span { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: var(--ink-soft); font-weight: 600; margin-bottom: .2rem; }
  .preview-field strong { font-size: .92rem; font-family: 'JetBrains Mono', monospace; }
  .preview-field.full { grid-column: 1 / -1; }

  .form-actions {
    display: flex;
    gap: .6rem;
    flex-wrap: wrap;
    padding-top: 1rem;
    border-top: 1px solid var(--line);
    margin-top: 1.2rem;
  }

  @media (min-width: 860px) {
    .sidebar {
      transform: translateX(0);
      position: sticky;
      top: 0 !important;
      height: 100vh;
    }
    .topbar { display: none; }
    .sidebar-overlay { display: none !important; }
  }
  @media (prefers-reduced-motion: reduce) {
    .btn, .sidebar { transition: none; }
  }

  @media (max-width: 640px) {
    .content { padding: .85rem .7rem 1.75rem; }
    .greeting { font-size: 1rem; margin: 0 0 .1rem; }
    .subgreeting { font-size: .7rem; margin: 0 0 .75rem; }
    .card { padding: .75rem; border-radius: 9px; }
    .preview-grid { grid-template-columns: 1fr; }
    .form-actions { gap: .4rem; padding-top: .65rem; margin-top: .8rem; }
    .form-actions .btn { padding: .45rem .7rem; font-size: .74rem; border-radius: 7px; flex: 1 1 auto; justify-content: center; }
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
      <a href="<?= BASE_URL ?>cashbooks/index.php" class="nav-link active">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
        Cash Books
      </a>
      <a href="<?= BASE_URL ?>analytics/index.php" class="nav-link">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none"><path d="M4 20V10M12 20V4M20 20v-7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        Analytics
      </a>
      <a href="<?= BASE_URL ?>settings/company-profile.php" class="nav-link">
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
        <button class="topbar__menu" id="menuToggle" aria-label="Toggle menu">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </div>
    </div>

    <div class="content">
      <h1 class="greeting">Cash Entry <?= e($entry['number']) ?></h1>
      <p class="subgreeting"><?= e($companyName) ?> &middot; entry details</p>

      <?php render_preview_fragment($entry); ?>

    </div>
  </div>

</div>

<script>
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('sidebarOverlay');
  var menuToggle = document.getElementById('menuToggle');

  function openSidebar() { sidebar.classList.add('open'); overlay.classList.add('open'); }
  function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('open'); }
  menuToggle.addEventListener('click', function () {
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
  });
  overlay.addEventListener('click', closeSidebar);
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());