<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $names = [
            'netflix' => 'Netflix', 'spotify' => 'Spotify', 'chatgpt' => 'ChatGPT',
            'figma' => 'Figma', 'youtube-premium' => 'YouTube Premium', 'disney-plus' => 'Disney+',
            'github' => 'GitHub', 'prime-video' => 'Prime Video', 'google-one' => 'Google One',
        ];
        $marks = Schema::hasTable('catalog_services')
            ? CatalogService::available()->with('category')->whereIn('slug',array_keys($names))->get()->keyBy('slug')
            : collect();
        foreach ($names as $slug=>$name) {
            if (! $marks->has($slug)) {
                $marks->put($slug,new CatalogService(['name'=>$name]));
            }
        }

        $account = $request->user();
        $target = match (true) {
            $account === null => 'register',
            $account->status === AccountStatus::Active && $account->hasVerifiedEmail() => 'dashboard',
            default => 'account.status',
        };

        return view('welcome',compact('marks','target'));
    }
}
