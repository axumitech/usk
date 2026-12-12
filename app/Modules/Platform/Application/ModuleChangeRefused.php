<?php

namespace App\Modules\Platform\Application;

use RuntimeException;

/** Changement d'état refusé : révision dépassée ou dépendance non respectée. Le message s'affiche tel quel. */
final class ModuleChangeRefused extends RuntimeException {}
