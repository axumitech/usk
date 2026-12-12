<?php

namespace App\Modules\Platform\Application;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/** Suspend les tâches planifiées d'un module qui n'est pas ouvert (maintenance ou désactivé). */
final class ModuleSchedule
{
    /** Nom d'une tâche tel que le catalogue le déclare : commande artisan, ou nom donné à une tâche-fonction. */
    public static function taskName(Event $event): string
    {
        if ($event instanceof CallbackEvent) {
            return (string) $event->description;
        }

        return preg_match('/artisan["\']?\s+["\']?([\w:-]+)/', (string) $event->command, $match) ? $match[1] : (string) $event->command;
    }

    public static function guard(Schedule $schedule): void
    {
        foreach ($schedule->events() as $event) {
            $module = ModuleCatalog::forTask(self::taskName($event));
            if ($module !== null && ! ModuleCatalog::isEssential($module)) {
                $event->skip(fn () => ! app(FeatureManager::class)->available($module));
            }
        }
    }
}
