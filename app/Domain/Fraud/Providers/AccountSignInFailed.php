<?php

namespace App\Domain\Fraud\Providers;

use RuntimeException;

/** @internal This Steadfast account could not sign in: try the next account, report it if none works. */
final class AccountSignInFailed extends RuntimeException {}
