<?php

namespace App\Services\System;

use Symfony\Component\Mailer\Exception\TransportException;

final class OutboundDeliveryBlocked extends TransportException
{
    public function __construct()
    {
        parent::__construct(OutboundDeliveryPolicy::BLOCKED);
    }
}
