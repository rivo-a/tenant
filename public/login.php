<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';

if (isLoggedIn()) {
    redirect(auth_home_for_role());
}

$pdo = getDB();

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read the username first so it survives a failed attempt (the password never does).
    $username = is_scalar($_POST['username'] ?? null) ? trim((string)$_POST['username']) : '';

    try {
        verify_csrf($_POST['csrf'] ?? '');

        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            throw new RuntimeException('Username and password are required.');
        }

        // ✅ IMPORTANT: include role in SELECT
        $stmt = $pdo->prepare("
            SELECT id, username, password, full_name, role, is_active
            FROM admins
            WHERE username = :username
            LIMIT 1
        ");
        $stmt->execute([':username' => $username]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin) {
            throw new RuntimeException('Invalid username or password.');
        }

        if (!password_verify($password, (string)$admin['password'])) {
            throw new RuntimeException('Invalid username or password.');
        }

        // A suspended account cannot even start a session.
        if ((int)($admin['is_active'] ?? 0) !== 1) {
            logAudit((int)$admin['id'], 'LOGIN_BLOCKED', 'Sign-in blocked: account is suspended.');
            throw new RuntimeException('This account has been suspended. Contact the account owner.');
        }

        secure_login();

        // ✅ Single consistent session contract (new)
        $_SESSION['admin'] = [
            'id'   => (int)$admin['id'],
            'name' => (string)$admin['full_name'],
            'role' => (string)($admin['role'] ?? 'caretaker'),
        ];

        // ✅ Backward compatibility (so older pages still work)
        $_SESSION['admin_id']   = (int)$admin['id'];
        $_SESSION['admin_name'] = (string)$admin['full_name'];
        $_SESSION['admin_role'] = (string)($admin['role'] ?? 'caretaker');

        // ✅ Optional audit
        if (function_exists('logAudit')) {
            try {
                logAudit((int)$admin['id'], 'LOGIN', 'Admin logged in.');
            } catch (Throwable $ignored) {}
        }

        // Collectors never see the owner's dashboard; they land on their list.
        redirect(auth_home_for_role((string)($admin['role'] ?? 'landlord')));

    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Decorative figures for the side panel.
$tickCount = 40;
$tickFill  = 29; // 72%
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · Urbahan</title>
  <meta name="robots" content="noindex">
  <meta name="theme-color" content="#ececec">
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
      <a href="register.php" class="top-link">Create account</a>
    </header>

    <main class="auth-center">
      <div class="panel">
        <div class="card">
          <p class="eyebrow">Welcome back</p>
          <h1 class="title">Sign in to your rent sheet</h1>
          <p class="lead">Landlords, property managers and rent collectors sign in here.</p>

          <?php if ($error): ?>
            <div class="alert" role="alert" id="login-error">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>
              <span><?= e($error) ?></span>
            </div>
          <?php endif; ?>

          <form method="post" data-auth>
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <label class="field">
              <span class="lbl">Username</span>
              <input class="input" type="text" name="username" value="<?= e($username) ?>"
                     autocomplete="username" autocapitalize="none" spellcheck="false" required
                     <?= $error ? 'aria-invalid="true" aria-describedby="login-error"' : '' ?>
                     <?= $username === '' ? 'autofocus' : '' ?>>
            </label>

            <label class="field">
              <span class="lbl">Password</span>
              <span class="pw">
                <input class="input" id="password" type="password" name="password"
                       autocomplete="current-password" required
                       <?= $error ? 'aria-invalid="true" aria-describedby="login-error"' : '' ?>
                       <?= $username !== '' ? 'autofocus' : '' ?>>
                <button type="button" data-pw-toggle aria-controls="password" aria-pressed="false" aria-label="Show password">Show</button>
              </span>
              <span class="help"><a href="forgot_password.php">Forgot your password?</a></span>
            </label>

            <button type="submit" class="btn" data-busy-label="Signing in…">
              <span data-label>Sign in</span>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
          </form>

          <p class="swap">New to Urbahan? <a href="register.php">Create an account</a></p>
        </div>
      </div>
    </main>

    <footer class="auth-foot">
      <span>© <?= date('Y') ?> Urbahan · rent and maintenance for rental property</span>
      <span>Kampala, Uganda</span>
    </footer>
  </div>

  <aside class="side" aria-hidden="true">
    <img src="assets/img/auth-2.avif" alt="" decoding="async" fetchpriority="high">
    <div class="side-in">
      <div><span class="chip"><i></i>Rent &amp; repairs overview</span></div>

      <div>
        <h2>Every month accounted for. Every repair owned.</h2>
        <p class="sub">Rent owed by month, and repairs handed to a named person, with each step recorded.</p>

        <div class="cards">
          <div class="mini dark">
            <h3>Collection velocity</h3>
            <p class="big tnum">72%<small>13 of 18 months</small></p>
            <div class="ticks">
              <?php for ($i = 0; $i < $tickCount; $i++):
                  $cls = $i < $tickFill ? ($i >= $tickFill - 7 ? 'y' : 'f') : '';
              ?>
                <i class="<?= $cls ?>" style="animation-delay:<?= $i * 14 ?>ms"></i>
              <?php endfor; ?>
            </div>
          </div>

          <div class="mini">
            <div class="tk-top">
              <b>#18 · Plumbing · B04</b>
              <span class="pill warn">Urgent</span>
            </div>
            <p class="tx">Leaking elbow under the kitchen sink.</p>
            <div class="tk-foot">
              <span class="pill dk">Assigned</span>
              <span>Ssemakula P. · property manager</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </aside>

</div>
</body>
</html>