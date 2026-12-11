<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Pogreška vanjskog servisa. Poruka je namijenjena korisniku (bez tehničkih detalja). */
final class ExternalServiceException extends RuntimeException
{
}
