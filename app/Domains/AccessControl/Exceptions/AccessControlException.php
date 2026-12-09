<?php

namespace App\Domains\AccessControl\Exceptions;

class AccessControlException extends \Exception
{
    public function __construct(string $message, protected int $status = 400, protected ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
