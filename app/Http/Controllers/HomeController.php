<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Saint;
use App\Models\Content;
use App\Models\Event;
use App\Models\Panchang;
use App\Models\Festival;
use App\Models\Album;
use App\Models\AlbumPhoto;
use App\Models\DailyQuote;
use App\Models\Category;
use Carbon\Carbon;
use App\Support\Tirth;

class HomeController extends Controller
{
    /**
     * Show the new homepage (design v1 – search-first, category directory).
     */
    public function index()
    {
        return view('home.index', $this->homeData());
    }

    /**
     * Previous "portal" homepage, kept available at /home-portal.
     */
    public function portalV1()
    {
        return view('home.index_portal_v1', $this->homeData());
    }

    /**
     * Shared data for the homepage views.
     */
    private function homeData(): array
    {
        $today = Carbon::today()->toDateString();

        // 1. Today's Featured Suvichar / Daily Quotes
        $todayQuote = DailyQuote::active()->where('is_featured', true)->orderBy('quote_date', 'desc')->first()
            ?? DailyQuote::active()->whereDate('quote_date', $today)->first()
            ?? DailyQuote::active()->orderBy('quote_date', 'desc')->first();

        $recentQuotes = DailyQuote::active()->orderBy('quote_date', 'desc')->take(6)->get();

        // 2. Today's Jain Panchang
        $todayPanchang = Panchang::whereDate('date', $today)->first() 
            ?? Panchang::orderBy('date', 'desc')->first();

        // 3. Granths (Scriptures)
        $granths = Content::whereHas('contentType', function($q) {
            $q->where('slug', 'granth');
        })
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('display_order', 'asc')
        ->take(8)
        ->get();

        // 4. Latest Pravachans
        $pravachans = Content::whereHas('contentType', function($q) {
            $q->where('slug', 'pravachan');
        })
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('publish_date', 'desc')
        ->take(8)
        ->get();

        // 5. Bhajans, Stutis & Kavitayein
        $bhajans = Content::whereHas('contentType', function($q) {
            $q->whereIn('slug', ['bhajan', 'stuti']);
        })
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('publish_date', 'desc')
        ->take(8)
        ->get();

        // 6. PDF E-Library Items
        $pdfLibrary = Content::whereNotNull('pdfs')
            ->where('status', 'published')
            ->where('is_active', true)
            ->orderBy('publish_date', 'desc')
            ->take(6)
            ->get();

        // 7. Latest News & Samachar
        $news = Content::whereHas('contentType', function($q) {
            $q->where('slug', 'news');
        })
        ->with('category')
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('publish_date', 'desc')
        ->take(6)
        ->get();

        // 8. Featured Saints & Sangh
        $saints = Saint::with(['vihars' => function($q) {
            $q->where('type', 'current')->where('is_active', true);
        }])
        ->where('is_active', true)
        ->orderBy('display_order', 'asc')
        ->take(6)
        ->get();

        // 9. Upcoming Events & Festivals
        $events = Event::where('is_active', true)
            ->where('start_date', '>=', $today)
            ->orderBy('start_date', 'asc')
            ->take(4)
            ->get();

        if ($events->isEmpty()) {
            $events = Event::where('is_active', true)->orderBy('start_date', 'desc')->take(4)->get();
        }

        $festivals = Festival::where('is_active', true)->take(4)->get();

        // 10. Videos Gallery
        $videos = Content::whereNotNull('videos')
            ->where('status', 'published')
            ->where('is_active', true)
            ->orderBy('publish_date', 'desc')
            ->take(6)
            ->get();

        // 11. Photo Albums (Folders)
        $albums = Album::where('is_active', true)
            ->withCount('photos')
            ->orderBy('display_order', 'asc')
            ->take(4)
            ->get();

        // 12. Tirth Kshetra & Temple Directory Data
        // Same data as /tirth (config/tirth.php), in the shape the home page carousel uses
        $tirthList = Tirth::all()->map(fn($t) => [
            'id' => $t['slug'],
            'name' => $t['name'],
            'state' => $t['state_line'],
            'tirthankara' => $t['tirthankara'],
            'description' => $t['description'],
            'phone' => $t['phone'],
            'manager' => $t['manager'],
            'image' => $t['image'],
            'map_query' => $t['map_query'],
            'url' => $t['url'],
            'is_featured' => $t['featured'],
        ])->values()->all();

        // 13. Portal Counts & Statistics
        $stats = [
            'granths' => Content::whereHas('contentType', fn($q)=>$q->where('slug', 'granth'))->count(),
            'pravachans' => Content::whereHas('contentType', fn($q)=>$q->where('slug', 'pravachan'))->count(),
            'bhajans' => Content::whereHas('contentType', fn($q)=>$q->whereIn('slug', ['bhajan', 'stuti']))->count(),
            'news' => Content::whereHas('contentType', fn($q)=>$q->where('slug', 'news'))->count(),
            'pdfs' => Content::whereNotNull('pdfs')->count(),
            'videos' => Content::whereNotNull('videos')->count(),
            'quotes' => DailyQuote::active()->count(),
            'saints' => Saint::where('is_active', true)->count(),
            'tirth' => count($tirthList),
        ];

        return compact(
            'todayQuote',
            'recentQuotes',
            'todayPanchang',
            'granths',
            'pravachans',
            'bhajans',
            'pdfLibrary',
            'news',
            'saints',
            'events',
            'festivals',
            'videos',
            'albums',
            'tirthList',
            'stats'
        );
    }

    /**
     * Show the classic/legacy version of the homepage.
     */
    public function classic()
    {
        $today = Carbon::today()->toDateString();

        $saints = Saint::with(['vihars' => function($q) {
            $q->where('type', 'current')->where('is_active', true);
        }])
        ->where('is_active', true)
        ->where('is_featured', true)
        ->orderBy('display_order', 'asc')
        ->take(4)
        ->get();

        if ($saints->isEmpty()) {
            $saints = Saint::with('vihars')->where('is_active', true)->take(4)->get();
        }

        $pravachans = Content::whereHas('contentType', function($q) {
            $q->where('slug', 'pravachan');
        })
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('publish_date', 'desc')
        ->take(3)
        ->get();

        $granths = Content::whereHas('contentType', function($q) {
            $q->where('slug', 'granth');
        })
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('display_order', 'asc')
        ->take(3)
        ->get();

        $bhajans = Content::whereHas('contentType', function($q) {
            $q->whereIn('slug', ['bhajan', 'stuti']);
        })
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('publish_date', 'desc')
        ->take(3)
        ->get();

        $news = Content::whereHas('contentType', function($q) {
            $q->where('slug', 'news');
        })
        ->with('category')
        ->where('status', 'published')
        ->where('is_active', true)
        ->orderBy('publish_date', 'desc')
        ->take(3)
        ->get();

        $events = Event::where('is_active', true)
            ->where('start_date', '>=', $today)
            ->orderBy('start_date', 'asc')
            ->take(3)
            ->get();

        if ($events->isEmpty()) {
            $events = Event::where('is_active', true)->orderBy('start_date', 'desc')->take(3)->get();
        }

        $photos = AlbumPhoto::with('album')
            ->where('is_active', true)
            ->orderBy('display_order', 'asc')
            ->take(6)
            ->get();

        $videos = Content::whereNotNull('videos')
            ->where('status', 'published')
            ->where('is_active', true)
            ->take(3)
            ->get();

        $activeSections = ['hero', 'stats', 'saints', 'pravachans', 'granths', 'bhajans', 'news', 'events', 'photos', 'videos', 'newsletter'];

        return view('home.index_classic', compact(
            'saints',
            'pravachans',
            'granths',
            'bhajans',
            'news',
            'events',
            'photos',
            'videos',
            'activeSections'
        ));
    }
}
