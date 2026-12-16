<?php

namespace App\Handlers;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * The site's emails. MAIL_MAILER in .env chooses how they leave:
 *
 *   smtp   the mailbox of your hosting: MAIL_HOST, MAIL_PORT (465 + ssl, or 587 + tls),
 *          MAIL_USERNAME, MAIL_PASSWORD. The best choice on almost every hosting.
 *   mail   PHP's mail(), for hosting that offers nothing else (often lands in spam).
 *   file   written to storage/mail/ (or MAIL_DIR): a local copy, nothing leaves. /devmail/ lists them.
 *
 * Emails are sent while the page is answered (no queue, no cron needed). send() throws on failure;
 * notify() is for side messages and never breaks the page: a failure is only logged.
 */
class Mailer extends Handler {
    public function send(string $to, string $subject, string $html, string $replyTo = ''): void
    {
        $config = $this->context->config;
        if ($config->mail_Mailer === 'file') {
            $dir = $this->fileDir();
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            file_put_contents($dir . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html',
                "To: $to\nSubject: $subject\n" . ($replyTo !== '' ? "Reply-To: $replyTo\n" : '') . "\n" . $html);
            return;
        }
        $mail = new PHPMailer(true);
        $mail->CharSet = 'UTF-8';
        if ($config->mail_Mailer === 'smtp') {
            if ($config->mail_Host === '') {
                throw new \Exception('Email is not configured: MAIL_HOST is empty');
            }
            $mail->isSMTP();
            $mail->Host = $config->mail_Host;
            $mail->Port = (int) $config->mail_Port;
            $mail->SMTPAuth = $config->mail_Username !== '';
            $mail->Username = $config->mail_Username;
            $mail->Password = $config->mail_Password;
            $mail->SMTPSecure = $config->mail_Encryption === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
            $mail->Timeout = 20;
        } else {
            $mail->isMail();
        }
        $mail->setFrom($config->mail_From_Address, (string) $config->site_Name);
        $mail->addAddress($to);
        if ($replyTo !== '') {
            $mail->addReplyTo($replyTo);
        }
        $mail->Subject = $subject;
        $mail->msgHTML($html);
        $mail->send();
        $this->context->getLogger('mail')->info('email sent', ['subject' => $subject]);
    }
    /** Like send(), but a failure is only logged (storage/logs/error.txt). */
    public function notify(string $to, string $subject, string $html, string $replyTo = ''): bool
    {
        try {
            $this->send($to, $subject, $html, $replyTo);
            return true;
        } catch (\Throwable $e) {
            $this->context->errorLogger->error('mail to ' . $to . ' failed: ' . $e->getMessage());
            return false;
        }
    }
    /** To the site's owner: SITE_ADMIN_EMAIL. */
    public function toOwner(string $subject, string $html, string $replyTo = ''): bool
    {
        return $this->notify((string) $this->context->config->site_Admin_Email, $subject, $html, $replyTo);
    }
    public function fileDir(): string
    {
        $dir = (string) $this->context->config->mail_Dir;
        return $dir !== '' ? rtrim($dir, '/\\') . '/' : $this->context->rootDir() . 'storage/mail/';
    }
    /**
     * The one layout every email uses: a heading, paragraphs, an optional table of lines, a button.
     * $paragraphs are plain text (escaped here); $rows are [label, value] pairs, also plain text.
     */
    public function layout(string $title, array $paragraphs, string $button = '', string $url = '', array $rows = []): string
    {
        $e = fn (string $s) => nl2br(htmlspecialchars($s, ENT_QUOTES, 'UTF-8'));
        $site = $e((string) $this->context->config->site_Name);
        $html = '<!doctype html><html><body style="margin:0;background:#F6F3EE;padding:32px 16px;font-family:Arial,Helvetica,sans-serif;color:#2A2522">'
            . '<div style="max-width:560px;margin:0 auto;background:#FFFFFF;border:1px solid #E7E1D8;border-radius:14px;padding:32px">'
            . '<p style="margin:0 0 24px;font-weight:700;font-size:18px">' . $site . '</p>'
            . '<h1 style="margin:0 0 14px;font-size:22px;line-height:1.3">' . $e($title) . '</h1>';
        foreach ($paragraphs as $p) {
            $html .= '<p style="font-size:15px;line-height:1.55;margin:0 0 12px">' . $e($p) . '</p>';
        }
        if ($rows) {
            $html .= '<table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px">';
            foreach ($rows as [$label, $value]) {
                $html .= '<tr><td style="padding:6px 0;border-bottom:1px solid #EEE8DF">' . $e((string) $label) . '</td>'
                    . '<td style="padding:6px 0;border-bottom:1px solid #EEE8DF;text-align:right;white-space:nowrap">' . $e((string) $value) . '</td></tr>';
            }
            $html .= '</table>';
        }
        if ($button !== '' && $url !== '') {
            $html .= '<p style="margin:26px 0"><a href="' . htmlspecialchars($url, ENT_QUOTES) . '" style="display:inline-block;background:#9C4A2F;color:#FFFFFF;'
                . 'text-decoration:none;padding:12px 22px;border-radius:10px;font-size:15px;font-weight:600">' . $e($button) . '</a></p>'
                . '<p style="font-size:12px;line-height:1.5;color:#7A716A;word-break:break-all">' . htmlspecialchars($url, ENT_QUOTES) . '</p>';
        }
        return $html . '</div><p style="text-align:center;font-size:12px;color:#7A716A">' . $site . ' · '
            . htmlspecialchars($this->context->config->absoluteBase(), ENT_QUOTES) . '</p></body></html>';
    }
    public function url(string $path): string
    {
        return $this->context->config->absoluteBase() . $path;
    }
}
