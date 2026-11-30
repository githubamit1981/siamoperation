<?php

namespace App\Console\Commands;

use App\Support\ActionQueue;
use App\Services\Mail\JobMailer;
use App\Services\Mail\MailValues;
use App\Services\Mail\TemplatedMail;
use Illuminate\Console\Command;

/**
 * Each morning, emails every staff member the things waiting on them (the same list as their bell and dashboard), only
 * what their role may see. Someone with nothing waiting is not emailed, so the message always means something.
 */
class SendDigest extends Command
{
    protected $signature = 'siam:send-digest {--dry-run : List who would be emailed without sending}';

    protected $description = 'Email each staff member their list of items needing attention';

    public function handle(JobMailer $mailer, MailValues $values, TemplatedMail $mail): int
    {
        if (! $mailer->automatic('digest.attention', false)) {
            $this->info('The attention digest is switched off (automatic emails, or this email, are off).');

            return self::SUCCESS;
        }

        $sent = 0;

        foreach ($mailer->staffWith('dashboard.view') as $user) {
            ActionQueue::forget($user);
            $items = ActionQueue::for($user);

            if ($items === []) {
                continue;
            }

            if ($this->option('dry-run')) {
                $this->line("{$user->name} <{$user->email}>: " . array_sum(array_column($items, 'count')) . ' item(s)');
            } else {
                $mail->send('digest.attention', $user->email, $user->name, $values->forDigest($user, $items), $user);
            }

            $sent++;
        }

        $this->info(($this->option('dry-run') ? 'Would send ' : 'Queued ') . "{$sent} digest(s).");

        return self::SUCCESS;
    }
}
