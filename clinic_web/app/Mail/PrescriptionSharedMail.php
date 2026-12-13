<?php

namespace App\Mail;

use App\Models\Clinic;
use App\Models\Prescription;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sends a finalized prescription as a PDF attachment. The body carries no
 * clinical content; everything is in the attachment signed by the doctor.
 */
class PrescriptionSharedMail extends Mailable
{
    public function __construct(
        public Prescription $prescription,
        public Clinic $clinic,
        public string $pdfContent,
        public string $pdfFileName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Your prescription {$this->prescription->prescription_no} from {$this->clinic->name}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.prescription-shared');
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->pdfContent, $this->pdfFileName)
                ->withMime('application/pdf'),
        ];
    }
}
