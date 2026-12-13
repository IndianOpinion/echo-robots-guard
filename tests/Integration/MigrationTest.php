<?php

declare(strict_types=1);

namespace IndianOpinion\EchoRobotsGuard\Tests\Integration;

use IndianOpinion\EchoRobotsGuard\Plugin;
use IndianOpinion\EchoRobotsGuard\Store\TableStore;
use IndianOpinion\EchoRobotsGuard\Tests\TestCase;

/**
 * The schema version is stamped only when the table has every column, so a
 * failed upgrade is retried (issue 15).
 */
final class MigrationTest extends TestCase
{
    private function wpdb(): \FakeWpdb
    {
        $wpdb = $GLOBALS['wpdb'];
        self::assertInstanceOf(\FakeWpdb::class, $wpdb);

        return $wpdb;
    }

    public function testFreshInstallStampsTheVersion(): void
    {
        Plugin::activate();
        self::assertSame(TableStore::DB_VERSION, get_site_option(TableStore::VERSION_OPTION));
        self::assertSame([], TableStore::missingColumns());
    }

    public function testFailedUpgradeLeavesTheOldVersionAndARetryRepairs(): void
    {
        Plugin::activate();
        $table = TableStore::tableName();
        $wpdb = $this->wpdb();
        $wpdb->dropColumn($table, 'body');
        update_site_option(TableStore::VERSION_OPTION, '0');

        $wpdb->failDdl = true;
        self::assertFalse(TableStore::install());
        self::assertSame('0', get_site_option(TableStore::VERSION_OPTION));
        self::assertSame(['body'], TableStore::missingColumns());

        $wpdb->failDdl = false;
        self::assertTrue(TableStore::install());
        self::assertSame([], TableStore::missingColumns());
        self::assertSame(TableStore::DB_VERSION, get_site_option(TableStore::VERSION_OPTION));
    }

    public function testFirstUseRetriesAfterAFailedActivation(): void
    {
        $wpdb = $this->wpdb();
        $wpdb->failDdl = true;
        Plugin::activate();
        self::assertFalse(get_site_option(TableStore::VERSION_OPTION));

        $wpdb->failDdl = false;
        $store = new TableStore();
        $store->get('https://news.example');
        self::assertSame(TableStore::DB_VERSION, get_site_option(TableStore::VERSION_OPTION));
        self::assertSame([], TableStore::missingColumns());
    }

    public function testCurrentVersionSkipsTheSchemaWork(): void
    {
        Plugin::activate();
        $wpdb = $this->wpdb();
        $wpdb->queries = [];
        self::assertTrue(TableStore::install());
        self::assertSame([], $wpdb->queries);
    }
}
