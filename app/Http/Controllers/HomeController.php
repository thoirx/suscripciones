<?php

/* Nota de aprendizaje. Comparte las cantidades sintéticas de la órbita y la demo.
 * Solo la portada consulta las marcas disponibles del catálogo.
 */

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Importes en céntimos y días ilustrativos, independientes de cualquier titular. */
    public const EXAMPLES = [
        'netflix' => ['name'=>'Netflix', 'amount'=>1399, 'day'=>3],
        'spotify' => ['name'=>'Spotify', 'amount'=>1199, 'day'=>6],
        'chatgpt' => ['name'=>'ChatGPT', 'amount'=>2300, 'day'=>9],
        'disney-plus' => ['name'=>'Disney+', 'amount'=>1099, 'day'=>13],
        'figma' => ['name'=>'Figma', 'amount'=>1500, 'day'=>20],
        'prime-video' => ['name'=>'Prime Video', 'amount'=>499, 'day'=>25],
    ];

    public function __invoke(Request $request): View
    {
        $marks = Schema::hasTable('catalog_services')
            ? CatalogService::available()->with('category')->whereIn('slug', array_keys(self::EXAMPLES))->get()->keyBy('slug')
            : collect();
        $examples = self::EXAMPLES;

        $account = $request->user();
        $target = match (true) {
            $account === null => 'register',
            $account->status === AccountStatus::Active && $account->hasVerifiedEmail() => 'dashboard',
            default => 'account.status',
        };

        return view('welcome', compact('marks', 'examples', 'target'));
    }

    /** Esta ruta es de lectura y se registra sin sesión. Su idioma pertenece a la URL. */
    public function demo(string $language): Response
    {
        app()->setLocale($language);

        return response()->view('public.demo', ['examples' => self::EXAMPLES])->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; script-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'none'; frame-src 'none'; frame-ancestors 'none'; form-action 'none'; base-uri 'none'; object-src 'none'",
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** La galería solo expone el índice curado, tras el permiso aplicado en la ruta. */
    public function reference(): Response
    {
        return response()->view('public.reference')->withHeaders([
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
