<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Spatie\RouteAttributes\Attributes\Post;

final class ReportingPeriodController extends Controller
{
    #[Post('reporting-period')]
    public function index(Request $request)
    {
        $data = $request->validate([
            'period' => 'string|in:1H,24H,7D,14D,30D,60D',
        ]);

        session(['reporting_period' => $data['period']]);

        return redirect()->back();
    }
}
