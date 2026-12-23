<?php

declare(strict_types=1);

namespace Solu1\XCommerceSulu\Controller;

/**
 * @internal A request value of the wrong type or out of range; answered with 400.
 */
final class InvalidInput extends \RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct('Invalid value for ' . $field);
    }
}
