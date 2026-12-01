<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Recording;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;

/**
 * The analyzer both drivers' builders share. Wrong in the permissive direction
 * means a page that never learns about a new entry, so each case that must stay
 * broad is pinned here.
 */
final class WhereClausesTest extends TestCase
{
    #[Test]
    public function an_anded_equality_on_an_identifying_column_bounds_the_results(): void
    {
        $this->assertTrue(WhereClauses::of([
            ['type' => 'Basic', 'column' => 'id', 'operator' => '=', 'value' => 'a', 'boolean' => 'and'],
            ['type' => 'Basic', 'column' => 'published', 'operator' => '=', 'value' => true, 'boolean' => 'and'],
        ])->boundedBy(['id']));

        $this->assertTrue(WhereClauses::of([
            ['type' => 'In', 'column' => 'id', 'values' => ['a', 'b'], 'boolean' => 'and'],
        ])->boundedBy(['id']));
    }

    #[Test]
    public function a_top_level_or_never_bounds(): void
    {
        $this->assertFalse(WhereClauses::of([
            ['type' => 'Basic', 'column' => 'id', 'operator' => '=', 'value' => 'a', 'boolean' => 'and'],
            ['type' => 'Basic', 'column' => 'title', 'operator' => '=', 'value' => 'x', 'boolean' => 'or'],
        ])->boundedBy(['id']));
    }

    #[Test]
    public function exclusions_and_inequalities_do_not_bound(): void
    {
        $this->assertFalse(WhereClauses::of([['type' => 'NotIn', 'column' => 'id', 'values' => ['a'], 'boolean' => 'and']])->boundedBy(['id']));
        $this->assertFalse(WhereClauses::of([['type' => 'Basic', 'column' => 'id', 'operator' => '!=', 'value' => 'a', 'boolean' => 'and']])->boundedBy(['id']));
        $this->assertFalse(WhereClauses::of([])->boundedBy(['id']));
    }

    #[Test]
    public function a_clause_inside_a_nested_group_is_not_trusted(): void
    {
        $this->assertNull(WhereClauses::of([
            ['type' => 'Nested', 'query' => null, 'boolean' => 'and'],
        ])->valuesOf('site'));
    }

    #[Test]
    public function table_qualified_and_aliased_columns_are_recognised(): void
    {
        $wheres = WhereClauses::of([
            ['type' => 'Basic', 'column' => 'entries.site', 'operator' => '=', 'value' => 'en', 'boolean' => 'and'],
            ['type' => 'In', 'column' => 'origin_id', 'values' => ['x', 'y'], 'boolean' => 'and'],
        ], ['origin_id' => 'origin']);

        $this->assertSame(['en'], $wheres->valuesOf('site'));
        $this->assertSame(['x', 'y'], $wheres->valuesOf('origin'));
        $this->assertNull($wheres->valuesOf('collection'));
    }

    #[Test]
    public function a_value_that_is_not_a_plain_scalar_is_not_trusted(): void
    {
        $this->assertNull(WhereClauses::of([
            ['type' => 'Basic', 'column' => 'site', 'operator' => '=', 'value' => new \stdClass, 'boolean' => 'and'],
        ])->valuesOf('site'));
    }
}
