<?php

namespace App\Exceptions;

class SmsGatewayConfigurationException extends SmsGatewayException
{
    public function __construct(string $message)
    {
        parent::__construct($message, retryable: false);
    }
}
