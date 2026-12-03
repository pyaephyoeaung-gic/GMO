<?php

namespace App\Services\Gmo\Exceptions;

use RuntimeException;

final class GmoApiException extends RuntimeException
{
    public function __construct(
        private readonly string $errCode,
        private readonly string $errInfo,
        private readonly array $response
    ) {
        parent::__construct("GMO API error {$errCode}".($errInfo !== '' ? " ({$errInfo})" : ''));
    }

    public function errCode(): string
    {
        return $this->errCode;
    }

    public function errInfo(): string
    {
        return $this->errInfo;
    }

    public function response(): array
    {
        return $this->response;
    }
}
