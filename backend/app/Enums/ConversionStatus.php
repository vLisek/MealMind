<?php

namespace App\Enums;

enum ConversionStatus: string
{
    case Converted = 'converted';
    case Unconvertible = 'unconvertible';
}
