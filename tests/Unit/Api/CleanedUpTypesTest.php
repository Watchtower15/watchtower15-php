<?php

declare(strict_types=1);

namespace WatchTower15\Tests\Unit\Api;

use PHPUnit\Framework\TestCase;
use WatchTower15\Api\Generated\Models\DatabasesCollectorPreview;
use WatchTower15\Api\Generated\Models\DatabasesCollectorPreviewServersItem;
use WatchTower15\Api\Generated\Models\DomainsUptimeBucketsItem;
use WatchTower15\Api\Generated\Models\DomainsViewCertificate;
use WatchTower15\Api\Generated\Models\MetricSourcesPreviewTagChanges;
use WatchTower15\Api\Generated\Models\MetricSourcesPreviewTagChangesAddedItem;
use WatchTower15\Api\Generated\Models\ServersSecurityFindingDismissal;

/**
 * Plan WT15-SDK-00021 D16, the clean-up: every instant the spec marks is a `DateTimeImmutable` (API 08's `keepInteger` list is gone) and every list
 * with an item schema is typed (its `keepUntyped` list is gone). The wire is unchanged: `toArray()` keeps what the server sent.
 */
final class CleanedUpTypesTest extends TestCase
{
    public function testAnInstantOnTheOldKeepIntegerListIsADateTimeImmutableInUtc(): void
    {
        $data = ['valid_from' => 1_767_225_600_000, 'valid_until' => null, 'common_name' => 'example.com'];
        $certificate = DomainsViewCertificate::fromArray($data);

        self::assertInstanceOf(\DateTimeImmutable::class, $certificate->validFrom);
        self::assertSame('2026-01-01T00:00:00+00:00', $certificate->validFrom->format('c'));
        self::assertSame('UTC', $certificate->validFrom->getTimezone()->getName());
        self::assertNull($certificate->validUntil);
        self::assertSame($data, $certificate->toArray());

        self::assertSame('2026-01-01T00:01:00+00:00', DomainsUptimeBucketsItem::fromArray(['bucket' => 1_767_225_660_000, 'total' => 3])->bucket->format('c'));
        self::assertSame('2026-01-01T00:00:00.500+00:00', ServersSecurityFindingDismissal::fromArray(['at' => 1_767_225_600_500])->at?->format('Y-m-d\TH:i:s.vP'));
    }

    public function testAListOnTheOldKeepUntypedListHoldsItsItemModel(): void
    {
        $server = ['uuid' => 's-1', 'name' => 'web-1', 'carries' => 2, 'database_capability' => true, 'role' => 'primary'];
        $preview = DatabasesCollectorPreview::fromArray(['servers' => [$server], 'warnings' => []]);

        self::assertCount(1, $preview->servers);
        self::assertInstanceOf(DatabasesCollectorPreviewServersItem::class, $preview->servers[0]);
        self::assertSame('web-1', $preview->servers[0]->name);
        self::assertSame(2, $preview->servers[0]->carries);
        self::assertSame($server, $preview->servers[0]->toArray());

        $changes = MetricSourcesPreviewTagChanges::fromArray([
            'added' => [['uuid' => 'g-1', 'name' => 'prod', 'group' => 'env', 'metrics_already' => 1, 'metrics_gaining' => 4]],
            'removed' => [],
            'metrics' => [],
            'metrics_changing' => 4,
            'metrics_count' => 5,
        ]);
        self::assertInstanceOf(MetricSourcesPreviewTagChangesAddedItem::class, $changes->added[0]);
        self::assertSame(4, $changes->added[0]->metricsGaining);
        self::assertSame([], $changes->removed);
    }
}
