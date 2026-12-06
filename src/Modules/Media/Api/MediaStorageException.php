<?php

declare(strict_types=1);

namespace OezCMS\Modules\Media\Api;

use RuntimeException;

/**
 * The media storage is misconfigured, or a file could not be staged, stored or
 * removed. The message names the configuration key or the path involved.
 */
final class MediaStorageException extends RuntimeException
{
}
