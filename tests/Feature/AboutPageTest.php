<?php

namespace Tests\Feature;

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\ScholarshipMatch;
use App\Models\User;
use App\Services\PublicAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * About page (2026-11-21): the matching chart counts every outcome, no team section (removed 2026-12-03), no graduate stories,
 * and the star-rating feedback form (stored as contact_messages topic feedback).
 */
class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge([
            'rating' => 4, 'aspects' => ['matching', 'mobile'],
            'name' => 'Ana Reyes', 'message' => 'The matching was clear.',
        ], $over);
    }

    public function test_the_page_shows_the_analytics_board_and_no_team_or_placeholders(): void
    {
        $this->get('/about')->assertOk()
            // Analytics board (owner, 2026-12-03): two rows only; row 2 = scholarships matched most · campus · programs.
            // No year-level chart and no outcome gauge; the team section is gone.
            ->assertSee('class="bk-ins-row is-3"', false)
            ->assertSee('Scholarships students match most')->assertSee('Most common programs')
            ->assertDontSee('By year level')->assertDontSee('bk-gauge', false)
            ->assertDontSee('The people behind BAKR')
            ->assertDontSee('images/img/team/member-3.jpg', false)
            ->assertDontSee('Scholars who made it')
            ->assertDontSee('We will add the details here.')
            ->assertDontSee('Full name')
            ->assertSee('id="feedbackForm"', false)
            ->assertSee(route('about.feedback'), false);
    }

    public function test_feedback_with_stars_is_saved_and_emailed(): void
    {
        Mail::fake();
        $this->post('/about/feedback', $this->payload(['share_publicly' => '1']))
            ->assertRedirect(route('about').'#feedback')->assertSessionHas('feedback_sent');

        $m = ContactMessage::sole();
        $this->assertSame('feedback', $m->topic);
        $this->assertSame(4, (int) $m->rating);
        $this->assertSame(['matching', 'mobile'], $m->aspects);
        $this->assertTrue($m->share_publicly);
        $this->assertNull($m->approved_at);   // never public until the BAKR team approves it
        Mail::assertSent(ContactMessageReceived::class);
        $this->assertNotNull($m->emailed_at);
    }

    public function test_the_comment_is_optional_but_the_rating_is_not(): void
    {
        Mail::fake();
        $this->post('/about/feedback', $this->payload(['rating' => null]))->assertSessionHasErrors('rating');
        $this->post('/about/feedback', $this->payload(['rating' => 6]))->assertSessionHasErrors('rating');
        $this->post('/about/feedback', $this->payload(['aspects' => ['hacking']]))->assertSessionHasErrors('aspects.0');
        $this->post('/about/feedback', $this->payload(['name' => str_repeat('a', 81)]))->assertSessionHasErrors('name')
            ->assertRedirect(route('about').'#feedback');
        $this->assertDatabaseCount('contact_messages', 0);

        $this->post('/about/feedback', $this->payload(['message' => '', 'aspects' => []]))->assertSessionHas('feedback_sent');
        $m = ContactMessage::sole();
        $this->assertSame('', $m->message);
        $this->assertNull($m->aspects);
    }

    public function test_feedback_asks_no_email_and_the_name_is_optional(): void
    {
        $this->get('/about')->assertOk()
            ->assertSee('id="fbName"', false)
            ->assertDontSee('id="fbEmail"', false)
            ->assertDontSee('name="email"', false);

        Mail::fake();
        // A given name is kept; no e-mail is stored even if one is sent anyway.
        $this->post('/about/feedback', $this->payload(['email' => 'ana@example.com']))->assertSessionHas('feedback_sent');
        $named = ContactMessage::sole();
        $this->assertSame('Ana Reyes', $named->name);
        $this->assertNull($named->email);
        Mail::assertSent(ContactMessageReceived::class, fn ($mail) => $mail->envelope()->replyTo === []);
        $this->assertNotNull($named->emailed_at);   // the notice to the BAKR team still goes out without a Reply-To
    }

    public function test_feedback_without_a_name_is_numbered_anonymous(): void
    {
        Mail::fake();
        $this->post('/about/feedback', $this->payload(['name' => '']))->assertSessionHas('feedback_sent');
        $this->post('/about/feedback', $this->payload(['name' => '   ']))->assertSessionHas('feedback_sent');
        $this->post('/about/feedback', $this->payload(['name' => 'Ben']))->assertSessionHas('feedback_sent');
        $this->post('/about/feedback', $this->payload(['name' => null]))->assertSessionHas('feedback_sent');

        $this->assertSame(
            ['Anonymous001', 'Anonymous002', 'Ben', 'Anonymous003'],
            ContactMessage::orderBy('id')->pluck('name')->all(),
        );
    }

    public function test_honeypot_stores_nothing(): void
    {
        Mail::fake();
        $this->post('/about/feedback', $this->payload(['website' => 'http://spam']))->assertSessionHas('feedback_sent');
        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingSent();
    }

    public function test_only_approved_shared_ratings_are_summarised(): void
    {
        ContactMessage::create(['topic' => 'feedback', 'name' => 'Ben Cruz', 'email' => 'b@x.com', 'message' => 'Not approved yet', 'rating' => 1, 'share_publicly' => true]);
        ContactMessage::create(['topic' => 'feedback', 'name' => 'Lea Santos', 'email' => 'l@x.com', 'message' => 'Very helpful for my TES', 'rating' => 5, 'share_publicly' => true, 'approved_at' => now()]);

        $this->get('/about')->assertOk()
            ->assertSee('Very helpful for my TES')->assertSee('From 1 shared rating')
            ->assertDontSee('Not approved yet')->assertDontSee('l@x.com');
    }

    public function test_shares_are_exact_and_add_up_to_100_and_empty_groups_have_no_row(): void
    {
        $service = app(PublicAnalyticsService::class);
        $rows = $service->prepare(['A' => 1, 'B' => 1, 'C' => 1, 'Zero' => 0]);

        $this->assertSame(['A', 'B', 'C'], array_column($rows, 'label'));   // no row for a group with no data
        $this->assertSame(100, array_sum(array_column($rows, 'percent')));          // 34 + 33 + 33, never 99
        $this->assertSame(100, array_sum(array_column($service->prepare(['X' => 7, 'Y' => 5, 'Z' => 2, 'W' => 1]), 'percent')));
        $this->assertSame([], $service->prepare([]));
    }

    public function test_scholarships_matched_most_counts_only_active_scholarships(): void
    {
        $base = ['sector' => 'private', 'provider' => 'p', 'overview' => 'x', 'benefits' => [], 'documents' => [], 'rules' => []];
        $active = Scholarship::forceCreate($base + ['slug' => 'a', 'name' => 'Active A', 'is_active' => true]);
        $inactive = Scholarship::forceCreate($base + ['slug' => 'b', 'name' => 'Old B', 'is_active' => false]);

        foreach (range(1, 12) as $i) {
            $user = User::forceCreate(['name' => "S$i", 'email' => "s$i@example.test", 'password' => 'x', 'role' => 'student', 'status' => 'active']);
            $app = ScholarshipApplication::forceCreate(['user_id' => $user->id, 'answers' => [], 'is_current' => true, 'version' => 1]);
            // 10 of 12 profiles are eligible or nearly eligible for A; all 12 are eligible for the inactive B.
            $status = $i <= 5 ? 'eligible' : ($i <= 10 ? 'possible' : 'not_eligible');
            ScholarshipMatch::forceCreate(['scholarship_application_id' => $app->id, 'scholarship_id' => $active->id, 'status' => $status, 'score' => 0, 'checks' => []]);
            ScholarshipMatch::forceCreate(['scholarship_application_id' => $app->id, 'scholarship_id' => $inactive->id, 'status' => 'eligible', 'score' => 0, 'checks' => []]);
        }

        $charts = app(PublicAnalyticsService::class)->summary()['charts'];
        $rows = collect($charts['top_scholarships']['rows'])->keyBy('label');

        $this->assertArrayNotHasKey('outcomes', $charts);            // the outcome chart was removed (2026-12-03)
        $this->assertArrayNotHasKey('year_levels', $charts);
        $this->assertSame(['AA'], $rows->keys()->all());           // short code of Active A; the inactive Old B is left out
        $this->assertSame(10, $rows['AA']['count']);
        $this->assertSame(83, $rows['AA']['percent']);        // share of ALL 12 profiles
        $this->get('/about')->assertOk()->assertSee('Scholarships students match most');
    }
}
