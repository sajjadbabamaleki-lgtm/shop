<?php

namespace Tests\Feature;

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The article inbox: an article reaches the shop without a deploy, and the
 * door is closed to anybody without the token and to anything but a new,
 * scheduled article.
 */
class ArticleInboxTest extends TestCase
{
    use RefreshDatabase;

    private function article(array $over = []): array
    {
        return array_merge([
            'slug' => 'مقاله-آزمایشی-صندوق',
            'title' => 'مقالهٔ آزمایشی',
            'excerpt' => 'خلاصه',
            'body' => "پاراگراف اول\n\nپاراگراف دوم",
            'tags' => ['کتونی'],
            'shop_links' => [['label' => 'کتونی‌ها', 'path' => '/categories/sneaker']],
            'published_at' => now()->addDay()->toIso8601String(),
        ], $over);
    }

    private function send(array $body, ?string $token = 'secret')
    {
        return $this->postJson('/api/articles/inbox', $body, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.article_inbox.token' => 'secret']);
    }

    public function test_a_scheduled_article_arrives_and_waits_for_its_day(): void
    {
        $this->send($this->article())->assertCreated()->assertJson(['status' => 'published']);

        $article = Article::where('slug', 'مقاله-آزمایشی-صندوق')->firstOrFail();
        $this->assertTrue($article->published_at->isFuture());
        $this->assertSame(0, Article::published()->where('id', $article->id)->count());
        $this->assertSame('/categories/sneaker', $article->shop_links[0]['path']);
    }

    public function test_without_a_date_it_is_a_draft(): void
    {
        $this->send($this->article(['published_at' => null]))->assertCreated()->assertJson(['status' => 'draft']);
    }

    public function test_no_token_configured_means_no_door(): void
    {
        config(['services.article_inbox.token' => null]);
        $this->send($this->article())->assertNotFound();
        $this->assertSame(0, Article::where('slug', 'مقاله-آزمایشی-صندوق')->count());
    }

    public function test_a_wrong_or_missing_token_is_refused(): void
    {
        $this->send($this->article(), 'wrong')->assertUnauthorized();
        $this->send($this->article(), null)->assertUnauthorized();
        $this->assertSame(0, Article::where('slug', 'مقاله-آزمایشی-صندوق')->count());
    }

    public function test_it_never_overwrites_an_article_the_shop_may_have_edited(): void
    {
        $this->send($this->article())->assertCreated();
        Article::where('slug', 'مقاله-آزمایشی-صندوق')->update(['title' => 'ویرایش در پنل']);

        $this->send($this->article(['title' => 'نسخهٔ دوم']))->assertStatus(409);
        $this->assertSame('ویرایش در پنل', Article::where('slug', 'مقاله-آزمایشی-صندوق')->value('title'));
    }

    public function test_it_will_not_publish_into_the_past(): void
    {
        $this->send($this->article(['published_at' => now()->subHour()->toIso8601String()]))->assertStatus(422);
    }

    public function test_links_stay_on_the_shop(): void
    {
        $this->send($this->article(['shop_links' => [['label' => 'x', 'path' => 'https://elsewhere.example']]]))
            ->assertStatus(422);
    }

    public function test_it_is_outside_the_web_group(): void
    {
        $route = app('router')->getRoutes()->getByName('articles.inbox');
        $this->assertNotContains('web', $route->gatherMiddleware());
    }
}
