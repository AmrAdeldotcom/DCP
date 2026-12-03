<?php
declare(strict_types=1);
namespace DCP\Infrastructure\Mail;

final class SmtpClient
{
    private function response($socket, array $accepted): string
    {
        $lines = [];
        do {
            $line = fgets($socket, 515);
            if (!is_string($line)) throw new \RuntimeException('SMTP server did not complete the response.');
            $lines[] = $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;
        } while (count($lines) < 20);
        $last = (string)end($lines);
        $code = (int)substr($last, 0, 3);
        if (!in_array($code, $accepted, true)) throw new \RuntimeException('SMTP server rejected the request (code ' . $code . ').');
        return implode('', $lines);
    }

    private function command($socket, string $command, array $accepted): string
    {
        if (fwrite($socket, $command . "\r\n") === false) throw new \RuntimeException('SMTP command could not be sent.');
        return $this->response($socket, $accepted);
    }

    private function connect(array $settings)
    {
        $host = strtolower((string)($settings['host'] ?? ''));
        $port = (int)($settings['port'] ?? 0);
        $username = (string)($settings['username'] ?? '');
        $password = (string)($settings['password'] ?? '');
        if ($host !== 'smtp.titan.email' || $port !== 465 || $username !== 'info@dcp.digipl.com' || $password === '') {
            throw new \RuntimeException('Titan SMTP is not configured with a rotated mailbox credential.');
        }
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);
        $socket = @stream_socket_client('ssl://' . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) throw new \RuntimeException('Could not connect to the Titan SMTP service.');
        stream_set_timeout($socket, 12);
        try {
            $this->response($socket, [220]);
            $this->command($socket, 'EHLO dcp.digipl.com', [250]);
            $this->command($socket, 'AUTH LOGIN', [334]);
            $this->command($socket, base64_encode($username), [334]);
            $this->command($socket, base64_encode($password), [235]);
            return $socket;
        } catch (\Throwable $e) {
            fclose($socket);
            throw $e;
        }
    }

    public function testConnection(array $settings): array
    {
        $socket = $this->connect($settings);
        try { $this->command($socket, 'QUIT', [221]); }
        finally { fclose($socket); }
        return ['ok' => true, 'authenticated' => true, 'host' => 'smtp.titan.email', 'port' => 465];
    }

    public function send(array $settings, string $to, string $subject, string $body, ?string $replyTo = null): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($subject) < 1 || strlen($subject) > 180 || preg_match('/[\r\n]/', $subject)) {
            throw new \InvalidArgumentException('The email recipient or subject is invalid.');
        }
        $from = (string)($settings['from_email'] ?? '');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('The approved sender address is invalid.');
        $fromName = trim(preg_replace('/[\r\n]+/', ' ', (string)($settings['from_name'] ?? 'DCP')) ?? 'DCP');
        $socket = $this->connect($settings);
        try {
            $this->command($socket, 'MAIL FROM:<' . $from . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);
            $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $messageId = '<' . bin2hex(random_bytes(16)) . '@dcp.digipl.com>';
            $headers = [
                'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
                'From: ' . $encodedName . ' <' . $from . '>',
                'To: <' . $to . '>',
                'Subject: ' . $encodedSubject,
                'Message-ID: ' . $messageId,
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $headers[] = 'Reply-To: <' . $replyTo . '>';
            $encodedBody = chunk_split(base64_encode($body), 76, "\r\n");
            $payload = implode("\r\n", $headers) . "\r\n\r\n" . $encodedBody;
            $payload = preg_replace('/^\./m', '..', $payload) ?? $payload;
            if (fwrite($socket, $payload . "\r\n.\r\n") === false) throw new \RuntimeException('SMTP message could not be sent.');
            $this->response($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }
}
