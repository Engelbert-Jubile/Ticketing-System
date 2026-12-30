<?php

namespace App\Notifications;

use App\Support\WorkflowStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class WorkItemNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param array{
     *   type_label:string,
     *   title:string,
     *   url?:string,
     *   icon?:string,
     *   db_title:string,
     *   db_message:string,
     *   subject_type:string,
     *   subject_id:int|string,
     *   subject_reference?:string|null,
     *   status?:string,
     *   previous_status?:string,
     *   mail_subject?:string,
     *   mail_intro?:string,
     *   mail_remark?:string|null,
     *   mail_fields?:array<string,mixed>,
     *   mail_route?:string,
     *   mail_route_parameters?:array<string,int|string>,
     *   actor?:string|null,
     *   details?:array<string,string|null>,
     *   related?:array<string,string|null>
     * } $payload
     */
    public function __construct(
        private string $event,
        private array $payload,
        private bool $sendMail = true
    ) {}

    public function via($notifiable): array
    {
        $channels = ['database'];

        if ($this->sendMail && ! empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail($notifiable): MailMessage
    {
        $sender = $this->payload['actor'] ?? config('app.name');
        $senderUnit = $this->payload['actor_unit'] ?? null;
        $type = isset($this->payload['subject_type'])
            ? __('work_item_mail.types.'.$this->payload['subject_type'])
            : ($this->payload['type_label'] ?? '');
        $replacements = ['type' => $type, 'item' => Str::lower($type), 'title' => $this->payload['title'] ?? ''];
        $event = 'work_item_mail.events.'.$this->event;

        $mail = (new MailMessage)
            ->subject($this->payload['mail_subject'] ?? __($event.'.subject', $replacements))
            ->greeting(__('work_item_mail.greeting', ['name' => $notifiable->display_name ?? $notifiable->name ?? __('work_item_mail.colleague')]))
            ->line($this->payload['mail_intro'] ?? __($event.'.intro', $replacements))
            ->salutation(' ');
        if ($mailer = app(\App\Services\SettingsMail::class)->configure()) {
            $mail->mailer($mailer);
        }

        $details = $this->payload['details'] ?? [];
        foreach ($this->payload['mail_fields'] ?? [] as $field => $value) {
            if ($value !== null && $value !== '') {
                $details[__('work_item_mail.fields.'.$field, $replacements)] = $this->formatMailField($field, $value);
            }
        }

        foreach (['summary' => $details, 'related' => $this->payload['related'] ?? []] as $section => $fields) {
            if ($fields !== []) {
                $mail->line(__('work_item_mail.'.$section));
                foreach ($fields as $label => $value) {
                    if ($value !== null && $value !== '') {
                        $mail->line('- '.$label.': '.$value);
                    }
                }
            }
        }

        $url = isset($this->payload['mail_route'])
            ? route($this->payload['mail_route'], ['locale' => app()->getLocale()] + ($this->payload['mail_route_parameters'] ?? []))
            : ($this->payload['url'] ?? null);
        if ($url) {
            $mail->action(__('work_item_mail.action', $replacements), $url);
        }

        $remark = $this->payload['mail_remark'] ?? null;
        if ($remark === null && trans()->has($event.'.remark')) {
            $remark = __($event.'.remark', $replacements);
        }
        if ($remark) {
            $mail->line($remark);
        }

        $mail->line(__('work_item_mail.regards'));
        $mail->line($senderUnit ? $sender.' - '.$senderUnit : $sender);
        $mail->line(config('app.name'));
        $mail->line('________________________________');
        $mail->line(__('work_item_mail.disclaimer'));

        return $mail;
    }

    private function formatMailField(string $field, mixed $value): string
    {
        return match ($field) {
            'status' => WorkflowStatus::label($value),
            'priority' => __(ucfirst(strtolower($value))),
            'start', 'end', 'deadline', 'changed_at' => Carbon::parse($value, config('app.timezone'))
                ->timezone(config('app.timezone'))->locale(app()->getLocale())
                ->translatedFormat(in_array($field, ['start', 'end'], true) ? 'd M Y' : 'd M Y H:i'),
            default => (string) $value,
        };
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => $this->payload['db_title'],
            'message' => $this->payload['db_message'],
            'url' => $this->payload['url'] ?? null,
            'icon' => $this->payload['icon'] ?? 'notifications',
            'by' => $this->payload['actor'] ?? null,
            'subject_type' => $this->payload['subject_type'],
            'subject_id' => $this->payload['subject_id'],
            'subject_reference' => $this->payload['subject_reference'] ?? null,
            'status' => $this->payload['status'] ?? null,
            'previous_status' => $this->payload['previous_status'] ?? null,
            'event' => $this->event,
        ];
    }
}
