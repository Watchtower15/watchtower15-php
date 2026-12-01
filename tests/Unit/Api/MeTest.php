<?php

declare(strict_types=1);

namespace WatchTower15\Tests\Unit\Api;

use PHPUnit\Framework\TestCase;
use WatchTower15\Exception\AuthenticationException;
use WatchTower15\Testing\MockTransport;
use WatchTower15\Tests\Support\Harness;

final class MeTest extends TestCase
{
    public function testM1MeIsReadIntoATypedObject(): void
    {
        $h = new Harness();
        $h->transport->append(Harness::meBody());

        $me = $h->client->me();

        $request = $h->transport->requests()[0];
        self::assertSame('GET', $request->method);
        self::assertSame('https://rest.watchtower15.com/v1/me', $request->uri);
        self::assertSame('k-1', $me->keyUuid);
        self::assertSame('CI key', $me->keyName);
        self::assertSame('abcd', $me->keyLastFour);
        self::assertSame(['tags.view'], $me->scopes);
        self::assertSame('2027-01-01T00:00:00+00:00', $me->keyCreatedAt->format('c'));
        self::assertSame('UTC', $me->keyCreatedAt->getTimezone()->getName());
        self::assertNotNull($me->keyExpiresAt);
        self::assertSame('ada@example.com', $me->userEmail);
        self::assertSame('Demo', $me->organisationName);
        self::assertSame(1, $me->toArray()['key']['extra']);
    }

    /** K6 (Plan_API_06 D22): `accountType` reads `user.account_type`, null when the answer lacks it, and the constructor still takes today's positional arguments. */
    public function testK6AccountTypeIsReadAndAbsentFromAnOlderBackendIsNull(): void
    {
        $data = Harness::meBody()->getBody()->getContents();
        $decoded = json_decode($data, true);
        self::assertIsArray($decoded);
        $answer = $decoded['data'];
        self::assertIsArray($answer);

        $answer['user']['account_type'] = 'service_account';
        self::assertSame('service_account', \WatchTower15\Api\Me::fromData($answer)->accountType);

        $answer['user']['account_type'] = 'person';
        self::assertSame('person', \WatchTower15\Api\Me::fromData($answer)->accountType);

        unset($answer['user']['account_type']);
        self::assertNull(\WatchTower15\Api\Me::fromData($answer)->accountType);

        // A caller that builds one by hand with today's positional arguments (and `raw` last) is unchanged.
        $me = new \WatchTower15\Api\Me('k', 'n', 'abcd', ['tags.view'], new \DateTimeImmutable('@0'), null, 'u', 'Ada', 'ada@example.com', 'o', 'Demo', ['x' => 1]);
        self::assertNull($me->accountType);
        self::assertSame(['x' => 1], $me->toArray());
    }

    /** `keyRedactedKey` reads `key.redacted_key`, null from an older backend (WT15-API-00031 merged main's field). */
    public function testKeyRedactedKeyIsReadAndAbsentFromAnOlderBackendIsNull(): void
    {
        $decoded = json_decode(Harness::meBody()->getBody()->getContents(), true);
        self::assertIsArray($decoded);
        $answer = $decoded['data'];
        self::assertIsArray($answer);

        $answer['key']['redacted_key'] = 'ujYo';
        self::assertSame('ujYo', \WatchTower15\Api\Me::fromData($answer)->keyRedactedKey);

        unset($answer['key']['redacted_key']);
        self::assertNull(\WatchTower15\Api\Me::fromData($answer)->keyRedactedKey);
    }

    /** `effectiveScopes` reads `key.effective_scopes` and `roles` reads `user.roles`: a service account's, null for a person or an older backend. */
    public function testEffectiveScopesAndRolesAreReadAndAbsentFromAnOlderBackendIsEmpty(): void
    {
        $decoded = json_decode(Harness::meBody()->getBody()->getContents(), true);
        self::assertIsArray($decoded);
        $answer = $decoded['data'];
        self::assertIsArray($answer);

        $answer['key']['effective_scopes'] = ['tags.view', 'services.view'];
        $answer['user']['roles'] = [['uuid' => 'r-1', 'name' => 'Monitoring']];
        $me = \WatchTower15\Api\Me::fromData($answer);
        self::assertSame(['tags.view', 'services.view'], $me->effectiveScopes);
        self::assertSame([['uuid' => 'r-1', 'name' => 'Monitoring']], $me->roles);

        $answer['user']['roles'] = null;
        self::assertNull(\WatchTower15\Api\Me::fromData($answer)->roles);

        unset($answer['key']['effective_scopes'], $answer['user']['roles']);
        $older = \WatchTower15\Api\Me::fromData($answer);
        self::assertSame([], $older->effectiveScopes);
        self::assertNull($older->roles);
    }

    /**
     * K7 (Plan WT15-API-00031, the owner's question 1020), beside the case above: a non-string entry of `key.effective_scopes` is dropped, as in
     * `scopes`, and a caller that builds one by hand with today's positional arguments (`accountType` last) gets the two defaults.
     */
    public function testK7ANonStringEffectiveScopeIsDroppedAndThePositionalConstructorKeepsTheDefaults(): void
    {
        $decoded = json_decode(Harness::meBody()->getBody()->getContents(), true);
        self::assertIsArray($decoded);
        $answer = $decoded['data'];
        self::assertIsArray($answer);

        $answer['user']['account_type'] = 'service_account';
        $answer['user']['roles'] = [['uuid' => 'r-1', 'name' => 'Deployers'], ['uuid' => 'r-2', 'name' => 'Readers']];
        $answer['key']['effective_scopes'] = ['tags.view', 7, 'servers.view'];
        $me = \WatchTower15\Api\Me::fromData($answer);
        self::assertSame(['tags.view', 'servers.view'], $me->effectiveScopes);
        self::assertSame([['uuid' => 'r-1', 'name' => 'Deployers'], ['uuid' => 'r-2', 'name' => 'Readers']], $me->roles);

        $me = new \WatchTower15\Api\Me('k', 'n', 'abcd', ['tags.view'], new \DateTimeImmutable('@0'), null, 'u', 'Ada', 'ada@example.com', 'o', 'Demo', ['x' => 1], 'person');
        self::assertSame([], $me->effectiveScopes);
        self::assertNull($me->roles);
        self::assertSame('person', $me->accountType);
    }

    public function testM2AnUnauthorisedKeyRaisesAuthenticationException(): void
    {
        $h = new Harness();
        $h->transport->append(MockTransport::problem(401, 'unauthorized'));

        try {
            $h->client->me();
            self::fail('expected an exception');
        } catch (AuthenticationException $e) {
            self::assertSame('unauthorized', $e->getErrorCode());
        }
    }
}
