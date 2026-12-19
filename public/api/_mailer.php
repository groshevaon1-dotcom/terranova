<?php
// Отправка служебных писем через SMTP с TLS. Без библиотек и без mail().
// Провайдер любой: настройки берутся из config.php (ключ 'smtp').
// В журнал пишется только факт отправки или сбоя, без адреса и текста письма.
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

final class TnMailer
{
    /** @var resource|null */
    private $sock = null;
    private array $c;

    public function __construct(array $smtp)
    {
        foreach (['host', 'port', 'user', 'pass', 'from'] as $k) {
            if (empty($smtp[$k])) throw new RuntimeException("smtp config: missing $k");
        }
        $smtp['encryption'] = strtolower((string)($smtp['encryption'] ?? 'ssl')); // ssl (465) или starttls (587)
        if (!in_array($smtp['encryption'], ['ssl', 'starttls'], true)) {
            throw new RuntimeException('smtp config: encryption must be ssl or starttls');
        }
        $this->c = $smtp;
    }

    /** Письмо из двух частей: текст и простой HTML. */
    public function send(string $to, string $subject, string $text, string $html = ''): void
    {
        self::assertAddress($to);
        self::assertAddress((string)$this->c['from']);
        if (preg_match('/[\r\n]/', $subject)) throw new InvalidArgumentException('bad subject');

        $this->connect();
        try {
            $this->cmd('MAIL FROM:<' . $this->c['from'] . '>', [250]);
            $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd('DATA', [354]);
            $data = $this->buildMessage($to, $subject, $text, $html);
            // Точка в начале строки удваивается (RFC 5321, 4.5.2)
            $data = preg_replace('/^\./m', '..', $data);
            $this->write($data . "\r\n.\r\n");
            $this->expect([250]);
            $this->cmd('QUIT', [221], false);
        } finally {
            if (is_resource($this->sock)) fclose($this->sock);
            $this->sock = null;
        }
    }

    private function connect(): void
    {
        $host = (string)$this->c['host'];
        $port = (int)$this->c['port'];
        $timeout = (int)($this->c['timeout'] ?? 15);
        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
        ] + (!empty($this->c['cafile']) ? ['cafile' => (string)$this->c['cafile']] : [])]);
        $remote = ($this->c['encryption'] === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $sock = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) throw new RuntimeException("smtp connect failed ($errno)");
        stream_set_timeout($sock, $timeout);
        $this->sock = $sock;

        $this->expect([220]);
        $fromDomain = substr((string)strrchr((string)$this->c['from'], '@'), 1) ?: 'localhost';
        $ehloHost = (string)($this->c['ehlo'] ?? (parse_url((string)($this->c['site_url'] ?? ''), PHP_URL_HOST) ?: $fromDomain));
        $this->cmd('EHLO ' . $ehloHost, [250]);

        if ($this->c['encryption'] === 'starttls') {
            $this->cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($this->sock, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('smtp starttls failed');
            }
            $this->cmd('EHLO ' . $ehloHost, [250]);
        }

        $this->cmd('AUTH LOGIN', [334]);
        $this->cmd(base64_encode((string)$this->c['user']), [334]);
        $this->cmd(base64_encode((string)$this->c['pass']), [235]);
    }

    private function buildMessage(string $to, string $subject, string $text, string $html): string
    {
        $fromName = (string)($this->c['from_name'] ?? '');
        $from = $fromName !== ''
            ? self::encodeHeader($fromName) . ' <' . $this->c['from'] . '>'
            : (string)$this->c['from'];
        $domain = substr((string)strrchr((string)$this->c['from'], '@'), 1) ?: 'localhost';

        $h = [];
        $h[] = 'Date: ' . date('r');
        $h[] = 'From: ' . $from;
        $h[] = 'To: <' . $to . '>';
        if (!empty($this->c['reply_to'])) {
            self::assertAddress((string)$this->c['reply_to']);
            $h[] = 'Reply-To: <' . $this->c['reply_to'] . '>';
        }
        $h[] = 'Subject: ' . self::encodeHeader($subject);
        $h[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>';
        $h[] = 'MIME-Version: 1.0';
        $h[] = 'Auto-Submitted: auto-generated';

        $textPart = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($text), 76, "\r\n"));

        if ($html === '') {
            return implode("\r\n", $h) . "\r\n" . $textPart;
        }
        $b = 'tn_' . bin2hex(random_bytes(8));
        $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        $htmlPart = "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($html), 76, "\r\n"));
        return implode("\r\n", $h) . "\r\n\r\n"
            . "--$b\r\n$textPart\r\n"
            . "--$b\r\n$htmlPart\r\n"
            . "--$b--";
    }

    private static function encodeHeader(string $s): string
    {
        if (preg_match('/[\r\n]/', $s)) throw new InvalidArgumentException('bad header');
        if (!preg_match('/[^\x20-\x7E]/', $s)) return $s;
        // RFC 2047: одно закодированное слово не длиннее 75 символов, режем по целым символам UTF-8
        $words = [];
        $chunk = '';
        $chars = function_exists('mb_str_split') ? mb_str_split($s, 1, 'UTF-8') : (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: str_split($s));
        foreach ($chars as $ch) {
            if (strlen($chunk . $ch) > 45) { $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?='; $chunk = ''; }
            $chunk .= $ch;
        }
        if ($chunk !== '') $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        return implode("\r\n ", $words);
    }

    private static function assertAddress(string $a): void
    {
        if (preg_match('/[\r\n<>]/', $a) || !filter_var($a, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('bad address');
        }
    }

    private function cmd(string $line, array $ok, bool $check = true): void
    {
        $this->write($line . "\r\n");
        $this->expect($ok, $check);
    }

    private function write(string $s): void
    {
        $len = strlen($s);
        for ($done = 0; $done < $len; $done += $n) {
            $n = fwrite($this->sock, substr($s, $done));
            if ($n === false || $n === 0) throw new RuntimeException('smtp write failed');
        }
    }

    private function expect(array $ok, bool $check = true): void
    {
        $code = 0;
        while (($line = fgets($this->sock, 1024)) !== false) {
            $code = (int)substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] !== '-') break; // последняя строка ответа
        }
        if ($check && !in_array($code, $ok, true)) {
            throw new RuntimeException('smtp unexpected reply ' . $code);
        }
        if (!$check && $code >= 400) {
            throw new RuntimeException('smtp error reply ' . $code);
        }
    }
}

/** Удобная обертка: true, если письмо ушло. Сбой пишется в журнал без персональных данных. */
function tn_send_mail(string $to, string $subject, string $text, string $html = ''): bool
{
    $c = tn_config();
    try {
        $smtp = (array)($c['smtp'] ?? []);
        $smtp['site_url'] = $c['site_url'] ?? '';
        (new TnMailer($smtp))->send($to, $subject, $text, $html);
        tn_log('mail_sent', '');
        return true;
    } catch (Throwable $e) {
        tn_log('mail_error', substr(get_class($e) . ': ' . $e->getMessage(), 0, 200));
        return false;
    }
}
