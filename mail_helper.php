<?php
// mail_helper.php — authenticated SMTP via localhost:587 (Postfix submission)
// Uses MAIL_USER / MAIL_PASS from db_connect.php ($_ENV). No external deps.

function zportal_smtp_send(string $to, string $subject, string $text, string $html, string $from = ''): bool
{
    $user = $_ENV['MAIL_USER'] ?? 'no-reply@ymspace.cloud';
    $pass = $_ENV['MAIL_PASS'] ?? '';
    if ($from === '') $from = $user;
    if ($pass === '') {
        error_log('zportal_smtp_send: MAIL_PASS empty');
        return false;
    }

    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('zportal_smtp_send: invalid recipient ' . $to);
        return false;
    }

    $boundary = 'zportal_' . md5(uniqid('', true));
    $date = date('r');
    $msgid = sprintf('<%s@%s>', bin2hex(random_bytes(16)), 'ymspace.cloud');

    $headers = [];
    $headers[] = 'Date: ' . $date;
    $headers[] = 'Message-ID: ' . $msgid;
    $headers[] = 'From: ZPortal <' . $from . '>';
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
    $headers[] = 'X-Mailer: ZPortal/2.0';

    $body  = "--{$boundary}\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $body .= $text . "\r\n\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $body .= $html . "\r\n\r\n";
    $body .= "--{$boundary}--\r\n";

    $raw = '';
    foreach ($headers as $h) $raw .= $h . "\r\n";
    $raw .= 'To: ' . $to . "\r\n";
    $raw .= 'Subject: ' . $subject . "\r\n";
    $raw .= "\r\n";
    $raw .= $body;

    $host = '127.0.0.1';
    $port = 587;
    $ehlo_host = gethostname() ?: 'mail.ymspace.cloud';

    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
    $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        error_log("zportal_smtp_send: connect {$host}:{$port} failed: {$errstr} ({$errno})");
        return false;
    }
    stream_set_timeout($fp, 15);

    $read = function () use ($fp): string {
        $resp = '';
        while (($line = fgets($fp, 4096)) !== false) {
            $resp .= $line;
            if (preg_match('/^\d{3} /', $line)) break;
        }
        return $resp;
    };
    $cmd = function (string $c) use ($fp, $read): string {
        fwrite($fp, $c . "\r\n");
        return $read();
    };

    $greet = $read();
    if (strpos($greet, '220') !== 0) {
        error_log('zportal_smtp_send: bad greet: ' . trim($greet));
        fclose($fp);
        return false;
    }

    $ehlo = $cmd('EHLO ' . $ehlo_host);
    if (strpos($ehlo, '250') !== 0) {
        error_log('zportal_smtp_send: EHLO failed: ' . trim($ehlo));
        fclose($fp);
        return false;
    }

    $tls = $cmd('STARTTLS');
    if (strpos($tls, '220') !== 0) {
        error_log('zportal_smtp_send: STARTTLS failed: ' . trim($tls));
        fclose($fp);
        return false;
    }
    $crypto = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
    if (defined('STREAM_CRYPTO_METHOD_TLS_CLIENT')) $crypto |= STREAM_CRYPTO_METHOD_TLS_CLIENT;
    if (!@stream_socket_enable_crypto($fp, true, $crypto)) {
        error_log('zportal_smtp_send: TLS negotiation failed');
        fclose($fp);
        return false;
    }

    $ehlo2 = $cmd('EHLO ' . $ehlo_host);
    if (strpos($ehlo2, '250') !== 0) {
        error_log('zportal_smtp_send: EHLO2 failed: ' . trim($ehlo2));
        fclose($fp);
        return false;
    }

    $auth1 = $cmd('AUTH LOGIN');
    if (strpos($auth1, '334') !== 0) {
        error_log('zportal_smtp_send: AUTH LOGIN not offered: ' . trim($auth1));
        fclose($fp);
        return false;
    }
    $auth2 = $cmd(base64_encode($user));
    if (strpos($auth2, '334') !== 0) {
        error_log('zportal_smtp_send: AUTH user rejected: ' . trim($auth2));
        fclose($fp);
        return false;
    }
    $auth3 = $cmd(base64_encode($pass));
    if (strpos($auth3, '235') !== 0) {
        error_log('zportal_smtp_send: AUTH pass rejected: ' . trim($auth3));
        fclose($fp);
        return false;
    }

    $mf = $cmd('MAIL FROM:<' . $from . '>');
    if (strpos($mf, '250') !== 0) {
        error_log('zportal_smtp_send: MAIL FROM rejected: ' . trim($mf));
        $cmd('QUIT');
        fclose($fp);
        return false;
    }
    $rc = $cmd('RCPT TO:<' . $to . '>');
    if (strpos($rc, '250') !== 0 && strpos($rc, '251') !== 0) {
        error_log('zportal_smtp_send: RCPT TO rejected: ' . trim($rc));
        $cmd('QUIT');
        fclose($fp);
        return false;
    }
    $data = $cmd('DATA');
    if (strpos($data, '354') !== 0) {
        error_log('zportal_smtp_send: DATA rejected: ' . trim($data));
        $cmd('QUIT');
        fclose($fp);
        return false;
    }

    // Dot-stuffing per RFC 5321
    $raw = str_replace("\r\n.\r\n", "\r\n..\r\n", $raw);
    $raw = preg_replace('/^\./m', '..', $raw);
    fwrite($fp, $raw . "\r\n.\r\n");
    $dataResp = $read();
    if (strpos($dataResp, '250') !== 0) {
        error_log('zportal_smtp_send: DATA body rejected: ' . trim($dataResp));
        $cmd('QUIT');
        fclose($fp);
        return false;
    }

    $cmd('QUIT');
    fclose($fp);
    return true;
}
