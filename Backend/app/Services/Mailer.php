<?php

namespace App\Services;

use App\Mail\DormMail;
use App\Models\EmailLog;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail delivery. Every message is sent after the HTTP response is complete, so
 * a mail server that is slow, unreachable or not configured (offline use) never
 * delays or breaks the action that caused it. Each attempt is recorded in
 * email_logs: sent, logged (MAIL_MAILER=log writes it to storage/logs) or failed.
 *
 * Each e-mail is a designed HTML letter with the dorm's logo (Arabic, then
 * English) plus a plain-text copy. Texts come from lang/{en,ar}/mail.php; params
 * may hold { en, ar } pairs and a `status` key, which are put in the right language.
 */
class Mailer
{
    /** E-mail copies of notifications can be switched off with DORM_MAIL_NOTIFICATIONS=false. */
    public static function notification(?string $to, string $type, array $params, ?int $userId = null): void
    {
        if (config('dorm.mail_notifications')) {
            self::send($to, $type, $params, $userId);
        }
    }

    /** Messages that carry sign-in details are always attempted. */
    public static function send(?string $to, string $type, array $params, ?int $userId = null): void
    {
        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        app()->terminating(fn () => self::deliver($to, $type, $params, $userId));
    }

    /** Sends one of the standard e-mails now (Arabic, then English) and records the attempt. */
    public static function deliver(string $to, string $type, array $params, ?int $userId = null): EmailLog
    {
        $site = config('dorm.public_url') ?: config('dorm.frontend_url');
        $params = array_merge(['url' => $site.'/login/', 'office' => config('dorm.housing_email')], $params);
        $ar = self::letter($type, $params, 'ar');
        $en = self::letter($type, $params, 'en');
        $subject = 'MU Dorm · '.$ar['subject'].' | '.$en['subject'];

        return self::attempt($to, $type, $subject, new DormMail($subject, [$ar, $en]), $userId);
    }

    /**
     * A message the dorm office wrote to one student, sent now. It keeps the
     * language it was written in: the greeting and the signature follow it, and
     * web addresses in it become named links.
     */
    public static function message(string $to, string $subject, string $text, array $name, ?int $userId = null): EmailLog
    {
        $lang = preg_match('/\p{Arabic}/u', $subject.' '.$text) ? 'ar' : 'en';
        $letter = self::blank($lang, (string) ($name[$lang] ?? $name['en'] ?? ''));
        $letter['subject'] = $letter['title'] = trim($subject);
        $letter['intro'] = self::paragraphs($text);
        $letter['links'] = true;
        $fullSubject = 'MU Dorm · '.trim($subject);

        return self::attempt($to, 'message', $fullSubject, new DormMail($fullSubject, [$letter]), $userId);
    }

    /**
     * One language of an e-mail, laid out as a letter (see lang/en/mail.php):
     * [lang, dir, subject, title, greeting, intro[], note, boxes[], action, outro[], links].
     */
    public static function letter(string $type, array $params, string $lang): array
    {
        $flat = self::flatten($params, $lang);
        $line = fn (string $key): string => Lang::has("mail.$type.$key", $lang, false) ? trim((string) __("mail.$type.$key", $flat, $lang)) : '';

        $boxes = [];
        foreach (Lang::has("mail.$type.boxes", $lang, false) ? (array) __("mail.$type.boxes", [], $lang) : [] as $box) {
            $rows = [];
            foreach ($box['rows'] as $key => $label) {
                if (($flat[$key] ?? '') !== '') {
                    $rows[] = [$label, $flat[$key]];
                }
            }
            if ($rows) {
                $boxes[] = ['title' => $box['title'], 'rows' => $rows, 'code' => ! empty($box['code'])];
            }
        }

        $letter = self::blank($lang, $flat['name'] ?? '');
        $action = $line('action');

        return array_merge($letter, [
            'subject' => $line('subject'),
            'title' => $line('title'),
            'intro' => self::paragraphs($line('intro')),
            'note' => trim($flat['note'] ?? ''),
            'boxes' => $boxes,
            'action' => $action !== '' && ($flat['url'] ?? '') !== '' ? ['label' => $action, 'url' => $flat['url']] : null,
            'outro' => self::paragraphs($line('outro')),
        ]);
    }

    /** The same letter as plain text, for mail programs that do not show the designed version. */
    public static function plain(array $letter): string
    {
        $lang = $letter['lang'];
        $out = [$letter['greeting'], ''];
        foreach ($letter['intro'] as $paragraph) {
            array_push($out, $paragraph, '');
        }
        if ($letter['note'] !== '') {
            array_push($out, __('mail.note_label', [], $lang).': '.$letter['note'], '');
        }
        foreach ($letter['boxes'] as $box) {
            $out[] = $box['title'];
            foreach ($box['rows'] as [$label, $value]) {
                $out[] = $label.': '.$value;
            }
            $out[] = '';
        }
        if ($letter['action']) {
            array_push($out, $letter['action']['label'].': '.$letter['action']['url'], '');
        }
        foreach ($letter['outro'] as $paragraph) {
            array_push($out, $paragraph, '');
        }
        array_push($out, __('mail.signoff', [], $lang), __('mail.team', [], $lang), (string) config('dorm.housing_email'));

        return implode("\n", $out);
    }

    /** An empty letter in one language, with its greeting. */
    private static function blank(string $lang, string $name): array
    {
        return [
            'lang' => $lang, 'dir' => $lang === 'ar' ? 'rtl' : 'ltr', 'subject' => '', 'title' => '',
            'greeting' => $name !== '' ? __('mail.greeting', ['name' => $name], $lang) : __('mail.greeting_plain', [], $lang),
            'intro' => [], 'note' => '', 'boxes' => [], 'action' => null, 'outro' => [], 'links' => false,
        ];
    }

    /** Paragraphs separated by a blank line. */
    private static function paragraphs(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', str_replace("\r\n", "\n", $text))), fn ($p) => $p !== ''));
    }

    /** Parameters in one language: {en, ar} pairs, statuses, dates and times written out. */
    private static function flatten(array $params, string $lang): array
    {
        $flat = [];
        foreach ($params as $key => $value) {
            if (is_array($value)) {
                $value = $value[$lang] ?? $value['en'] ?? '';
            } elseif ($key === 'status') {
                $value = __('mail.status.'.$value, [], $lang);
            } elseif (in_array($key, ['date', 'from'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
                $value = Formatting::day((string) $value, $lang);
            } elseif ($key === 'time' && preg_match('/^\s*\d{1,2}:\d{2}\s*$/', (string) $value)) {
                $value = Formatting::clock(trim((string) $value), $lang);
            }
            $flat[$key] = (string) $value;
        }

        return $flat;
    }

    private static function attempt(string $to, string $type, string $subject, DormMail $mail, ?int $userId): EmailLog
    {
        try {
            Mail::to($to)->send($mail);
            $status = config('mail.default') === 'log' ? 'logged' : 'sent';
            $error = null;
        } catch (Throwable $e) {
            report($e);
            $status = 'failed';
            $error = mb_substr($e->getMessage(), 0, 500);
        }

        return EmailLog::create([
            'user_id' => $userId, 'to' => $to, 'type' => $type, 'subject' => mb_substr($subject, 0, 200),
            'status' => $status, 'error' => $error, 'created_at' => now(),
        ]);
    }

    /**
     * Why an e-mail failed, as a code the console translates:
     * mailAuth (Gmail refused the address or App Password), mailOffline (the mail
     * server could not be reached), mailFailed (anything else).
     */
    public static function failureCode(?string $error): string
    {
        $error = (string) $error;
        if (preg_match('/\b(535|534|530)\b|authenticat|Username and Password not accepted/i', $error)) {
            return 'mailAuth';
        }
        if (preg_match('/Connection could not be established|getaddrinfo|timed out|Network is unreachable|No such host|Connection refused/i', $error)) {
            return 'mailOffline';
        }

        return 'mailFailed';
    }
}
