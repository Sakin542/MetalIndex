<?php

namespace App\Exceptions;

use RuntimeException;

/** Somebody stopped the generation of points while it was running. */
class GenerationCancelled extends RuntimeException {}
