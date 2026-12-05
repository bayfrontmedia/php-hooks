<?php

namespace Bayfront\Hooks;

use RuntimeException;

/**
 * Thrown when an event or filter is executed recursively beyond the allowed depth.
 */
class HookRecursionException extends RuntimeException
{

}
