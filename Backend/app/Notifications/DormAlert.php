<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * An in-app notification (the bell). It stores a type and its parameters; the
 * frontend turns them into a sentence in the reader's language
 * (snotif.<type> in the dictionaries), so one notification reads well in both.
 *
 * E-mail copies are sent separately by App\Services\Mailer, after the response,
 * so a missing or slow mail server never blocks the in-app notification.
 */
class DormAlert extends Notification
{
    public function __construct(public string $alertType, public array $params = []) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->alertType;
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => $this->alertType, 'params' => $this->params];
    }
}
