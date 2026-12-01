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
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create your account · Urbahan</title>
  <link rel="stylesheet" href="assets/css/tailwind.css">
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<header class="border-b border-slate-200 bg-white">
  <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3 sm:px-6">
    <a href="index.php" class="flex items-center gap-2.5">
      <img class="w-9" src="/tenant-system/public/assets/urbahan-logo.png" alt="">
      <span class="text-lg font-extrabold tracking-tight">Urbahan</span>
    </a>
    <a href="login.php" class="text-sm font-semibold text-slate-700 underline decoration-slate-300 underline-offset-4 hover:text-slate-900">Sign in</a>
  </div>
</header>

<main class="mx-auto grid max-w-6xl gap-8 px-4 py-8 sm:px-6 lg:grid-cols-[0.9fr_1fr] lg:gap-12 lg:py-12">

  <section class="hidden lg:block">
    <h1 class="font-alt text-3xl font-bold leading-tight tracking-tight">Your first property, and the sheet that comes with it.</h1>
    <p class="mt-3 max-w-md text-sm leading-6 text-slate-600">
      Create the account now. The next screen asks for the property's name — one field — and you land on your dashboard.
      Rooms and tenants are added whenever you are ready.
    </p>

    <div class="mt-7 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
      <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Rent sheet · Kiwatule Block B</p>
      <table class="mt-3 w-full text-sm">
        <thead>
          <tr class="text-xs font-semibold text-slate-500">
            <th class="pb-2 text-left font-semibold">Room</th>
            <?php foreach ($brandMonths as $m): ?>
              <th class="w-8 pb-2 text-center font-semibold"><?= e(substr($m, 0, 1)) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($brandRows as [$room, $cells]): ?>
            <tr>
              <td class="py-2 font-medium"><?= e($room) ?></td>
              <?php foreach ($cells as $paid): ?>
                <td class="py-2 text-center">
                  <span class="mx-auto block h-4 w-4 rounded <?= $paid ? 'bg-emerald-100 ring-1 ring-emerald-300' : 'bg-slate-100 ring-1 ring-slate-300' ?>"></span>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <p class="mt-3 text-xs text-slate-500">Months load from the tenancy, so arrears are never a guess.</p>
    </div>

    <ul class="mt-6 text-sm text-slate-700">
      <li class="border-b border-slate-200 py-2.5">Each landlord's data is walled off — room types, tenants and payments</li>
      <li class="border-b border-slate-200 py-2.5">Repairs go to a named person, not a group chat</li>
      <li class="py-2.5">Works on a phone, in the same account</li>
    </ul>
  </section>

  <section>
    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">
      <h2 class="font-alt text-xl font-bold">Create your account</h2>
      <p class="mt-1 text-sm text-slate-600">You will name the property on the next screen.</p>

      <?php if (isset($errors['form'])): ?>
        <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert"><?= e($errors['form']) ?></p>
      <?php endif; ?>

      <form method="post" class="mt-5 space-y-3" novalidate>
        <?= csrf_field() ?>

        <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Your name
          <input name="full_name" required value="<?= e($form['full_name']) ?>" autocomplete="name" class="mt-1 min-h-11 w-full rounded-xl border <?= isset($errors['full_name']) ? 'border-red-400' : 'border-slate-300' ?> px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
          <?php if (isset($errors['full_name'])): ?><span class="mt-1 block text-xs font-medium text-red-700"><?= e($errors['full_name']) ?></span><?php endif; ?>
        </label>

        <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Username
          <input name="username" required value="<?= e($form['username']) ?>" autocomplete="username" class="mt-1 min-h-11 w-full rounded-xl border <?= isset($errors['username']) ? 'border-red-400' : 'border-slate-300' ?> px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
          <?php if (isset($errors['username'])): ?><span class="mt-1 block text-xs font-medium text-red-700"><?= e($errors['username']) ?></span><?php endif; ?>
        </label>

        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Email <span class="font-normal normal-case text-slate-500">(optional)</span>
            <input name="email" type="email" value="<?= e($form['email']) ?>" autocomplete="email" class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
          </label>
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Phone <span class="font-normal normal-case text-slate-500">(optional)</span>
            <input name="phone" type="tel" value="<?= e($form['phone']) ?>" placeholder="+256 7XX XXX XXX" autocomplete="tel" class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
          </label>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Password
            <input name="password" type="password" required minlength="8" autocomplete="new-password" class="mt-1 min-h-11 w-full rounded-xl border <?= isset($errors['password']) ? 'border-red-400' : 'border-slate-300' ?> px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
            <?php if (isset($errors['password'])): ?><span class="mt-1 block text-xs font-medium text-red-700"><?= e($errors['password']) ?></span><?php endif; ?>
          </label>
          <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Repeat password
            <input name="password_confirm" type="password" required minlength="8" autocomplete="new-password" class="mt-1 min-h-11 w-full rounded-xl border <?= isset($errors['password_confirm']) ? 'border-red-400' : 'border-slate-300' ?> px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
            <?php if (isset($errors['password_confirm'])): ?><span class="mt-1 block text-xs font-medium text-red-700"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
          </label>
        </div>

        <button type="submit" class="mt-1 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-800">
          Create account and name my property
        </button>

        <p class="text-center text-xs text-slate-500">
          Already have an account? <a href="login.php" class="font-semibold text-slate-800 underline decoration-slate-300 underline-offset-4">Sign in</a>
        </p>
      </form>
    </div>
  </section>
</main>
</body>
</html>
