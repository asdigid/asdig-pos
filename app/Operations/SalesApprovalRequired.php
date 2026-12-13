<?php

namespace App\Operations;

use RuntimeException;

class SalesApprovalRequired extends RuntimeException
{
    public function __construct(public readonly array $requestData)
    {
        parent::__construct('Sales approval required.');
    }
}
