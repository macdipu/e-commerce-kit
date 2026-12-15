<?php

namespace App\Domain\OrderSync;

use RuntimeException;

/** A problem talking to the order management system, safe to show to staff (no keys inside). */
class OrderSyncException extends RuntimeException {}
