<?php

namespace App\Services\Redstone;

use RuntimeException;

/**
 * Redstone could not be reached, or answered with something we cannot use.
 * Carries what it answered, so the log shows Redstone's own explanation.
 */
class RedstoneException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $response
     * @param  int  $httpStatus  What Redstone answered with, or 0 when it could not be reached.
     */
    public function __construct(string $message, public readonly array $response = [], public readonly int $httpStatus = 0)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(string $operation, array $response, int $httpStatus = 0): self
    {
        $explanation = $response['message'] ?? $response['body'] ?? 'Unknown error';

        return new self("Redstone {$operation} request failed: {$explanation}", $response, $httpStatus);
    }
}
