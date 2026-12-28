<?php

namespace App\Support\Map;

use RuntimeException;

/** One shape that cannot be used. An import counts it and goes on. */
final class BadShape extends RuntimeException {}
