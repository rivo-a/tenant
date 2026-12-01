<?php
declare(strict_types=1);

/*
 * Self-service landlord signup. Creates the account only; the property is named
 * on the very next screen, and rooms are added later from the Rooms page.
 */

require_once __DIR__ . '/../core/bootstrap.php';

if (!empty($_SESSION['admin_id'])) {
    redirect(auth_home_for_role());
}

$errors = [];
$form = ['full_name' => '', 'username' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $read = static fn(string $k): string => is_scalar($_POST[$k] ?? null) ? trim((string)$_POST[$k]) : '';
    $form = [
        'full_name' => $read('full_name'),
        'username' => $read('username'),
        'email' => $read('email'),
        'phone' => $read('phone'),
    ];
    $password = is_scalar($_POST['password'] ?? null) ? (string)$_POST['password'] : '';
    $confirm = is_scalar($_POST['password_confirm'] ?? null) ? (string)$_POST['password_confirm'] : '';

    try {
        verify_csrf(is_scalar($_POST['csrf'] ?? null) ? (string)$_POST['csrf'] : '');

        if ($form['full_name'] === '') {
            $errors['full_name'] = 'Your name is required.';
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{4,32}$/', $form['username'])) {
            $errors['username'] = 'Use 4-32 letters, numbers, dots, dashes or underscores.';
        }
        if ($form['email'] !== '' && filter_var($form['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Use at least 8 characters.';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }

        $db = getDB();

        if (!$errors) {
            $taken = $db->prepare('SELECT 1 FROM admins WHERE username = :u LIMIT 1');
            $taken->execute([':u' => $form['username']]);
            if ($taken->fetchColumn()) {
                $errors['username'] = 'That username is already taken.';
            }
        }

        if (!$errors) {
            $insert = $db->prepare("
                INSERT INTO admins (username, password, full_name, email, phone, role, is_active, landlord_id, created_at)
                VALUES (:username, :password, :full_name, :email, :phone, 'landlord', 1, NULL, CURRENT_TIMESTAMP)
            ");
            $insert->execute([
                ':username' => $form['username'],
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':full_name' => $form['full_name'],
                ':email' => $form['email'],
                ':phone' => $form['phone'],
            ]);

            $adminId = (int)$db->lastInsertId();

            $_SESSION['admin'] = ['id' => $adminId, 'name' => $form['full_name'], 'role' => 'landlord'];
            $_SESSION['admin_id'] = $adminId;
            $_SESSION['admin_role'] = 'landlord';
            $_SESSION['admin_name'] = $form['full_name'];

            logAudit($adminId, 'STAFF_CREATED', 'Landlord signed up: ' . $form['username']);

            redirect('onboarding.php');
        }
    } catch (Throwable $e) {
        $errors['form'] = $e->getMessage();
    }
}

$brandMonths = ['Mar', 'Apr', 'May', 'Jun'];
$brandRows = [
    ['B04', [true, true, false, false]],
    ['B07', [true, true, true, false]],
];

/** Attributes that tie an input to its error message for assistive tech. */
$invalid = static fn(string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create your account · Urbahan</title>
  <meta name="description" content="Create your Urbahan account, name your first property, and start a rent sheet that shows who owes and for how many months.">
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
      <a href="login.php" class="top-link">Sign in</a>
    </header>

    <main class="auth-center">
      <div class="panel wide">
        <div class="card">
          <p class="eyebrow">Step 1 of 2 · Account</p>
          <h1 class="title">Create your account</h1>
          <p class="lead">You will name the property on the next screen.</p>

          <?php if (isset($errors['form'])): ?>
            <div class="alert" role="alert">
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/></svg>
              <span><?= e($errors['form']) ?></span>
            </div>
          <?php endif; ?>

          <form method="post" novalidate data-auth>
            <?= csrf_field() ?>

            <label class="field">
              <span class="lbl">Your name</span>
              <input class="input" name="full_name" required value="<?= e($form['full_name']) ?>" autocomplete="name" autocapitalize="words"<?= $invalid('full_name') ?><?= $form['full_name'] === '' ? ' autofocus' : '' ?>>
              <?php if (isset($errors['full_name'])): ?><span class="err" id="err-full_name"><?= e($errors['full_name']) ?></span><?php endif; ?>
            </label>

            <label class="field">
              <span class="lbl">Username</span>
              <input class="input" name="username" required value="<?= e($form['username']) ?>" autocomplete="username" autocapitalize="none" spellcheck="false"<?= $invalid('username') ?>>
              <?php if (isset($errors['username'])): ?>
                <span class="err" id="err-username"><?= e($errors['username']) ?></span>
              <?php else: ?>
                <span class="help">4-32 letters, numbers, dots, dashes or underscores.</span>
              <?php endif; ?>
            </label>

            <div class="row">
              <label class="field">
                <span class="lbl">Email <small>Optional</small></span>
                <input class="input" name="email" type="email" value="<?= e($form['email']) ?>" autocomplete="email" autocapitalize="none" spellcheck="false"<?= $invalid('email') ?>>
                <?php if (isset($errors['email'])): ?><span class="err" id="err-email"><?= e($errors['email']) ?></span><?php endif; ?>
              </label>
              <label class="field">
                <span class="lbl">Phone <small>Optional</small></span>
                <input class="input" name="phone" type="tel" inputmode="tel" value="<?= e($form['phone']) ?>" placeholder="+256 7XX XXX XXX" autocomplete="tel">
              </label>
            </div>

            <div class="row">
              <div class="field">
                <label class="lbl" for="password">Password</label>
                <span class="pw">
                  <input class="input" id="password" name="password" type="password" required minlength="8" autocomplete="new-password" data-strength-input<?= $invalid('password') ?>>
                  <button type="button" data-pw-toggle aria-controls="password" aria-pressed="false" aria-label="Show password">Show</button>
                </span>
                <div class="meter" data-strength data-l="0" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                <?php if (isset($errors['password'])): ?>
                  <span class="err" id="err-password"><?= e($errors['password']) ?></span>
                <?php else: ?>
                  <span class="help" data-strength-hint aria-live="polite">Use at least 8 characters.</span>
                <?php endif; ?>
              </div>
              <div class="field">
                <label class="lbl" for="password_confirm">Repeat password</label>
                <span class="pw">
                  <input class="input" id="password_confirm" name="password_confirm" type="password" required minlength="8" autocomplete="new-password" data-confirm-input<?= $invalid('password_confirm') ?>>
                  <button type="button" data-pw-toggle aria-controls="password_confirm" aria-pressed="false" aria-label="Show password">Show</button>
                </span>
                <?php if (isset($errors['password_confirm'])): ?>
                  <span class="err" id="err-password_confirm"><?= e($errors['password_confirm']) ?></span>
                <?php else: ?>
                  <span class="help match" data-match aria-live="polite"></span>
                <?php endif; ?>
              </div>
            </div>

            <button type="submit" class="btn" data-busy-label="Creating your account…">
              <span data-label>Create account and name my property</span>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
          </form>

          <p class="swap">Already have an account? <a href="login.php">Sign in</a></p>
        </div>
      </div>
    </main>

    <footer class="auth-foot">
      <span>© <?= date('Y') ?> Urbahan · rent and maintenance for rental property</span>
      <span>Kampala, Uganda</span>
    </footer>
  </div>

  <aside class="side" aria-hidden="true">
    <img src="assets/img/auth-1.jpg" alt="" decoding="async" fetchpriority="high">
    <div class="side-in">
      <div><span class="chip"><i></i>Your first property, in two steps</span></div>

      <div class="float">
        <div class="mini">
          <h3>Rent sheet · Kiwatule Block B</h3>
          <table class="sheet tnum">
            <thead>
              <tr>
                <th scope="col">Room</th>
                <?php foreach ($brandMonths as $m): ?><th scope="col"><?= e($m) ?></th><?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($brandRows as [$room, $cells]): ?>
                <tr>
                  <td><?= e($room) ?></td>
                  <?php foreach ($cells as $paid): ?>
                    <td>
                      <?php if ($paid): ?>
                        <span class="cell ok"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                      <?php else: ?>
                        <span class="cell"></span>
                      <?php endif; ?>
                    </td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="cap">Months load from the tenancy, so arrears are never a guess.</p>
        </div>
      </div>

      <div>
        <h2>Your first property, and the sheet that comes with it.</h2>
        <p class="sub">
          Create the account now. The next screen asks for the property's name — one field — and you land on your dashboard.
          Rooms and tenants are added whenever you are ready.
        </p>
        <ul class="points">
          <li>Each landlord's data is walled off — room types, tenants and payments</li>
          <li>Repairs go to a named person, not a group chat</li>
          <li>Works on a phone, in the same account</li>
        </ul>
      </div>
    </div>
  </aside>

</div>
</body>
</html>