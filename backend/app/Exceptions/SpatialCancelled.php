<?php

namespace App\Exceptions;

use RuntimeException;

/** Somebody stopped the calculation, or a newer one took over. */
class SpatialCancelled extends RuntimeException {}
