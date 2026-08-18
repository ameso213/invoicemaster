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
$search = trim($_GET['q'] ?? '');

$companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$companyName = $companyStmt->fetch()['name'] ?? APP_NAME;

$sql = 'SELECT * FROM invoices WHERE company_id = ?';
$params = [$companyId];
if ($search !== '') {
    $sql .= ' AND (client_name LIKE ? OR number LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sql .= ' ORDER BY issued_date DESC, id DESC LIMIT 100';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$invoices = $stmt->fetchAll();

// ---- Status → badge variant + label (drives both the pill color and CSS class) ----
$statusVariants = [
    'draft'    => 'neutral',
    'proforma' => 'blue',
    'sent'     => 'orange',
    'paid'     => 'success',
    'overdue'  => 'danger',
];

// ---- Summary strip (scoped to the rows currently loaded above) ----
$invoiceCount = count($invoices);
$totalValue = array_sum(array_map(static fn ($inv) => (float) $inv['grand_total'], $invoices));
$overdueInvoices = array_filter($invoices, static fn ($inv) => $inv['status'] === 'overdue');
$overdueCount = count($overdueInvoices);
$overdueValue = array_sum(array_map(static fn ($inv) => (float) $inv['grand_total'], $overdueInvoices));

// Renders the stat cards + the invoices table. Used both for the full page
// and for the lightweight AJAX refresh below, so the table can be updated
// in place after a save without reloading the whole page.
function render_table_region(array $invoices, array $statusVariants, int $invoiceCount, float $totalValue, int $overdueCount, float $overdueValue, string $search): void
{
    ?>
    <div class="stats-row">
      <div class="stat-card">
        <div class="stat-icon stat-icon--blue">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
        </div>
        <div>
          <div class="stat-label">Invoices shown</div>
          <div class="stat-value"><?= (int) $invoiceCount ?></div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon stat-icon--success">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M12 2v20M17 7c0-2-2.5-3-5-3s-5 1-5 3 2 3 5 3 5 1 5 3-2.5 3-5 3-5-1-5-3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </div>
        <div>
          <div class="stat-label">Total value</div>
          <div class="stat-value"><?= money($totalValue) ?></div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon stat-icon--danger">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><path d="M12 7v6l4 2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </div>
        <div>
          <div class="stat-label">Overdue</div>
          <div class="stat-value"><?= money($overdueValue) ?></div>
          <div class="stat-sub"><?= (int) $overdueCount ?> invoice<?= $overdueCount === 1 ? '' : 's' ?></div>
        </div>
      </div>
    </div>

    <div class="list-card">
      <div class="list-card__top">
        <form method="get" class="search-form">
          <input class="input" type="text" name="q" placeholder="Search by client or number" value="<?= e($search) ?>">
          <button class="btn btn--ghost" type="submit">Search</button>
        </form>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr><th>Number</th><th>Client</th><th>Total</th><th>Status</th><th>Due</th><th>Actions</th></tr>
          </thead>
          <tbody>
          <?php if (!$invoices): ?>
            <tr>
              <td colspan="6" class="empty-row">
                <div class="empty-state">
                  <svg width="34" height="34" viewBox="0 0 24 24" fill="none"><path d="M7 4h10v16l-2-1.5-1.5 1.5-1.5-1.5-1.5 1.5-1.5-1.5L7 20V4z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
                  <strong><?= $search !== '' ? 'No invoices match your search.' : 'No invoices yet.' ?></strong>
                  <span><?= $search !== '' ? 'Try a different client name or invoice number.' : 'New invoices you create will show up here.' ?></span>
                </div>
              </td>
            </tr>
          <?php endif; ?>
          <?php foreach ($invoices as $inv): ?>
            <?php $variant = $statusVariants[$inv['status']] ?? 'neutral'; ?>
            <tr>
              <td class="invoice-number"><?= e($inv['number']) ?></td>
              <td style="white-space:normal;"><?= e($inv['client_name']) ?></td>
              <td class="amount-balance"><?= money((float) $inv['grand_total']) ?></td>
              <td><span class="badge badge--<?= $variant ?>"><?= e(ucfirst($inv['status'])) ?></span></td>
              <td><?= $inv['due_date'] ? e(date('d M Y', strtotime($inv['due_date']))) : '—' ?></td>
              <td>
                <div class="row-actions">
                  <a class="icon-btn" href="preview.php?id=<?= (int) $inv['id'] ?>" data-modal="preview.php?id=<?= (int) $inv['id'] ?>" title="View" aria-label="View invoice <?= e($inv['number']) ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="2"/></svg>
                  </a>
                  <a class="icon-btn" href="form.php?id=<?= (int) $inv['id'] ?>" data-modal="form.php?id=<?= (int) $inv['id'] ?>" title="Edit" aria-label="Edit invoice <?= e($inv['number']) ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 20h9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M16.5 3.5a2.12 2.12 0 013 3L7 19l-4 1 1-4 12.5-12.5z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
                  </a>
                  <a class="icon-btn" href="preview.php?id=<?= (int) $inv['id'] ?>&download=1" title="Download" aria-label="Download invoice <?= e($inv['number']) ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 3v12m0 0l-4-4m4 4l4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
}

// A fetch() with this header hitting index.php means the JS below wants
// just the refreshed stats + table HTML after a save — not the whole page
// (sidebar, topbar, doctype, etc). Respond with that fragment and stop.
$isPartial = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch';
if ($isPartial) {
    render_table_region($invoices, $statusVariants, $invoiceCount, $totalValue, $overdueCount, $overdueValue, $search);
    echo ltrim(ob_get_clean());
    exit;
}

$pageTitle = 'Invoices';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));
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
    --brand-orange-tint: #fff4e2;
    --success: #1e9e6a;
    --success-tint: #e5f6ee;
    --danger: #d64545;
    --danger-tint: #fbe9e9;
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
    /* Fixed to the viewport, not the document flow — the shell always
       starts at the true top/left of the screen no matter what (invisible)
       content might precede it in the HTML output. */
    position: fixed;
    inset: 0;
    background: var(--bg);
    overflow-y: auto;
    margin: 0 !important;
    padding: 0 !important;

    /* Hide scrollbar (Firefox / legacy Edge) */
    scrollbar-width: none;
    -ms-overflow-style: none;
  }
  /* Hide scrollbar (Chrome, Safari, Opera) */
  .app-shell::-webkit-scrollbar { display: none; }

  /* Blurred/inert background while a modal is open */
  .app-shell.blurred > .main,
  .app-shell.blurred > .sidebar {
    filter: blur(4px);
    pointer-events: none;
    user-select: none;
  }

  /* ---------- SIDEBAR ---------- */
  /* Off-canvas by default on every viewport width. It only ever becomes
     visible via the .open class (mobile) or the >=860px breakpoint below —
     there is no other path for it to show. */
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
    position: relative;
    transition: background .12s ease, color .12s ease;
  }
  .nav-link:hover { background: var(--bg); color: var(--ink); }
  .nav-link.active { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .nav-link.active::before {
    content: "";
    position: absolute;
    left: -0.75rem;
    top: 50%;
    transform: translateY(-50%);
    width: 3px;
    height: 18px;
    border-radius: 0 3px 3px 0;
    background: var(--brand-blue);
  }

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

  /* ---------- MOBILE TOPBAR ---------- */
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

  /* ---------- MAIN ---------- */
  .main { flex: 1; width: 100%; min-width: 0; }
  .content {
    max-width: 1440px;
    margin: 0 auto;
    padding: 1.75rem 1.5rem 3rem;
  }

  .page-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1rem;
    flex-wrap: wrap;
    margin-bottom: 1.4rem;
  }
  .greeting {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.5rem;
    margin: 0 0 .2rem;
  }
  .subgreeting { color: var(--ink-soft); font-size: .9rem; }
  .page-head .btn { flex-shrink: 0; }

  /* ---------- SUMMARY STRIP ---------- */
  .stats-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: .9rem;
    margin-bottom: 1.4rem;
  }
  .stat-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1rem 1.15rem;
    display: flex;
    align-items: center;
    gap: .8rem;
  }
  .stat-icon {
    width: 38px; height: 38px;
    border-radius: 9px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
  }
  .stat-icon--blue { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .stat-icon--success { background: var(--success-tint); color: var(--success); }
  .stat-icon--danger { background: var(--danger-tint); color: var(--danger); }
  .stat-label {
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--ink-soft);
    font-weight: 600;
    margin-bottom: .1rem;
  }
  .stat-value {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 700;
    font-size: 1.05rem;
  }
  .stat-sub {
    font-size: .74rem;
    color: var(--ink-soft);
    margin-top: .1rem;
  }

  /* ---------- TOOLBAR + TABLE CARD ---------- */
  .list-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    overflow: hidden;
  }
  .list-card__top {
    display: flex;
    gap: .6rem;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    padding: 1.1rem 1.3rem;
    border-bottom: 1px solid var(--line);
  }
  .search-form { display: flex; gap: .5rem; flex: 1; min-width: 220px; }
  .input {
    flex: 1;
    padding: .6rem .8rem;
    border-radius: 8px;
    border: 1px solid var(--line);
    background: var(--bg);
    font-family: 'Inter', sans-serif;
    font-size: .87rem;
    color: var(--ink);
  }
  .input:focus { outline: none; border-color: var(--brand-blue); background: var(--surface); }

  .btn {
    display: inline-flex; align-items: center; gap: .4rem;
    padding: .6rem 1.1rem; border-radius: 8px; border: none;
    background: var(--brand-blue); color: #fff; font-weight: 600; font-size: .87rem;
    cursor: pointer; transition: background .15s ease; white-space: nowrap;
  }
  .btn:hover { background: var(--brand-blue-dark); }
  .btn--ghost { background: transparent; color: var(--brand-blue); border: 1px solid var(--line); }
  .btn--ghost:hover { background: var(--brand-blue-tint); }
  .btn[disabled] { opacity: .6; cursor: default; }

  .table-scroll {
    overflow-x: auto;
    scrollbar-width: none;      /* Firefox */
    -ms-overflow-style: none;   /* old Edge/IE */
  }
  .table-scroll::-webkit-scrollbar { display: none; } /* Chrome/Safari */

  table { width: 100%; border-collapse: collapse; font-size: 1rem; table-layout: auto; }
  thead th {
    text-align: left;
    padding: .8rem 1rem;
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--ink-soft);
    font-weight: 600;
    white-space: nowrap;
  }
  tbody td {
    padding: .9rem 1rem;
    border-top: 1px solid var(--line);
    white-space: nowrap;
    font-size: 1rem;
  }
  tbody tr:hover td { background: var(--bg); }

  .invoice-number { font-family: 'JetBrains Mono', monospace; font-weight: 600; color: var(--ink-soft); font-size: .95rem; }
  .amount-balance { font-family: 'JetBrains Mono', monospace; font-weight: 700; font-size: 1rem; }

  .badge {
    display: inline-flex;
    align-items: center;
    padding: .28rem .65rem;
    border-radius: 999px;
    font-size: .76rem;
    font-weight: 600;
  }
  .badge--success { background: var(--success-tint); color: var(--success); }
  .badge--blue { background: var(--brand-blue-tint); color: var(--brand-blue); }
  .badge--orange { background: var(--brand-orange-tint); color: #c97a12; }
  .badge--danger { background: var(--danger-tint); color: var(--danger); }
  .badge--neutral { background: var(--bg); color: var(--ink-soft); }

  .row-actions { display: flex; align-items: center; gap: .25rem; }
  .icon-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border-radius: 7px;
    color: var(--brand-orange);
    border: 0;
    background: none;
    cursor: pointer;
    font: inherit;
    transition: background .12s ease, color .12s ease;
  }
  .icon-btn svg { display: block; }
  .icon-btn:hover { background: var(--brand-orange-tint); color: #c97a12; }

  .empty-row { text-align: center; padding: 3rem 1rem !important; white-space: normal; }
  .empty-state { display: flex; flex-direction: column; align-items: center; gap: .6rem; color: var(--ink-soft); }
  .empty-state svg { color: var(--line); }
  .empty-state strong { color: var(--ink); font-size: .95rem; }

  /* ---------- MODAL ---------- */
  .modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(20, 25, 35, .45);
    z-index: 100;
    align-items: center;
    justify-content: center;
    padding: 1.5rem;
  }
  .modal-overlay.open { display: flex; }

  .modal-box {
    position: relative;
    background: var(--surface);
    border-radius: var(--radius);
    width: 100%;
    max-width: 560px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 10px 40px rgba(0,0,0,.25);
    padding: 1.4rem;
    animation: modalIn .15s ease;
    scrollbar-width: none;      /* Firefox */
    -ms-overflow-style: none;   /* old Edge/IE */
  }
  .modal-box::-webkit-scrollbar { display: none; } /* Chrome/Safari */
  @keyframes modalIn {
    from { opacity: 0; transform: translateY(8px) scale(.98); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
  }

  .modal-close {
    position: absolute;
    top: .7rem; right: .8rem;
    width: 30px; height: 30px;
    border: none;
    background: var(--bg);
    color: var(--ink-soft);
    border-radius: 50%;
    font-size: 1.2rem;
    line-height: 1;
    cursor: pointer;
  }
  .modal-close:hover { background: var(--brand-blue-tint); color: var(--brand-blue); }

  .modal-loading {
    text-align: center;
    padding: 2.5rem 0;
    color: var(--ink-soft);
    font-size: .85rem;
  }

  /* ---------- SHARED FRAGMENT STYLES (form.php / preview.php inside modal) ---------- */
  .modal-title {
    font-family: 'Sora', sans-serif;
    font-weight: 700;
    font-size: 1.1rem;
    margin: 0 0 1rem;
    padding-right: 1.6rem;
  }
  .form-group { margin-bottom: 1rem; }
  .form-group label {
    display: block;
    font-size: .8rem;
    font-weight: 600;
    color: var(--ink-soft);
    margin-bottom: .35rem;
  }
  select {
    width: 100%;
    padding: .6rem .75rem;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--bg);
    font-family: 'Inter', sans-serif;
    font-size: .88rem;
    color: var(--ink);
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%236b6b6b' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right .7rem center;
    padding-right: 2.2rem;
  }
  input.input[type="text"], input.input[type="date"], input.input[type="number"] {
    width: 100%;
  }
  .input:focus, select:focus {
    outline: none;
    border-color: var(--brand-blue);
    box-shadow: 0 0 0 3px var(--brand-blue-tint);
  }
  .form-actions {
    display: flex;
    gap: .6rem;
    padding-top: 1rem;
    border-top: 1px solid var(--line);
    margin-top: 1.2rem;
  }
  .alert {
    padding: .8rem 1rem;
    border-radius: 8px;
    font-size: .85rem;
    margin-bottom: 1.25rem;
  }
  .alert--error {
    background: #fdeaea;
    color: var(--danger);
    border: 1px solid #f3c6c6;
  }
  .preview-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .9rem 1.2rem; margin-bottom: 1rem; }
  .preview-field span { display: block; font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: var(--ink-soft); font-weight: 600; margin-bottom: .2rem; }
  .preview-field strong { font-size: .92rem; }
  .preview-field.full { grid-column: 1 / -1; }

  /* ---------- MOBILE: shrink content sizes ---------- */
  @media (max-width: 640px) {
    .content { padding: .85rem .7rem 1.75rem; }

    .page-head { gap: .5rem; margin-bottom: .75rem; align-items: center; }
    .greeting { font-size: 1rem; margin: 0 0 .1rem; }
    .subgreeting { font-size: .7rem; }

    .stats-row { grid-template-columns: 1fr; gap: .45rem; margin-bottom: .75rem; }
    .stat-card { padding: .6rem .7rem; gap: .5rem; border-radius: 9px; }
    .stat-icon { width: 26px; height: 26px; border-radius: 7px; }
    .stat-icon svg { width: 13px; height: 13px; }
    .stat-label { font-size: .58rem; }
    .stat-value { font-size: .82rem; }
    .stat-sub { font-size: .62rem; }

    .btn--new {
      width: 26px;
      height: 26px;
      padding: 0;
      border-radius: 6px;
      justify-content: center;
    }
    .btn--new svg { width: 11px; height: 11px; }
    .btn--new__label { display: none; }

    .list-card { border-radius: 9px; }
    .list-card__top { padding: .65rem .7rem; gap: .4rem; }
    .search-form { min-width: 0; gap: .35rem; }
    .input { padding: .42rem .55rem; font-size: .74rem; border-radius: 7px; }
    .list-card__top .btn { padding: .42rem .65rem; font-size: .74rem; border-radius: 7px; }

    table { font-size: .82rem; }
    thead th { padding: .5rem .65rem; font-size: .62rem; }
    tbody td { padding: .6rem .65rem; font-size: .82rem; }
    .badge { padding: .18rem .42rem; font-size: .62rem; }
    .icon-btn { width: 22px; height: 22px; border-radius: 6px; }
    .icon-btn svg { width: 12px; height: 12px; }
    .row-actions { gap: .1rem; }

    .empty-row { padding: 1.5rem .7rem !important; }
    .empty-state svg { width: 24px; height: 24px; }
    .empty-state strong { font-size: .78rem; }
    .empty-state span { font-size: .7rem; }

    .modal-box { padding: 1rem; border-radius: 9px; }
    .preview-grid { grid-template-columns: 1fr; }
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
    .btn, .sidebar, .nav-link { transition: none; }
  }

  /* ---------- TOAST ---------- */
  .toast-container {
    position: fixed;
    top: 1.1rem;
    right: 1.1rem;
    z-index: 200;
    display: flex;
    flex-direction: column;
    gap: .6rem;
    max-width: calc(100vw - 2.2rem);
  }
  .toast {
    display: flex;
    align-items: center;
    gap: .6rem;
    padding: .8rem 1rem;
    border-radius: 9px;
    font-size: .87rem;
    font-weight: 500;
    box-shadow: 0 8px 24px rgba(0,0,0,.14);
    animation: toastIn .18s ease;
    max-width: 360px;
  }
  .toast.toast--hide { animation: toastOut .18s ease forwards; }
  .toast--success { background: var(--success-tint); color: #146c48; border: 1px solid #bfe8d5; }
  .toast--success svg { color: var(--success); flex-shrink: 0; }
  .toast--danger { background: var(--danger-tint); color: #9c2b2b; border: 1px solid #f3c6c6; }
  .toast--danger svg { color: var(--danger); flex-shrink: 0; }
  .toast__msg { flex: 1; }
  .toast__close {
    border: none; background: none; cursor: pointer;
    color: inherit; opacity: .6; font-size: 1rem; line-height: 1; padding: 0 .1rem;
  }
  .toast__close:hover { opacity: 1; }
  @keyframes toastIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
  @keyframes toastOut { from { opacity: 1; transform: translateY(0); } to { opacity: 0; transform: translateY(-8px); } }

  @media (max-width: 640px) {
    .toast-container { top: .6rem; right: .6rem; left: .6rem; max-width: none; }
    .toast { max-width: none; padding: .65rem .8rem; font-size: .78rem; border-radius: 8px; }
  }
</style>
</head>
<body>

<div class="app-shell" id="appShell">

  <div class="toast-container" id="toastContainer"></div>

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
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link active">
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
        <button class="topbar__menu" id="menuToggle" type="button" aria-label="Toggle menu" aria-expanded="false" aria-controls="sidebar">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
      </div>
    </div>

    <div class="content">

      <div class="page-head">
        <div>
          <h1 class="greeting">Invoices</h1>
          <p class="subgreeting"><?= e($companyName) ?> &middot; all client invoices in one place</p>
        </div>
        <a class="btn btn--new" href="form.php" data-modal="form.php" aria-label="New invoice" title="New invoice">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
          <span class="btn--new__label">New invoice</span>
        </a>
      </div>

      <div id="tableRegion">
        <?php render_table_region($invoices, $statusVariants, $invoiceCount, $totalValue, $overdueCount, $overdueValue, $search); ?>
      </div>

    </div>
  </div>

  <!-- ---------- MODAL ---------- -->
  <div class="modal-overlay" id="modalOverlay">
    <div class="modal-box" id="modalBox" role="dialog" aria-modal="true">
      <button class="modal-close" id="modalClose" type="button" aria-label="Close">&times;</button>
      <div class="modal-body" id="modalBody">

      </div>
    </div>
  </div>

</div>

<script>
  // Event-delegated sidebar toggle: every click is resolved fresh from the
  // actual tapped element, so this keeps working even if this page is
  // later wrapped in a shared layout that introduces duplicate ids.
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

  // ---------- TOAST: success/failure message, auto-dismisses ----------
  var TOAST_DURATION_MS = 20000;
  var TOAST_ICONS = {
    success: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/><path d="M8 12.5l2.5 2.5L16 9.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    danger: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/><path d="M12 8v5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><circle cx="12" cy="16" r="1" fill="currentColor"/></svg>'
  };

  function showToast(message, type) {
    type = type || 'success';
    var container = document.getElementById('toastContainer');
    if (!container) return;

    var toast = document.createElement('div');
    toast.className = 'toast toast--' + type;
    toast.innerHTML =
      (TOAST_ICONS[type] || TOAST_ICONS.success) +
      '<span class="toast__msg"></span>' +
      '<button type="button" class="toast__close" aria-label="Dismiss">&times;</button>';
    toast.querySelector('.toast__msg').textContent = message;

    container.appendChild(toast);

    var hideTimer = setTimeout(function () { dismissToast(toast); }, TOAST_DURATION_MS);

    toast.querySelector('.toast__close').addEventListener('click', function () {
      clearTimeout(hideTimer);
      dismissToast(toast);
    });
  }

  function dismissToast(toast) {
    toast.classList.add('toast--hide');
    toast.addEventListener('animationend', function () { toast.remove(); }, { once: true });
  }

  // ---------- MODAL: New / Edit / View invoices without leaving the page ----------
  (function () {
    var shell = document.getElementById('appShell');
    var overlay = document.getElementById('modalOverlay');
    var body = document.getElementById('modalBody');
    var closeBtn = document.getElementById('modalClose');
    var tableRegion = document.getElementById('tableRegion');

    // Fragments fetched into the modal (e.g. preview.php's invoice sheet)
    // may include their own <script> tags for things like scale-to-fit
    // sizing. Elements inserted via innerHTML never auto-run <script>
    // tags, so after injecting the HTML we manually recreate any script
    // nodes to make them execute — this doesn't change how form.php's
    // fragment behaves, it simply enables scripts for fragments that
    // choose to include one.
    function runScripts(container) {
      var scripts = container.querySelectorAll('script');
      scripts.forEach(function (oldScript) {
        var newScript = document.createElement('script');
        for (var i = 0; i < oldScript.attributes.length; i++) {
          var attr = oldScript.attributes[i];
          newScript.setAttribute(attr.name, attr.value);
        }
        newScript.textContent = oldScript.textContent;
        oldScript.parentNode.replaceChild(newScript, oldScript);
      });
    }

    // Re-fetches just the stat cards + invoices table (same URL, so any
    // active search stays applied) and swaps it in place — no navigation,
    // no full-page reload, so the added/edited row shows up immediately.
    function refreshTable() {
      if (!tableRegion) return;
      fetch(window.location.href, { headers: { 'X-Requested-With': 'fetch' } })
        .then(function (res) { return res.text(); })
        .then(function (html) { tableRegion.innerHTML = html; })
        .catch(function () { /* table just keeps its last known state */ });
    }

    function openModal(url) {
      overlay.classList.add('open');
      shell.classList.add('blurred');
      document.body.style.overflow = 'hidden';
      body.innerHTML = '<div class="modal-loading">Loading&hellip;</div>';

      fetch(url, { headers: { 'X-Requested-With': 'fetch' } })
        .then(function (res) { return res.text(); })
        .then(function (html) {
          body.innerHTML = html;
          bindModalForm();
          runScripts(body);
        })
        .catch(function () {
          body.innerHTML = '<p>Could not load this. Please try again.</p>';
        });
    }

    function closeModal() {
      overlay.classList.remove('open');
      shell.classList.remove('blurred');
      document.body.style.overflow = '';
      body.innerHTML = '';
    }

    function bindModalForm() {
      var form = body.querySelector('form[data-modal-form]');
      if (!form) return;

      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;

        fetch(form.getAttribute('action') || window.location.href, {
          method: 'POST',
          headers: { 'X-Requested-With': 'fetch' },
          body: new FormData(form)
        })
          .then(function (res) { return res.text(); })
          .then(function (text) {
            // form.php always responds with readable markup (never bare
            // JSON): either a small [data-invoice-result="success"] banner,
            // or the form re-rendered with an inline [alert--error] on
            // validation failure. Parse it as HTML rather than JSON.
            var doc = new DOMParser().parseFromString(text, 'text/html');
            var resultEl = doc.querySelector('[data-invoice-result]');

            if (resultEl && resultEl.getAttribute('data-invoice-result') === 'success') {
              var successMsg = doc.querySelector('.alert--success');
              closeModal();
              refreshTable();
              showToast(successMsg ? successMsg.textContent.trim() : 'Saved successfully.', 'success');
            } else {
              // Validation failed — re-render the form fragment in the modal
              // so the person sees exactly what to fix, and also surface it
              // as a red toast for visibility.
              body.innerHTML = text;
              bindModalForm();
              runScripts(body);
              if (submitBtn) submitBtn.disabled = false;

              var errorMsg = doc.querySelector('.alert--error');
              if (errorMsg) showToast(errorMsg.textContent.trim(), 'danger');
            }
          })
          .catch(function () {
            if (submitBtn) submitBtn.disabled = false;
            showToast('Something went wrong saving this invoice. Please try again.', 'danger');
          });
      });
    }

    closeBtn.addEventListener('click', closeModal);
    overlay.addEventListener('click', function (e) { if (e.target === overlay) closeModal(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && overlay.classList.contains('open')) closeModal(); });

    // Intercept clicks on any element carrying data-modal="url".
    // The Download action deliberately has no data-modal attribute, so it
    // falls through to a normal navigation/download instead of opening
    // the modal.
    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-modal]');
      if (!trigger) return;
      // Allow modifier-click / middle-click to still open a normal new tab.
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) return;
      e.preventDefault();
      openModal(trigger.getAttribute('data-modal'));
    });

    // Expose closeModal for fragments (e.g. Cancel buttons) to call.
    window.__invoiceModalClose = closeModal;
  })();
</script>

</body>
</html>
<?php
// Flush the buffered output with any leading whitespace/BOM stripped.
echo ltrim(ob_get_clean());