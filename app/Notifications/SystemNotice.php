<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemNotice extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly ?string $url = null,
        public readonly string $category = 'info',
    ) {}

    public function via(object $notifiable): array
    {
        return setting('notification.email') && $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    public function toDatabase(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'category' => $this->category];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('['.institution()->app_name.'] '.$this->title)->greeting('Halo, '.$notifiable->name)->line($this->body);

        return ($this->url ? $mail->action('Buka aplikasi', $this->url) : $mail)->salutation(institution()->name ?: institution()->app_name);
    }
}
