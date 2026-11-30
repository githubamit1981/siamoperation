<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Services\Mail\MailCatalog;
use Illuminate\Database\Seeder;

/**
 * Writes the catalog of emails (see MailCatalog) into Master data > Email templates. A template that already exists keeps
 * the wording, on/off and automatic settings someone gave it; only its description (audience, trigger, placeholders) is
 * brought up to date. So this is safe to run again after an update adds a new email.
 */
class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (MailCatalog::all() as $key => $definition) {
            $meta = [
                'name' => $definition['name'],
                'audience' => $definition['audience'],
                'context' => $definition['context'],
                'trigger' => $definition['trigger'],
                'placeholders' => '{' . implode('} {', $definition['placeholders']) . '}',
            ];

            $template = NotificationTemplate::where('key', $key)->first();

            if (! $template) {
                NotificationTemplate::create($meta + [
                    'key' => $key, 'subject' => $definition['subject'], 'body' => $definition['body'],
                    'is_active' => true, 'auto_send' => $definition['auto'] && $definition['auto_default'],
                ]);

                continue;
            }

            // A row from before this description existed is given the catalog's starting position for "automatic".
            $firstDescribed = $template->trigger === null;
            $template->forceFill($meta + ($firstDescribed ? ['auto_send' => $definition['auto'] && $definition['auto_default']] : []))->save();
        }
    }
}
