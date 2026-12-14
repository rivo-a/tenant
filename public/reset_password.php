<?php
declare(strict_types=1);

/*
 * Account recovery, step 2: consume the token and set a new password.
 * Every existing login session for the account is invalidated afterwards
 * (auth.php compares the password fingerprint held in each session).
 */

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/verification.php';

$token = is_scalar($_GET['token'] ?? null) ? trim((string)$_GET['token']) : '';
$error = '';
$done = false;

$pdo = getDB();
$reset = null;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
    $stmt = $pdo->prepare("
        SELECT r.id, r.admin_id, r.expires_at, r.used_at, a.full_name, a.email
        FROM password_resets r
        JOIN admins a ON a.id = r.admin_id AND a.is_active = 1
        WHERE r.token_hash = :hash
        LIMIT 1
    ");
    $stmt->execute([':hash' => hash('sha256', $token)]);
    $reset = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($reset === null) {
    $error = 'This reset link is not valid. Request a new one.';
} elseif ($reset['used_at'] !== null) {
    $error = 'This reset link has already been used. Request a new one.';
} elseif (new DateTimeImmutable((string)$reset['expires_at'], new DateTimeZone('UTC')) < new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
    $error = 'This reset link has expired. Request a new one.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '' && $reset !== null) {
    try {
        verify_csrf(is_scalar($_POST['csrf'] ?? null) ? (string)$_POST['csrf'] : '');

        $password = is_scalar($_POST['password'] ?? null) ? (string)$_POST['password'] : '';
        $confirm = is_scalar($_POST['password_confirm'] ?? null) ? (string)$_POST['password_confirm'] : '';

        if (strlen($password) < 8) {
            throw new RuntimeException('Use at least 8 characters.');
        }
        if ($password !== $confirm) {
            throw new RuntimeException('The two passwords do not match.');
        }

        $pdo->beginTransaction();

        $update = $pdo->prepare('UPDATE admins SET password = :password WHERE id = :id AND is_active = 1');
        $update->execute([
            ':password' => password_hash($password, PASSWORD_DEFAULT),
            ':id' => (int)$reset['admin_id'],
        ]);

        $pdo->prepare('UPDATE password_resets SET used_at = CURRENT_TIMESTAMP WHERE id = :id')
            ->execute([':id' => (int)$reset['id']]);
        $pdo->prepare('UPDATE password_resets SET used_at = CURRENT_TIMESTAMP WHERE admin_id = :id AND used_at IS NULL')
            ->execute([':id' => (int)$reset['admin_id']]);

        // Any verification authorisation granted to this manager dies with the
        // old password too.
        $businessId = (int)$pdo->query('SELECT admin_id FROM admins WHERE id = ' . (int)$reset['admin_id'])->fetchColumn();

        $pdo->commit();

        try {
            pv_end_sessions($pdo, (int)$reset['admin_id'], null, 'password_reset');
            if ($businessId > 0) {
                pv_end_sessions($pdo, $businessId, (int)$reset['admin_id'], 'password_reset');
            }
        } catch (Throwable $ignored) {
            // A business may not exist yet on a brand new landlord account.
        }

        if (function_exists('logAudit')) {
            logAudit((int)$reset['admin_id'], 'PASSWORD_RESET', 'Password reset completed through email recovery.');
        }

        $done = true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Set a new password · Urbahan</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/auth.css">
  <script src="assets/js/auth.js" defer></script>
</head>
<body>
<div class="auth">
  <div class="auth-main">
    <header class="auth-top">
      <a href="index.php" class="brand" aria-label="Urbahan home">
        <img src="/tenant-system/public/assets/urbahan-logo.png" alt="" onerror="this.outerHTML='<span class=&quot;fb&quot;>U.</span>'">
        <span>Urbahan</span>
      </a>
      <a href="login.php" class="top-link">Sign in</a>
    </header>

    <main class="auth-center">
      <div class="panel">
        <div class="card">
          <p class="eyebrow">Account recovery</p>
          <h1 class="title">Set a new password</h1>

          <?php if ($done): ?>
            <p class="lead">Your password has been changed. Every existing session has been signed out.</p>
            <a class="btn" href="login.php">
              <span>Sign in with the new password</span>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
          <?php else: ?>
            <?php if ($error !== ''): ?>
              <div class="alert" role="alert">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>
                <span><?= e($error) ?></span>
              </div>
            <?php endif; ?>

            <?php if ($reset !== null && $error === ''): ?>
              <p class="lead">For <?= e((string)$reset['email']) ?>. Use at least 8 characters.</p>
              <form method="post" novalidate data-auth>
                <?= csrf_field() ?>
                <div class="field">
                  <label class="lbl" for="password">New password</label>
                  <span class="pw">
                    <input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password" data-strength-input>
                    <button type="button" data-pw-toggle aria-controls="password" aria-pressed="false" aria-label="Show password">Show</button>
                  </span>
                  <div class="meter" data-strength data-l="0" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                </div>
                <div class="field">
                  <label class="lbl" for="password_confirm">Repeat password</label>
                  <span class="pw">
                    <input class="input" id="password_confirm" name="password_confirm" type="password" required minlength="8" autocomplete="new-password" data-confirm-input>
                    <button type="button" data-pw-toggle aria-controls="password_confirm" aria-pressed="false" aria-label="Show password">Show</button>
                  </span>
                  <span class="help match" data-match aria-live="polite"></span>
                </div>
                <button type="submit" class="btn">
                  <span>Save new password</span>
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
              </form>
            <?php else: ?>
              <p class="mt-4"><a class="btn" href="forgot_password.php"><span>Request a new link</span></a></p>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    </main>

    <footer class="auth-foot">
      <span>© <?= date('Y') ?> Urbahan · rent and maintenance for rental property</span>
      <span>Kampala, Uganda</span>
    </footer>
  </div>
</div>
</body>
</html>
