<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Support\Tirth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TirthController extends Controller
{
    /** /tirth — directory with state, type and text filters. */
    public function index(Request $request)
    {
        $all = Tirth::all();

        // State filter keys come from the English state name, e.g. "madhya-pradesh"
        $states = collect(config('tirth', []))
            ->mapWithKeys(fn($t) => [Str::slug($t['state_en'] ?? $t['state']) => $t])
            ->map(fn($t) => app()->getLocale() === 'en' ? ($t['state_en'] ?? $t['state']) : $t['state'])
            ->sort();

        $state = $request->query('state');
        $type = $request->query('type');
        $q = trim((string) $request->query('q', ''));

        $list = $all
            ->when($state && $states->has($state), fn($c) => $c->filter(fn($t) => Str::slug($t['state_en'] ?? '') === $state))
            ->when($type && isset(Tirth::TYPES[$type]), fn($c) => $c->where('type', $type))
            ->when($q !== '', function ($c) use ($q) {
                $needle = mb_strtolower($q);
                return $c->filter(function ($t) use ($needle) {
                    $raw = collect(config('tirth'))->firstWhere('slug', $t['slug']) ?? [];
                    $hay = mb_strtolower(implode(' ', array_filter(array_merge(array_values(array_filter($raw, 'is_string'))))));
                    return str_contains($hay, $needle);
                });
            })
            ->sortByDesc('featured')
            ->values();

        return view('frontend.tirth.index', [
            'tirths' => $list,
            'total' => $all->count(),
            'states' => $states,
            'types' => Tirth::types(),
            'state' => $states->has((string) $state) ? $state : null,
            'type' => isset(Tirth::TYPES[(string) $type]) ? $type : null,
            'q' => $q,
        ]);
    }

    /** /tirth/{slug} — full detail page. */
    public function show(string $slug)
    {
        $tirth = Tirth::find($slug);
        abort_unless($tirth, 404);

        $others = Tirth::all()->where('slug', '!=', $slug);
        $related = $others->where('state', $tirth['state'])
            ->merge($others->where('state', '!=', $tirth['state']))
            ->take(3)
            ->values();

        return view('frontend.tirth.show', compact('tirth', 'related'));
    }
}
