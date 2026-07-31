<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Thread;
use App\Services\CommentService;
use App\Services\ThreadService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Duenn gehalten: die Thread- und Beitragslogik liegt in den Services,
 * damit die spaetere iOS-API dieselben Wege nutzt.
 */
class ThreadController extends Controller
{
    public function __construct(
        private readonly ThreadService $threads,
        private readonly CommentService $comments,
    ) {}

    public function index(Request $request): View
    {
        $sort = $this->threads->resolveSort($request->query('sort'));

        return view('threads.index', [
            'threads' => $this->threads->list($sort)->withQueryString(),
            'sort' => $sort,
        ]);
    }

    public function show(Thread $thread): View
    {
        return view('threads.show', [
            'thread' => $thread->load('user:id,name'),
            'comments' => $this->comments->forThread($thread),
        ]);
    }
}
