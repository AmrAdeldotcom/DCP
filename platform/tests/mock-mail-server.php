<?php
declare(strict_types=1);

$mode = (string)($argv[1] ?? '');
$port = (int)($argv[2] ?? 0);
$connections = (int)($argv[3] ?? ($mode === 'smtp' ? 2 : 1));
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
if (!$server) { fwrite(STDERR, $errstr . PHP_EOL); exit(1); }
echo "READY\n";
flush();

for ($n = 0; $n < $connections; $n++) {
    $client = stream_socket_accept($server, 20);
    if (!$client) { fwrite(STDERR, "accept timeout\n"); exit(2); }
    stream_set_timeout($client, 15);
    if ($mode === 'smtp') {
        fwrite($client, "220 mock.dcp.local ESMTP ready\r\n");
        $authStep = 0;
        $dataMode = false;
        while (($line = fgets($client, 8192)) !== false) {
            $command = rtrim($line, "\r\n");
            if ($dataMode) {
                if ($command === '.') {
                    fwrite($client, "250 2.0.0 queued\r\n");
                    $dataMode = false;
                }
                continue;
            }
            if (str_starts_with($command, 'EHLO ')) {
                fwrite($client, "250-mock.dcp.local\r\n250-AUTH LOGIN\r\n250 OK\r\n");
            } elseif ($command === 'STARTTLS') {
                fwrite($client, "220 2.0.0 Ready to start TLS\r\n");
                break;
            } elseif ($command === 'AUTH LOGIN') {
                $authStep = 1;
                fwrite($client, "334 VXNlcm5hbWU6\r\n");
            } elseif ($authStep === 1) {
                $authStep = 2;
                fwrite($client, "334 UGFzc3dvcmQ6\r\n");
            } elseif ($authStep === 2) {
                $authStep = 0;
                fwrite($client, "235 2.7.0 authenticated\r\n");
            } elseif (str_starts_with($command, 'MAIL FROM:')) {
                fwrite($client, "250 2.1.0 sender ok\r\n");
            } elseif (str_starts_with($command, 'RCPT TO:')) {
                fwrite($client, "250 2.1.5 recipient ok\r\n");
            } elseif ($command === 'DATA') {
                $dataMode = true;
                fwrite($client, "354 end with dot\r\n");
            } elseif ($command === 'QUIT') {
                fwrite($client, "221 2.0.0 bye\r\n");
                break;
            } else {
                fwrite($client, "250 OK\r\n");
            }
        }
    } elseif ($mode === 'imap' || $mode === 'imap-html' || $mode === 'imap-delete') {
        fwrite($client, "* OK mock.dcp.local IMAP4rev1 ready\r\n");
        while (($line = fgets($client, 8192)) !== false) {
            $command = rtrim($line, "\r\n");
            if (preg_match('/^([A-Z0-9]+) STARTTLS$/', $command, $match)) {
                $tag = $match[1];
                fwrite($client, $tag . " OK Begin TLS negotiation now\r\n");
                break;
            } elseif (preg_match('/^([A-Z0-9]+) LOGIN /', $command, $match)) {
                $tag = $match[1];
                fwrite($client, $tag . " OK LOGIN completed\r\n");
            } elseif (preg_match('/^([A-Z0-9]+) LIST /', $command, $match)) {
                $tag = $match[1];
                if ($mode === 'imap-delete') { fwrite($client, "* LIST (\\HasNoChildren) \"/\" \"INBOX\"\r\n* LIST (\\HasNoChildren) \"/\" \"Trash\"\r\n" . $tag . " OK LIST completed\r\n"); } else { fwrite($client, "* LIST (\\HasNoChildren) \"/\" \"INBOX\"\r\n" . $tag . " OK LIST completed\r\n"); }
            } elseif (preg_match('/^([A-Z0-9]+) SELECT /', $command, $match)) {
                $tag = $match[1];
                fwrite($client, "* 1 EXISTS\r\n" . $tag . " OK [READ-WRITE] SELECT completed\r\n");
            } elseif (preg_match('/^([A-Z0-9]+) UID SEARCH ALL$/', $command, $match)) {
                $tag = $match[1];
                fwrite($client, "* SEARCH 42\r\n" . $tag . " OK SEARCH completed\r\n");
            } elseif (preg_match('/^([A-Z0-9]+) UID SEARCH UNSEEN$/', $command, $match)) {
                $tag = $match[1];
                fwrite($client, "* SEARCH 42\r\n" . $tag . " OK SEARCH completed\r\n");
            } elseif (preg_match('/^([A-Z0-9]+) UID FETCH ([0-9]+) /', $command, $match)) {
                $tag = $match[1];
                $uid = $match[2];
                if (str_contains($command, 'BODY.PEEK[]')) {
                    $mime = $mode === 'imap-html'
                        ? "From: inviter@example.test\r\nTo: device@example.test\r\nSubject: DCP HTML message\r\nDate: Tue, 24 Nov 2026 12:00:00 +0000\r\nMessage-ID: <dcp-html-42@example.test>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"dcp-boundary\"\r\n\r\n--dcp-boundary\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nPlain fallback body.\r\n--dcp-boundary\r\nContent-Type: multipart/related; boundary=\"dcp-related\"\r\n\r\n--dcp-related\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n<html><body><h2>Rendered HTML message</h2><p>Formatted content.</p><script>alert('unsafe')</script><img src=\"cid:logo@example.test\"><img src=\"https://tracker.invalid/pixel\" onerror=\"alert(1)\"></body></html>\r\n--dcp-related\r\nContent-Type: image/png; name=logo.png\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <logo@example.test>\r\nContent-Disposition: inline; filename=logo.png\r\n\r\niVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p0sAAAAASUVORK5CYII=\r\n--dcp-related--\r\n--dcp-boundary--\r\n"
                        : "From: inviter@example.test\r\nTo: device@example.test\r\nSubject: DCP full message\r\nDate: Tue, 24 Nov 2026 12:00:00 +0000\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nFull message body from the IMAP mock.\r\n";
                    fwrite($client, "* 1 FETCH (UID " . $uid . " BODY[] {" . strlen($mime) . "}\r\n" . $mime . ")\r\n" . $tag . " OK FETCH completed\r\n");
                } else {
                    $headers = "From: inviter@example.test\r\nSubject: DCP device invitation\r\nDate: Tue, 24 Nov 2026 12:00:00 +0000\r\n";
                    $body = "Please approve the DCP device pairing invitation.\r\n";
                    fwrite($client, "* 1 FETCH (UID " . $uid . " BODY[HEADER.FIELDS (FROM SUBJECT DATE)] {" . strlen($headers) . "}\r\n" . $headers . " BODY[TEXT] {" . strlen($body) . "}\r\n" . $body . ")\r\n" . $tag . " OK FETCH completed\r\n");
                }
            } elseif ($mode === 'imap-delete' && preg_match('/^([A-Z0-9]+) UID MOVE ([0-9]+) \"Trash\"$/', $command, $match)) {
                $tag = $match[1];
                fwrite($client, $tag . " OK UID MOVE completed\r\n");
            } elseif (preg_match('/^([A-Z0-9]+) LOGOUT$/', $command, $match)) {
                $tag = $match[1];
                fwrite($client, "* BYE logging out\r\n" . $tag . " OK LOGOUT completed\r\n");
                break;
            } else {
                fwrite($client, "A0 BAD unknown command\r\n");
            }
        }
    } else {
        fwrite(STDERR, "unknown mock server mode\n");
        exit(3);
    }
    fclose($client);
}
fclose($server);
