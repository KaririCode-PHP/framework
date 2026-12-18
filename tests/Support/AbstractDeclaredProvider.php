<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\DI\ServiceProvider;

/** A provider class that cannot be built: abstract. */
abstract class AbstractDeclaredProvider implements ServiceProvider {}
