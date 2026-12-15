<?php

namespace App\Domain\Fraud;

use RuntimeException;

/** OTP problem with a customer-safe message. */
class OtpException extends RuntimeException {}
