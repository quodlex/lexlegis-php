<?php

// Stands in for the framework of an unsupported major. Declared before anything can load the real class.
namespace Illuminate\Foundation {
    class Application
    {
        public const VERSION = '11.9.0';
    }
}

namespace {
    final class OtherMajorLaw extends Lexlegis\Laravel\Law
    {
        protected function given(): void
        {
            fwrite(STDOUT, 'GIVEN;');
        }

        protected function actions(): array
        {
            return [$this->action('a', [], static fn () => null)];
        }

        protected function check(): void {}
    }
}
