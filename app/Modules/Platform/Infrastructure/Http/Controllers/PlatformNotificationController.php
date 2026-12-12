<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Application\PlatformNotices;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** Cloche de la console : ouvrir une notification (marquée lue) ou tout marquer comme lu. */
final class PlatformNotificationController extends Controller
{
    public function open(Request $request, string $notification, PlatformNotices $notices)
    {
        /** @var DatabaseNotification $notice */
        $notice = $notices->query($request->user())->findOrFail($notification);
        $notice->markAsRead();
        $url = (string) ($notice->data['url'] ?? '');
        // Seul un chemin interne de la console est suivi ; la page de destination garde ses propres droits.
        abort_unless(str_starts_with($url, '/app/dashboard/platform'), 404);

        return redirect($url, 303);
    }

    public function readAll(Request $request, PlatformNotices $notices)
    {
        $notices->query($request->user())->whereNull('read_at')->update(['read_at' => now()]);

        return back(303);
    }
}
