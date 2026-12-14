<?php

namespace App\Support\Digikala;

use RuntimeException;

/**
 * Digikala said no, or could not be reached. The message is theirs, in their
 * words, flattened to one line so the panel can print it under the shoe.
 */
class Refused extends RuntimeException {}
