<?php

namespace App\Exceptions;

use RuntimeException;

/** A stock rule was violated (negative stock, ineligible item, invalid state...). Message is user-safe. */
class StockException extends RuntimeException {}
