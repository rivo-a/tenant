<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CalendarService
|--------------------------------------------------------------------------
| Builds the month view for the dashboard calendar. Everything here is a
| fact that already lives in the database — rent due, payments waiting for a
| second approval, verified payments, repairs raised and closed, move-ins and
| exits. Nothing is user-authored, so a day cell can never disagree with the
| ledger the rest of the app reads.
|
| Money is returned unformatted (float) and the view formats it, so a currency
| or locale change stays in one place.
*/

final class CalendarService
{
    private PDO $db;
    private DateTimeZone $tz;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? getDB();
        $this->tz = new DateTimeZone('Africa/Kampala');
    }

    /**
     * Resolve `?month=YYYY-MM&day=YYYY-MM-DD` into a month window and the day
     * that should be open in the detail panel.
     *
     * @return array{month: DateTimeImmutable, selected: DateTimeImmutable, today: DateTimeImmutable, day_requested: bool}
     */
    public function resolveWindow(?string $month, ?string $day): array
    {
        $today = new DateTimeImmutable('today', $this->tz);

        $monthStart = $today->modify('first day of this month');
        if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            try {
                $candidate = new DateTimeImmutable($month . '-01', $this->tz);
                // Guard against someone passing an absurd year that would
                // generate a huge grid.
                if ((int)$candidate->format('Y') >= 2000 && (int)$candidate->format('Y') <= 2100) {
                    $monthStart = $candidate;
                }
            } catch (Throwable $ignored) {
                // Keep the current month.
            }
        }

        $selected = $today;
        $dayRequested = false;
        if (is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) {
            try {
                $parsed = new DateTimeImmutable($day, $this->tz);
                if ($parsed->format('Y-m') === $monthStart->format('Y-m')) {
                    $selected = $parsed;
                    $dayRequested = true;
                }
            } catch (Throwable $ignored) {
                // Keep today.
            }
        }

        if ($selected->format('Y-m') !== $monthStart->format('Y-m')) {
            $selected = $monthStart;
        }

        return [
            'month' => $monthStart,
            'selected' => $selected,
            'today' => $today,
            'day_requested' => $dayRequested,
        ];
    }

    /**
     * A month with nothing on today should still open on something useful:
     * today if it has items, else the next day that does, else the last one.
     * Only used when the visitor did not ask for a specific day.
     *
     * @param array<string, array<int, array<string, mixed>>> $events
     */
    public function defaultDay(array $events, DateTimeImmutable $today, DateTimeImmutable $monthStart): DateTimeImmutable
    {
        $inMonth = $today->format('Y-m') === $monthStart->format('Y-m');
        if ($inMonth && !empty($events[$today->format('Y-m-d')])) {
            return $today;
        }

        $keys = array_keys($events);
        sort($keys);
        $todayKey = $today->format('Y-m-d');

        foreach ($keys as $key) {
            if ($key > $todayKey) {
                return new DateTimeImmutable($key, $this->tz);
            }
        }

        if ($keys !== []) {
            return new DateTimeImmutable((string)end($keys), $this->tz);
        }

        return $inMonth ? $today : $monthStart;
    }

    /**
     * All events for the month, grouped by `Y-m-d`.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function events(int $businessId, DateTimeImmutable $monthStart): array
    {
        if ($businessId <= 0) {
            return [];
        }

        $start = $monthStart->format('Y-m-d');
        $end = $monthStart->modify('last day of this month')->format('Y-m-d');
        $today = (new DateTimeImmutable('today', $this->tz))->format('Y-m-d');

        $events = [];

        foreach ($this->rentEvents($businessId, $monthStart, $today) as $event) {
            $events[$event['date']][] = $event;
        }

        foreach ($this->paymentEvents($businessId, $start, $end) as $event) {
            $events[$event['date']][] = $event;
        }

        foreach ($this->maintenanceEvents($businessId, $start, $end) as $event) {
            $events[$event['date']][] = $event;
        }

        foreach ($this->tenancyEvents($businessId, $start, $end) as $event) {
            $events[$event['date']][] = $event;
        }

        foreach ($events as $date => $dayEvents) {
            usort($dayEvents, static fn(array $a, array $b): int => [$a['rank'], $a['title']] <=> [$b['rank'], $b['title']]);
            $events[$date] = $dayEvents;
        }

        ksort($events);

        return $events;
    }

    /**
     * Weekly rows for the grid: real dates, including the leading/trailing days
     * of the neighbouring months so the columns always line up.
     *
     * @return array<int, array<int, DateTimeImmutable>>
     */
    public function gridWeeks(DateTimeImmutable $monthStart): array
    {
        // Monday-first: ISO weekday 1 = Monday, so back up (weekday - 1) days.
        $cursor = $monthStart->modify('-' . ((int)$monthStart->format('N') - 1) . ' days');
        $lastDay = $monthStart->modify('last day of this month');

        $weeks = [];
        $week = [];
        while ($cursor <= $lastDay || count($week) > 0) {
            $week[] = $cursor;
            if (count($week) === 7) {
                $weeks[] = $week;
                $week = [];
            }
            $cursor = $cursor->modify('+1 day');

            if ($cursor > $lastDay && $week === []) {
                break;
            }
        }

        return $weeks;
    }

    /**
     * Rent due is not stored per month — each tenant carries a due date and the
     * charge repeats monthly from their move-in. A tenant whose due day is the
     * 31st is billed on the last day of shorter months rather than shifting.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rentEvents(int $businessId, DateTimeImmutable $monthStart, string $today): array
    {
        $daysInMonth = (int)$monthStart->format('t');

        // Same rent precedence as the rest of the app:
        // tenant override -> room override -> room type default.
        $rentExpr = rent_expression('t', 'r', 'rt');

        $stmt = $this->db->prepare("
            SELECT t.id, t.full_name, t.rent_due_date, t.move_in_date, t.exit_date,
                   {$rentExpr} AS rent, r.room_number
            FROM tenants t
            LEFT JOIN rooms r ON r.id = t.room_id AND r.admin_id = :room_admin
            LEFT JOIN room_types rt ON rt.id = r.room_type_id
            WHERE t.admin_id = :admin_id
              AND LOWER(COALESCE(t.status, '')) = 'active'
              AND (t.exit_date IS NULL OR date(t.exit_date) >= date(:month_start))
        ");
        $stmt->execute([
            ':room_admin' => $businessId,
            ':admin_id' => $businessId,
            ':month_start' => $monthStart->format('Y-m-d'),
        ]);

        $events = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tenant) {
            $dueRaw = trim((string)($tenant['rent_due_date'] ?? ''));
            if ($dueRaw === '') {
                continue;
            }

            $dueDay = (int)date('j', strtotime($dueRaw));
            if ($dueDay < 1) {
                continue;
            }

            $day = min($dueDay, $daysInMonth);
            $date = $monthStart->setDate(
                (int)$monthStart->format('Y'),
                (int)$monthStart->format('n'),
                $day
            )->format('Y-m-d');

            $moveIn = trim((string)($tenant['move_in_date'] ?? ''));
            if ($moveIn !== '' && $moveIn > $date) {
                continue;
            }

            $exit = trim((string)($tenant['exit_date'] ?? ''));
            if ($exit !== '' && $exit < $date) {
                continue;
            }

            $isLate = $date < $today;
            $tenantId = (int)$tenant['id'];

            $events[] = [
                'type' => 'rent',
                'tone' => $isLate ? 'red' : 'sky',
                'rank' => $isLate ? 0 : 1,
                'label' => $isLate ? 'Overdue' : 'Rent due',
                'title' => (string)$tenant['full_name'],
                'room' => (string)($tenant['room_number'] ?? ''),
                'amount' => (float)($tenant['rent'] ?? 0),
                'date' => $date,
                'href' => 'payments.php?' . http_build_query(['tenant_id' => $tenantId]),
                'action' => 'Collect',
            ];
        }

        return $events;
    }

    /**
     * Recorded payments, split by whether the second person has approved them.
     * Reversed rows are excluded: they are history, not money.
     *
     * @return array<int, array<string, mixed>>
     */
    private function paymentEvents(int $businessId, string $start, string $end): array
    {
        $stmt = $this->db->prepare("
            SELECT p.id, p.amount, p.payment_date, p.verification_status,
                   t.id AS tenant_id, t.full_name, r.room_number
            FROM payments p
            JOIN tenants t ON t.id = p.tenant_id AND t.admin_id = :tenant_admin
            LEFT JOIN rooms r ON r.id = t.room_id AND r.admin_id = :room_admin
            WHERE p.admin_id = :admin_id
              AND p.reversed_at IS NULL
              AND date(p.payment_date) BETWEEN date(:start) AND date(:end)
        ");
        $stmt->execute([
            ':tenant_admin' => $businessId,
            ':room_admin' => $businessId,
            ':admin_id' => $businessId,
            ':start' => $start,
            ':end' => $end,
        ]);

        $events = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $payment) {
            $status = strtolower((string)($payment['verification_status'] ?? 'pending'));
            $isPending = $status === 'pending';
            $date = substr((string)$payment['payment_date'], 0, 10);

            $events[] = [
                'type' => $isPending ? 'approval' : 'paid',
                'tone' => $isPending ? 'amber' : 'emerald',
                'rank' => $isPending ? 2 : 3,
                'label' => $isPending ? 'To approve' : 'Paid',
                'title' => (string)$payment['full_name'],
                'room' => (string)($payment['room_number'] ?? ''),
                'amount' => (float)$payment['amount'],
                'date' => $date,
                'href' => $isPending ? 'payment_verification.php' : 'payments_history.php',
                'action' => $isPending ? 'Verify' : 'Receipt',
            ];
        }

        return $events;
    }

    /**
     * Repairs raised and closed in the window. Scoped through the tenant
     * because maintenance rows carry the tenant's admin id, not the business.
     *
     * @return array<int, array<string, mixed>>
     */
    private function maintenanceEvents(int $businessId, string $start, string $end): array
    {
        $stmt = $this->db->prepare("
            SELECT m.id, m.category, m.created_at, m.closed_at,
                   t.full_name, r.room_number
            FROM maintenance_requests m
            JOIN tenants t ON t.id = m.tenant_id AND t.admin_id = :tenant_admin
            LEFT JOIN rooms r ON r.id = m.room_id AND r.admin_id = :room_admin
            WHERE (date(m.created_at) BETWEEN date(:start) AND date(:end))
               OR (m.closed_at IS NOT NULL AND date(m.closed_at) BETWEEN date(:start) AND date(:end))
        ");
        $stmt->execute([
            ':tenant_admin' => $businessId,
            ':room_admin' => $businessId,
            ':start' => $start,
            ':end' => $end,
        ]);

        $events = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $request) {
            $category = (string)($request['category'] ?? 'Repair');
            $tenantName = (string)$request['full_name'];
            $room = (string)($request['room_number'] ?? '');
            $id = (int)$request['id'];

            $created = substr((string)$request['created_at'], 0, 10);
            if ($created >= $start && $created <= $end) {
                $events[] = [
                    'type' => 'repair',
                    'tone' => 'orange',
                    'rank' => 4,
                    'label' => 'Repair raised',
                    'title' => $category . ' · ' . $tenantName,
                    'room' => $room,
                    'amount' => null,
                    'date' => $created,
                    'href' => 'maintenance_requests.php?' . http_build_query(['id' => $id]),
                    'action' => 'View',
                ];
            }

            $closed = substr((string)($request['closed_at'] ?? ''), 0, 10);
            if ($closed !== '' && $closed >= $start && $closed <= $end) {
                $events[] = [
                    'type' => 'repair',
                    'tone' => 'orange',
                    'rank' => 4,
                    'label' => 'Repair closed',
                    'title' => $category . ' · ' . $tenantName,
                    'room' => $room,
                    'amount' => null,
                    'date' => $closed,
                    'href' => 'maintenance_requests.php?' . http_build_query(['id' => $id]),
                    'action' => 'View',
                ];
            }
        }

        return $events;
    }

    /**
     * Move-ins and exits: turnover, which is what an empty room looks like
     * before it happens.
     *
     * @return array<int, array<string, mixed>>
     */
    private function tenancyEvents(int $businessId, string $start, string $end): array
    {
        $stmt = $this->db->prepare("
            SELECT t.id, t.full_name, t.move_in_date, t.exit_date, r.room_number
            FROM tenants t
            LEFT JOIN rooms r ON r.id = t.room_id AND r.admin_id = :room_admin
            WHERE t.admin_id = :admin_id
        ");
        $stmt->execute([
            ':room_admin' => $businessId,
            ':admin_id' => $businessId,
        ]);

        $events = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tenant) {
            $tenantId = (int)$tenant['id'];
            $room = (string)($tenant['room_number'] ?? '');
            $href = 'tenants.php?' . http_build_query(['id' => $tenantId]);

            $moveIn = substr((string)($tenant['move_in_date'] ?? ''), 0, 10);
            if ($moveIn !== '' && $moveIn >= $start && $moveIn <= $end) {
                $events[] = [
                    'type' => 'tenancy',
                    'tone' => 'violet',
                    'rank' => 5,
                    'label' => 'Move-in',
                    'title' => (string)$tenant['full_name'],
                    'room' => $room,
                    'amount' => null,
                    'date' => $moveIn,
                    'href' => $href,
                    'action' => 'Open',
                ];
            }

            $exit = substr((string)($tenant['exit_date'] ?? ''), 0, 10);
            if ($exit !== '' && $exit >= $start && $exit <= $end) {
                $events[] = [
                    'type' => 'tenancy',
                    'tone' => 'violet',
                    'rank' => 5,
                    'label' => 'Tenancy ends',
                    'title' => (string)$tenant['full_name'],
                    'room' => $room,
                    'amount' => null,
                    'date' => $exit,
                    'href' => $href,
                    'action' => 'Open',
                ];
            }
        }

        return $events;
    }
}
