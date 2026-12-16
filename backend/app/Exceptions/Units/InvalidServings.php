<?php

namespace App\Exceptions\Units;

use InvalidArgumentException;

class InvalidServings extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('The number of servings must be a positive integer.');
    }
}
