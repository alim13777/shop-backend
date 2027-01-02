<?php

namespace App\Exceptions;

use RuntimeException;

class PaymentGatewayException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $providerCode = null,
        public readonly ?string $providerMessage = null,
        public readonly array $responseData = [],
    ) {
        parent::__construct($message, is_numeric($providerCode) ? (int) $providerCode : 0);
    }
}
