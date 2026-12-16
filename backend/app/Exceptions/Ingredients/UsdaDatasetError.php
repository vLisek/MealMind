<?php

namespace App\Exceptions\Ingredients;

use RuntimeException;

/**
 * The dataset as a whole cannot be imported: missing files or columns, unknown
 * release, checksum or unit mismatch. Always raised before anything is written.
 */
class UsdaDatasetError extends RuntimeException {}
