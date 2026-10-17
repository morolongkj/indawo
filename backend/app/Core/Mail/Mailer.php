<?php

namespace App\Core\Mail;

use Config\Email;

/**
 * Single outbound email gateway. In the testing environment messages are
 * captured in memory; when no sender is configured (local development) they
 * are written to the log instead of being sent.
 */
final class Mailer
{
    /** @var list<array{to:string, subject:string, html:string}> */
    private static array $captured = [];

    /** @return list<array{to:string, subject:string, html:string}> */
    public static function captured(): array
    {
        return self::$captured;
    }

    public static function reset(): void
    {
        self::$captured = [];
    }

    /** @return array{sent:bool, error:?string} */
    public function send(string $to, string $subject, string $html, ?string $fromName = null, ?string $replyTo = null): array
    {
        if (ENVIRONMENT === 'testing') {
            self::$captured[] = ['to' => $to, 'subject' => $subject, 'html' => $html];

            return ['sent' => true, 'error' => null];
        }
        $config = config(Email::class);
        if ($config->fromEmail === '') {
            log_message('info', "[mail:not-configured] To: {to} Subject: {subject}\n{body}", ['to' => $to, 'subject' => $subject, 'body' => strip_tags($html)]);

            return ['sent' => false, 'error' => 'Email delivery is not configured.'];
        }

        $email = service('email', null, false);
        $email->setMailType('html');
        $email->setFrom($config->fromEmail, $fromName ?: ($config->fromName ?: 'Indawo'));
        if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $email->setReplyTo($replyTo);
        }
        $email->setTo($to);
        $email->setSubject($subject);
        $email->setMessage($html);
        $email->setAltMessage(trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $html)))));
        if ($email->send(false)) {
            return ['sent' => true, 'error' => null];
        }
        $error = mb_substr(trim(strip_tags($email->printDebugger(['headers']))), 0, 500);
        log_message('error', 'Email to {to} failed: {error}', ['to' => $to, 'error' => $error]);

        return ['sent' => false, 'error' => 'The mail server rejected the message.'];
    }
}
