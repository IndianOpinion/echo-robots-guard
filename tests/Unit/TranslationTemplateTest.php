<?php

declare(strict_types=1);

namespace IndianOpinion\EchoRobotsGuard\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * languages/echo-robots-guard.pot is shipped and matches the source
 * (issue 13). Regenerate it with `php bin/make-pot.php`.
 */
final class TranslationTemplateTest extends TestCase
{
    private const POT = __DIR__ . '/../../languages/echo-robots-guard.pot';

    public function testTemplateIsCurrent(): void
    {
        $output = [];
        $status = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/make-pot.php') . ' --check 2>&1', $output, $status);
        self::assertSame(0, $status, implode("\n", $output));
    }

    public function testTemplateHoldsTheUiStrings(): void
    {
        $pot = (string) file_get_contents(self::POT);
        self::assertStringContainsString('"X-Domain: echo-robots-guard\n"', $pot);
        self::assertStringContainsString('msgid "Confirm or change the token."', $pot);
        self::assertStringContainsString("#. translators: %s: product token\n", $pot);
        self::assertSame(1, substr_count($pot, "\nmsgid \"Echo Robots Guard\"\n"), 'one entry per string');
    }

    public function testDomainPathMatchesTheShippedFolder(): void
    {
        $main = (string) file_get_contents(dirname(__DIR__, 2) . '/echo-robots-guard.php');
        self::assertMatchesRegularExpression('/Domain Path:\s+\/languages\b/', $main);
        self::assertFileExists(self::POT);
    }
}
