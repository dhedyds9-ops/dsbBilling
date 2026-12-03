<?php

namespace Src\Domain\Settings\Events;

use Illuminate\Foundation\Events\Dispatchable;

class ConnectionTestedEvent
{
    use Dispatchable;

    public function __construct(
        public int $userId,
        public string $type,
        public string|int $connectionId,
        public bool $success,
        public string $message,
        public string $testedAt
    ) {}
}
