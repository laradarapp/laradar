<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invitations;

use App\Http\Controllers\Controller;
use Spatie\RouteAttributes\Attributes\Get;

final class ShowInvitationController extends Controller
{
    #[Get('/invitations/{token}', name: 'invitations.show')]
    public function __invoke(): never
    {
        abort(404);
    }
}
