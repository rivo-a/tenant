<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Dashboard month calendar
|--------------------------------------------------------------------------
| Server-rendered so the month is readable with JavaScript disabled: every
| day is a link carrying ?month=&day=, and the selected day is expanded
| underneath the grid (beside it on wide screens).
|
| Expected variables:
|   $calEvents   array<string, array<int, array<string, mixed>>> keyed by Y-m-d
|   $calMonth    DateTimeImmutable  first day of the displayed month
|   $calSelected DateTimeImmutable  day open in the detail panel
|   $calToday    DateTimeImmutable  today in Africa/Kampala
*/

$calMonth = $calMonth ?? new DateTimeImmutable('first day of this month');
$calSelected = $calSelected ?? new DateTimeImmutable('today');
$calToday = $calToday ?? new DateTimeImmutable('today');
$calEvents = $calEvents ?? [];

if (!function_exists('cal_money')) {
    function cal_money(?float $amount): string
    {
        if ($amount === null) {
            return '';
        }

        return 'UGX ' . number_format(max(0, $amount), 0);
    }
}

if (!function_exists('cal_link')) {
    function cal_link(DateTimeImmutable $month, string $day): string
    {
        return 'dashboard.php?' . http_build_query([
            'month' => $month->format('Y-m'),
            'day' => $day,
        ]);
    }
}

/** Tone → class strings. Written in full so Tailwind's scanner keeps them. */
$calTones = [
    'sky' => [
        'dot' => 'bg-sky-500',
        'chip' => 'bg-sky-50 text-sky-800 ring-sky-200',
        'bar' => 'bg-sky-500',
        'text' => 'text-sky-700',
    ],
    'red' => [
        'dot' => 'bg-red-500',
        'chip' => 'bg-red-50 text-red-800 ring-red-200',
        'bar' => 'bg-red-500',
        'text' => 'text-red-700',
    ],
    'amber' => [
        'dot' => 'bg-amber-500',
        'chip' => 'bg-amber-50 text-amber-900 ring-amber-200',
        'bar' => 'bg-amber-500',
        'text' => 'text-amber-700',
    ],
    'emerald' => [
        'dot' => 'bg-emerald-500',
        'chip' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'bar' => 'bg-emerald-500',
        'text' => 'text-emerald-700',
    ],
    'orange' => [
        'dot' => 'bg-orange-500',
        'chip' => 'bg-orange-50 text-orange-900 ring-orange-200',
        'bar' => 'bg-orange-500',
        'text' => 'text-orange-700',
    ],
    'violet' => [
        'dot' => 'bg-violet-500',
        'chip' => 'bg-violet-50 text-violet-800 ring-violet-200',
        'bar' => 'bg-violet-500',
        'text' => 'text-violet-700',
    ],
];

$calLegend = [
    ['sky', 'Rent due'],
    ['red', 'Overdue'],
    ['amber', 'To approve'],
    ['emerald', 'Paid'],
    ['orange', 'Repair'],
    ['violet', 'Tenancy change'],
];

$calWeeks = (new CalendarService())->gridWeeks($calMonth);
$calSelectedKey = $calSelected->format('Y-m-d');
$calTodayKey = $calToday->format('Y-m-d');
$calSelectedEvents = $calEvents[$calSelectedKey] ?? [];
$calMonthEvents = 0;
foreach ($calEvents as $dayEvents) {
    $calMonthEvents += count($dayEvents);
}

$calPrev = $calMonth->modify('-1 month');
$calNext = $calMonth->modify('+1 month');
$calWeekdays = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
?>
<section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-labelledby="calendar-heading">
  <div class="flex flex-col gap-3 border-b border-slate-200 px-4 py-4 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
    <div>
      <h2 id="calendar-heading" class="font-alt text-lg font-bold">
        <?= e($calMonth->format('F Y')) ?>
      </h2>
      <p class="mt-1 text-sm text-slate-600">
        <?= (int)$calMonthEvents ?> scheduled item<?= $calMonthEvents === 1 ? '' : 's' ?>
        · rent due, approvals, paid, repairs and tenancy changes
      </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <a href="<?= e(cal_link($calPrev, $calPrev->format('Y-m-d'))) ?>"
         aria-label="Previous month, <?= e($calPrev->format('F Y')) ?>"
         class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
        <?= icon('chevron-left', 'h-4 w-4') ?><span class="sr-only">Previous month</span>
      </a>
      <a href="<?= e(cal_link($calToday, $calTodayKey)) ?>"
         class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
        Today
      </a>
      <a href="<?= e(cal_link($calNext, $calNext->format('Y-m-d'))) ?>"
         aria-label="Next month, <?= e($calNext->format('F Y')) ?>"
         class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 transition hover:bg-slate-50 active:translate-y-px focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
        <?= icon('chevron-right', 'h-4 w-4') ?><span class="sr-only">Next month</span>
      </a>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3">
    <div class="order-2 overflow-x-auto border-slate-200 p-3 sm:p-4 lg:order-1 lg:col-span-2 lg:border-r">
      <table class="w-full table-fixed border-separate border-spacing-1 text-sm">
        <caption class="sr-only">
          <?= e($calMonth->format('F Y')) ?> calendar. Rent due, payments awaiting approval, verified payments, repairs and tenancy changes by day.
        </caption>
        <thead>
          <tr>
            <?php foreach ($calWeekdays as $weekday): ?>
              <th scope="col" class="pb-1 text-center text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                <?= e($weekday) ?>
              </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($calWeeks as $week): ?>
            <tr>
              <?php foreach ($week as $day): ?>
                <?php
                  $dayKey = $day->format('Y-m-d');
                  $isSelected = $dayKey === $calSelectedKey;
                  $isToday = $dayKey === $calTodayKey;
                  $isCurrentMonth = $day->format('Y-m') === $calMonth->format('Y-m');
                  $dayEvents = $calEvents[$dayKey] ?? [];
                  $dayCount = count($dayEvents);
                  $visibleChips = array_slice($dayEvents, 0, 2);
                  $hiddenCount = max(0, $dayCount - count($visibleChips));

                  $cellClasses = 'cal-cell group flex flex-col gap-1 rounded-lg border p-1.5 text-left align-top transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900';
                  if ($isSelected) {
                      $cellClasses .= ' border-slate-900 bg-slate-900/[0.04] ring-1 ring-slate-900';
                  } elseif ($isToday) {
                      $cellClasses .= ' border-slate-300 bg-slate-50 hover:border-slate-400';
                  } else {
                      $cellClasses .= ' border-slate-200 hover:border-slate-300 hover:bg-slate-50';
                  }
                  if (!$isCurrentMonth) {
                      $cellClasses .= ' opacity-55';
                  }

                  $numberClasses = 'inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1 font-mono text-xs font-semibold tabular-nums ';
                  $numberClasses .= $isToday ? 'bg-slate-900 text-white' : ($isCurrentMonth ? 'text-slate-800' : 'text-slate-500');
                ?>
                <td class="align-top">
                  <a class="<?= e($cellClasses) ?>"
                     href="<?= e(cal_link($calMonth, $dayKey)) ?>"
                     <?= $isSelected ? 'aria-current="true"' : '' ?>
                     aria-label="<?= e($day->format('l j F Y')) ?><?= $dayCount > 0 ? ', ' . $dayCount . ' scheduled item' . ($dayCount === 1 ? '' : 's') : ', nothing scheduled' ?>">
                    <span class="flex items-center justify-between gap-1">
                      <span class="<?= e($numberClasses) ?>"><?= e($day->format('j')) ?></span>
                      <?php if ($dayCount > 0): ?>
                        <span class="font-mono text-[10px] font-semibold tabular-nums text-slate-500" aria-hidden="true"><?= (int)$dayCount ?></span>
                      <?php endif; ?>
                    </span>

                    <?php if ($dayCount > 0): ?>
                      <span class="hidden flex-col gap-0.5 sm:flex" aria-hidden="true">
                        <?php foreach ($visibleChips as $chip): ?>
                          <?php $tone = $calTones[$chip['tone']] ?? $calTones['sky']; ?>
                          <span class="inline-flex items-center gap-1 truncate text-[10px] font-semibold <?= e($tone['text']) ?>">
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full <?= e($tone['dot']) ?>"></span>
                            <span class="truncate"><?= e($chip['label']) ?></span>
                          </span>
                        <?php endforeach; ?>
                        <?php if ($hiddenCount > 0): ?>
                          <span class="text-[10px] font-semibold text-slate-500">+<?= (int)$hiddenCount ?> more</span>
                        <?php endif; ?>
                      </span>

                      <span class="flex flex-wrap gap-0.5 sm:hidden" aria-hidden="true">
                        <?php foreach (array_slice($dayEvents, 0, 4) as $dot): ?>
                          <?php $tone = $calTones[$dot['tone']] ?? $calTones['sky']; ?>
                          <span class="h-1.5 w-1.5 rounded-full <?= e($tone['dot']) ?>"></span>
                        <?php endforeach; ?>
                      </span>
                    <?php endif; ?>
                  </a>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-slate-100 pt-3">
        <?php foreach ($calLegend as [$toneKey, $label]): ?>
          <li class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600">
            <span class="h-2 w-2 rounded-full <?= e($calTones[$toneKey]['dot']) ?>" aria-hidden="true"></span>
            <?= e($label) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="order-1 border-b border-slate-200 px-4 py-4 sm:px-5 lg:order-2 lg:border-b-0">
      <div class="flex items-start justify-between gap-2">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            <?= e($calSelected->format('l')) ?>
          </p>
          <h3 class="mt-0.5 font-alt text-base font-bold text-slate-950">
            <?= e($calSelected->format('j F Y')) ?>
          </h3>
        </div>
        <?php if ($calSelectedKey === $calTodayKey): ?>
          <span class="inline-flex items-center rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-white">Today</span>
        <?php endif; ?>
      </div>

      <?php if ($calSelectedEvents): ?>
        <ul class="mt-3 divide-y divide-slate-100">
          <?php foreach ($calSelectedEvents as $event): ?>
            <?php $tone = $calTones[$event['tone']] ?? $calTones['sky']; ?>
            <li class="flex gap-3 py-3 first:pt-0">
              <span class="mt-0.5 w-1 shrink-0 rounded-full <?= e($tone['bar']) ?>" aria-hidden="true"></span>
              <div class="min-w-0 flex-1">
                <p class="text-[10px] font-bold uppercase tracking-wide <?= e($tone['text']) ?>"><?= e($event['label']) ?></p>
                <p class="mt-0.5 truncate text-sm font-semibold text-slate-900"><?= e($event['title']) ?></p>
                <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-slate-600">
                  <?php if (($event['room'] ?? '') !== ''): ?><span>Room <?= e($event['room']) ?></span><?php endif; ?>
                  <?php if (($event['amount'] ?? null) !== null): ?>
                    <span class="font-mono font-semibold tabular-nums text-slate-800"><?= e(cal_money((float)$event['amount'])) ?></span>
                  <?php endif; ?>
                </p>
                <a href="<?= e($event['href']) ?>"
                   class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-slate-900 underline decoration-slate-300 underline-offset-2 hover:decoration-slate-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900">
                  <?= e($event['action']) ?>
                  <?= icon('arrow-right', 'h-3 w-3') ?>
                </a>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="mt-3 rounded-xl border border-dashed border-slate-200 px-3 py-4 text-sm text-slate-600">
          Nothing scheduled. Rent due dates, approvals, repairs and tenancy changes appear here.
        </p>
      <?php endif; ?>
    </div>
  </div>
</section>
