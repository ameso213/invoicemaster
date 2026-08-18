<?php
/**
 * Shared helper functions used across every module.
 */

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function money(float $amount): string
{
    return APP_CURRENCY . ' ' . number_format($amount, 0);
}

function redirect(string $path): void
{
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}

function flash(string $key, ?string $message = null)
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $msg = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $msg;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        redirect('auth/login.php');
    }
}

function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    static $user = null;
    if ($user === null) {
        $stmt = db()->prepare('SELECT id, name, email, company_id, role FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
    }
    return $user;
}

function current_company(): ?array
{
    static $company = null;
    if ($company === null) {
        $user = current_user();
        if (!$user) return null;
        $stmt = db()->prepare('SELECT * FROM companies WHERE id = ?');
        $stmt->execute([$user['company_id']]);
        $company = $stmt->fetch() ?: null;
    }
    return $company;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}

function next_document_number(string $type, int $companyId): string
{
    // type: 'receipt' | 'invoice' | 'cashbook'
    $prefixes = ['receipt' => 'RCT', 'invoice' => 'INV', 'cashbook' => 'CB'];
    $prefix = $prefixes[$type] ?? strtoupper(substr($type, 0, 3));

    $stmt = db()->prepare(
        'SELECT COUNT(*) AS c FROM ' . $type . 's WHERE company_id = ? AND YEAR(created_at) = YEAR(CURDATE())'
    );
    $stmt->execute([$companyId]);
    $count = (int) $stmt->fetch()['c'] + 1;

    return sprintf('%s-%s-%04d', $prefix, date('Y'), $count);
}