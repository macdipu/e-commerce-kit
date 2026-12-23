<?php

namespace App\Domain\Counter;

use RuntimeException;

/** A counter sale that cannot be made; the message is shown to the cashier as it is. */
class CounterException extends RuntimeException {}
