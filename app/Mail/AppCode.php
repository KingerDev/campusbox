<?php

namespace App\Mail;

use App\Services\Student\LoginCodes;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Študentovi: kód na obnovu hesla (reset), alebo odkaz a kód na overenie univerzitného e‑mailu (student). */
class AppCode extends Mailable
{
    use Queueable;

    public function __construct(public string $purpose, public string $code, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->purpose === 'student'
            ? 'Over svoj študentský e‑mail · kód '.$this->code
            : 'Obnova hesla do CampusBox · kód '.$this->code);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.app-code', with: [
            'student' => $this->purpose === 'student',
            'code' => $this->code,
            'url' => $this->purpose === 'student' ? route('app.link', ['purpose' => 'student', 'token' => $this->token]) : null,
            'minutes' => LoginCodes::MINUTES,
        ]);
    }
}
