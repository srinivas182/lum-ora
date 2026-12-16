<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Contracts;

use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Sends one message through a specific provider using credentials from HQ. */
interface MessageSender
{
    /** @param  array<string, mixed>  $credentials */
    public function send(OutboundMessage $message, array $credentials): SendResult;
}
