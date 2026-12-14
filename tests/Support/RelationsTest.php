<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Support;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Support\Relations;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Form;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;

final class RelationsTest extends TestCase
{
    private Relations $relations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->relations = app(Relations::class);
    }

    #[Test]
    public function an_entry_gets_its_title_its_collection_and_a_link_to_edit_it(): void
    {
        Collection::make('pages')->title('Pages')->save();
        $entry = tap(Entry::make()->collection('pages')->slug('audit')->data(['title' => 'Audit & Assurance']))->save();

        $row = $this->relations->describe(["entry:{$entry->id()}"])["entry:{$entry->id()}"];

        $this->assertSame('Audit & Assurance', $row['label']);
        $this->assertSame('Pages', $row['hint']);
        $this->assertStringContainsString($entry->id(), $row['url']);
    }

    #[Test]
    public function an_entry_without_a_title_falls_back_to_its_slug(): void
    {
        Collection::make('pages')->save();
        $entry = tap(Entry::make()->collection('pages')->slug('untitled'))->save();

        $this->assertSame('untitled', $this->relations->describe(["entry:{$entry->id()}"])["entry:{$entry->id()}"]['label']);
    }

    #[Test]
    public function collections_globals_forms_and_navigations_are_named_and_linked(): void
    {
        Collection::make('articles')->title('Articles')->save();
        $set = GlobalSet::make('footer')->title('Footer');
        $set->save();
        Form::make('contact')->title('Contact form')->save();
        Nav::make('main')->title('Main menu')->save();

        $described = $this->relations->describe(['collection:articles', 'global:footer', 'form:contact', 'nav:main']);

        $this->assertSame('Articles', $described['collection:articles']['label']);
        $this->assertSame('Footer', $described['global:footer']['label']);
        $this->assertSame('Contact form', $described['form:contact']['label']);
        $this->assertSame('Main menu', $described['nav:main']['label']);

        foreach ($described as $row) {
            $this->assertNotEmpty($row['url']);
        }
    }

    #[Test]
    public function a_site_suffix_names_the_site_and_still_finds_the_thing(): void
    {
        Collection::make('articles')->title('Articles')->save();

        $row = $this->relations->describe(['collection:articles@default'])['collection:articles@default'];

        $this->assertSame('Articles', $row['label']);
        $this->assertNotNull($row['hint']);
    }

    #[Test]
    public function something_that_no_longer_exists_stays_a_raw_tag(): void
    {
        $this->assertSame([], $this->relations->describe([
            'entry:00000000-0000-0000-0000-000000000000',
            'collection:gone',
            'global:gone',
            'api:reviews',
            '*',
        ]));
    }
}
