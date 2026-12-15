<?php

namespace Plugin\CfNodeManager\Services;

class CloudflareException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly array $cfErrors = []
    ) {
        parent::__construct($message);
    }

    public function shortMessage(): string
    {
        return $this->getMessage();
    }
}
