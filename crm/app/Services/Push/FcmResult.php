<?php

namespace App\Services\Push;

/** The outcome of one send to Firebase. */
class FcmResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly bool $tokenDead,
        public readonly bool $retryable,
        public readonly int $status,
    ) {
    }
}
