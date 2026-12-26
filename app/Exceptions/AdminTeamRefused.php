<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * An admin change that was refused, with nothing changed. The message is shown
 * to the admin who asked, so it says what to do instead.
 */
class AdminTeamRefused extends RuntimeException {}
