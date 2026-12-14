<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Console;

use Illuminate\Console\Command;
use RoxDigital\CacheInvalidation\Support\Inspector;

/**
 * Answers "what would clear if I saved this?" before anything is saved — the
 * question the previous config-driven design could not be asked.
 */
final class AffectedCommand extends Command
{
    protected $signature = 'cache-invalidation:affected
        {item : An entry id, term id, asset id, global set handle, form handle, or a raw tag}';

    protected $description = 'Show which cached URLs would clear if the given item were saved';

    public function handle(Inspector $inspector): int
    {
        $item = (string) $this->argument('item');

        $result = $inspector->item($item);

        if ($result === null) {
            $this->components->error("Could not resolve [{$item}] to an entry, term, asset, global set, form or tag.");

            return self::FAILURE;
        }

        ['label' => $label, 'tags' => $tags, 'urls' => $urls, 'untracked' => $untracked] = $result;

        $this->line('');
        $this->components->twoColumnDetail('Item', $label);
        $this->components->twoColumnDetail('Tags', implode(' ', $tags));
        $this->line('');

        if ($urls === []) {
            $this->components->warn('No cached page records a dependency on this.');
        } else {
            $this->line('  <fg=cyan>Matched by the graph</> <fg=gray>('.count($urls).')</>');

            foreach ($urls as $url) {
                $this->line('    '.$url);
            }
        }

        $this->line('');

        if ($untracked !== []) {
            $this->components->warn(sprintf(
                'Plus %d untracked cached URL(s), which any save clears until they are re-rendered.',
                count($untracked),
            ));
            $this->line('');
        }

        return self::SUCCESS;
    }
}
