<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../services/ArrearsService.php';
require_once __DIR__ . '/../services/CalendarService.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

require_capability('dashboard.view');

$pdo = getDB();
$admin_id = current_business_id();
if ($admin_id <= 0) {
    http_response_code(403);
    exit('Access denied.');
}

/*
 * The landlord may rotate the business verification secret. Rotating issues a
 * new code immediately and signs out every manager's verification session.
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['pv_rotate'])) {
    if (!in_array(auth_role(), ['landlord', 'super_admin'], true)) {
        deny_access('dashboard.view', 'Only a landlord can change the verification code.');
    }

    verify_csrf(is_scalar($_POST['csrf'] ?? null) ? (string)$_POST['csrf'] : '');
    pv_rotate_secret($pdo, $admin_id, (int)($_SESSION['admin_id'] ?? 0));
    logAudit(
        $admin_id,
        'VERIFICATION_SECRET_ROTATED',
        'Verification code rotated by ' . ($_SESSION['admin_name'] ?? 'landlord') . '; open verification sessions revoked.'
    );
    $_SESSION['success'] = 'A new code is active. Managers must enter it again.';
    redirect('dashboard.php');
}

$verificationCard = null;
$verificationCardError = '';
if (in_array(auth_role(), ['landlord', 'super_admin'], true)) {
    try {
        $verificationCard = pv_code($pdo, $admin_id);
    } catch (Throwable $e) {
        $verificationCardError = 'Payment verification is not configured on this server.';
    }
}

$today = date('Y-m-d');
$monthKey = date('Y-m');
$dashboardError = '';
$roomStats = [
    'total_rooms' => 0,
    'free_rooms' => 0,
    'occupied_rooms' => 0,
];
$overdueRents = [];

$dashboardPendingTotal = 0.0;

/*
 * The calendar window comes from ?month=&day= so a day is linkable and the
 * month survives a reload. Both are validated inside the service.
 */
$calendarService = new CalendarService($pdo);
$calendar = $calendarService->resolveWindow(
    is_string($_GET['month'] ?? null) ? (string)$_GET['month'] : null,
    is_string($_GET['day'] ?? null) ? (string)$_GET['day'] : null
);
$calendarEvents = [];

try {
    $roomStatsStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_rooms,
            SUM(CASE WHEN status = 'free' THEN 1 ELSE 0 END) AS free_rooms,
            SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) AS occupied_rooms
        FROM rooms
        WHERE admin_id = :admin_id
    ");
    $roomStatsStmt->execute([':admin_id' => $admin_id]);
    $roomStats = $roomStatsStmt->fetch(PDO::FETCH_ASSOC) ?: $roomStats;

    $calendarEvents = $calendarService->events($admin_id, $calendar['month']);

    // Opening the month with nothing on today is dead space: jump to the next
    // day that has something instead.
    if (!$calendar['day_requested']) {
        $calendar['selected'] = $calendarService->defaultDay(
            $calendarEvents,
            $calendar['today'],
            $calendar['month']
        );
    }

    /*
     * Overdue comes from the shared arrears engine: rent charged since move-in
     * minus verified payments. Pending payments never reduce the balance.
     */
    $arrears = (new ArrearsService($pdo))->getArrears(
        $admin_id,
        0,
        new DateTimeImmutable('now', new DateTimeZone('Africa/Kampala'))
    );

    $overdueRents = [];
    foreach ($arrears['rows'] as $arrearsRow) {
        if (!(bool)$arrearsRow['is_overdue']) {
            continue;
        }

        $overdueRents[] = [
            'tenant_id' => $arrearsRow['tenant_id'],
            'full_name' => $arrearsRow['full_name'],
            'room_number' => $arrearsRow['room_number'],
            'room_type' => $arrearsRow['room_type'],
            'rent_due_date' => $arrearsRow['rent_due_date'],
            'monthly_rent' => $arrearsRow['rent'],
            'paid_this_month' => $arrearsRow['verified_applied'],
            'pending_paid' => $arrearsRow['pending_paid'],
            'months_behind' => $arrearsRow['months_behind'],
            'owed_since_label' => $arrearsRow['owed_since_label'],
            'collectible_balance' => $arrearsRow['balance'],
        ];
    }

    $dashboardPendingTotal = (float)($arrears['totals']['pending'] ?? 0);
} catch (Throwable $exception) {
    // Keep database details out of the UI while providing a recoverable state.
    $dashboardError = 'Unable to load dashboard data.';
    $roomStats = [
        'total_rooms' => 0,
        'free_rooms' => 0,
        'occupied_rooms' => 0,
    ];
    $overdueRents = [];
    $calendarEvents = [];
}

function dashboardMoney(float $amount): string
{
    return 'UGX ' . number_format(max(0, $amount), 0);
}

function dashboardDate(?string $date): string
{
    $date = trim((string)$date);
    if ($date === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($date))->format('d M Y');
    } catch (Throwable $exception) {
        return '—';
    }
}

function dashboardMonthLabel(string $monthKey): string
{
    try {
        return (new DateTimeImmutable($monthKey . '-01'))->format('F Y');
    } catch (Throwable $exception) {
        return 'Current month';
    }
}

function daysOverdue(?string $dueDate, string $today): int
{
    $dueDate = trim((string)$dueDate);
    if ($dueDate === '') {
        return 0;
    }

    try {
        $due = new DateTimeImmutable($dueDate);
        $current = new DateTimeImmutable($today);
        if ($due >= $current) {
            return 0;
        }
        return max(0, (int)$due->diff($current)->days);
    } catch (Throwable $exception) {
        return 0;
    }
}

function collectionChip(string $label, string $tone): string
{
    $map = [
        'red' => 'bg-red-50 text-red-700 ring-red-200',
        'amber' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'green' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'slate' => 'bg-slate-100 text-slate-700 ring-slate-200',
    ];
    $classes = $map[$tone] ?? $map['slate'];

    return '<span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset ' . $classes . '">' . e($label) . '</span>';
}

function dashboardCollectionData(array $tenant, string $today): array
{
    $paid = max(0, (float)($tenant['paid_this_month'] ?? 0));
    $rent = max(0, (float)($tenant['monthly_rent'] ?? 0));
    $balance = max(0, (float)($tenant['collectible_balance'] ?? 0));
    $isPartPaid = $paid > 0 && $balance > 0;
    $tenantId = (int)($tenant['tenant_id'] ?? 0);
    $monthsBehind = (int)($tenant['months_behind'] ?? 0);

    if ($monthsBehind >= 2) {
        $statusLabel = $monthsBehind . ' months behind';
        $statusTone = 'red';
    } elseif ($isPartPaid) {
        $statusLabel = 'Part paid';
        $statusTone = 'amber';
    } else {
        $statusLabel = 'Payment due';
        $statusTone = 'red';
    }

    return [
        'tenantId' => $tenantId,
        'tenantName' => (string)($tenant['full_name'] ?? 'Tenant'),
        'roomNumber' => (string)($tenant['room_number'] ?? '—'),
        'roomType' => (string)($tenant['room_type'] ?? ''),
        'dueDate' => $tenant['rent_due_date'] ?? null,
        'daysOverdue' => daysOverdue($tenant['rent_due_date'] ?? null, $today),
        'paid' => $paid,
        'rent' => $rent,
        'balance' => $balance,
        'statusLabel' => $statusLabel,
        'statusTone' => $statusTone,
        'paymentUrl' => 'payments.php?' . http_build_query(['tenant_id' => $tenantId]),
    ];
}

$monthLabel = dashboardMonthLabel($monthKey);
$totalOverdueTenants = count($overdueRents);
$totalCollectibleArrears = 0.0;
foreach ($overdueRents as $overdueTenant) {
    $totalCollectibleArrears += max(0, (float)($overdueTenant['collectible_balance'] ?? 0));
}

$active = 'dashboard';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Dashboard</title>
  <link rel="stylesheet" href="<?= e(asset_url('assets/css/tailwind.css')) ?>">
</head>

<body class="min-h-screen bg-slate-100 text-slate-900">
  <?php require __DIR__ . '/partials/navbar.php'; ?>

  <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
    <header class="mb-5 overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-r from-slate-900 via-blue-950 to-slate-900 px-5 py-4 text-white shadow-sm sm:px-6 sm:py-5">
      <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-semibold text-slate-300">
            <span>Operations overview</span>
            <span aria-hidden="true" class="text-slate-500">/</span>
            <span><?= e($monthLabel) ?></span>
          </div>
          <h1 class="mt-2 font-sans text-2xl font-bold tracking-tight text-white sm:text-3xl">
            Welcome back, <?= e($_SESSION['admin_name'] ?? 'Admin') ?>
          </h1>
          <p class="mt-1 max-w-2xl text-sm text-slate-300">
            Follow up on overdue rent and keep today’s room operations moving.
          </p>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center lg:shrink-0">
          <div class="flex items-center gap-3 rounded-xl border border-white/15 bg-white/5 px-3 py-2">
            <?= icon('clock', 'h-4 w-4 shrink-0 text-slate-300') ?>
            <div class="leading-tight">
              <p class="flex items-baseline gap-1">
                <span class="font-mono text-xl font-semibold tabular-nums tracking-tight" data-clock><?= e(date('H:i')) ?></span>
                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-300">EAT</span>
              </p>
              <p class="mt-0.5 text-[11px] text-slate-300"><?= e(date('l, j F Y')) ?></p>
            </div>
          </div>

          <div class="flex w-full flex-wrap gap-2 sm:w-auto sm:shrink-0">
            <a href="payments.php"
               class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-white px-4 py-2 text-sm font-semibold text-slate-900 transition hover:bg-slate-100 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:flex-none">
              Collect payments
            </a>
            <a href="tenants.php"
               class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl border border-white/25 bg-white/5 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/10 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:flex-none">
              Manage tenants
            </a>
          </div>
        </div>
      </div>
      <span data-clock-seed hidden><?= e(date('c')) ?></span>
    </header>

    <?php if ($dashboardError): ?>
      <div class="mb-5 flex flex-col gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-4 text-sm text-red-900 sm:flex-row sm:items-center sm:justify-between" role="alert">
        <p><?= e($dashboardError) ?> Please try again.</p>
        <a href="dashboard.php"
           class="inline-flex min-h-11 items-center justify-center rounded-xl border border-red-300 bg-white px-3 py-2 font-semibold text-red-800 hover:bg-red-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700">
          Retry dashboard
        </a>
      </div>
    <?php endif; ?>

    <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 border-l-4 border-l-red-600 bg-white shadow-sm" aria-labelledby="collection-summary-heading">
      <div class="flex flex-col gap-1 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h2 id="collection-summary-heading" class="font-alt text-xl font-bold">Collect overdue rent</h2>
        </div>
        <p class="text-sm text-slate-600 sm:text-right">
          Active tenants · as of <?= e(dashboardDate($today)) ?>
          <span class="font-mono font-semibold tabular-nums text-slate-700"><span data-clock><?= e(date('H:i')) ?></span> EAT</span>
        </p>
      </div>

      <dl class="grid grid-cols-1 divide-y divide-slate-200 md:grid-cols-[minmax(0,1.35fr)_minmax(15rem,0.65fr)] md:divide-x md:divide-y-0">
        <div class="px-5 py-5 sm:px-6 sm:py-6">
          <dt class="text-sm font-semibold text-slate-600">Collectible arrears</dt>
          <dd class="mt-2 font-mono text-3xl font-bold tracking-tight text-slate-950 tabular-nums sm:text-4xl">
            <?= e(dashboardMoney($totalCollectibleArrears)) ?>
          </dd>
          <p class="mt-2 max-w-xl text-sm text-slate-600">
            Rent charged since move-in minus verified payments, for active tenants whose due date has passed.
          </p>
          <?php if ($dashboardPendingTotal > 0): ?>
            <p class="mt-2 text-sm text-amber-700">
              <span class="font-semibold tabular-nums"><?= e(dashboardMoney($dashboardPendingTotal)) ?></span> pending verification, not deducted.
            </p>
          <?php endif; ?>
        </div>

        <div class="flex items-center justify-between gap-4 px-5 py-5 sm:px-6 sm:py-6 md:block">
          <div>
            <dt class="text-sm font-semibold text-slate-600">Overdue tenants</dt>
            <dd class="mt-2 font-mono text-3xl font-bold tracking-tight text-red-700 tabular-nums">
              <?= (int)$totalOverdueTenants ?>
            </dd>
          </div>
          <a href="payments.php"
             class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 md:mt-5">
            Collect payments
          </a>
        </div>
      </dl>
    </section>

    <?php if (in_array(auth_role(), ['landlord', 'super_admin'], true)): ?>
      <?php
        $activeVerifications = 0;
        if ($verificationCard !== null) {
            try {
                $pvCount = $pdo->prepare("
                    SELECT COUNT(*) FROM payment_verification_sessions
                    WHERE admin_id = :a
                      AND revoked_at IS NULL
                      AND expires_at > CURRENT_TIMESTAMP
                      AND last_seen_at > datetime('now', '-20 minutes')
                ");
                $pvCount->execute([':a' => $admin_id]);
                $activeVerifications = (int)$pvCount->fetchColumn();
            } catch (Throwable $ignored) {
                $activeVerifications = 0;
            }
        }
      ?>
      <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="verification-code-heading">
        <div class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_14rem]">
          <div class="border-b border-slate-200 p-5 md:border-b-0 md:border-r md:p-6">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Payment verification</p>
            <h2 id="verification-code-heading" class="mt-1 font-alt text-lg font-bold">Code for your manager</h2>
            <p class="mt-1 max-w-xl text-sm text-slate-600">
              Give this to the manager who approves payments. It changes every 30 minutes and is unique to your business.
            </p>

            <?php if ($verificationCard !== null): ?>
              <div class="mt-4 flex flex-wrap items-end gap-x-4 gap-y-2">
                <p class="font-mono text-3xl font-bold tracking-[0.25em] tabular-nums text-slate-950" aria-label="Current verification code">
                  <?= e($verificationCard['code']) ?>
                </p>
                <p class="text-xs text-slate-600">
                  New code in
                  <span class="font-semibold tabular-nums"><?= (int)ceil($verificationCard['seconds_left'] / 60) ?> min</span>
                  (at <?= e(date('H:i', strtotime($verificationCard['expires_at']))) ?> EAT)
                </p>
              </div>
            <?php else: ?>
              <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                <?= e($verificationCardError) ?>
              </p>
            <?php endif; ?>
          </div>

          <div class="flex flex-col justify-center gap-3 p-5 md:p-4">
            <p class="text-xs text-slate-600">
              <?php if ($activeVerifications > 0): ?>
                <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-700">
                  <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" aria-hidden="true"></span>
                  <?= (int)$activeVerifications ?> manager<?= $activeVerifications === 1 ? '' : 's' ?> unlocked
                </span>
              <?php else: ?>
                No manager is currently unlocked.
              <?php endif; ?>
            </p>

            <?php if ($verificationCard !== null): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="pv_rotate" value="1">
                <button type="submit"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-800 transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                  Issue a new code
                </button>
              </form>
              <p class="text-[11px] leading-4 text-slate-500">Changing it signs out any manager who already unlocked.</p>
            <?php endif; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="overdue-heading">
      <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div>
          <h2 id="overdue-heading" class="font-alt text-lg font-bold">Overdue collection queue</h2>
          <p class="mt-1 text-sm text-slate-600">
            Active tenants past their rent due date, highest balance first.
          </p>
        </div>
        <a href="payments.php"
           class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
          Collect payments
        </a>
      </div>

      <?php if ($overdueRents): ?>
        <p class="hidden border-b border-slate-100 px-4 py-3 text-xs text-slate-500 sm:px-5 md:block">
          Compare all collection fields in the desktop table.
        </p>

        <div class="divide-y divide-slate-100 md:hidden">
          <?php foreach ($overdueRents as $tenant): ?>
            <?php $collection = dashboardCollectionData($tenant, $today); ?>
            <article class="p-4 sm:p-5">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <h3 class="truncate font-semibold text-slate-950"><?= e($collection['tenantName']) ?></h3>
                  <p class="mt-1 truncate text-xs text-slate-500">
                    Room <?= e($collection['roomNumber']) ?><?= $collection['roomType'] !== '' ? ' · ' . e($collection['roomType']) : '' ?>
                  </p>
                </div>
                <?= collectionChip($collection['statusLabel'], $collection['statusTone']) ?>
              </div>

              <div class="mt-4 grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3">
                <div>
                  <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Due date</p>
                  <p class="mt-1 font-semibold text-red-700"><?= e(dashboardDate($collection['dueDate'])) ?></p>
                  <p class="mt-1 text-xs text-red-600"><?= (int)$collection['daysOverdue'] ?> days overdue</p>
                </div>
                <div>
                  <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Collectible</p>
                  <p class="mt-1 font-mono font-bold tabular-nums text-red-700"><?= e(dashboardMoney($collection['balance'])) ?></p>
                  <p class="mt-1 text-xs text-slate-500">of <?= e(dashboardMoney($collection['rent'])) ?> rent</p>
                </div>
              </div>

              <div class="mt-3 flex items-center justify-between gap-3">
                <p class="text-xs text-slate-500">
                  Verified paid <span class="font-mono font-semibold tabular-nums text-slate-700"><?= e(dashboardMoney($collection['paid'])) ?></span>
                </p>
                <a href="<?= e($collection['paymentUrl']) ?>"
                   aria-label="Collect payment for <?= e($collection['tenantName']) ?>"
                   class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-slate-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-slate-800 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                  Collect payment
                </a>
              </div>
            </article>
          <?php endforeach; ?>
        </div>

        <div class="hidden overflow-x-auto md:block">
          <table class="min-w-[900px] w-full text-sm">
            <caption class="sr-only">Overdue collection queue for active tenants as of <?= e(dashboardDate($today)) ?></caption>
            <thead class="bg-slate-50 text-slate-600">
              <tr>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Tenant</th>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Due date</th>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Monthly rent</th>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Verified paid</th>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Collectible balance</th>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Status</th>
                <th scope="col" class="px-4 py-3 text-left font-semibold">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($overdueRents as $tenant): ?>
                <?php
                  $collection = dashboardCollectionData($tenant, $today);
                  $tenantId = $collection['tenantId'];
                  $paid = $collection['paid'];
                  $rent = $collection['rent'];
                  $balance = $collection['balance'];
                  $statusLabel = $collection['statusLabel'];
                  $statusTone = $collection['statusTone'];
                  $tenantName = $collection['tenantName'];
                  $paymentUrl = $collection['paymentUrl'];
                ?>
                <tr class="align-top">
                  <td class="px-4 py-4">
                    <div class="font-semibold text-slate-900"><?= e($tenantName) ?></div>
                    <div class="mt-1 text-xs text-slate-500">
                      Room <?= e($tenant['room_number'] ?? '—') ?><?= !empty($tenant['room_type']) ? ' · ' . e($tenant['room_type']) : '' ?>
                    </div>
                  </td>
                  <td class="px-4 py-4">
                    <div class="font-semibold text-red-700"><?= e(dashboardDate($tenant['rent_due_date'] ?? null)) ?></div>
                    <div class="mt-1 text-xs text-red-600">
                      <?= (int)daysOverdue($tenant['rent_due_date'] ?? null, $today) ?> days overdue
                    </div>
                  </td>
                  <td class="whitespace-nowrap px-4 py-4 font-mono tabular-nums text-slate-700">
                    <?= e(dashboardMoney($rent)) ?>
                  </td>
                  <td class="whitespace-nowrap px-4 py-4 font-mono tabular-nums text-slate-700">
                    <?= e(dashboardMoney($paid)) ?>
                  </td>
                  <td class="whitespace-nowrap px-4 py-4 font-mono font-bold tabular-nums text-red-700">
                    <?= e(dashboardMoney($balance)) ?>
                  </td>
                  <td class="px-4 py-4"><?= collectionChip($statusLabel, $statusTone) ?></td>
                  <td class="px-4 py-4">
                    <a href="<?= e($paymentUrl) ?>"
                       aria-label="Collect payment for <?= e($tenantName) ?>"
                       class="inline-flex min-h-11 items-center justify-center rounded-xl bg-slate-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-slate-800 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                      Collect payment
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="px-4 py-7 sm:px-5">
          <p class="text-sm text-slate-700">No overdue balances for active tenants.</p>
          <a href="payments.php"
             class="mt-3 inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
            Collect payments
          </a>
        </div>
      <?php endif; ?>
    </section>

    <?php
      /*
       * Month calendar: rent due, payments awaiting approval, verified
       * payments, repairs and tenancy changes. Replaces the old seven-day
       * "Upcoming rent" table so there is one place that says what is coming.
       */
      $calEvents = $calendarEvents;
      $calMonth = $calendar['month'];
      $calSelected = $calendar['selected'];
      $calToday = $calendar['today'];
      require __DIR__ . '/partials/dashboard_calendar.php';
    ?>

    <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="inventory-heading">
      <div class="flex flex-col gap-2 border-b border-slate-200 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
        <div>
          <h2 id="inventory-heading" class="font-alt text-lg font-bold">Room inventory</h2>
          <p class="mt-1 text-sm text-slate-600">Capacity context for this property.</p>
        </div>
        <a href="rooms.php"
           class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
          Manage rooms
        </a>
      </div>

      <dl class="grid grid-cols-1 divide-y divide-slate-200 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
        <div class="px-5 py-4">
          <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total rooms</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900"><?= (int)($roomStats['total_rooms'] ?? 0) ?></dd>
        </div>
        <div class="px-5 py-4">
          <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Free rooms</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-700"><?= (int)($roomStats['free_rooms'] ?? 0) ?></dd>
        </div>
        <div class="px-5 py-4">
          <dt class="text-xs font-semibold uppercase tracking-wide text-sky-700">Occupied rooms</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-700"><?= (int)($roomStats['occupied_rooms'] ?? 0) ?></dd>
        </div>
      </dl>
    </section>

  </main>

  <script src="assets/js/local-clock.js" defer></script>
</body>
</html>
