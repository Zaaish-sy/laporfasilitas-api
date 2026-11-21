<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class VersionConflictException extends ConflictHttpException
{
    public function __construct(string $message = 'Laporan telah berubah. Muat ulang sebelum mencoba kembali.')
    {
        parent::__construct($message);
    }
}
