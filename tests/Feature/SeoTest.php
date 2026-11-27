<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_home_has_canonical_open_graph_and_structured_data(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<link rel="canonical"', false)
            ->assertSee('og:image', false)
            ->assertSee('twitter:card', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('<meta name="robots" content="index,follow">', false);
    }

    public function test_faq_page_contains_faq_structured_data(): void
    {
        $this->get(route('faq'))
            ->assertOk()
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"mainEntity"', false);
    }

    public function test_sitemap_lists_public_pages(): void
    {
        $response = $this->get(route('sitemap'));

        $response->assertOk()
            ->assertSee('<urlset', false)
            ->assertSee(route('home'), false)
            ->assertSee(route('developers'), false)
            ->assertSee(route('pricing'), false);
    }

    public function test_payment_pages_are_noindexed(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }

    public function test_error_pages_are_noindexed(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }
}
