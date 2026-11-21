<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class InvalidStatusTransitionException extends ConflictHttpException
{
    public function __construct(string $message = 'Keputusan ini tidak dapat diterapkan pada status laporan saat ini.')
    {
        parent::__construct($message);
    }
}
