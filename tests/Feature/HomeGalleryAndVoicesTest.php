<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use Database\Seeders\ScholarshipSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 2026-12-05: the homepage photo gallery is a slideshow (the middle photo is the big one) and the
 * homepage shows "What students say" (the Contact page's approved shared feedback) under
 * "From first search to official application."
 */
class HomeGalleryAndVoicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_gallery_keeps_its_five_photos_for_the_slideshow(): void
    {
        $this->seed(ScholarshipSeeder::class);
        $html = $this->get('/')->assertOk()->getContent();

        // The static row stays in the HTML (works without JavaScript); bakr-home.js turns it into the slideshow.
        $this->assertSame(5, substr_count($html, 'class="bakr-gallery-card'));
        $this->assertSame(1, substr_count($html, 'bakr-gallery-featured'));
        $this->assertStringContainsString('js/bakr-home.js', $html);

        $js = file_get_contents(public_path('js/bakr-home.js'));
        $this->assertStringContainsString("classList.add('is-slideshow')", $js);
        $this->assertStringNotContainsString('bakr-gallery-toggle', $js);         // no Pause button (owner, 2026-12-05)
        $this->assertStringContainsString('prefers-reduced-motion', $js);         // no autoplay for reduced motion
        $css = file_get_contents(public_path('css/bakr-home.css'));
        $this->assertStringContainsString('.bakr-gallery-track.is-slideshow > .is-slot-2', $css);
    }

    public function test_the_homepage_shows_only_approved_shared_feedback_after_the_steps(): void
    {
        $this->seed(ScholarshipSeeder::class);
        ContactMessage::create(['topic' => 'feedback', 'name' => 'Lea Santos', 'email' => null, 'message' => 'Very helpful for my TES', 'rating' => 5, 'share_publicly' => true, 'approved_at' => now()]);
        ContactMessage::create(['topic' => 'feedback', 'name' => 'Ben Cruz', 'email' => null, 'message' => 'Not approved yet', 'rating' => 2, 'share_publicly' => true]);
        ContactMessage::create(['topic' => 'feedback', 'name' => 'Ana Reyes', 'email' => null, 'message' => 'Private note', 'rating' => 4, 'share_publicly' => false, 'approved_at' => now()]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="student-voices"', $html);
        $this->assertStringContainsString('What students say', $html);
        $this->assertStringContainsString('Very helpful for my TES', $html);
        $this->assertStringContainsString('>Lea<', $html);                       // first name only
        $this->assertStringNotContainsString('Not approved yet', $html);
        $this->assertStringNotContainsString('Private note', $html);
        $this->assertStringContainsString('css/bakr-voices.css', $html);

        // Placed right under "From first search to official application." (#process), before the FAQs.
        $process = strpos($html, 'id="process"');
        $voices = strpos($html, 'id="student-voices"');
        $faqs = strpos($html, 'id="faqs"');
        $this->assertTrue($process < $voices && $voices < $faqs);
    }

    public function test_no_section_without_approved_feedback_and_the_contact_page_still_shows_it(): void
    {
        $this->seed(ScholarshipSeeder::class);
        $this->get('/')->assertOk()->assertDontSee('id="student-voices"', false)->assertDontSee('What students say');

        ContactMessage::create(['topic' => 'feedback', 'name' => 'Lea Santos', 'email' => 'lea@example.test', 'message' => 'Very helpful for my TES', 'rating' => 5, 'share_publicly' => true, 'approved_at' => now()]);
        // Shared feedback is shown on the homepage only, as a carousel; the Contact page no longer lists it.
        $this->get('/')->assertSee('data-voices-track', false)->assertSee('js/bakr-voices.js', false);
        $this->get('/contact')->assertOk()
            ->assertDontSee('What students say')
            ->assertDontSee('Very helpful for my TES')
            ->assertDontSee('css/bakr-voices.css', false);
    }
}
