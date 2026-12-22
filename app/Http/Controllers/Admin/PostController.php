<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Post;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PostController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService) {}

    /**
     * The three states an article can be in, as the admin list filters
     * them. The keys are what the URL carries.
     *
     * @var array<string, string>
     */
    private const STATE_FILTERS = [
        'dang-hien' => 'Đang hiện',
        'len-lich' => 'Lên lịch',
        'ban-nhap' => 'Bản nháp',
    ];

    public function index(AdminListFilterRequest $request): View
    {
        $state = $request->string('trang-thai')->toString();

        $posts = Post::query()
            ->when($request->filled('search'), fn ($q) => $q->whereContains('title', (string) $request->string('search')))
            ->when($state === 'dang-hien', fn ($q) => $q->published())
            ->when($state === 'len-lich', fn ($q) => $q->scheduled())
            ->when($state === 'ban-nhap', fn ($q) => $q->where('status', 'draft'))
            // Scheduled articles first, so the editorial calendar is the
            // first thing the list answers: what goes out next, and when.
            ->orderByRaw('CASE WHEN status = ? AND published_at > ? THEN 0 ELSE 1 END', ['published', now()])
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->paginateToLastPage(15);

        $stateFilters = self::STATE_FILTERS;
        $activeState = array_key_exists($state, self::STATE_FILTERS) ? $state : null;

        return view('admin.posts.index', compact('posts', 'stateFilters', 'activeState'));
    }

    public function create(): View
    {
        return view('admin.posts.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        if ($request->hasFile('thumbnail')) {
            $image = $this->imageUploadService->store($request->file('thumbnail'), 'posts', 'thumbnail');
            $data['thumbnail'] = $image->url;
            $data['thumbnail_thumb'] = $image->thumbUrl;
        }

        $post = Post::create($data);

        return redirect()->route('admin.posts.edit', $post)->with('status', 'Đã tạo bài viết.');
    }

    public function edit(Post $post): View
    {
        return view('admin.posts.edit', compact('post'));
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $data = $this->validated($request, $post);
        $replacedThumbnails = [];

        if ($request->hasFile('thumbnail')) {
            $image = $this->imageUploadService->store($request->file('thumbnail'), 'posts', 'thumbnail');
            $data['thumbnail'] = $image->url;
            $data['thumbnail_thumb'] = $image->thumbUrl;
            $replacedThumbnails = [$post->thumbnail, $post->thumbnail_thumb];
        }

        $post->update($data);
        $this->imageUploadService->delete(...$replacedThumbnails);

        return redirect()->route('admin.posts.edit', $post)->with('status', 'Đã cập nhật bài viết.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();
        $this->imageUploadService->delete($post->thumbnail, $post->thumbnail_thumb);

        return redirect()->route('admin.posts.index')->with('status', 'Đã xoá bài viết.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Post $post = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'topic' => ['required', 'string', 'in:'.implode(',', array_keys(Post::TOPICS))],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['required', 'string', 'max:300'],
            'body' => ['required', 'string'],
            // Google cuts a title around 60 characters and a description
            // around 160, so the form refuses what would be truncated.
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:160'],
            'faqs' => ['nullable', 'array', 'max:6'],
            'faqs.*' => ['array'],
            'faqs.*.question' => ['nullable', 'string', 'max:200', 'required_with:faqs.*.answer'],
            'faqs.*.answer' => ['nullable', 'string', 'max:600', 'required_with:faqs.*.question'],
            'status' => ['required', 'in:draft,published'],
            // A MySQL TIMESTAMP ends in January 2038; later is a 500, not a date.
            'published_at' => ['nullable', 'date', 'before:2038-01-01'],
            'thumbnail' => ['nullable', ...ImageUploadService::RULE],
        ]);

        unset($data['thumbnail']);

        // Nullable fields the admin left empty are absent from the validated
        // data, so every optional key is normalised before it is used.
        $data['slug'] = $this->resolveSlug($data['slug'] ?? null, $data['title'], $post);
        $data['faqs'] = $this->cleanFaqs($data['faqs'] ?? []);
        $data['focus_keyword'] = $data['focus_keyword'] ?? null;
        $data['meta_title'] = $data['meta_title'] ?? null;
        $data['meta_description'] = $data['meta_description'] ?? null;
        $data['published_at'] = $data['published_at'] ?? null;

        // Publishing without picking a time means "now", otherwise the post
        // would count as scheduled-with-no-date and never surface.
        if ($data['status'] === 'published' && blank($data['published_at'])) {
            $data['published_at'] = $post?->published_at ?? now();
        }

        // The picker shows minutes only: the same minute sent back is the
        // saved time, not a new one with its seconds cut off.
        if ($post?->published_at && filled($data['published_at'])
            && Carbon::parse($data['published_at'])->format('Y-m-d H:i') === $post->published_at->format('Y-m-d H:i')) {
            $data['published_at'] = $post->published_at;
        }

        return $data;
    }

    /**
     * A slug is the article's permanent address: changing it throws away
     * whatever ranking and inbound links that address had earned. So an
     * existing post keeps its slug unless the admin typed a new one by
     * hand, and a new post derives one from the title.
     */
    private function resolveSlug(?string $submitted, string $title, ?Post $post): string
    {
        if (blank($submitted) && $post) {
            return $post->slug;
        }

        // Str::slug keeps only Latin letters and digits, so '???' or a title
        // in emoji gives '' — and an empty slug breaks every link to the post.
        // Cut short enough that the '-xxxx' suffix below still fits the column.
        $slug = rtrim(substr(Str::slug($submitted ?: $title) ?: Str::slug($title), 0, 240), '-')
            ?: 'bai-viet-'.Str::lower(Str::random(6));

        if ($post && $post->slug === $slug) {
            return $slug;
        }

        return Post::where('slug', $slug)->whereKeyNot($post?->getKey())->exists()
            ? $slug.'-'.Str::lower(Str::random(4))
            : $slug;
    }

    /**
     * Drop the rows the admin left blank — the form always posts its three
     * FAQ rows, filled in or not.
     *
     * @param  array<int, array{question?: string|null, answer?: string|null}>  $faqs
     * @return list<array{question: string, answer: string}>|null
     */
    private function cleanFaqs(array $faqs): ?array
    {
        $cleaned = array_values(array_map(
            // Scrubbed: broken UTF-8 cannot be stored as JSON.
            fn (array $faq) => ['question' => trim(mb_scrub($faq['question'])), 'answer' => trim(mb_scrub($faq['answer']))],
            array_filter($faqs, fn (array $faq) => filled($faq['question'] ?? null) && filled($faq['answer'] ?? null))
        ));

        return $cleaned === [] ? null : $cleaned;
    }
}
