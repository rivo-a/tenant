<?php
declare(strict_types=1);

/*
 * First-run setup: name the property, then go straight to the dashboard.
 * Rooms are added later from the Rooms page, which carries the property too.
 */

require_once __DIR__ . '/../core/bootstrap.php';
require_login();

$adminId = current_business_id();
$me = (int)($_SESSION['admin_id'] ?? ($_SESSION['admin']['id'] ?? 0));
$db = getDB();
$error = '';

$properties = $db->prepare('SELECT id, name, address FROM properties WHERE admin_id = :a ORDER BY id');
$properties->execute([':a' => $adminId]);
$properties = $properties->fetchAll(PDO::FETCH_ASSOC) ?: [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf(is_scalar($_POST['csrf'] ?? null) ? (string)$_POST['csrf'] : '');

        $name = trim((string)($_POST['name'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));

        if ($name === '' || mb_strlen($name) > 80) {
            throw new RuntimeException('Give the property a name of up to 80 characters.');
        }

        $dupe = $db->prepare('SELECT 1 FROM properties WHERE admin_id = :a AND LOWER(name) = LOWER(:n)');
        $dupe->execute([':a' => $adminId, ':n' => $name]);
        if ($dupe->fetchColumn()) {
            throw new RuntimeException('You already have a property with that name.');
        }

        $insert = $db->prepare('INSERT INTO properties (admin_id, name, address, created_at) VALUES (:a, :n, :addr, CURRENT_TIMESTAMP)');
        $insert->execute([':a' => $adminId, ':n' => $name, ':addr' => $address !== '' ? $address : null]);
        $newId = (int)$db->lastInsertId();

        logAudit($me, 'PROPERTY_CREATED', "Property created during setup: {$name}", [
            'target_type' => 'property',
            'target_id' => $newId,
        ]);

        $_SESSION['success'] = 'Property saved. Add its rooms from Rooms whenever you are ready.';
        redirect('dashboard.php');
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
  <title>Name your first property · Urbahan</title>
  <link rel="stylesheet" href="assets/css/tailwind.css">
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<header class="border-b border-slate-200 bg-white">
  <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3 sm:px-6">
    <div class="flex items-center gap-2.5">
      <img class="w-9" src="/tenant-system/public/assets/urbahan-logo.png" alt="">
      <span class="text-lg font-extrabold tracking-tight">Urbahan</span>
    </div>
    <a href="logout.php" class="text-sm font-semibold text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-slate-900">Sign out</a>
  </div>
</header>

<main class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
  <div class="grid gap-8 lg:grid-cols-[1fr_0.85fr] lg:gap-12">

    <section>
      <p class="font-alt text-sm font-bold text-slate-500">Step 1 of 1</p>
      <h1 class="mt-2 font-alt text-3xl font-bold leading-tight tracking-tight">
        Name the property you collect rent for.
      </h1>
      <p class="mt-3 max-w-md text-sm leading-6 text-slate-600">
        A property is a building or a block. Its rooms, tenants, rent sheet and repairs all sit under it.
        You can add more properties later; this one gets you started.
      </p>

      <?php if ($error): ?>
        <div class="mt-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
        <?= csrf_field() ?>

        <label class="block text-xs font-bold uppercase tracking-wide text-slate-600">Property name
          <input name="name" required maxlength="80" placeholder="Kiwatule Block B" autofocus
                 class="mt-1 min-h-12 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
        </label>

        <label class="mt-4 block text-xs font-bold uppercase tracking-wide text-slate-600">Area or address <span class="font-normal normal-case text-slate-500">(optional)</span>
          <input name="address" maxlength="120" placeholder="Kiwatule, Kampala"
                 class="mt-1 min-h-12 w-full rounded-xl border border-slate-300 px-3 text-sm outline-none transition focus:border-slate-500 focus:ring-2 focus:ring-slate-200">
        </label>

        <button type="submit" class="mt-5 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-800">
          Save property and open my dashboard
        </button>

        <p class="mt-3 text-xs text-slate-500">
          Rooms are added next from Rooms — <span class="font-semibold text-slate-700">A001-A008</span> creates eight at once.
        </p>
      </form>
    </section>

    <aside class="lg:pt-9">
      <?php if ($properties): ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Your properties</p>
          <ul class="mt-3 divide-y divide-slate-100 text-sm">
            <?php foreach ($properties as $property): ?>
              <li class="flex items-center justify-between gap-3 py-2">
                <span class="font-medium"><?= e((string)$property['name']) ?></span>
                <span class="text-xs text-slate-500"><?= e((string)($property['address'] ?? '')) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
          <a href="dashboard.php" class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-800 transition hover:bg-slate-50">
            Continue to dashboard
          </a>
        </div>
      <?php else: ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-bold uppercase tracking-wide text-slate-500">What comes next</p>
          <ol class="mt-3 space-y-3 text-sm text-slate-600">
            <li class="flex gap-3">
              <span class="font-alt font-bold text-slate-900">2</span>
              <span><span class="font-semibold text-slate-800">Rooms</span> — the numbers and their rent.</span>
            </li>
            <li class="flex gap-3">
              <span class="font-alt font-bold text-slate-900">3</span>
              <span><span class="font-semibold text-slate-800">Tenants</span> — placed into a room, portal access created.</span>
            </li>
            <li class="flex gap-3">
              <span class="font-alt font-bold text-slate-900">4</span>
              <span><span class="font-semibold text-slate-800">Payments</span> — recorded, then approved by someone else.</span>
            </li>
          </ol>
        </div>
      <?php endif; ?>
    </aside>
  </div>
</main>
</body>
</html>
