<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class ConversationAlreadyAssignedException extends HttpException
{
    public function __construct(string $message = 'This conversation is already assigned to another operator.')
    {
        parent::__construct(409, $message);
    }
}
