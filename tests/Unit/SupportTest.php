<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Support\Arr;
use HashtagCms\Invoice\Support\Tokens;
use PHPUnit\Framework\TestCase;

class SupportTest extends TestCase
{
    public function test_tokens_replace_known_placeholders_only(): void
    {
        $this->assertSame('INV-1-{unknown}', Tokens::replace('{serial}-{n}-{unknown}', ['serial' => 'INV', 'n' => 1]));
        $this->assertSame('', Tokens::replace('', ['a' => 'b']));
    }

    public function test_filename_is_made_safe(): void
    {
        $this->assertSame('INV-2026-001.pdf', Tokens::filename('INV/2026\\001.pdf'));
        $this->assertSame('a-b-.pdf', Tokens::filename('a:b*?.pdf'));
        $this->assertSame('invoice', Tokens::filename(''));
        $this->assertSame('invoice', Tokens::filename('...'));
        $this->assertSame('Rechnung Müller.pdf', Tokens::filename('Rechnung Müller.pdf'));
        $this->assertStringNotContainsString('/', Tokens::filename('../../etc/passwd'));
    }

    public function test_path_cannot_escape(): void
    {
        $this->assertSame('invoices/2026/INV-1.pdf', Tokens::path('invoices/2026/INV-1.pdf'));
        $this->assertSame('etc/passwd', Tokens::path('../../etc/passwd'));
        $this->assertSame('a/b', Tokens::path('/a//./b/'));
        $this->assertSame('a/b', Tokens::path('a\\b'));
        $this->assertSame('', Tokens::path('../..'));
    }

    public function test_merge_replaces_lists_and_merges_maps(): void
    {
        $base = ['seller' => ['name' => 'A', 'address' => ['1', '2', '3']], 'x' => 1, 'templates' => ['a' => 'v1', 'b' => 'v2']];
        $override = ['seller' => ['address' => ['9']], 'templates' => ['c' => 'v3'], 'y' => 2];

        $this->assertSame([
            'seller' => ['name' => 'A', 'address' => ['9']],
            'x' => 1,
            'templates' => ['a' => 'v1', 'b' => 'v2', 'c' => 'v3'],
            'y' => 2,
        ], Arr::merge($base, $override));
    }

    public function test_merge_lets_null_and_scalars_win(): void
    {
        $this->assertSame(['a' => null], Arr::merge(['a' => 'x'], ['a' => null]));
        $this->assertSame(['a' => 5], Arr::merge(['a' => ['b' => 1]], ['a' => 5]));
        $this->assertSame(['a' => ['b' => 1]], Arr::merge(['a' => 5], ['a' => ['b' => 1]]));
        $this->assertSame(['a' => []], Arr::merge(['a' => ['x' => 1]], ['a' => []]));
    }

    public function test_undot(): void
    {
        $this->assertSame(['a' => ['b' => ['c' => 1], 'd' => 2], 'e' => 3], Arr::undot(['a.b.c' => 1, 'a.d' => 2, 'e' => 3]));
    }
}
