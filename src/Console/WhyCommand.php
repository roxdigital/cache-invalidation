<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Console;

use Illuminate\Console\Command;
use RoxDigital\CacheInvalidation\Support\Inspector;
use RoxDigital\CacheInvalidation\Tag;

final class WhyCommand extends Command
{
    protected $signature = 'cache-invalidation:why {url : Absolute URL of a cached page}';

    protected $description = 'Show the content a cached page depends on';

    public function handle(Inspector $inspector): int
    {
        ['url' => $url, 'cached' => $isCached, 'tags' => $tags] = $inspector->page((string) $this->argument('url'));

        $this->line('');
        $this->line("  <fg=gray>URL</>     {$url}");
        $this->line('  <fg=gray>Cached</>  '.($isCached ? '<info>yes</info>' : '<comment>no</comment>'));
        $this->line('');

        if ($tags === []) {
            $this->components->warn(
                $isCached
                    ? 'Cached but untracked. It will be cleared by the next save of anything, until it is rendered again.'
                    : 'Not in the graph. Render the page once so its dependencies are recorded.'
            );

            return self::SUCCESS;
        }

        if (in_array(Tag::OVERFLOW, $tags, true)) {
            $this->components->warn('This page exceeded the tag cap and is treated as depending on everything.');
            $this->line('');
        }

        foreach (Inspector::group($tags) as $group => $groupTags) {
            $this->line("  <fg=cyan>{$group}</> <fg=gray>(".count($groupTags).')</>');

            foreach ($groupTags as $tag) {
                $this->line('    '.$tag);
            }

            $this->line('');
        }

        return self::SUCCESS;
    }
}
