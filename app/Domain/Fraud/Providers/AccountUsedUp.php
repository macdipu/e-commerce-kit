<?php

namespace App\Domain\Fraud\Providers;

use RuntimeException;

/** @internal This Steadfast account's daily limit is used up: try the next account. */
final class AccountUsedUp extends RuntimeException {}
