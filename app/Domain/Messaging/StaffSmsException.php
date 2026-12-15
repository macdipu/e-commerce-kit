<?php

namespace App\Domain\Messaging;

use RuntimeException;

/** A staff SMS could not be sent; the message is safe to show to staff. */
class StaffSmsException extends RuntimeException {}
