<?php

namespace BlazingSun\Gdpr\Console;

use BlazingSun\Gdpr\Retention\RetentionTask;
use Illuminate\Console\Command;

class RetentionCommand extends Command
{
    protected $signature = 'gdpr:retention';

    protected $description = 'Apply GDPR retention: delete old consents and requests, handle inactive accounts, e-mail the admin digest.';

    public function handle(RetentionTask $task): int
    {
        foreach ($task->run() as $key => $count) {
            $this->line(str_pad($key, 22).' '.$count);
        }

        return self::SUCCESS;
    }
}
