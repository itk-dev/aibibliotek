<?php

declare(strict_types=1);

namespace App\Assistant;

/**
 * Thrown when an export needs the downloader's organisation base model
 * and there is none: the user belongs to no organisation, or their
 * organisation has not set one.
 */
final class MissingBaseModelException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The downloading organisation has no base model.');
    }
}
