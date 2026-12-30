<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Services\Mail\MailService;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('guest')]
final class ShowForgotPasswordController extends Controller
{
    #[Get('/forgot-password', name: 'password.request')]
    public function __invoke(MailService $mail): Response
    {
        return Inertia::render('Auth/ForgotPassword', ['is_mail_on' => $mail->isOn()]);
    }
}
