<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessJsonJob;
use App\Models\Environment;
use Illuminate\Http\Request;
use Spatie\RouteAttributes\Attributes\Post;
use Storage;

final class IngestionController extends Controller
{
    #[Post('ingest')]
    public function index(Request $request): void
    {
        /** @var Environment $environment */
        $environment = app('current.environment');

        $data = $request->getContent();
        $filename = 'json_data_'.$environment->id.'_'.time().'_'.uniqid().'.json';
        $filePath = implode(DIRECTORY_SEPARATOR, ['pending_data', $filename]);
        Storage::disk('local')->put($filePath, $data);

        dispatch(new ProcessJsonJob($filePath, $environment->id));
    }
}
