<?php

namespace App\Domain\Purchasing;

use RuntimeException;

/** A purchase or supplier payment that cannot be saved; the message is for the shop's staff. */
class PurchasingException extends RuntimeException {}
