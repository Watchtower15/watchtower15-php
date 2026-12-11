<?php

declare(strict_types=1);

namespace WatchTower15\Logs;

/**
 * What one push of a handler's or a logger's lines did: the lines the server took, and the lines not sent by reason (`invalid_payload`,
 * `missing_token`, `held`, `volume_limit`, `rate_limited`, `connection`, `rejected_<status>`, `config`, `internal`). A flush with nothing to
 * send reports nothing.
 */
final readonly class ShipReport
{
    /**
     * @param array<string, int> $notSent
     */
    public function __construct(
        public int $linesSent = 0,
        public array $notSent = [],
    ) {
    }
}
