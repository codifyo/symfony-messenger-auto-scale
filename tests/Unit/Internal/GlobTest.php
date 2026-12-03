<?php

declare(strict_types=1);

namespace Codifyo\SymfonyMessengerAutoScale\Tests\Unit\Internal;

use Codifyo\SymfonyMessengerAutoScale\Internal\Glob;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GlobTest extends TestCase
{
    #[DataProvider('provide_strings_for_matching')]
    public function test_can_match_strings(string $pattern, string $toMatch, bool $expectedMatch): void
    {
        $glob = new Glob($pattern);
        $this->assertEquals($expectedMatch, $glob->matches($toMatch));
    }

    public static function provide_strings_for_matching(): \Iterator
    {
        yield 'abc => abc' => ['abc', 'abc', true];
        yield 'abc !=> def' => ['abc', 'def', false];
        yield 'abc !=> a' => ['abc', 'a', false];
        yield 'abc !=> ab' => ['abc', 'ab', false];
        yield 'abc !=> abcd' => ['abc', 'abcd', false];
        yield 'abc* => abcd' => ['abc*', 'abcd', true];
        yield '*abc* => xabc' => ['*abc*', 'xabc', true];
        yield '*abc* => xabcx' => ['*abc*', 'xabcx', true];
    }
}
