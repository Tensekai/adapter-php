<?php
declare(strict_types=1);
namespace Tensekai\Adapters\Php;

final class RequestException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
