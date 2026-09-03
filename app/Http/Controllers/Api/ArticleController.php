<?php

namespace App\Http\Controllers\Api;

use App\Models\Article;
use App\Models\ArticleBookmark;
use App\Models\ArticleCategory;
use App\Models\ArticleComment;
use App\Models\ArticleReaction;
use App\Models\ArticleRevision;
use App\Models\ArticleTag;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ArticleController extends ApiController
{
    private function slugify(string $text): string
    {
        $slug = trim(mb_strtolower($text));
        $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $slug);
        $slug = trim($slug, '-');
        $slug = mb_substr($slug, 0, 120);

        return $slug !== '' ? $slug : 'article';
    }

    private function estimateReadingTime($content): int
    {
        $text = '';
        if (is_array($content)) {
            foreach ($content as $b) {
                $text .= ' '.(is_string($b['text'] ?? null) ? $b['text'] : ($b['content'] ?? ''));
            }
        }
        $words = count(array_filter(preg_split('/\s+/u', $text) ?: []));

        return max(1, (int) round($words / 200));
    }

    private function uniqueSlug(string $title, $excludeId = null): string
    {
        $base = $this->slugify($title);
        $slug = $base;
        $n = 2;
        for (;;) {
            $query = Article::where('slug', $slug);
            if ($excludeId) {
                $query->where('id', '!=', $excludeId);
            }
            if (! $query->exists()) {
                return $slug;
            }
            $slug = $base.'-'.$n++;
        }
    }

    private function assertCanEditArticle(Request $request, Article $article): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        if ((string) $article->author_id !== (string) $request->user()->id) {
            throw new AppError('شما فقط مقاله‌های خودتان را می‌توانید ویرایش کنید.', 403);
        }
    }

    private function articleIncludes(): array
    {
        return ['category', 'author:id,first_name,last_name', 'tags'];
    }

    /* ================= Categories & tags ================= */

    public function listCategories(Request $request)
    {
        return response()->json(['success' => true, 'data' => ArticleCategory::orderBy('name')->get()]);
    }

    public function createCategory(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:100',
            'slug' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);
        $row = ArticleCategory::create([
            'name' => $data['name'],
            'slug' => ($data['slug'] ?? null) ?: $this->slugify($data['name']),
            'description' => $data['description'] ?? null,
        ]);
        AuditLogger::log($request, 'articleCategory.create', 'ArticleCategory', $row->id);

        return response()->json(['success' => true, 'message' => 'دسته‌بندی ایجاد شد.', 'data' => $row], 201);
    }

    public function updateCategory(Request $request, $id)
    {
        $row = ArticleCategory::find($id);
        if (! $row) {
            throw new AppError('دسته‌بندی یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:100',
            'slug' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:500',
        ]);
        $row->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'دسته‌بندی به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteCategory(Request $request, $id)
    {
        $row = ArticleCategory::find($id);
        if (! $row) {
            throw new AppError('دسته‌بندی یافت نشد.', 404);
        }
        $row->delete();

        return response()->json(['success' => true, 'message' => 'دسته‌بندی حذف شد.']);
    }

    public function listTags(Request $request)
    {
        return response()->json(['success' => true, 'data' => ArticleTag::orderBy('name')->get()]);
    }

    public function createTag(Request $request)
    {
        $data = $this->body(['name' => 'required|string|max:60']);
        $row = ArticleTag::create(['name' => $data['name'], 'slug' => $this->slugify($data['name'])]);

        return response()->json(['success' => true, 'message' => 'برچسب ایجاد شد.', 'data' => $row], 201);
    }

    public function deleteTag(Request $request, $id)
    {
        $row = ArticleTag::find($id);
        if (! $row) {
            throw new AppError('برچسب یافت نشد.', 404);
        }
        $row->delete();

        return response()->json(['success' => true, 'message' => 'برچسب حذف شد.']);
    }

    /* ================= Articles ================= */

    public function listArticles(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Article::query();
        $isManager = $request->user()->role === Constants::ROLES['admin'] || $request->user()->role === Constants::ROLES['teacher'];
        if (! $isManager) {
            $query->where('status', 'published');
        } elseif ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->query('categoryId')) {
            $query->where('category_id', $request->query('categoryId'));
        }
        if ($request->query('featured') === 'true') {
            $query->where('is_featured', true);
        }
        if ($request->query('authorId')) {
            $query->where('author_id', $request->query('authorId'));
        }
        if ($request->query('q')) {
            $query->where(function (Builder $q) use ($request) {
                $q->where('title', 'like', '%'.$request->query('q').'%')
                    ->orWhere('excerpt', 'like', '%'.$request->query('q').'%');
            });
        }
        if ($request->query('tagId')) {
            $query->whereHas('tags', fn ($q) => $q->where('article_tags.id', $request->query('tagId')));
        }

        if ($request->query('sort') === 'trending') {
            $query->orderByDesc('view_count');
        } elseif ($request->query('sort') === 'oldest') {
            $query->orderBy('published_at');
        } else {
            $query->orderByDesc($request->query('featured') === 'true' ? 'updated_at' : 'published_at');
        }

        $count = (clone $query)->count();
        $rows = $query->with($this->articleIncludes())->offset($offset)->limit($limit)->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function getArticle(Request $request, $id = null, $slug = null)
    {
        $query = Article::query();
        if ($slug) {
            $query->where('slug', $slug);
        } else {
            $query->where('id', $id);
        }
        $article = $query->with($this->articleIncludes())->first();
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        if ($article->status !== 'published'
            && ($request->user()->role === Constants::ROLES['student'] || $request->user()->role === Constants::ROLES['parent'])) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        if ($article->status === 'published' && (string) $article->author_id !== (string) $request->user()->id) {
            $article->increment('view_count');
        }
        $bookmarked = ArticleBookmark::where('article_id', $article->id)->where('user_id', $request->user()->id)->exists();
        $myReaction = ArticleReaction::where('article_id', $article->id)->where('user_id', $request->user()->id)->first();
        $reactionRows = ArticleReaction::selectRaw('reaction, COUNT(*) as count')
            ->where('article_id', $article->id)
            ->groupBy('reaction')
            ->pluck('count', 'reaction');
        $reactionCounts = [];
        foreach ($reactionRows as $reaction => $count) {
            $reactionCounts[$reaction] = (int) $count;
        }

        $arr = $article->toArray();
        $arr['bookmarked'] = $bookmarked;
        $arr['myReaction'] = $myReaction ? $myReaction->reaction : null;
        $arr['reactionCounts'] = $reactionCounts;

        return response()->json(['success' => true, 'data' => $arr]);
    }

    public function createArticle(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:200',
            'excerpt' => 'nullable|string|max:500',
            'content' => 'nullable|array',
            'coverImage' => 'nullable|string|max:255',
            'categoryId' => 'nullable|integer',
            'status' => 'nullable|in:draft,published,scheduled,archived',
            'scheduledAt' => 'nullable|date',
            'isFeatured' => 'nullable|boolean',
            'isCommentable' => 'nullable|boolean',
            'tagIds' => 'nullable|array',
            'tagIds.*' => 'integer',
        ]);

        $status = $data['status'] ?? 'draft';
        $article = Article::create([
            'title' => $data['title'],
            'excerpt' => $data['excerpt'] ?? null,
            'content' => $data['content'] ?? [],
            'cover_image' => $data['coverImage'] ?? null,
            'category_id' => $data['categoryId'] ?? null,
            'author_id' => $request->user()->id,
            'reading_time' => $this->estimateReadingTime($data['content'] ?? []),
            'slug' => $this->uniqueSlug($data['title']),
            'status' => $status,
            'scheduled_at' => $data['scheduledAt'] ?? null,
            'published_at' => $status === 'published' ? now() : null,
            'is_featured' => $data['isFeatured'] ?? false,
            'is_commentable' => $data['isCommentable'] ?? true,
        ]);
        if (! empty($data['tagIds'])) {
            $article->tags()->attach($data['tagIds']);
        }
        AuditLogger::log($request, 'article.create', 'Article', $article->id, ['title' => $article->title]);

        return response()->json(['success' => true, 'message' => 'مقاله ایجاد شد.', 'data' => $article], 201);
    }

    public function updateArticle(Request $request, $id)
    {
        $article = Article::find($id);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $this->assertCanEditArticle($request, $article);

        ArticleRevision::create([
            'article_id' => $article->id,
            'title' => $article->title,
            'content' => $article->content,
            'revision_by' => $request->user()->id,
        ]);

        $data = $this->body([
            'title' => 'sometimes|string|max:200',
            'excerpt' => 'nullable|string|max:500',
            'content' => 'nullable|array',
            'coverImage' => 'nullable|string|max:255',
            'categoryId' => 'nullable|integer',
            'status' => 'nullable|in:draft,published,scheduled,archived',
            'scheduledAt' => 'nullable|date',
            'isFeatured' => 'nullable|boolean',
            'isCommentable' => 'nullable|boolean',
            'tagIds' => 'nullable|array',
            'tagIds.*' => 'integer',
        ]);

        $next = [];
        foreach (['excerpt', 'cover_image', 'category_id', 'is_featured', 'is_commentable'] as $f) {
            if (array_key_exists($f, $data)) {
                $next[$f] = $data[$f];
            }
        }
        if (isset($data['title'])) {
            $next['title'] = $data['title'];
            if ($data['title'] !== $article->title) {
                $next['slug'] = $this->uniqueSlug($data['title'], $article->id);
            }
        }
        if (array_key_exists('content', $data)) {
            $next['content'] = $data['content'];
            $next['reading_time'] = $this->estimateReadingTime($data['content']);
        }
        if (isset($data['status'])) {
            $next['status'] = $data['status'];
            if ($data['status'] === 'published' && $article->status !== 'published') {
                $next['published_at'] = now();
            }
        }
        if (array_key_exists('scheduledAt', $data)) {
            $next['scheduled_at'] = $data['scheduledAt'] ?: null;
        }
        $article->update($next);

        if (array_key_exists('tagIds', $data)) {
            $article->tags()->sync($data['tagIds'] ?? []);
        }
        AuditLogger::log($request, 'article.update', 'Article', $article->id);

        return response()->json(['success' => true, 'message' => 'مقاله به‌روزرسانی شد.', 'data' => $article]);
    }

    public function publishArticle(Request $request, $id)
    {
        $article = Article::find($id);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $this->assertCanEditArticle($request, $article);
        $article->update(['status' => 'published', 'published_at' => now(), 'scheduled_at' => null]);
        AuditLogger::log($request, 'article.publish', 'Article', $article->id);

        return response()->json(['success' => true, 'message' => 'مقاله منتشر شد.', 'data' => $article]);
    }

    public function archiveArticle(Request $request, $id)
    {
        $article = Article::find($id);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $this->assertCanEditArticle($request, $article);
        $article->update(['status' => 'archived']);
        AuditLogger::log($request, 'article.archive', 'Article', $article->id);

        return response()->json(['success' => true, 'message' => 'مقاله بایگانی شد.', 'data' => $article]);
    }

    public function deleteArticle(Request $request, $id)
    {
        $article = Article::find($id);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $article->delete();
        AuditLogger::log($request, 'article.delete', 'Article', $id);

        return response()->json(['success' => true, 'message' => 'مقاله حذف شد.']);
    }

    public function listRevisions(Request $request, $id)
    {
        $article = Article::find($id);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $this->assertCanEditArticle($request, $article);
        $revisions = ArticleRevision::with('author:id,first_name,last_name')
            ->where('article_id', $article->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'data' => $revisions]);
    }

    /* ================= Comments ================= */

    public function listComments(Request $request, $articleId)
    {
        $article = Article::find($articleId);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $query = ArticleComment::with('user:id,first_name,last_name')->where('article_id', $article->id);
        if ($request->user()->role !== Constants::ROLES['admin']) {
            $query->where('is_approved', true);
        }
        $rows = $query->orderByDesc('created_at')->limit(200)->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createComment(Request $request, $articleId)
    {
        $data = $this->body(['content' => 'required|string|max:2000']);
        $article = Article::find($articleId);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        if (! $article->is_commentable) {
            throw new AppError('نظرات برای این مقاله غیرفعال است.', 403);
        }
        $comment = ArticleComment::create([
            'article_id' => $article->id,
            'user_id' => $request->user()->id,
            'content' => $data['content'],
            'is_approved' => $request->user()->role === Constants::ROLES['admin'],
        ]);
        AuditLogger::log($request, 'articleComment.create', 'ArticleComment', $comment->id);

        return response()->json(['success' => true, 'message' => 'نظر ثبت شد.', 'data' => $comment], 201);
    }

    public function moderateComment(Request $request, $id)
    {
        $data = $this->body(['content' => 'nullable|string|max:2000', 'isApproved' => 'required|boolean']);
        $comment = ArticleComment::find($id);
        if (! $comment) {
            throw new AppError('نظر یافت نشد.', 404);
        }
        $comment->update(['is_approved' => $data['isApproved'] !== false]);
        AuditLogger::log($request, 'articleComment.moderate', 'ArticleComment', $comment->id);

        return response()->json(['success' => true, 'message' => 'نظر به‌روزرسانی شد.', 'data' => $comment]);
    }

    public function deleteComment(Request $request, $id)
    {
        $comment = ArticleComment::find($id);
        if (! $comment) {
            throw new AppError('نظر یافت نشد.', 404);
        }
        $comment->delete();
        AuditLogger::log($request, 'articleComment.delete', 'ArticleComment', $id);

        return response()->json(['success' => true, 'message' => 'نظر حذف شد.']);
    }

    /* ================= Bookmarks ================= */

    public function toggleBookmark(Request $request, $articleId)
    {
        $article = Article::find($articleId);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $existing = ArticleBookmark::where('article_id', $article->id)->where('user_id', $request->user()->id)->first();
        if ($existing) {
            $existing->delete();

            return response()->json(['success' => true, 'message' => 'از نشان‌ها حذف شد.', 'data' => ['bookmarked' => false]]);
        }
        ArticleBookmark::create(['article_id' => $article->id, 'user_id' => $request->user()->id]);

        return response()->json(['success' => true, 'message' => 'به نشان‌ها اضافه شد.', 'data' => ['bookmarked' => true]], 201);
    }

    public function myBookmarks(Request $request)
    {
        $rows = ArticleBookmark::with(['article' => fn ($q) => $q->with($this->articleIncludes())])
            ->where('user_id', $request->user()->id)
            ->whereHas('article', fn ($q) => $q->where('status', 'published'))
            ->orderByDesc('created_at')
            ->get()
            ->pluck('article');

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* ================= Reactions ================= */

    public function toggleReaction(Request $request, $articleId)
    {
        $data = $this->body(['reaction' => 'nullable|in:like,love,useful,wow']);
        $article = Article::find($articleId);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $reaction = $data['reaction'] ?? 'like';
        $existing = ArticleReaction::where('article_id', $article->id)->where('user_id', $request->user()->id)->first();
        if ($existing && $existing->reaction === $reaction) {
            $existing->delete();

            return response()->json(['success' => true, 'message' => 'واکنش حذف شد.', 'data' => ['reaction' => null]]);
        }
        if ($existing) {
            $existing->update(['reaction' => $reaction]);

            return response()->json(['success' => true, 'message' => 'واکنش به‌روزرسانی شد.', 'data' => ['reaction' => $reaction]]);
        }
        ArticleReaction::create(['article_id' => $article->id, 'user_id' => $request->user()->id, 'reaction' => $reaction]);

        return response()->json(['success' => true, 'message' => 'واکنش ثبت شد.', 'data' => ['reaction' => $reaction]], 201);
    }

    public function relatedArticles(Request $request, $id)
    {
        $article = Article::with('tags')->find($id);
        if (! $article) {
            throw new AppError('مقاله یافت نشد.', 404);
        }
        $tagIds = $article->tags->pluck('id')->all();
        $articleIds = [];
        if ($tagIds) {
            $articleIds = \DB::table('article_tag_links')->whereIn('tag_id', $tagIds)->pluck('article_id')->unique()->all();
        }

        $query = Article::where('status', 'published')->where('id', '!=', $article->id)
            ->where(function ($q) use ($article, $articleIds) {
                $q->where('category_id', $article->category_id);
                if ($articleIds) {
                    $q->orWhereIn('id', $articleIds);
                }
            });
        $rows = $query->with($this->articleIncludes())->orderByDesc('view_count')->limit(6)->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function authorProfile(Request $request, $userId)
    {
        $author = User::select('id', 'first_name', 'last_name', 'email', 'avatar_url')->find($userId);
        if (! $author) {
            throw new AppError('نویسنده یافت نشد.', 404);
        }
        $articles = Article::with('category')->where('author_id', $author->id)->where('status', 'published')
            ->orderByDesc('published_at')->limit(50)->get();
        $totalViews = Article::where('author_id', $author->id)->where('status', 'published')->sum('view_count');

        return response()->json(['success' => true, 'data' => [
            'author' => $author,
            'articles' => $articles,
            'totalViews' => $totalViews ?: 0,
            'articleCount' => count($articles),
        ]]);
    }

    public function suggest(Request $request)
    {
        $data = $this->body([
            'title' => 'nullable|string|max:200',
            'content' => 'nullable|array',
        ]);
        $content = $data['content'] ?? [];
        $text = '';
        foreach ($content as $b) {
            if (is_string($b['text'] ?? null)) {
                $text .= ' '.$b['text'];
            } elseif (! empty($b['items']) && is_array($b['items'])) {
                $text .= ' '.implode(' ', $b['items']);
            }
        }
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        $stopWords = ['و', 'در', 'به', 'از', 'که', 'با', 'این', 'آن', 'را', 'برای', 'یک', 'هم', 'شود', 'می', 'های', 'است', 'تا', 'بر'];
        $freq = [];
        foreach (preg_split('/\s+/u', $text) ?: [] as $w) {
            $clean = str_replace(['،', '.', '؛', ':', '!', '؟', '(', ')'], '', $w);
            if (mb_strlen($clean) < 3 || in_array($clean, $stopWords, true)) {
                continue;
            }
            $freq[$clean] = ($freq[$clean] ?? 0) + 1;
        }
        arsort($freq);
        $topWords = array_slice(array_keys($freq), 0, 5);

        $title = trim($data['title'] ?? '');
        $suggestedTitle = mb_strlen($title) >= 5
            ? $title
            : (count($topWords) >= 2 ? $topWords[0].' '.$topWords[1] : ($topWords[0] ?? ''));
        $suggestedTags = array_slice($topWords, 0, 4);
        $suggestedExcerpt = mb_substr($text, 0, 180).(mb_strlen($text) > 180 ? '…' : '');

        return response()->json(['success' => true, 'data' => [
            'suggestedTitle' => $suggestedTitle,
            'suggestedTags' => $suggestedTags,
            'suggestedExcerpt' => $suggestedExcerpt,
        ]]);
    }

    /* ================= Analytics ================= */

    public function analytics(Request $request)
    {
        $total = Article::count();
        $published = Article::where('status', 'published')->count();
        $views = Article::sum('view_count') ?: 0;
        $byCategory = ArticleCategory::withCount('articles')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'count' => $c->articles_count]);
        $popular = Article::where('status', 'published')
            ->select('id', 'title', 'view_count', 'published_at')
            ->orderByDesc('view_count')
            ->limit(10)
            ->get();

        return response()->json(['success' => true, 'data' => [
            'total' => $total,
            'published' => $published,
            'views' => $views,
            'byCategory' => $byCategory,
            'popular' => $popular,
        ]]);
    }
}
