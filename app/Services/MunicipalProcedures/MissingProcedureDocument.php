<?php

namespace App\Services\MunicipalProcedures;

use RuntimeException;

/** Un documento registrado en el trámite no está en el almacenamiento. */
class MissingProcedureDocument extends RuntimeException
{
    public function __construct(public readonly string $documentName)
    {
        parent::__construct('Missing procedure document: '.$documentName);
    }
}
