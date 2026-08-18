<?php
require_once __DIR__ . '/../config/config.php';
require_login();

$user = current_user();
$companyId = $user['company_id'];

// True when this file is being fetched to fill the Add/Edit modal on
// receipts/index.php, rather than being opened as a full page (no-JS
// fallback). Either signal is enough: the explicit ?ajax=1 query param
// (used so the very first GET load — before any JS runs — still returns
// just the fragment) or the fetch()-set XHR header on the POST.
$isAjax = isset($_GET['ajax']) || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$receipt = [
    'number' => '', 'client_name' => '', 'client_contact' => '',
    'description' => '', 'amount' => '', 'payment_method' => 'cash',
    'issued_date' => date('Y-m-d'), 'reference_no' => '', 'balance' => '',
];
$error = '';

if ($id) {
    $stmt = db()->prepare('SELECT * FROM receipts WHERE id = ? AND company_id = ?');
    $stmt->execute([$id, $companyId]);
    $found = $stmt->fetch();
    if (!$found) {
        if ($isAjax) {
            http_response_code(404);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Receipt not found.']);
            exit;
        }
        redirect('receipts/index.php');
    }
    $receipt = $found;
}

$companyStmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
$companyStmt->execute([$companyId]);
$companyName = $companyStmt->fetch()['name'] ?? APP_NAME;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $receipt['client_name'] = trim($_POST['client_name'] ?? '');
    $receipt['client_contact'] = trim($_POST['client_contact'] ?? '');
    $receipt['description'] = trim($_POST['description'] ?? '');
    $receipt['amount'] = $_POST['amount'] ?? '';
    $receipt['payment_method'] = $_POST['payment_method'] ?? 'cash';
    $receipt['issued_date'] = $_POST['issued_date'] ?? date('Y-m-d');
    $receipt['reference_no'] = trim($_POST['reference_no'] ?? '');
    $receipt['balance'] = trim($_POST['balance'] ?? '');

    if (!$receipt['client_name'] || !is_numeric($receipt['amount']) || (float) $receipt['amount'] <= 0) {
        $error = 'Please provide a client name and a valid amount.';
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $error]);
            exit;
        }
    } else {
        if ($id) {
            db()->prepare('UPDATE receipts SET client_name=?, client_contact=?, description=?, amount=?, payment_method=?, issued_date=?, reference_no=?, balance=? WHERE id=? AND company_id=?')
                ->execute([
                    $receipt['client_name'], $receipt['client_contact'], $receipt['description'],
                    $receipt['amount'], $receipt['payment_method'], $receipt['issued_date'],
                    $receipt['reference_no'], $receipt['balance'],
                    $id, $companyId,
                ]);
            flash('success', 'Receipt updated.');
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'id' => $id]);
                exit;
            }
            redirect('receipts/preview.php?id=' . $id);
        } else {
            $number = next_document_number('receipt', $companyId);
            db()->prepare('INSERT INTO receipts (company_id, number, client_name, client_contact, description, amount, payment_method, issued_date, reference_no, balance, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    $companyId, $number, $receipt['client_name'], $receipt['client_contact'],
                    $receipt['description'], $receipt['amount'], $receipt['payment_method'],
                    $receipt['issued_date'], $receipt['reference_no'], $receipt['balance'],
                    $user['id'],
                ]);
            $newId = db()->lastInsertId();
            flash('success', 'Receipt created.');
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'id' => $newId]);
                exit;
            }
            redirect('receipts/preview.php?id=' . $newId);
        }
    }
}

$pageTitle = $id ? 'Edit Receipt' : 'New Receipt';
$previewNumber = $receipt['number'] ?: 'RCT-' . date('Y') . '-····';
$initial = strtoupper(substr($user['name'] ?? '?', 0, 1));

// The form action always includes the same id/ajax query params it was
// loaded with, so the modal's fetch-based submit (see index.php) posts
// back to this exact URL and re-enters the branches above correctly.
$formAction = 'form.php' . ($id ? '?id=' . $id : '') . ($isAjax ? ($id ? '&ajax=1' : '?ajax=1') : '');

/* -------------------------------------------------------------------
 * The markup below is shared by both render modes. When loaded inside
 * the modal ($isAjax) we skip the surrounding <html>/sidebar/topbar
 * chrome (the list page already has all of that) and only output the
 * styled fragment; when loaded as a normal page we wrap it in the full
 * shell, same as before.
 * ------------------------------------------------------------------- */
ob_start();
?>
<style>
  .rcpt-modal, .rcpt-modal *, .rcpt-modal *::before, .rcpt-modal *::after { box-sizing: border-box; }

  .rcpt-modal {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --brand-blue-dark: #1558b0;
    --brand-orange: #ffa726;
    --brand-blue-tint: #e8f0fe;
    --line: #dde6f5;
    --danger: #c0392b;
    --danger-bg: #fdecea;
    --radius: 12px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: var(--ink);
    background: var(--bg);
    padding: 1.5rem 1.25rem 1.75rem;
    border-radius: var(--radius);
  }
  .rcpt-modal a { color: inherit; text-decoration: none; }

  .rcpt-modal .page-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.4rem;
    flex-wrap: wrap;
    padding-right: 2.25rem; /* room for the modal's own close button */
  }
  .rcpt-modal .page-head h1 {
    font-family: 'Sora', sans-serif;
    font-weight: 600;
    font-size: 1.4rem;
    margin: 0;
    letter-spacing: -0.01em;
  }
  .rcpt-modal .back-link {
    font-size: .82rem;
    color: var(--ink-soft);
    text-decoration: none;
    border-bottom: 1px solid transparent;
    background: none;
    border-top: none; border-left: none; border-right: none;
    cursor: pointer;
    font-family: inherit;
  }
  .rcpt-modal .back-link:hover { border-bottom-color: var(--ink-soft); }

  .rcpt-modal .layout {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1.5rem;
    align-items: start;
  }

  .rcpt-modal .form-card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    padding: 1.5rem;
  }
  .rcpt-modal .alert {
    padding: .7rem .9rem;
    border-radius: 8px;
    margin-bottom: 1.1rem;
    font-size: .86rem;
    background: var(--danger-bg);
    color: var(--danger);
    border: 1px solid rgba(176, 51, 42, 0.18);
  }
  .rcpt-modal .field { margin-bottom: 1.05rem; }
  .rcpt-modal .field label {
    font-size: .74rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--ink-soft);
    margin-bottom: .4rem;
    display: block;
  }
  .rcpt-modal .field-input, .rcpt-modal select {
    width: 100%;
    padding: .68rem .8rem;
    border-radius: 8px;
    border: 1px solid var(--line);
    font-size: .95rem;
    background: var(--bg);
    font-family: inherit;
    color: var(--ink);
    transition: border-color .15s ease, background .15s ease;
  }
  .rcpt-modal .field-input:focus, .rcpt-modal select:focus {
    outline: none;
    border-color: var(--brand-blue);
    background: var(--surface);
    box-shadow: 0 0 0 3px rgba(26, 115, 232, 0.14);
  }
  .rcpt-modal #amount {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 500;
    font-size: 1.05rem;
  }
  .rcpt-modal .field-row { display: flex; gap: 1rem; }
  .rcpt-modal .field-row .field { flex: 1; }

  .rcpt-modal .submit-btn {
    width: 100%;
    padding: .8rem 1.2rem;
    border-radius: 8px;
    border: none;
    background: var(--brand-blue);
    color: #fff;
    font-weight: 600;
    font-size: .95rem;
    cursor: pointer;
    transition: background .15s ease, transform .1s ease;
    margin-top: .3rem;
  }
  .rcpt-modal .submit-btn:hover { background: var(--brand-blue-dark); }
  .rcpt-modal .submit-btn:active { transform: scale(0.99); }
  .rcpt-modal .submit-btn:disabled { opacity: .7; cursor: default; }

  .rcpt-modal .stub-wrap { position: static; }
  .rcpt-modal .stub-label {
    font-size: .72rem;
    text-transform: uppercase;
    letter-spacing: .08em;
    color: var(--ink-soft);
    margin: 0 0 .6rem .2rem;
  }
  .rcpt-modal .stub {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 4px;
    padding: 1.4rem 1.3rem 1.1rem;
    box-shadow: 0 1px 2px rgba(30,35,33,0.04), 0 10px 24px -12px rgba(30,35,33,0.18);
    position: relative;
  }
  .rcpt-modal .stub::before {
    content: "";
    position: absolute;
    left: 0; right: 0; bottom: 3.6rem;
    border-top: 1.5px dashed var(--line);
  }
  .rcpt-modal .stub-brand {
    font-family: 'Sora', sans-serif;
    font-weight: 600;
    font-size: 1.05rem;
    letter-spacing: -.005em;
  }
  .rcpt-modal .stub-meta {
    font-family: 'JetBrains Mono', monospace;
    font-size: .72rem;
    color: var(--ink-soft);
    margin-top: .25rem;
  }
  .rcpt-modal .stub-rule {
    border: none;
    border-top: 1px solid var(--line);
    margin: .9rem 0 .7rem;
  }
  .rcpt-modal .stub-row {
    display: flex;
    justify-content: space-between;
    gap: .8rem;
    font-size: .85rem;
    margin-bottom: .45rem;
    line-height: 1.4;
  }
  .rcpt-modal .stub-row dt { color: var(--ink-soft); flex-shrink: 0; }
  .rcpt-modal .stub-row dd { margin: 0; text-align: right; font-weight: 500; overflow-wrap: anywhere; }
  .rcpt-modal .stub-total {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-top: 1rem;
    padding-top: .9rem;
  }
  .rcpt-modal .stub-total .label {
    font-size: .78rem;
    text-transform: uppercase;
    letter-spacing: .06em;
    color: var(--ink-soft);
  }
  .rcpt-modal .stub-total .value {
    font-family: 'JetBrains Mono', monospace;
    font-weight: 700;
    font-size: 1.4rem;
    color: var(--brand-orange);
  }
  .rcpt-modal .stub-teeth {
    height: 10px;
    margin-top: 1.2rem;
    background: repeating-linear-gradient(
      90deg,
      var(--bg) 0 6px,
      transparent 6px 12px
    );
    border-radius: 0 0 4px 4px;
  }

  @media (min-width: 820px) {
    .rcpt-modal .layout { grid-template-columns: 1.15fr 0.85fr; }
  }

  @media (max-width: 640px) {
    .rcpt-modal { padding: 1rem .85rem 1.25rem; }
    .rcpt-modal .page-head { margin-bottom: .85rem; gap: .5rem; }
    .rcpt-modal .page-head h1 { font-size: 1.05rem; }
    .rcpt-modal .layout { gap: .85rem; }
    .rcpt-modal .form-card { padding: .9rem; border-radius: 9px; }
    .rcpt-modal .field-row { flex-direction: column; gap: .5rem; }
  }
</style>

<div class="rcpt-modal">
  <div class="page-head">
    <h1><?= e($pageTitle) ?></h1>
    <?php if ($isAjax): ?>
      <button type="button" class="back-link" data-modal-close>Cancel</button>
    <?php else: ?>
      <a class="back-link" href="index.php">&larr; Back to Receipts</a>
    <?php endif; ?>
  </div>

  <div class="layout">
    <div class="form-card">
      <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" id="receiptForm" action="<?= e($formAction) ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field">
          <label for="client_name">Received with thanks from</label>
          <input class="field-input" id="client_name" name="client_name" value="<?= e($receipt['client_name']) ?>" required>
        </div>
        <div class="field">
          <label for="client_contact">Telephone</label>
          <input class="field-input" id="client_contact" name="client_contact" value="<?= e($receipt['client_contact']) ?>">
        </div>
        <div class="field">
          <label for="description">Being payment of</label>
          <input class="field-input" id="description" name="description" value="<?= e($receipt['description']) ?>">
        </div>
        <div class="field-row">
          <div class="field">
            <label for="amount">Amount (<?= APP_CURRENCY ?>)</label>
            <input class="field-input" type="number" step="0.01" min="0" id="amount" name="amount" value="<?= e((string) $receipt['amount']) ?>" required>
          </div>
          <div class="field">
            <label for="payment_method">Payment method</label>
            <select id="payment_method" name="payment_method">
              <?php foreach (['cash' => 'Cash', 'mtn_momo' => 'MTN Mobile Money', 'airtel_money' => 'Airtel Money', 'bank' => 'Bank'] as $val => $label): ?>
                <option value="<?= $val ?>" <?= $receipt['payment_method'] === $val ? 'selected' : '' ?>><?= $label ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="field">
          <label for="issued_date">Date issued</label>
          <input class="field-input" type="date" id="issued_date" name="issued_date" value="<?= e($receipt['issued_date']) ?>" required>
        </div>
        <div class="field-row">
          <div class="field">
            <label for="reference_no">Cash/Cheque No.</label>
            <input class="field-input" id="reference_no" name="reference_no" value="<?= e($receipt['reference_no']) ?>" placeholder="Optional">
          </div>
          <div class="field">
            <label for="balance">Balance (<?= APP_CURRENCY ?>)</label>
            <input class="field-input" type="number" step="0.01" min="0" id="balance" name="balance" value="<?= e((string) $receipt['balance']) ?>" placeholder="Optional">
          </div>
        </div>

        <button class="submit-btn" type="submit"><?= $id ? 'Save changes' : 'Create receipt' ?></button>
      </form>
    </div>

    <div class="stub-wrap">
      <p class="stub-label">Live preview</p>
      <div class="stub">
        <div class="stub-brand"><?= e($companyName) ?></div>
        <div class="stub-meta">RECEIPT <?= e($previewNumber) ?> · <span id="stubDate"></span></div>
        <hr class="stub-rule">
        <dl style="margin:0;">
          <div class="stub-row">
            <dt>Received with thanks from</dt>
            <dd id="stubClient">—</dd>
          </div>
          <div class="stub-row" id="stubForRow" style="display:none;">
            <dt>Being payment of</dt>
            <dd id="stubFor"></dd>
          </div>
          <div class="stub-row">
            <dt>Payment</dt>
            <dd id="stubMethod">Cash</dd>
          </div>
          <div class="stub-row" id="stubRefRow" style="display:none;">
            <dt>Cash/Cheque No.</dt>
            <dd id="stubRef"></dd>
          </div>
          <div class="stub-row" id="stubBalanceRow" style="display:none;">
            <dt>Balance</dt>
            <dd id="stubBalance"></dd>
          </div>
        </dl>
        <div class="stub-total">
          <span class="label">Total</span>
          <span class="value" id="stubAmount">UGX 0</span>
        </div>
        <div class="stub-teeth"></div>
      </div>
    </div>
  </div>
</div>

<script>
  (function () {
    var currency = '<?= APP_CURRENCY ?>';
    var methodLabels = {
      cash: 'Cash',
      mtn_momo: 'MTN Mobile Money',
      airtel_money: 'Airtel Money',
      bank: 'Bank'
    };

    // Scope all lookups to the .rcpt-modal block rendered immediately
    // above this script tag, so this works whether the fragment landed in
    // the modal or in the full-page fallback layout.
    var root = document.currentScript.previousElementSibling || document;

    var clientInput = root.querySelector('#client_name');
    var descInput = root.querySelector('#description');
    var amountInput = root.querySelector('#amount');
    var methodSelect = root.querySelector('#payment_method');
    var dateInput = root.querySelector('#issued_date');
    var refInput = root.querySelector('#reference_no');
    var balanceInput = root.querySelector('#balance');

    var stubClient = root.querySelector('#stubClient');
    var stubForRow = root.querySelector('#stubForRow');
    var stubFor = root.querySelector('#stubFor');
    var stubMethod = root.querySelector('#stubMethod');
    var stubAmount = root.querySelector('#stubAmount');
    var stubDate = root.querySelector('#stubDate');
    var stubRefRow = root.querySelector('#stubRefRow');
    var stubRef = root.querySelector('#stubRef');
    var stubBalanceRow = root.querySelector('#stubBalanceRow');
    var stubBalance = root.querySelector('#stubBalance');

    if (!clientInput || !amountInput) return;

    function formatMoney(n) {
      var num = parseFloat(n) || 0;
      return currency + ' ' + num.toLocaleString('en-US', { maximumFractionDigits: 0 });
    }

    function formatDate(value) {
      if (!value) return '';
      var d = new Date(value + 'T00:00:00');
      if (isNaN(d.getTime())) return '';
      return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function render() {
      stubClient.textContent = clientInput.value.trim() || '—';

      if (descInput.value.trim()) {
        stubForRow.style.display = 'flex';
        stubFor.textContent = descInput.value.trim();
      } else {
        stubForRow.style.display = 'none';
      }

      stubMethod.textContent = methodLabels[methodSelect.value] || 'Cash';
      stubAmount.textContent = formatMoney(amountInput.value);
      stubDate.textContent = formatDate(dateInput.value);

      if (refInput.value.trim()) {
        stubRefRow.style.display = 'flex';
        stubRef.textContent = refInput.value.trim();
      } else {
        stubRefRow.style.display = 'none';
      }

      if (balanceInput.value !== '') {
        stubBalanceRow.style.display = 'flex';
        stubBalance.textContent = formatMoney(balanceInput.value);
      } else {
        stubBalanceRow.style.display = 'none';
      }
    }

    [clientInput, descInput, amountInput, dateInput, refInput, balanceInput].forEach(function (el) {
      el.addEventListener('input', render);
    });
    methodSelect.addEventListener('change', render);

    render();

    // Guard against a zero/negative amount before the round-trip. The
    // actual submit (fetch vs. normal POST) is wired up by index.php's
    // modal script when this fragment is loaded into the modal; when
    // loaded as a plain page this is just a normal form submit.
    var formEl = root.querySelector('#receiptForm');
    if (formEl) {
      formEl.addEventListener('submit', function (e) {
        var amount = parseFloat(amountInput.value);
        if (isNaN(amount) || amount <= 0) {
          e.preventDefault();
          amountInput.focus();
        }
      });
    }
  })();
</script>
<?php
$fragment = ob_get_clean();

if ($isAjax) {
    // Modal fetch: return just the styled fragment, no page chrome.
    echo $fragment;
    exit;
}

// Buffer the full-page render so we can strip any accidental leading
// whitespace/BOM coming from config.php or other includes.
ob_start();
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
  *, *::before, *::after { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }

  :root {
    --bg: #eef3fc;
    --surface: #ffffff;
    --ink: #333333;
    --ink-soft: #6b6b6b;
    --brand-blue: #1a73e8;
    --brand-blue-dark: #1558b0;
    --brand-orange: #ffa726;
    --brand-blue-tint: #e8f0fe;
    --line: #dde6f5;
    --danger: #c0392b;
    --danger-bg: #fdecea;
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
    max-width: 1000px;
    margin: 0 auto;
    padding: 1.5rem 1.25rem 3rem;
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
    .sidebar { transition: none; }
  }

  /* Full-page fallback reuses the same look as the modal fragment. */
  .content .rcpt-modal { background: none; padding: 0; }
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
      <a href="<?= BASE_URL ?>dashboard/index.php" class="nav-link">Dashboard</a>
      <a href="<?= BASE_URL ?>receipts/index.php" class="nav-link active">Receipts</a>
      <a href="<?= BASE_URL ?>invoices/index.php" class="nav-link">Invoices</a>
      <a href="<?= BASE_URL ?>cashbooks/index.php" class="nav-link">Cash Books</a>
      <a href="<?= BASE_URL ?>analytics/index.php" class="nav-link">Analytics</a>
      <a href="<?= BASE_URL ?>settings/company-profile.php" class="nav-link">Settings</a>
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
      <?= $fragment ?>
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
echo ltrim(ob_get_clean());