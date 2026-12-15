<?php

namespace App\Domain\Checkout;

use RuntimeException;

/** A checkout problem with a message that is safe to show to the customer. */
class CheckoutException extends RuntimeException {}
