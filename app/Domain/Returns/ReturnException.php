<?php

namespace App\Domain\Returns;

use RuntimeException;

/** Something about a request or return is not possible; the message can be shown as it is. */
class ReturnException extends RuntimeException {}
