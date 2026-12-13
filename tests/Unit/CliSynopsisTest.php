<?php

declare(strict_types=1);

namespace IndianOpinion\EchoRobotsGuard\Tests\Unit;

use IndianOpinion\EchoRobotsGuard\Cli\Command;
use PHPUnit\Framework\TestCase;

/**
 * WP-CLI builds the synopsis of `wp echo-robots-guard check` from the
 * OPTIONS section of the method's docblock. Pin that section and the
 * README line to the same, well-formed synopsis (issue 12).
 */
final class CliSynopsisTest extends TestCase
{
    private const SYNOPSIS = '<url>... [--token=<token>] [--fresh] [--format=<format>]';

    /**
     * The argument lines of the OPTIONS section, in order, as WP-CLI reads
     * them: lines that start with "<" or "[" after the comment star and
     * one space.
     *
     * @return list<string>
     */
    private function optionLines(): array
    {
        $doc = (string) (new \ReflectionMethod(Command::class, 'check'))->getDocComment();
        $section = substr($doc, (int) strpos($doc, '## OPTIONS'));
        $next = strpos($section, '## ', 3);
        if ($next !== false) {
            $section = substr($section, 0, $next);
        }
        preg_match_all('/^\s*\* ([<\[].*)$/m', $section, $m);

        return array_map('rtrim', $m[1]);
    }

    public function testDocblockOptionsFormTheExpectedSynopsis(): void
    {
        self::assertSame(self::SYNOPSIS, implode(' ', $this->optionLines()));
    }

    public function testEveryOptionLineIsBalanced(): void
    {
        foreach ($this->optionLines() as $line) {
            self::assertSame(substr_count($line, '['), substr_count($line, ']'), $line);
            self::assertSame(substr_count($line, '<'), substr_count($line, '>'), $line);
        }
    }

    public function testReadmeShowsTheSameOptions(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');
        self::assertStringContainsString(
            'wp echo-robots-guard check <url>... [--token=<token>] [--fresh] [--format=table|json|csv]',
            $readme
        );
    }
}
