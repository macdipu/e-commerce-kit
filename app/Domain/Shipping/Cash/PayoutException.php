<?php

namespace App\Domain\Shipping\Cash;

use RuntimeException;

/** A payout cannot be saved or confirmed; the message is shown to staff. */
class PayoutException extends RuntimeException {}
