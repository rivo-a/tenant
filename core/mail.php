<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Outbound email (SMTP, no paid service)
|--------------------------------------------------------------------------
| Used for account recovery only. Configure in .env:
|   MAIL_HOST=smtp.gmail.com  MAIL_PORT=587  MAIL_ENCRYPTION=tls
|   MAIL_USERNAME=you@gmail.com  MAIL_PASSWORD=<Google app password>
|   MAIL_FROM=no-reply@yourdomain  MAIL_FROM_NAME=Urbahan
|
| Gmail requires an app password (2-step verification on the account) and
| applies daily sending limits — enough for password resets, not for bulk mail.
| When the server is not configured, the message is written to
| storage/logs/mail.log so the flow can still be tested.
*/

if (!function_exists('mail_config')) {
    /** @return array<string, mixed>|null */
    function mail_config(): ?array
    {
        $env = static fn(string $key, string $default = ''): string => function_exists('app_env')
            ? app_env($key, $default)
            : trim((string)(getenv($key) ?: $default));

        $host = $env('MAIL_HOST');
        $username = $env('MAIL_USERNAME');
        $password = $env('MAIL_PASSWORD');

        if ($host === '' || $username === '' || $password === '') {
            return null;
        }

        return [
            'host' => $host,
            'port' => (int)$env('MAIL_PORT', '587'),
            'encryption' => strtolower($env('MAIL_ENCRYPTION', 'tls')),
            'username' => $username,
            'password' => $password,
            'from' => $env('MAIL_FROM', $username),
            'from_name' => $env('MAIL_FROM_NAME', 'Urbahan'),
        ];
    }
}

if (!function_exists('mail_log_fallback')) {
    function mail_log_fallback(string $to, string $subject, string $body): void
    {
        try {
            $path = dirname(__DIR__) . '/storage/logs/mail.log';
            $line = '[' . date('Y-m-d H:i:s') . '] to=' . $to . ' subject=' . $subject . PHP_EOL . $body . PHP_EOL . PHP_EOL;
            file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable $ignored) {
            // Logging is best effort.
        }
    }
}

if (!function_exists('smtp_read')) {
    function smtp_read($socket, array $expect): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }

        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expect, true)) {
            throw new RuntimeException('SMTP unexpected reply: ' . trim($response));
        }

        return $response;
    }
}

if (!function_exists('smtp_send')) {
    function smtp_send($socket, string $command, array $expect): string
    {
        fwrite($socket, $command . "\r\n");

        return smtp_read($socket, $expect);
    }
}

if (!function_exists('send_app_mail')) {
    /**
     * @param bool $strict throw instead of silently returning false
     */
    function send_app_mail(string $to, string $subject, string $body, bool $strict = false): bool
    {
        $config = mail_config();
        if ($config === null) {
            mail_log_fallback($to, $subject, $body);
            if ($strict) {
                throw new RuntimeException('Email is not configured on this server.');
            }
            return false;
        }

        $socket = null;

        try {
            $remote = ($config['encryption'] === 'ssl' ? 'ssl://' : '') . $config['host'] . ':' . $config['port'];
            $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
            $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);

            if (!is_resource($socket)) {
                throw new RuntimeException('SMTP connection failed: ' . $errstr);
            }

            stream_set_timeout($socket, 15);
            smtp_read($socket, [220]);
            smtp_send($socket, 'EHLO ' . parse_url(app_base_url(), PHP_URL_HOST), [250]);

            if ($config['encryption'] === 'tls') {
                smtp_send($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP TLS negotiation failed.');
                }
                smtp_send($socket, 'EHLO ' . parse_url(app_base_url(), PHP_URL_HOST), [250]);
            }

            smtp_send($socket, 'AUTH LOGIN', [334]);
            smtp_send($socket, base64_encode($config['username']), [334]);
            smtp_send($socket, base64_encode($config['password']), [235]);

            smtp_send($socket, 'MAIL FROM:<' . $config['from'] . '>', [250]);
            smtp_send($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            smtp_send($socket, 'DATA', [354]);

            $headers = [
                'From: ' . sprintf('"%s" <%s>', $config['from_name'], $config['from']),
                'To: <' . $to . '>',
                'Subject: ' . $subject,
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Date: ' . date('r'),
            ];

            $payload = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $body) . "\r\n.";
            fwrite($socket, $payload . "\r\n");
            smtp_read($socket, [250]);
            smtp_send($socket, 'QUIT', [221]);

            return true;
        } catch (Throwable $e) {
            error_log('Mail send failed: ' . $e->getMessage());
            mail_log_fallback($to, $subject, $body);
            if ($strict) {
                throw $e;
            }
            return false;
        } finally {
            if (is_resource($socket)) {
                fclose($socket);
            }
        }
    }
}
