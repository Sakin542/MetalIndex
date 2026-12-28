<?php

namespace App\Services\Map\Places;

use RuntimeException;

/** The outside service did not answer. The own search goes on without it. */
final class PlaceSearchFailed extends RuntimeException {}
