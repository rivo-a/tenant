<?php
declare(strict_types=1);

/*
 * First-run setup: name the property, then go straight on to its rooms.
 *
 * This page is the gate the app puts in front of an account that owns no
 * property yet. It is deliberately one decision on one ruled line, not a
 * wizard: the fields, the submit, and a short ledger of what will attach to
 * the property afterwards.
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

$nameValue = '';
$addressValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nameValue = trim((string)($_POST['name'] ?? ''));
    $addressValue = trim((string)($_POST['address'] ?? ''));

    try {
        verify_csrf(is_scalar($_POST['csrf'] ?? null) ? (string)$_POST['csrf'] : '');

        if ($nameValue === '' || mb_strlen($nameValue) > 80) {
            throw new RuntimeException('Give the property a name of up to 80 characters.');
        }

        $dupe = $db->prepare('SELECT 1 FROM properties WHERE admin_id = :a AND LOWER(name) = LOWER(:n)');
        $dupe->execute([':a' => $adminId, ':n' => $nameValue]);
        if ($dupe->fetchColumn()) {
            throw new RuntimeException('You already have a property with that name.');
        }

        $insert = $db->prepare('INSERT INTO properties (admin_id, name, address, created_at) VALUES (:a, :n, :addr, CURRENT_TIMESTAMP)');
        $insert->execute([':a' => $adminId, ':n' => $nameValue, ':addr' => $addressValue !== '' ? $addressValue : null]);
        $newId = (int)$db->lastInsertId();

        logAudit($me, 'PROPERTY_CREATED', "Property created during setup: {$nameValue}", [
            'target_type' => 'property',
            'target_id' => $newId,
        ]);

        $_SESSION['success'] = $nameValue . ' is on record. Add its rooms next — A001-A008 creates eight at once.';
        redirect(can('rooms.manage') ? 'rooms.php' : 'dashboard.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$accountName = (string)($_SESSION['admin']['name'] ?? ($_SESSION['admin_name'] ?? 'Signed in'));
$hasProperties = $properties !== [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Name your first property · Urbahan</title>
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/tailwind.css')) ?>">
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

  <header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-4xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
      <div class="flex min-w-0 items-center gap-2.5">
        <img class="h-9 w-9 rounded-lg object-cover" src="<?= e(pub_url('assets/urbahan-logo.png')) ?>" alt="" width="36" height="36">
        <span class="min-w-0 leading-tight">
          <span class="block truncate text-base font-extrabold tracking-tight">Urbahan</span>
          <span class="block truncate text-xs">
            <span class="font-semibold text-slate-700"><?= e($accountName) ?></span>
            <span class="ml-1 text-slate-500"><?= e(auth_role_label(auth_role())) ?></span>
          </span>
        </span>
      </div>
      <a href="logout.php" class="inline-flex min-h-11 shrink-0 items-center rounded-xl border border-slate-200 px-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">Sign out</a>
    </div>
  </header>

  <main class="mx-auto max-w-4xl px-4 pb-16 pt-8 sm:px-6 sm:pt-12">

    <h1 class="max-w-2xl font-alt text-3xl font-bold leading-[1.15] tracking-tight sm:text-[2.1rem]">
      Name the property you collect rent for.
    </h1>
    <p class="mt-3 max-w-xl text-sm leading-6 text-slate-600">
      A property is a building or a block. Rooms, tenants, the rent sheet and repairs all hang off it.
      Set this one up now — a second property can be added later from Properties.
    </p>

    <?php if ($error !== ''): ?>
      <div class="mt-6 flex max-w-2xl flex-wrap items-baseline gap-x-2 gap-y-1 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="alert">
        <span class="font-semibold">Not saved.</span>
        <span class="min-w-0"><?= e($error) ?></span>
      </div>
    <?php endif; ?>

    <form method="post" class="mt-6 border-y border-slate-200 bg-white">
      <?= csrf_field() ?>

      <div class="grid gap-5 px-4 py-5 sm:px-6 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)_auto] lg:items-start lg:gap-4">

        <div class="min-w-0">
          <label for="property_name" class="block text-sm font-semibold text-slate-800">Property name</label>
          <input
            id="property_name"
            name="name"
            required
            maxlength="80"
            autocomplete="organization"
            value="<?= e($nameValue) ?>"
            placeholder="Kiwatule Block B"
            aria-describedby="property_name_help"
            class="mt-1.5 min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 font-alt text-base font-semibold text-slate-900 outline-none transition placeholder:font-normal placeholder:text-slate-400 focus:border-slate-500 focus:ring-2 focus:ring-slate-200"
            <?= $hasProperties ? '' : 'autofocus' ?>
          >
          <p id="property_name_help" class="mt-1.5 text-xs leading-5 text-slate-500">Up to 80 characters. The name people at the gate would recognise.</p>
        </div>

        <div class="min-w-0">
          <label for="property_address" class="block text-sm font-semibold text-slate-800">
            Area or address <span class="font-normal text-slate-500">(optional)</span>
          </label>
          <input
            id="property_address"
            name="address"
            maxlength="120"
            autocomplete="street-address"
            value="<?= e($addressValue) ?>"
            placeholder="Kiwatule, Kampala"
            class="mt-1.5 min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-slate-500 focus:ring-2 focus:ring-slate-200"
          >
          <p class="mt-1.5 text-xs leading-5 text-slate-500">Shown on receipts and statements, not on the tenant portal.</p>
        </div>

        <button
          type="submit"
          class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 lg:mt-[1.9rem]"
        >
          Save property
          <?= icon('arrow-right', 'h-4 w-4') ?>
        </button>
      </div>

      <div class="flex flex-col gap-1 border-t border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <p>Saving opens Rooms, where the property gets its room numbers and rent.</p>
        <p class="tabular-nums text-slate-500"><?= (int)mb_strlen($nameValue) ?>/80</p>
      </div>
    </form>

    <div class="mt-10 grid gap-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:gap-12">

      <section aria-labelledby="attaches-title">
        <h2 id="attaches-title" class="text-sm font-semibold text-slate-900">What attaches to this property</h2>
        <dl class="mt-3 divide-y divide-slate-200 border-t border-slate-200 text-sm">
          <div class="flex gap-4 py-3">
            <dt class="w-24 shrink-0 font-semibold text-slate-800">Rooms</dt>
            <dd class="min-w-0 text-slate-600">Numbers plus the monthly rent per room type. <span class="font-medium text-slate-700">A001-A008</span> creates eight at once.</dd>
          </div>
          <div class="flex gap-4 py-3">
            <dt class="w-24 shrink-0 font-semibold text-slate-800">Tenants</dt>
            <dd class="min-w-0 text-slate-600">Placed into a room with a move-in date; rent is billed monthly from that date.</dd>
          </div>
          <div class="flex gap-4 py-3">
            <dt class="w-24 shrink-0 font-semibold text-slate-800">Payments</dt>
            <dd class="min-w-0 text-slate-600">Recorded by one person and approved by another, so pending is never counted as collected.</dd>
          </div>
          <div class="flex gap-4 py-3">
            <dt class="w-24 shrink-0 font-semibold text-slate-800">Repairs</dt>
            <dd class="min-w-0 text-slate-600">Assigned to a named staff member, with the tenant following the same status.</dd>
          </div>
        </dl>
      </section>

      <aside aria-labelledby="property-list-title">
        <?php if ($hasProperties): ?>
          <h2 id="property-list-title" class="text-sm font-semibold text-slate-900">Your properties</h2>
          <ul class="mt-3 divide-y divide-slate-200 border-t border-slate-200 text-sm">
            <?php foreach ($properties as $property): ?>
              <?php $address = trim((string)($property['address'] ?? '')); ?>
              <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 py-3">
                <span class="font-semibold text-slate-900"><?= e((string)$property['name']) ?></span>
                <span class="text-xs text-slate-500"><?= e($address !== '' ? $address : 'No area recorded') ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
          <a href="dashboard.php" class="mt-5 inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-800 transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
            Go to the dashboard
          </a>
        <?php else: ?>
          <h2 id="property-list-title" class="text-sm font-semibold text-slate-900">Before you save</h2>
          <p class="mt-3 text-sm leading-6 text-slate-600">
            The rest of the app stays closed until this property exists, because a room cannot be added to
            a building the system has not been told about.
          </p>
          <p class="mt-3 text-sm leading-6 text-slate-600">
            You stay signed in. Close this page and the next page you open brings you back here.
          </p>
        <?php endif; ?>
      </aside>
    </div>
  </main>
</body>
</html>
