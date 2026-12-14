<?php
declare(strict_types=1);

class PaymentService
{
    private PDO $pdo;

    private const ALLOWED_PAYMENT_METHODS = ['cash', 'mobile', 'bank'];
    private const ALLOWED_VERIFICATION_STATUSES = ['all', 'pending', 'confirmed', 'done'];
    private const MAX_NOTE_LENGTH = 160;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Record a payment with auto-carry for overpayments.
     * New payment rows enter the controlled verification queue as pending.
     *
     * @return array{rent: float, paid: float, balance: float, status: string, payment_month: string, verification_status: string, payment_ids: list<int>}
     */
    public function recordPayment(
        int $tenantId,
        float $amount,
        string $paymentMonth,
        string $paymentDate,
        int $adminId,
        string $method = 'cash',
        string $note = '',
        ?int $actorId = null
    ): array {
        if (!is_finite($amount) || $amount <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }

        $method = strtolower(trim($method));
        if (!in_array($method, self::ALLOWED_PAYMENT_METHODS, true)) {
            throw new RuntimeException('Invalid payment method.');
        }

        $note = trim($note);
        if (strlen($note) > self::MAX_NOTE_LENGTH) {
            throw new RuntimeException('Payment note must be 160 characters or fewer.');
        }

        $paymentMonth = trim($paymentMonth);
        if (!preg_match('/^\d{4}-\d{2}$/', $paymentMonth)) {
            throw new RuntimeException('Invalid payment month.');
        }

        $paymentDateObject = $this->parseDate($paymentDate, 'Invalid payment date.');
        $startedTransaction = false;

        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTransaction = true;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    t.id,
                    t.rent_due_date,
                    COALESCE(
                        NULLIF(t.monthly_rent, 0),
                        NULLIF(r.monthly_rent, 0),
                        rt.default_monthly_rent,
                        0
                    ) AS rent
                FROM tenants t
                LEFT JOIN rooms r ON t.room_id = r.id
                LEFT JOIN room_types rt ON r.room_type_id = rt.id
                WHERE t.id = ?
                  AND t.admin_id = ?
                  AND LOWER(COALESCE(t.status, '')) = 'active'
                  AND t.exit_date IS NULL
                LIMIT 1
            ");
            $stmt->execute([$tenantId, $adminId]);
            $tenant = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$tenant) {
                throw new RuntimeException('Tenant is not active or has exited.');
            }

            $rent = (float)($tenant['rent'] ?? 0);
            if ($rent <= 0) {
                throw new RuntimeException('Invalid rent configuration.');
            }

            $dueDateRaw = trim((string)($tenant['rent_due_date'] ?? ''));
            $startDate = $dueDateRaw !== ''
                ? $this->parseDate($dueDateRaw, 'Invalid tenant rent due date.')
                : $this->parseDate($paymentMonth . '-01', 'Invalid payment month.');
            $dueDay = (int)$startDate->format('d');

            $remaining = round($amount, 2);
            $allocatedAmount = 0.0;
            $firstMonth = null;
            $firstMonthPaidAfter = null;
            $paymentIds = [];

            for ($iteration = 0; $remaining > 0.00001 && $iteration < 240; $iteration++) {
                $monthKey = $startDate->format('Y-m');

                $sum = $this->pdo->prepare("
                    SELECT COALESCE(SUM(amount), 0)
                    FROM payments
                    WHERE tenant_id = ?
                      AND admin_id = ?
                      AND payment_month = ?
                ");
                $sum->execute([$tenantId, $adminId, $monthKey]);
                $paidBefore = (float)$sum->fetchColumn();
                $due = round($rent - $paidBefore, 2);

                if ($due <= 0.00001) {
                    $startDate = $this->nextDueDate($startDate, $dueDay);
                    continue;
                }

                $pay = round(min($remaining, $due), 2);
                if ($pay <= 0) {
                    break;
                }

                $ins = $this->pdo->prepare("
                    INSERT INTO payments
                        (tenant_id, admin_id, amount, payment_month, payment_date, method, note, verification_status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?)
                ");
                $ins->execute([
                    $tenantId,
                    $adminId,
                    $pay,
                    $monthKey,
                    $paymentDateObject->format('Y-m-d'),
                    $method,
                    $note !== '' ? $note : null,
                    $actorId ?? $adminId,
                ]);
                $paymentId = (int)$this->pdo->lastInsertId();
                $paymentIds[] = $paymentId;
                $this->assignReceiptNumber($paymentId, $paymentDateObject->format('Y'));

                if ($firstMonth === null) {
                    $firstMonth = $monthKey;
                    $firstMonthPaidAfter = round($paidBefore + $pay, 2);
                }

                $allocatedAmount = round($allocatedAmount + $pay, 2);
                $remaining = round($remaining - $pay, 2);

                if ($pay >= ($due - 0.00001)) {
                    $startDate = $this->nextDueDate($startDate, $dueDay);
                    $upd = $this->pdo->prepare("
                        UPDATE tenants
                        SET rent_due_date = ?, updated_at = CURRENT_TIMESTAMP
                        WHERE id = ? AND admin_id = ?
                    ");
                    $upd->execute([$startDate->format('Y-m-d'), $tenantId, $adminId]);
                }
            }

            if ($remaining > 0.00001 || $firstMonth === null || $firstMonthPaidAfter === null || !$paymentIds) {
                throw new RuntimeException('Payment could not be allocated safely.');
            }

            if ($startedTransaction) {
                $this->pdo->commit();
            }

            $balance = max(0.0, round($rent - $firstMonthPaidAfter, 2));
            $result = [
                'rent' => $rent,
                'paid' => $allocatedAmount,
                'balance' => $balance,
                'status' => $balance <= 0.00001 ? 'paid' : 'partial',
                'payment_month' => $firstMonth,
                'verification_status' => 'pending',
                'payment_ids' => $paymentIds,
            ];

            $this->audit(
                $adminId,
                'PAYMENT_CREATED_PENDING',
                sprintf(
                    'Payment of UGX %s for tenant #%d was recorded and queued for verification. Receipts: %s.',
                    number_format($allocatedAmount, 2),
                    $tenantId,
                    implode(', ', $paymentIds)
                ),
                [
                    'target_type' => 'payment',
                    'target_id' => (int)($paymentIds[0] ?? 0),
                ]
            );

            return $result;
        } catch (Throwable $e) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * One page of the verification queue. The page is cut in SQLite, not in
     * PHP, so a business with thousands of payments never loads them all.
     *
     * @return list<array<string, mixed>>
     */
    public function getVerificationQueue(
        int $adminId,
        string $status = 'all',
        string $search = '',
        int $limit = 0,
        int $offset = 0
    ): array {
        [$filterSql, $params] = $this->verificationFilters($status, $search);
        $params = [
            ':payment_admin' => $adminId,
            ':tenant_admin' => $adminId,
            ':sum_admin' => $adminId,
        ] + $params;

        $sql = $this->verificationQuerySql() . $filterSql . "
            ORDER BY
                CASE record.verification_status
                    WHEN 'pending' THEN 1
                    WHEN 'confirmed' THEN 2
                    ELSE 3
                END,
                record.payment_date DESC,
                record.id DESC
        ";

        if ($limit > 0) {
            $sql .= ' LIMIT :queue_limit OFFSET :queue_offset';
        }

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        if ($limit > 0) {
            $stmt->bindValue(':queue_limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':queue_offset', max(0, $offset), PDO::PARAM_INT);
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** Total rows matching the same filters, for paging controls. */
    public function countVerificationQueue(int $adminId, string $status = 'all', string $search = ''): int
    {
        [$filterSql, $params] = $this->verificationFilters($status, $search);
        $params = [
            ':payment_admin' => $adminId,
            ':tenant_admin' => $adminId,
            ':sum_admin' => $adminId,
        ] + $params;

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM (' . $this->verificationQuerySql() . $filterSql . ') AS queue'
        );
        $stmt->execute($params);

        return (int)$stmt->fetchColumn();
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function verificationFilters(string $status, string $search): array
    {
        $status = strtolower(trim($status));
        if (!in_array($status, self::ALLOWED_VERIFICATION_STATUSES, true)) {
            $status = 'all';
        }

        $sql = '';
        $params = [];

        if ($status !== 'all') {
            $sql .= ' AND record.verification_status = :verification_status';
            $params[':verification_status'] = $status;
        }

        $search = trim($search);
        if ($search !== '') {
            $sql .= ' AND (record.full_name LIKE :search_name OR record.room_number LIKE :search_room OR record.payment_month LIKE :search_month)';
            $like = '%' . $search . '%';
            $params[':search_name'] = $like;
            $params[':search_room'] = $like;
            $params[':search_month'] = $like;
        }

        return [$sql, $params];
    }

    /** @return array<string, mixed>|null */
    public function getVerificationPayment(int $paymentId, int $adminId): ?array
    {
        if ($paymentId <= 0 || $adminId <= 0) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            $this->verificationQuerySql() . ' AND record.id = :payment_id LIMIT 1'
        );
        $stmt->execute([
            ':payment_admin' => $adminId,
            ':tenant_admin' => $adminId,
            ':sum_admin' => $adminId,
            ':payment_id' => $paymentId,
        ]);

        $payment = $stmt->fetch(PDO::FETCH_ASSOC);
        return $payment ?: null;
    }

    public function getDailyVerificationCode(?DateTimeImmutable $now = null): string
    {
        $secret = function_exists('app_env')
            ? app_env('PAYMENT_VERIFICATION_SECRET')
            : trim((string)($_ENV['PAYMENT_VERIFICATION_SECRET'] ?? getenv('PAYMENT_VERIFICATION_SECRET') ?: ''));

        if ($secret === '') {
            throw new RuntimeException('Payment verification is not configured.');
        }

        $timezone = new DateTimeZone('Africa/Kampala');
        $localNow = ($now ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone);
        $digest = hash_hmac('sha256', $localNow->format('Y-m-d'), $secret);
        $number = (int)(hexdec(substr($digest, 0, 8)) % 9000) + 1000;

        return str_pad((string)$number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Separates recording from approving: when self-approval is not allowed,
     * the person who entered the payment cannot confirm it.
     */
    private function assertNotSelfApproval(int $paymentId, int $adminId, ?int $actorId, bool $allowSelfApproval): void
    {
        if ($allowSelfApproval || $actorId === null || $actorId <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare('SELECT created_by FROM payments WHERE id = :id AND admin_id = :admin_id');
        $stmt->execute([':id' => $paymentId, ':admin_id' => $adminId]);
        $creator = $stmt->fetchColumn();

        if ($creator !== false && $creator !== null && (int)$creator === $actorId) {
            throw new RuntimeException('You recorded this payment. Another authorised person must approve it.');
        }
    }

    /**
     * Fetch a payment inside the caller's business and insist on its state.
     * Independent of the verification session: ownership and status are
     * re-checked per payment, not inherited from the queue that was rendered.
     *
     * @return array<string, mixed>
     */
    private function paymentInBusiness(int $paymentId, int $adminId, string $requiredStatus): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, tenant_id, amount, verification_status
            FROM payments
            WHERE id = :id AND admin_id = :admin_id AND reversed_at IS NULL
            LIMIT 1
        ');
        $stmt->execute([':id' => $paymentId, ':admin_id' => $adminId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException('Payment record not found.');
        }

        if (strtolower((string)$row['verification_status']) !== $requiredStatus) {
            throw new RuntimeException(
                'This payment is no longer ' . $requiredStatus . '. Refresh the queue and try again.'
            );
        }

        return $row;
    }

    /**
     * Confirm a payment using an already-authorised verification session.
     * The six-digit code is exchanged for that session before this runs; the
     * session is capped at 3 hours and ends after 20 minutes of inactivity.
     *
     * @param array<string, mixed> $verificationSession
     */
    public function confirmPayment(
        int $paymentId,
        int $adminId,
        array $verificationSession,
        ?int $actorId = null,
        bool $allowSelfApproval = true
    ): void {
        $sessionId = (int)($verificationSession['id'] ?? 0);
        $staffId = (int)($verificationSession['staff_id'] ?? 0);

        if ($sessionId <= 0 || $staffId <= 0 || (int)($verificationSession['admin_id'] ?? 0) !== $adminId) {
            throw new RuntimeException('Your verification session has ended. Enter the current code again.');
        }

        if ($actorId !== null && $staffId !== $actorId) {
            throw new RuntimeException('This verification session belongs to a different user.');
        }

        if ($paymentId <= 0 || $adminId <= 0) {
            throw new RuntimeException('Payment record not found.');
        }

        $payment = $this->paymentInBusiness($paymentId, $adminId, 'pending');

        $this->assertNotSelfApproval($paymentId, $adminId, $actorId, $allowSelfApproval);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE payments
                SET verification_status = 'confirmed',
                    verification_confirmed_at = CURRENT_TIMESTAMP,
                    verification_confirmed_by = :staff_id
                WHERE id = :payment_id
                  AND admin_id = :admin_id_owner
                  AND verification_status = 'pending'
            ");
            $stmt->execute([
                ':staff_id' => $staffId,
                ':admin_id_owner' => $adminId,
                ':payment_id' => $paymentId,
            ]);

            if ($stmt->rowCount() !== 1) {
                $this->throwIfStalePayment($paymentId, $adminId);
                throw new RuntimeException('Payment record not found.');
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $staffName = (string)($verificationSession['staff_name'] ?? ('staff #' . $staffId));

        try {
            pv_record_event($this->pdo, $paymentId, $adminId, $staffId, $sessionId, 'confirmed');
            pv_notify_landlord(
                $this->pdo,
                $adminId,
                (int)$payment['tenant_id'],
                $paymentId,
                'Payment verified',
                $staffName . ' confirmed ' . number_format((float)$payment['amount'], 0) . ' on payment #' . $paymentId . '.'
            );
        } catch (Throwable $ignored) {
            // The verification is already committed; the trail is best effort.
        }

        $this->audit(
            $adminId,
            'PAYMENT_CONFIRMED',
            "Payment #{$paymentId} was confirmed by {$staffName} using a verification session.",
            [
                'target_type' => 'payment',
                'target_id' => $paymentId,
                'actor_type' => 'admin',
                'actor_id' => $staffId,
            ]
        );
    }

    /**
     * @param array<string, mixed> $verificationSession
     */
    public function markPaymentDone(
        int $paymentId,
        int $adminId,
        array $verificationSession,
        ?int $actorId = null,
        bool $allowSelfApproval = true
    ): void {
        $sessionId = (int)($verificationSession['id'] ?? 0);
        $staffId = (int)($verificationSession['staff_id'] ?? 0);

        if ($sessionId <= 0 || $staffId <= 0 || (int)($verificationSession['admin_id'] ?? 0) !== $adminId) {
            throw new RuntimeException('Your verification session has ended. Enter the current code again.');
        }

        if ($actorId !== null && $staffId !== $actorId) {
            throw new RuntimeException('This verification session belongs to a different user.');
        }

        if ($paymentId <= 0 || $adminId <= 0) {
            throw new RuntimeException('Payment record not found.');
        }

        $payment = $this->paymentInBusiness($paymentId, $adminId, 'confirmed');

        $this->assertNotSelfApproval($paymentId, $adminId, $actorId, $allowSelfApproval);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE payments
                SET verification_status = 'done',
                    verification_done_at = CURRENT_TIMESTAMP,
                    verification_done_by = :staff_id
                WHERE id = :payment_id
                  AND admin_id = :admin_id_owner
                  AND verification_status = 'confirmed'
            ");
            $stmt->execute([
                ':staff_id' => $staffId,
                ':admin_id_owner' => $adminId,
                ':payment_id' => $paymentId,
            ]);

            if ($stmt->rowCount() !== 1) {
                $this->throwIfStalePayment($paymentId, $adminId);
                throw new RuntimeException('Payment record not found.');
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit(
            $adminId,
            'PAYMENT_MARKED_DONE',
            "Payment #{$paymentId} verification was completed.",
            ['target_type' => 'payment', 'target_id' => $paymentId]
        );
    }

    /**
     * Stable reference, generated once per payment row.
     * Format: R-<year>-<id padded to six digits>.
     */
    private function assignReceiptNumber(int $paymentId, string $year): void
    {
        if ($paymentId <= 0) {
            return;
        }

        if (!preg_match('/^\d{4}$/', $year)) {
            $year = date('Y');
        }

        $receipt = 'R-' . $year . '-' . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);

        $stmt = $this->pdo->prepare('UPDATE payments SET receipt_no = :receipt WHERE id = :id');
        $stmt->execute([':receipt' => $receipt, ':id' => $paymentId]);
    }

    /**
     * Reverse a payment without deleting it.
     *
     * The row keeps its amount and its receipt; only the status changes, so the
     * ledger shows what happened and no collected-income total picks it up.
     * Scope is the calling business, so one landlord cannot reverse another's
     * payment by guessing an id.
     */
    public function reversePayment(int $paymentId, int $adminId, string $reason, ?int $actorId = null): void
    {
        if ($paymentId <= 0 || $adminId <= 0) {
            throw new RuntimeException('Payment record not found.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('A reason is required to reverse a payment.');
        }
        if (strlen($reason) > 160) {
            throw new RuntimeException('Keep the reversal reason to 160 characters or fewer.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                UPDATE payments
                SET verification_status = 'reversed',
                    reversed_at = CURRENT_TIMESTAMP,
                    reversed_by = :actor_id,
                    reversal_reason = :reason
                WHERE id = :payment_id
                  AND admin_id = :owner_id
                  AND LOWER(COALESCE(verification_status, 'done')) <> 'reversed'
            ");
            $stmt->execute([
                ':actor_id' => $actorId ?? $adminId,
                ':reason' => $reason,
                ':payment_id' => $paymentId,
                ':owner_id' => $adminId,
            ]);

            if ($stmt->rowCount() !== 1) {
                $this->throwIfStalePayment($paymentId, $adminId);
                throw new RuntimeException('Payment record not found or already reversed.');
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->audit(
            $actorId ?? $adminId,
            'PAYMENT_REVERSED',
            "Payment #{$paymentId} was reversed: {$reason}",
            ['target_type' => 'payment', 'target_id' => $paymentId]
        );
    }

    private function verificationQuerySql(): string
    {
        $rentExpression = "COALESCE(
            NULLIF(t.monthly_rent, 0),
            NULLIF(r.monthly_rent, 0),
            rt.default_monthly_rent,
            0
        )";

        return "
            SELECT
                record.*,
                MAX(0, record.effective_rent - record.month_paid) AS month_balance,
                CASE
                    WHEN record.effective_rent > 0 AND record.month_paid >= record.effective_rent THEN 'paid'
                    WHEN record.month_paid > 0 THEN 'partial'
                    ELSE 'unpaid'
                END AS month_status
            FROM (
                SELECT
                    p.id,
                    p.tenant_id,
                    p.amount,
                    p.payment_date,
                    p.payment_month,
                    p.method,
                    p.note,
                    COALESCE(p.verification_status, 'done') AS verification_status,
                    p.verification_confirmed_at,
                    p.verification_confirmed_by,
                    p.verification_done_at,
                    p.verification_done_by,
                    t.full_name,
                    t.status AS tenant_status,
                    t.exit_date,
                    r.room_number,
                    rt.name AS room_type,
                    {$rentExpression} AS effective_rent,
                    COALESCE((
                        SELECT SUM(p2.amount)
                        FROM payments p2
                        WHERE p2.tenant_id = p.tenant_id
                          AND p2.admin_id = :sum_admin
                          AND p2.payment_month = p.payment_month
                    ), 0) AS month_paid
                FROM payments p
                JOIN tenants t ON t.id = p.tenant_id
                LEFT JOIN rooms r ON r.id = t.room_id
                LEFT JOIN room_types rt ON rt.id = r.room_type_id
                WHERE p.admin_id = :payment_admin
                  AND t.admin_id = :tenant_admin
            ) AS record
            WHERE 1 = 1
        ";
    }

    private function throwIfStalePayment(int $paymentId, int $adminId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT verification_status FROM payments WHERE id = :id AND admin_id = :admin LIMIT 1'
        );
        $stmt->execute([':id' => $paymentId, ':admin' => $adminId]);
        $status = $stmt->fetchColumn();

        if ($status === false) {
            throw new RuntimeException('Payment record not found.');
        }

        throw new RuntimeException('This payment changed while you were reviewing it.');
    }

    /** @param array<string, mixed> $context */
    private function audit(int $adminId, string $action, string $description, array $context = []): void
    {
        if (!function_exists('logAudit')) {
            return;
        }

        try {
            logAudit($adminId, $action, $description, $context);
        } catch (Throwable $ignored) {
            // Batch 1 keeps payment auditing best-effort. Batch 2 moves this
            // write inside the payment transaction so both fail together.
        }
    }

    private function parseDate(string $value, string $message): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = $errors !== false && (
            $errors['warning_count'] > 0 ||
            $errors['error_count'] > 0
        );

        if ($date === false || $hasErrors || $date->format('Y-m-d') !== $value) {
            throw new RuntimeException($message);
        }

        return $date;
    }

    private function nextDueDate(DateTimeImmutable $date, int $day): DateTimeImmutable
    {
        $nextMonth = $date->modify('first day of next month');
        $lastDay = (int)$nextMonth->format('t');

        return $nextMonth->setDate(
            (int)$nextMonth->format('Y'),
            (int)$nextMonth->format('m'),
            min($day, $lastDay)
        );
    }
}
