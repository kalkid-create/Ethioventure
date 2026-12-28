<?php

class AuthService
{
    public function sendPasswordResetEmail(
        string $recipient,
        string $resetUrl
    ): bool {
        $mail = require __DIR__ . '/../../config/mail.php';
        $host = trim((string) ($mail['host'] ?? ''));
        $username = trim((string) ($mail['username'] ?? ''));
        $password = (string) ($mail['password'] ?? '');
        $from = trim((string) ($mail['from'] ?? ''));

        if ($host === '' ||
            in_array(strtolower($host), ['localhost', 'smtp.example.com'], true) ||
            $username === '' ||
            $password === '' ||
            $from === '') {
            $privateDataDirectory = getenv('LOCALAPPDATA') ?: sys_get_temp_dir();
            $directory = rtrim(
                $privateDataDirectory,
                DIRECTORY_SEPARATOR
            ) . DIRECTORY_SEPARATOR . 'EthioVenture'
                . DIRECTORY_SEPARATOR . 'reset-links';
            if (!is_dir($directory) &&
                !mkdir($directory, 0700, true) &&
                !is_dir($directory)) {
                error_log('Unable to create local password reset link directory');
                return false;
            }
            @chmod($directory, 0700);
            $linkFile = $directory . DIRECTORY_SEPARATOR . 'reset-links.log';
            $record = gmdate('Y-m-d H:i:s') . ' ' . $recipient . ' ' . $resetUrl . PHP_EOL;
            if (!@file_put_contents($linkFile, $record, FILE_APPEND | LOCK_EX)) {
                error_log('Unable to persist local password reset link');
                return false;
            }
            @chmod($linkFile, 0600);
            return true;
        }

        return $this->sendThroughSmtp(
            $recipient,
            $resetUrl,
            $mail
        );
    }

    private function sendThroughSmtp(
        string $recipient,
        string $resetUrl,
        array $mail
    ): bool {
        $host = (string) $mail['host'];
        $port = (int) ($mail['port'] ?? 587);
        $username = (string) $mail['username'];
        $password = (string) $mail['password'];
        $from = (string) $mail['from'];
        $encryption = strtolower((string) ($mail['encryption'] ?? 'tls'));

        $target = $encryption === 'ssl'
            ? 'ssl://' . $host . ':' . $port
            : 'tcp://' . $host . ':' . $port;

        $socket = @stream_socket_client(
            $target,
            $errorNumber,
            $errorMessage,
            15,
            STREAM_CLIENT_CONNECT
        );
        if (!$socket) {
            error_log('Password reset SMTP connection failed');
            return false;
        }

        stream_set_timeout($socket, 15);

        try {
            $this->smtpRead($socket);
            $this->smtpCommand($socket, 'EHLO ethio-venture.local');

            if ($encryption === 'tls') {
                $this->smtpCommand($socket, 'STARTTLS');
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('TLS negotiation failed');
                }
                $this->smtpCommand($socket, 'EHLO ethio-venture.local');
            }

            $this->smtpCommand($socket, 'AUTH LOGIN');
            $this->smtpCommand($socket, base64_encode($username));
            $this->smtpCommand($socket, base64_encode($password));
            $this->smtpCommand($socket, 'MAIL FROM:<' . $from . '>');
            $this->smtpCommand($socket, 'RCPT TO:<' . $recipient . '>');
            $this->smtpCommand($socket, 'DATA');

            $subject = 'Ethio Venture password reset';
            $bodyLines = [
                'A password reset was requested for your Ethio Venture account.',
                '',
                'Reset your password using this link:',
                $resetUrl,
                '',
                'This link expires in 60 minutes.',
                'If you did not request it, ignore this email.',
            ];
            $message = [
                'From: Ethio Venture <' . $from . '>',
                'To: <' . $recipient . '>',
                'Subject: ' . $subject,
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                '',
                implode("\r\n", $bodyLines),
                '.',
            ];
            fwrite($socket, implode("\r\n", $message) . "\r\n");
            $this->smtpRead($socket);

            $this->smtpCommand($socket, 'QUIT');
            fclose($socket);
            return true;
        } catch (Throwable $error) {
            error_log('Password reset email delivery failed');
            fclose($socket);
            return false;
        }
    }

    private function smtpCommand($socket, string $command): void
    {
        fwrite($socket, $command . "\r\n");
        $response = $this->smtpRead($socket);
        if (!preg_match('/^(2|3)/', $response)) {
            throw new RuntimeException('SMTP command rejected');
        }
    }

    private function smtpRead($socket): string
    {
        $response = '';
        while (($line = fgets($socket, 512)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return trim($response);
    }
}
