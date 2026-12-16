<?php

namespace App\Enums;

/**
 * Context used to choose between units that share a label, e.g. "cup".
 */
enum MeasurementSystem: string
{
    case Metric = 'metric';
    case UsCustomary = 'us';
    case Imperial = 'imperial';
}
