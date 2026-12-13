<?php

declare(strict_types=1);

namespace IndianOpinion\EchoRobotsGuard\Tests\Integration;

use IndianOpinion\EchoRobotsGuard\Admin\AdminPage;
use IndianOpinion\EchoRobotsGuard\Tests\TestCase;
use IndianOpinion\EchoRobotsGuard\Uninstaller;

/**
 * The setup notice can be dismissed per user and per site, and comes back
 * when the token in use changes (issue 14).
 */
final class NoticeDismissTest extends TestCase
{
    private function noticeHtml(): string
    {
        ob_start();
        $this->plugin->admin->globalNotice();

        return (string) ob_get_clean();
    }

    private function dismiss(): string
    {
        $_REQUEST['_wpnonce'] = 'nonce-' . AdminPage::DISMISS_ACTION;

        return $this->plugin->admin->handleDismiss();
    }

    public function testNoticeHasANoncedDismissLink(): void
    {
        $html = $this->noticeHtml();
        self::assertStringContainsString('Confirm or change the token', $html);
        self::assertStringContainsString('action=' . AdminPage::DISMISS_ACTION, $html);
        self::assertStringContainsString('_wpnonce=nonce-' . AdminPage::DISMISS_ACTION, $html);
    }

    public function testDismissHidesItForThatUserOnly(): void
    {
        \WpStub::$referer = 'https://site.example/wp-admin/index.php';
        self::assertSame('https://site.example/wp-admin/index.php', $this->dismiss());
        self::assertSame('', $this->noticeHtml());
        self::assertSame('', $this->noticeHtml(), 'stays dismissed on reload');

        \WpStub::$userId = 2;
        self::assertStringContainsString('Confirm or change the token', $this->noticeHtml());
    }

    public function testNoticeReturnsWhenTheTokenChanges(): void
    {
        $this->dismiss();
        self::assertSame('', $this->noticeHtml());
        $stored = $this->plugin->settings->stored();
        update_option(\IndianOpinion\EchoRobotsGuard\Settings::OPTION, array_merge($stored, ['token' => 'AnotherPaper']));
        self::assertSame('AnotherPaper', $this->plugin->settings->token());
        self::assertStringContainsString('Confirm or change the token', $this->noticeHtml());
    }

    public function testDismissIsPerSite(): void
    {
        $this->dismiss();
        \WpStub::$blog = 2;
        self::assertStringContainsString('Confirm or change the token', $this->noticeHtml());
    }

    public function testDismissNeedsNonceAndCapability(): void
    {
        try {
            $this->plugin->admin->handleDismiss();
            self::fail('expected the nonce check to stop it');
        } catch (\WpDieException $e) {
            self::assertStringContainsString('expired', $e->getMessage());
        }
        \WpStub::$caps = [];
        $_REQUEST['_wpnonce'] = 'nonce-' . AdminPage::DISMISS_ACTION;
        try {
            $this->plugin->admin->handleDismiss();
            self::fail('expected the capability check to stop it');
        } catch (\WpDieException $e) {
            self::assertStringContainsString('not allowed', $e->getMessage());
        }
        self::assertSame([], \WpStub::$userMeta);
    }

    public function testUninstallRemovesDismissals(): void
    {
        $this->dismiss();
        self::assertNotSame([], \WpStub::$userMeta[1]);
        Uninstaller::run();
        self::assertSame([], \WpStub::$userMeta[1]);
    }
}
