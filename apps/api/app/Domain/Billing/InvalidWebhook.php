<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use RuntimeException;

/** A webhook that failed verification. Logged as a security event; never processed. */
final class InvalidWebhook extends RuntimeException {}
