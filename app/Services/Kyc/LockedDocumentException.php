<?php

namespace App\Services\Kyc;

use RuntimeException;

/** A PDF that asks for a password before it can be read (an e-Aadhaar usually does). */
class LockedDocumentException extends RuntimeException {}
