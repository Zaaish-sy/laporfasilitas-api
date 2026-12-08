<?php

namespace Tests\Feature;

use App\Models\Report;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReports;
use Tests\TestCase;

/** The moderation dashboard: session login, the review queue, and decisions taken from the form. */
class AdminDashboardTest extends TestCase
{
    use CreatesReports, DatabaseMigrations;

    private const PASSWORD = 'StrongPass123!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    // --- Access ---------------------------------------------------------------------------

    public function test_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/terbit')->assertRedirect(route('admin.login'));
    }

    public function test_login_page_is_shown_to_guests(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Masuk ke dashboard');
    }

    public function test_admin_can_sign_in_and_land_on_the_queue(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->post('/admin/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.queue'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_volunteer_can_sign_in(): void
    {
        $volunteer = $this->createUserWithRole('volunteer');

        $this->post('/admin/login', ['email' => $volunteer->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.queue'));

        $this->assertAuthenticatedAs($volunteer);
    }

    public function test_regular_user_and_wrong_password_get_the_same_refusal(): void
    {
        $user = $this->createUserWithRole('user');
        $admin = $this->createUserWithRole('admin');

        $this->post('/admin/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/admin/login', ['email' => 'nobody@example.test', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $message = 'Email atau password tidak sesuai, atau akun ini tidak punya akses ke dashboard.';
        $this->assertSame($message, session('errors')->first('email'));
    }

    public function test_login_is_rate_limited(): void
    {
        $email = 'limit-' . uniqid() . '@example.test';

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->post('/admin/login', ['email' => $email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->post('/admin/login', ['email' => $email, 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_sign_out_ends_the_session(): void
    {
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)->post('/admin/logout')->assertRedirect(route('admin.login'));

        $this->assertGuest();
    }

    public function test_api_still_answers_json_when_unauthenticated_without_an_accept_header(): void
    {
        $this->get('/api/v1/me/reports')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    // --- Lists ----------------------------------------------------------------------------

    public function test_queue_lists_only_reports_waiting_for_review(): void
    {
        $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState());
        $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);

        $this->actingAs($this->createUserWithRole('admin'))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Menunggu moderasi')
            ->assertDontSee('Sudah terbit');
    }

    public function test_published_tab_lists_only_published_reports(): void
    {
        $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState());
        $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);

        $this->actingAs($this->createUserWithRole('admin'))
            ->get('/admin/terbit')
            ->assertOk()
            ->assertSee('Sudah terbit')
            ->assertDontSee('Menunggu moderasi');
    }

    public function test_report_text_is_escaped_not_run_as_html(): void
    {
        $this->createReportWithOwner('<script>alert(1)</script>', -0.5022, 117.1537, $this->unpublishedState());

        $this->actingAs($this->createUserWithRole('admin'))
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    // --- Decision buttons by role ---------------------------------------------------------

    public function test_admin_sees_decision_buttons_and_volunteer_only_recommendations(): void
    {
        $report = $this->pendingReport();

        $this->actingAs($this->createUserWithRole('admin'))
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('Setujui dan terbitkan')
            ->assertSee('Minta revisi')
            ->assertDontSee('Rekomendasikan setujui');

        $this->actingAs($this->createUserWithRole('volunteer'))
            ->get(route('admin.reports.show', $report))
            ->assertOk()
            ->assertSee('Rekomendasikan setujui')
            ->assertDontSee('Setujui dan terbitkan');
    }

    public function test_hide_is_offered_only_for_a_published_report(): void
    {
        [$published] = $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.reports.show', $published))
            ->assertSee('Sembunyikan dari publik')
            ->assertDontSee('Setujui dan terbitkan');

        $this->get(route('admin.reports.show', $this->pendingReport()))
            ->assertDontSee('Sembunyikan dari publik');
    }

    // --- Decisions ------------------------------------------------------------------------

    public function test_admin_approval_publishes_the_report_and_writes_history_and_audit(): void
    {
        $report = $this->pendingReport();
        $admin = $this->createUserWithRole('admin');

        $this->actingAs($admin)
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'approve',
                'notes' => 'Foto dan lokasi sesuai.',
                'expected_version' => $this->versionOf($report),
            ])
            ->assertRedirect(route('admin.queue'))
            ->assertSessionHas('status');

        $fresh = $report->fresh();
        $this->assertSame('approved', $fresh->moderation_status);
        $this->assertSame('published', $fresh->publication_status);
        $this->assertDatabaseHas('moderation_reviews', [
            'report_id' => $report->id,
            'reviewer_id' => $admin->id,
            'decision' => 'approve',
        ]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $report->id]);
    }

    public function test_rejection_without_notes_is_refused_and_changes_nothing(): void
    {
        $report = $this->pendingReport();

        $this->actingAs($this->createUserWithRole('admin'))
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'reject',
                'notes' => '',
                'expected_version' => $this->versionOf($report),
            ])
            ->assertSessionHasErrors('notes');

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
    }

    public function test_a_form_opened_before_the_report_changed_is_refused(): void
    {
        $report = $this->pendingReport();

        $this->actingAs($this->createUserWithRole('admin'))
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'approve',
                'expected_version' => $this->versionOf($report) + 1,
            ])
            ->assertRedirect(route('admin.reports.show', $report))
            ->assertSessionHas('error');

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
        $this->assertDatabaseMissing('moderation_reviews', ['report_id' => $report->id]);
    }

    public function test_a_decision_the_status_does_not_allow_is_refused(): void
    {
        $report = $this->pendingReport();

        $this->actingAs($this->createUserWithRole('admin'))
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'hide',
                'expected_version' => $this->versionOf($report),
            ])
            ->assertRedirect(route('admin.reports.show', $report))
            ->assertSessionHas('error');

        $this->assertSame('unpublished', $report->fresh()->publication_status);
    }

    public function test_admin_can_hide_a_published_report_and_returns_to_the_published_tab(): void
    {
        [$report] = $this->createReportWithOwner('Sudah terbit', -0.5022, 117.1537);

        $this->actingAs($this->createUserWithRole('admin'))
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'hide',
                'expected_version' => $this->versionOf($report),
            ])
            ->assertRedirect(route('admin.published'));

        $this->assertSame('hidden', $report->fresh()->publication_status);
    }

    public function test_volunteer_can_recommend_but_not_approve(): void
    {
        $report = $this->pendingReport();
        $volunteer = $this->createUserWithRole('volunteer');

        $this->actingAs($volunteer)
            ->post(route('admin.reports.moderation', $report), [
                'decision' => 'recommend_approve',
                'notes' => 'Tampak valid.',
                'expected_version' => $this->versionOf($report),
            ])
            ->assertRedirect(route('admin.queue'));

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
        $this->assertDatabaseHas('moderation_reviews', [
            'report_id' => $report->id,
            'reviewer_id' => $volunteer->id,
            'decision' => 'recommend_approve',
        ]);

        $this->post(route('admin.reports.moderation', $report), [
            'decision' => 'approve',
            'expected_version' => $this->versionOf($report),
        ])->assertForbidden();

        $this->assertSame('pending_review', $report->fresh()->moderation_status);
    }

    public function test_regular_user_cannot_open_the_dashboard(): void
    {
        $report = $this->pendingReport();
        $user = $this->createUserWithRole('user');

        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->get(route('admin.reports.show', $report))->assertForbidden();
        $this->post(route('admin.reports.moderation', $report), [
            'decision' => 'approve',
            'expected_version' => $this->versionOf($report),
        ])->assertForbidden();
    }

    // --- Photos ---------------------------------------------------------------------------

    public function test_moderator_can_load_a_report_photo_and_a_regular_user_cannot(): void
    {
        config(['laporfasilitas.media_disk' => 'local']);
        Storage::fake('local');

        [$report, $image] = $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState());
        Storage::disk('local')->put($image->mediaFile->storage_key, 'jpeg-bytes');
        $url = route('admin.media.show', $image->media_file_id);

        $this->actingAs($this->createUserWithRole('admin'))->get($url)->assertOk();
        $this->actingAs($this->createUserWithRole('user'))->get($url)->assertForbidden();
    }

    /** A model returned by create() lacks the defaults the database filled in, so read the version back. */
    private function versionOf(Report $report): int
    {
        return (int) $report->fresh()->version;
    }
    private function pendingReport(): Report
    {
        return $this->createReportWithOwner('Menunggu moderasi', -0.5022, 117.1537, $this->unpublishedState())[0];
    }
}
