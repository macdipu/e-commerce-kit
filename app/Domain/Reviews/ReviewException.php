<?php

namespace App\Domain\Reviews;

use RuntimeException;

/** A review could not be accepted; the message is safe to show the customer. */
class ReviewException extends RuntimeException {}
