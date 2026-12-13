<?php

namespace App\Models;

use App\Enums\NotificationEvent;
use App\Traits\BelongsToClinic;
use Database\Factories\WhatsAppTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsAppTemplate extends Model
{
    /** @use HasFactory<WhatsAppTemplateFactory> */
    use BelongsToClinic, HasFactory;

    public const PLACEHOLDER_PATTERN = '/\{\{\s*([a-z_]+)\s*\}\}/';

    /**
     * Meta review state, recorded by the clinic after submitting the template
     * in WhatsApp Manager. Only "approved" templates are ever sent.
     *
     * @var array<string, string>
     */
    public const STATUSES = [
        'draft' => 'Not submitted',
        'pending' => 'Pending approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'clinic_id',
        'event',
        'template_name',
        'language',
        'body',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => NotificationEvent::class,
        ];
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Placeholder names in order of appearance, one entry per occurrence.
     * This is exactly the order of the body parameters sent to the API.
     *
     * @return array<int, string>
     */
    public function variableKeys(): array
    {
        preg_match_all(self::PLACEHOLDER_PATTERN, $this->body, $matches);

        return $matches[1];
    }

    /**
     * The text to submit in WhatsApp Manager: placeholders become {{1}}, {{2}}...
     */
    public function metaBody(): string
    {
        $position = 0;

        return (string) preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            function () use (&$position): string {
                $position++;

                return '{{'.$position.'}}';
            },
            $this->body,
        );
    }

    /**
     * @param  array<string, string>  $values
     */
    public function render(array $values): string
    {
        return (string) preg_replace_callback(
            self::PLACEHOLDER_PATTERN,
            fn (array $match): string => $values[$match[1]] ?? '',
            $this->body,
        );
    }
}
