<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The one email the system sends: a branded notice with a heading, a sentence or two, optional facts and a button
 * into the application. Facts are quantities and names only, never monetary values: the address it goes to is a
 * free-text setting.
 */
class SystemNotice extends Mailable
{
    /** Accent colour and label per notification tone, matching the application's design tokens. */
    private const TONES = [
        'primary' => ['#1e40af', '#eef4ff', 'Notification'],
        'success' => ['#166534', '#ecfdf3', 'Completed'],
        'warning' => ['#9a4a08', '#fff6e9', 'Action needed'],
        'danger' => ['#b42318', '#fef1f0', 'Attention'],
    ];

    /** @param array<string, string> $facts label => value rows shown under the message */
    public function __construct(
        public string $heading,
        public string $body = '',
        public ?string $path = null,
        public string $tone = 'primary',
        public array $facts = [],
        public string $action = 'Open in Vasavi SMS',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Vasavi SMS] '.$this->heading);
    }

    public function content(): Content
    {
        [$accent, $tint, $label] = self::TONES[$this->tone] ?? self::TONES['primary'];

        return new Content(view: 'emails.notice', text: 'emails.notice-text', with: [
            'company' => Setting::get('company_name') ?: 'Vasavi Pipes',
            'accent' => $accent,
            'tint' => $tint,
            'label' => $label,
            'link' => url($this->path ?: route('sms.home', absolute: false)),
        ]);
    }
}
