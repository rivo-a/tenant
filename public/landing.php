<?php
declare(strict_types=1);
$months = ['Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug'];
$sheet = [
    ['name' => 'Nakato A.', 'room' => 'B04', 'paid' => [true, true, false, false, false, false], 'balance' => 1050000],
    ['name' => 'Mukasa J.', 'room' => 'B07', 'paid' => [true, true, true, true, true, false], 'balance' => 350000],
    ['name' => 'Auma G.', 'room' => 'B02', 'paid' => [true, true, true, true, true, true], 'balance' => 0],
];
$total = array_sum(array_column($sheet, 'balance'));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Urbahan · Rent and repairs for landlords</title>
  <meta name="description" content="One rent sheet per property: months owed by each tenant, and repairs handed to a named member of staff.">
  <link rel="stylesheet" href="assets/css/tailwind.css">
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<header class="border-b border-slate-200 bg-white">
  <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
    <a href="index.php" class="flex items-center gap-2.5">
      <img class="w-9" src="/tenant-system/public/assets/urbahan-logo.png" alt="">
      <span class="text-lg font-extrabold tracking-tight">Urbahan</span>
    </a>
    <nav class="flex items-center gap-1.5">
      <a href="login.php" class="inline-flex min-h-11 items-center rounded-xl px-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Sign in</a>
      <a href="register.php" class="inline-flex min-h-11 items-center rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-800">Create account</a>
    </nav>
  </div>
</header>

<main>
  <section class="mx-auto grid max-w-6xl items-center gap-10 px-4 pb-12 pt-10 sm:px-6 lg:grid-cols-[0.95fr_1.05fr] lg:gap-14 lg:pb-16 lg:pt-16">
    <div>
      <h1 class="font-alt text-4xl font-bold leading-[1.08] tracking-tight sm:text-5xl">
        Rent owed by month.<br>Repairs owed to a person.
      </h1>
      <p class="mt-5 max-w-lg text-base leading-7 text-slate-600">
        Urbahan keeps the rent sheet for each property — every month a tenant lived there, what came in, what is still out —
        and moves a broken tap from the tenant's phone to the caretaker's own queue, with each step recorded.
      </p>
      <div class="mt-8 flex flex-wrap items-center gap-3">
        <a href="register.php" class="inline-flex min-h-12 items-center rounded-xl bg-slate-900 px-5 text-sm font-semibold text-white transition hover:bg-slate-800">
          Create your rent sheet
        </a>
        <a href="login.php" class="inline-flex min-h-12 items-center rounded-xl border border-slate-300 px-5 text-sm font-semibold text-slate-800 transition hover:bg-white">
          Sign in
        </a>
      </div>
      <p class="mt-3 text-xs text-slate-500">Signing up names your first property. Rooms and tenants come next.</p>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
        <div>
          <p class="font-semibold">Kiwatule Block B</p>
          <p class="text-xs text-slate-500">6 months to August</p>
        </div>
        <p class="text-xs font-semibold text-slate-500">Rent sheet</p>
      </div>

      <table class="w-full text-sm">
        <thead>
          <tr class="text-xs font-semibold text-slate-500">
            <th class="px-5 py-2 text-left font-semibold">Tenant</th>
            <?php foreach ($months as $m): ?>
              <th class="w-8 py-2 text-center font-semibold"><?= e(substr($m, 0, 1)) ?></th>
            <?php endforeach; ?>
            <th class="px-5 py-2 text-right font-semibold">Balance</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 tabular-nums">
          <?php foreach ($sheet as $row): ?>
            <tr>
              <td class="px-5 py-3">
                <span class="font-medium"><?= e($row['name']) ?></span>
                <span class="ml-1 text-xs text-slate-500"><?= e($row['room']) ?></span>
              </td>
              <?php foreach ($row['paid'] as $paid): ?>
                <td class="py-3 text-center">
                  <span class="mx-auto block h-5 w-5 rounded-md <?= $paid ? 'bg-emerald-100 ring-1 ring-emerald-300' : 'bg-slate-100 ring-1 ring-slate-300' ?>"></span>
                </td>
              <?php endforeach; ?>
              <td class="px-5 py-3 text-right font-semibold <?= $row['balance'] > 0 ? 'text-slate-900' : 'text-slate-400' ?>">
                <?= $row['balance'] > 0 ? number_format($row['balance']) : '—' ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr class="border-t border-slate-200">
            <td colspan="7" class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Outstanding</td>
            <td class="px-5 py-3 text-right font-alt text-lg font-bold tabular-nums"><?= number_format($total) ?></td>
          </tr>
        </tfoot>
      </table>

      <div class="flex items-start gap-3 border-t border-slate-200 px-5 py-3">
        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-500"></span>
        <p class="text-xs leading-5 text-slate-600">
          Billing runs from move-in at the rent that applied then. A rent increase in August never rewrites March.
        </p>
      </div>
    </div>
  </section>

  <section class="border-y border-slate-200 bg-white">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <h2 class="font-alt text-2xl font-bold tracking-tight">Three steps, in order</h2>
      <ol class="mt-8 grid gap-6 sm:grid-cols-3">
        <li class="border-t-2 border-slate-900 pt-4">
          <p class="font-alt text-sm font-bold text-slate-500">Step 1</p>
          <p class="mt-1 text-base font-semibold">Name the property</p>
          <p class="mt-1 text-sm leading-6 text-slate-600">One account, one building or block. This is the sheet everything hangs off.</p>
        </li>
        <li class="border-t-2 border-slate-200 pt-4">
          <p class="font-alt text-sm font-bold text-slate-500">Step 2</p>
          <p class="mt-1 text-base font-semibold">Add its rooms</p>
          <p class="mt-1 text-sm leading-6 text-slate-600">A001-A008 adds eight at once, with the rent they go for.</p>
        </li>
        <li class="border-t-2 border-slate-200 pt-4">
          <p class="font-alt text-sm font-bold text-slate-500">Step 3</p>
          <p class="mt-1 text-base font-semibold">Place tenants and collect</p>
          <p class="mt-1 text-sm leading-6 text-slate-600">Each tenant gets portal access; payments are recorded, then approved by someone else.</p>
        </li>
      </ol>
    </div>
  </section>

  <section class="mx-auto grid max-w-6xl gap-10 px-4 py-12 sm:px-6 lg:grid-cols-2 lg:py-16">
    <div>
      <h2 class="font-alt text-2xl font-bold tracking-tight">Who owes, and for how many months</h2>
      <p class="mt-3 text-sm leading-6 text-slate-600">
        The sheet is built from the tenancy, not from the current month. Pending verifications are counted separately from money actually cleared,
        and a negotiated rent survives a room-wide increase.
      </p>
      <ul class="mt-5 text-sm text-slate-700">
        <li class="border-b border-slate-200 py-2.5">Ageing buckets and a property ledger you can export</li>
        <li class="border-b border-slate-200 py-2.5">Reminders quote the same figure the report shows</li>
        <li class="py-2.5">Checkout settles arrears before the portal closes</li>
      </ul>
    </div>

    <div>
      <h2 class="font-alt text-2xl font-bold tracking-tight">A repair with a name on it</h2>
      <p class="mt-3 text-sm leading-6 text-slate-600">
        The tenant reports the fault with a photo. You hand it to a property manager or rent collector; it appears in their own queue,
        they move it forward, and the tenant is told each time.
      </p>
      <div class="mt-5 rounded-xl border border-slate-200 bg-white p-4">
        <div class="flex items-center justify-between gap-3">
          <p class="text-sm font-semibold">#18 · Plumbing · B04</p>
          <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">Urgent</span>
        </div>
        <p class="mt-1 text-sm text-slate-600">Leaking elbow under the kitchen sink.</p>
        <div class="mt-3 flex items-center gap-2 text-xs">
          <span class="rounded-full bg-slate-900 px-2 py-0.5 font-semibold text-white">Assigned</span>
          <span class="text-slate-600">Ssemakula P. · property manager</span>
        </div>
      </div>
    </div>
  </section>

  <section class="mx-auto max-w-6xl px-4 pb-14 sm:px-6">
    <div class="flex flex-col gap-4 rounded-2xl bg-slate-900 px-6 py-7 sm:flex-row sm:items-center sm:justify-between">
      <p class="font-alt text-xl font-bold text-white">Start with one property. Add the next when it fills up.</p>
      <div class="flex flex-wrap items-center gap-2">
        <a href="register.php" class="inline-flex min-h-11 items-center rounded-xl bg-white px-4 text-sm font-semibold text-slate-900 transition hover:bg-slate-100">Create account</a>
        <a href="login.php" class="inline-flex min-h-11 items-center rounded-xl border border-white/30 px-4 text-sm font-semibold text-white transition hover:bg-white/10">Sign in</a>
      </div>
    </div>
  </section>
</main>

<footer class="border-t border-slate-200 bg-white py-6">
  <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-4 text-xs text-slate-500 sm:px-6">
    <p>Urbahan · rent and maintenance for rental property</p>
    <p>Kampala, Uganda</p>
  </div>
</footer>
</body>
</html>
