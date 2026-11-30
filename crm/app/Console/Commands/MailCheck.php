<?php

namespace App\Console\Commands;

use App\Services\Mail\MailHealth;
use Illuminate\Console\Command;

/** Reports whether email is really set up for jobs and everything around them: server, queue, scheduler, templates, recipients. */
class MailCheck extends Command
{
    protected $signature = 'siam:mail-check';

    protected $description = 'Check that the email process is configured end to end';

    public function handle(MailHealth $health): int
    {
        $checks = $health->checks();
        $mark = ['ok' => '<info>OK  </info>', 'warn' => '<comment>WARN</comment>', 'fail' => '<error>FAIL</error>'];

        foreach (collect($checks)->groupBy('area') as $area => $rows) {
            $this->line('');
            $this->line("<options=bold>{$area}</>");

            foreach ($rows as $row) {
                $this->line("  {$mark[$row['level']]} {$row['label']}" . ($row['detail'] ? "\n         {$row['detail']}" : ''));
            }
        }

        $worst = $health->worst($checks);
        $this->line('');
        $this->line(match ($worst) {
            'ok' => 'Email is set up end to end.',
            'warn' => 'Email works, with things worth fixing (above).',
            default => 'Email is NOT ready: fix the failures above.',
        });

        return $worst === 'fail' ? self::FAILURE : self::SUCCESS;
    }
}
