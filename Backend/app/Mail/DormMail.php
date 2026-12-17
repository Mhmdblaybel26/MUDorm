<?php

namespace App\Mail;

use App\Services\Mailer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\HtmlString;

/**
 * Every e-mail of the system: a designed HTML letter with the dorm's logo
 * (resources/views/mail/dorm.blade.php) that reads well on a phone and on a
 * computer, plus a plain-text copy (mail/dorm-text.blade.php).
 *
 * $letters holds one letter per language, built by Mailer::letter(): Arabic then
 * English for the system's e-mails, a single one for a message the office wrote.
 * $bodyEn and $bodyAr are the plain-text letters ('' for a missing language).
 */
class DormMail extends Mailable
{
    use Queueable;

    public string $bodyEn = '';

    public string $bodyAr = '';

    public function __construct(public string $subjectLine, public array $letters)
    {
        foreach ($letters as $letter) {
            if ($letter['lang'] === 'ar') {
                $this->bodyAr = Mailer::plain($letter);
            } else {
                $this->bodyEn = Mailer::plain($letter);
            }
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $first = $this->letters[0] ?? null;

        return new Content(view: 'mail.dorm', text: 'mail.dorm-text', with: [
            'office' => (string) config('dorm.housing_email'),
            // The line mail apps show next to the subject in the inbox (without web addresses).
            'preheader' => $first ? trim(preg_replace(['~https?://\S+~u', '/\s+/u'], ['', ' '], $first['intro'][0] ?? $first['title'])) : '',
        ]);
    }

    /**
     * A paragraph for the HTML letter: escaped, line breaks kept, and (for a message
     * the office wrote) web addresses shown as a named link instead of the address.
     */
    public static function paragraph(string $text, bool $links, string $label): HtmlString
    {
        $html = e($text);
        // Reference numbers (APP-2026-0003) stay whole and left-to-right inside Arabic text.
        $html = preg_replace('~\b[A-Z]{2,5}-\d{4}-\d{3,}\b~', '<span dir="ltr" style="white-space:nowrap;unicode-bidi:embed;">$0</span>', $html);
        if ($links) {
            $html = preg_replace_callback('~https?://[^\s<]+[^\s<.,;:!?)\]]~u', fn ($m) => '<a href="'.$m[0].'" style="color:#0f766e;font-weight:bold;text-decoration:underline;">'.e($label).'</a>', $html);
        }

        return new HtmlString(nl2br($html, false));
    }
}
