<?php

declare(strict_types=1);

namespace Lexlegis\Internal;

/** @internal A wrong declaration. It stops the search and is never a rejection. */
final class ConfigurationError extends \LogicException {}
