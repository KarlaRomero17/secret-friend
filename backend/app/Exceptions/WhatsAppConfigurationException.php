<?php

namespace App\Exceptions;

class WhatsAppConfigurationException extends WhatsAppApiException
{
    public function __construct(string $message)
    {
        parent::__construct($message, retryable: false);
    }
}
