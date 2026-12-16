<?php

namespace App\Handlers;

/**
 * The contact form: checked, kept in the admin panel (messages) and sent to SITE_ADMIN_EMAIL
 * with Reply-To set to the sender, so «Reply» in the mail program answers them.
 *
 * Spam protection without a captcha:
 *   - a hidden field that people never see and bots fill in (honeypot: `website`);
 *   - a form sent less than 3 seconds after it was shown is a bot;
 *   - at most 5 messages an hour from one IP address;
 *   - a message with more than 3 links is refused.
 * A bot gets the same «thank you» page as a person, so it learns nothing.
 */
class Contact extends Handler {
    public const MIN_SECONDS = 3;

    /** The moment the form was first shown, kept in the session (showing it again with errors does not restart the clock). */
    public function formShown(): void
    {
        if (!$this->context->session->get('contact_shown')) {
            $this->context->session->set('contact_shown', time());
        }
    }
    /** ['errors' => [...]] for the form, ['spam' => true] (pretend it worked), or ['ok' => true]. */
    public function submit(string $name, string $email, string $subject, string $body, string $honeypot, string $ip): array
    {
        $shown = (int) $this->context->session->get('contact_shown');
        if ($honeypot !== '' || !$shown || time() - $shown < self::MIN_SECONDS) {
            $this->context->getLogger('contact')->info('contact form: dropped as spam', ['ip' => $ip]);
            return ['spam' => true];
        }
        $name = trim($name);
        $email = trim($email);
        $subject = trim($subject);
        $body = trim($body);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Please tell us your name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errors['email'] = 'Please check the email address: we answer there.';
        }
        if (mb_strlen($subject) > 200) {
            $errors['subject'] = 'The subject is too long.';
        }
        if (mb_strlen($body) < 10 || mb_strlen($body) > 5000) {
            $errors['body'] = 'Please write between 10 and 5000 characters.';
        } elseif (preg_match_all('~https?://~i', $body) > 3) {
            $errors['body'] = 'Please send at most 3 links.';
        }
        $messages = \App\Database\Messages::getInstance($this->context);
        if (!$errors && $messages->recentFrom($ip) >= 5) {
            $errors['body'] = 'You have sent several messages just now. Please try again in an hour.';
        }
        if ($errors) {
            return ['errors' => $errors];
        }
        $id = $messages->create($name, $email, $subject, $body, $ip);
        $m = Mailer::getInstance($this->context);
        $m->toOwner('Message from ' . $name . ($subject !== '' ? ': ' . $subject : ''), $m->layout($subject !== '' ? $subject : 'A message from the contact form',
            [$name . ' <' . $email . '> wrote:', $body, 'Reply to this email to answer them.'], 'Open in the admin panel', $m->url('/admin/messages/view/' . $id . '/')), $email);
        $this->context->session->delete('contact_shown');
        return ['ok' => true];
    }
}
