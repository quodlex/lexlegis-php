<?php

declare(strict_types=1);

namespace Lexlegis\Laravel\Internal;

/** @internal The application has no bootstrap file, so a law cannot boot it. */
final class MissingBootstrap extends \RuntimeException {}
