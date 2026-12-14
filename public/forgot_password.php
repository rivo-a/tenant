<?php
declare(strict_types=1);

/*
 * Account recovery, step 1: request a reset link.
 * The response never reveals whether an address is registered.
 */

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/mail.php';
require_once __DIR__ . '/../core/verification.php';

if (!empty($_SESSION['admin_id'])) {
    redirect(auth_home_for_role());
}

$sent = false;
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = is_scalar($_POST['email'] ?? null) ? trim((string)$_POST['email']) : '';

    try {
        verify_csrf(is_scalar($_POST['csrf'] ?? null) ? (string)$_POST['csrf'] : '');

        // Throttle: at most 3 requests per 15 minutes per browser session.
        $now = time();
        $attempts = is_array($_SESSION['pw_reset_attempts'] ?? null) ? $_SESSION['pw_reset_attempts'] : ['n' => 0, 'at' => $now];
        if (($now - (int)$attempts['at']) > 900) {
            $attempts = ['n' => 0, 'at' => $now];
        }
        $attempts['n'] = (int)$attempts['n'] + 1;
        $_SESSION['pw_reset_attempts'] = $attempts;

        if ($attempts['n'] > 3) {
            throw new RuntimeException('Too many reset requests. Wait 15 minutes and try again.');
        }

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Enter a valid email address.');
        }

        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT id, full_name, is_active FROM admins WHERE LOWER(email) = LOWER(:email) LIMIT 1');
        $stmt->execute([':email' => $email]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($account && (int)$account['is_active'] === 1) {
            $token = bin2hex(random_bytes(32));
            $expires = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify('+30 minutes')
                ->format('Y-m-d H:i:s');

            $pdo->prepare('DELETE FROM password_resets WHERE admin_id = :id OR expires_at < CURRENT_TIMESTAMP')
                ->execute([':id' => (int)$account['id']]);

            $insert = $pdo->prepare("
                INSERT INTO password_resets (admin_id, token_hash, expires_at, ip_address)
                VALUES (:admin_id, :token_hash, :expires_at, :ip)
            ");
            $insert->execute([
                ':admin_id' => (int)$account['id'],
                ':token_hash' => hash('sha256', $token),
                ':expires_at' => $expires,
                ':ip' => substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
            ]);

            $link = rtrim(app_base_url(), '/') . '/reset_password.php?token=' . $token;
            $body = "Hello " . ($account['full_name'] ?: 'there') . ",\n\n"
                . "Use this link to set a new Urbahan password. It expires in 30 minutes and works once:\n\n"
                . $link . "\n\n"
                . "If you did not ask for this, ignore the message — your password stays unchanged.\n";

            send_app_mail($email, 'Reset your Urbahan password', $body);
        }

        $sent = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset your password · Urbahan</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/auth.css">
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
          <h1 class="title">Forgot your password?</h1>
          <p class="lead">Enter the email on your account. We will send a single-use link that expires in 30 minutes.</p>

          <?php if ($error !== ''): ?>
            <div class="alert" role="alert">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>
              <span><?= e($error) ?></span>
            </div>
          <?php endif; ?>

          <?php if ($sent): ?>
            <div class="alert" role="status">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/></svg>
              <span>If that email is registered, the reset link is on its way. Check the spam folder too.</span>
            </div>
          <?php else: ?>
            <form method="post" novalidate>
              <?= csrf_field() ?>
              <label class="field">
                <span class="lbl">Email address</span>
                <input class="input" type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" autocapitalize="none" spellcheck="false" autofocus>
              </label>
              <button type="submit" class="btn">
                <span>Send reset link</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
              </button>
            </form>
          <?php endif; ?>

          <p class="swap">Remembered it? <a href="login.php">Sign in</a></p>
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
