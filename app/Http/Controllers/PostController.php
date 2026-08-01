<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\CommentService;
use App\Services\PostService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Duenn gehalten: die Beitrags-, Kommentar- und Bewertungslogik liegt in
 * den Services, damit die spaetere iOS-API dieselben Wege nutzt.
 */
class PostController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly CommentService $comments,
    ) {}

    public function index(Request $request): View
    {
        $sort = $this->posts->resolveSort($request->query('sort'));

        return view('posts.index', [
            'posts' => $this->posts->feed($sort)->withQueryString(),
            'sort' => $sort,
        ]);
    }

    public function show(Request $request, Post $post): View
    {
        // Entwuerfe sieht nur ihr eigenes Konto.
        if ($post->isDraft() && $request->user()?->id !== $post->user_id) {
            throw new NotFoundHttpException;
        }

        return view('posts.show', [
            'post' => $post->load(['user:id,pseudonym', 'topic:id,name,slug']),
            'comments' => $this->comments->forPost($post),
        ]);
    }
}
