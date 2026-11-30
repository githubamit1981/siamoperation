<?php

namespace App\Models;

use App\Models\Concerns\RecordsActivity;
use App\Services\Mail\MailCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** The subject and body of one kind of outgoing email. `{placeholders}` are filled in when it is sent. */
class NotificationTemplate extends Model
{
    use RecordsActivity;

    public const AUDIENCES = ['customer' => 'Customer', 'consignee' => 'Consignee', 'vendor' => 'Supplier', 'internal' => 'Staff'];

    protected $fillable = ['key', 'name', 'audience', 'context', 'subject', 'body', 'placeholders', 'is_active', 'auto_send', 'trigger'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'auto_send' => 'boolean'];
    }

    protected static function booted(): void
    {
        // A placeholder the email does not have would go out to the customer as literal {text}; catch it when the wording is saved.
        static::saving(function (self $template) {
            $definition = MailCatalog::get($template->key);

            if (! $definition || ! ($template->isDirty('subject') || $template->isDirty('body'))) {
                return;
            }

            foreach (['subject', 'body'] as $field) {
                $unknown = array_diff(MailCatalog::tokensIn((string) $template->{$field}), $definition['placeholders']);

                if ($unknown) {
                    throw ValidationException::withMessages([$field => 'These placeholders do not exist for this email: {' . implode('}, {', $unknown) . '}. Available: {' . implode('} {', $definition['placeholders']) . '}.']);
                }
            }
        });
    }

    public function auditDescription(): ?string
    {
        return $this->key;
    }

    /** For the Master data list, which shows this instead of the stored word. */
    public function getAudienceLabelAttribute(): string
    {
        return $this->audienceLabel();
    }

    public function audienceLabel(): string
    {
        return self::AUDIENCES[$this->audience] ?? ucfirst((string) $this->audience);
    }

    /** Fills `{name}` tokens; a token with no value is left visible so a typo shows up rather than vanishing. */
    public function render(array $values): array
    {
        $fill = function (string $text) use ($values) {
            return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0], $text);
        };

        // An optional placeholder left empty (such as the note) would otherwise leave a blank gap in the message.
        return ['subject' => $fill($this->subject), 'body' => trim(preg_replace("/\n{3,}/", "\n\n", $fill($this->body)))];
    }
}
