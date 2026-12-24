<?php

namespace App\Console\Commands;

use App\Services\Platform\HealthCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Run this on the server before the first agency signs up, and after each release. */
#[Signature('platform:check')]
#[Description('Check that this installation is ready for real agencies')]
class CheckPlatform extends Command
{
    public function handle(HealthCheck $health): int
    {
        $list = $health->list();

        foreach ($list as [$mark, $text]) {
            $this->line(match ($mark) {
                HealthCheck::OK => "  <fg=green>ok</>    {$text}",
                HealthCheck::FIX => "  <fg=red>fix</>   {$text}",
                HealthCheck::LOOK => "  <fg=yellow>look</>  {$text}",
            });
        }

        $toFix = count(array_filter($list, fn ($row) => $row[0] === HealthCheck::FIX));
        $this->newLine();
        $toFix > 0 ? $this->error("Not ready: {$toFix} to fix.") : $this->info('Ready for real agencies.');

        return $toFix > 0 ? self::FAILURE : self::SUCCESS;
    }
}
