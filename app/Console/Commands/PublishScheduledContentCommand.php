<?php

namespace App\Console\Commands;

use App\Services\Content\ContentVersionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Runs every minute (routes/console.php). Safe to repeat: published versions are no longer due.
 */
#[Signature('content:publish-scheduled')]
#[Description('Publish the content whose publish date has come')]
class PublishScheduledContentCommand extends Command
{
    public function handle(ContentVersionService $contentVersionService): int
    {
        ['published' => $published, 'failed' => $failed] = $contentVersionService->publishDue();
        $this->info("Published {$published}, failed {$failed}");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
