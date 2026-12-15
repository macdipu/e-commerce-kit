<?php

namespace App\Domain\Payments\Gateways;

use RuntimeException;

/** Payment problem with a customer/staff-safe message. */
class PaymentException extends RuntimeException {}
