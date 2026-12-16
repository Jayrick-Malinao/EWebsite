<?php

namespace Tests\Feature;

use App\Jobs\SendAnnouncementSms;
use App\Models\Announcement;
use App\Models\Resident;
use App\Models\User;
use App\Notifications\AnnouncementPublishedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AnnouncementPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'services.unisms.enabled' => true,
            'services.unisms.secret_key' => 'test-secret',
            'services.unisms.sender_id' => 'TEST',
            'queue.default' => 'sync',
        ]);
    }

    public function test_one_click_publishes_notifies_and_queues_sms_without_blocking(): void
    {
        $this->freezeTime();
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $worker = User::factory()->create(['role' => 'Health Worker', 'status' => 'active']);
        $other = User::factory()->create(['role' => 'Resident', 'status' => 'active']);
        $resident = $this->resident();

        $response = $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident));

        $announcement = Announcement::query()->sole();
        $delivery = $announcement->smsDeliveries()->sole();
        $response->assertRedirect(route('announcements.show', $announcement))
            ->assertSessionHas('success', 'Announcement published successfully! SMS notifications are being processed.');
        $this->assertSame('Published', $announcement->status);
        $this->assertSame(now()->toDateTimeString(), $announcement->published_at->toDateTimeString());
        $this->assertSame('Prepared', $delivery->status);
        $this->assertNotNull($delivery->queue_token);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(AnnouncementPublishedNotification::class, $admin->notifications()->sole()->type);
        $this->assertSame(AnnouncementPublishedNotification::class, $worker->notifications()->sole()->type);
        $this->assertSame(0, $other->notifications()->count());
        Http::assertNothingSent();

        $page = $this->withoutVite()->get(route('announcements.show', $announcement))->assertOk();
        $page->assertSee('Announcement published successfully! SMS notifications are being processed.')
            ->assertSee('data-toast-type="success"', false)
            ->assertSee('>Sending</p>', false)
            ->assertDontSee(route('announcements.sms.send', $announcement));
    }

    #[TestWith([false, 'test-secret', 'TEST', 'Announcement published successfully, but SMS sending is currently disabled.'])]
    #[TestWith([true, '', 'TEST', 'Announcement published successfully, but SMS configuration is incomplete.'])]
    #[TestWith([true, 'test-secret', '', 'Announcement published successfully, but SMS configuration is incomplete.'])]
    public function test_disabled_or_unconfigured_sms_preserves_publication(bool $enabled, string $secret, string $sender, string $message): void
    {
        config(['services.unisms.enabled' => $enabled, 'services.unisms.secret_key' => $secret, 'services.unisms.sender_id' => $sender]);
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();

        $response = $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident));

        $announcement = Announcement::query()->sole();
        $response->assertRedirect(route('announcements.show', $announcement))->assertSessionHas('success', $message);
        $this->assertSame('Published', $announcement->status);
        $this->assertNull($announcement->smsDeliveries()->sole()->queue_token);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(1, $admin->notifications()->count());
        $this->withoutVite()->get(route('announcements.show', $announcement))
            ->assertOk()->assertSee($message)->assertSee('data-toast-type="success"', false);
        Http::assertNothingSent();
    }

    public function test_no_eligible_sms_recipients_still_publishes(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident(null);

        $response = $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident));

        $announcement = Announcement::query()->sole();
        $message = 'Announcement published successfully. No eligible SMS recipients were found.';
        $response->assertRedirect(route('announcements.show', $announcement))->assertSessionHas('success', $message);
        $this->assertSame('Published', $announcement->status);
        $this->assertSame(1, $announcement->recipients()->count());
        $this->assertSame(0, $announcement->smsDeliveries()->count());
        $this->assertDatabaseCount('jobs', 0);
        $this->withoutVite()->get(route('announcements.show', $announcement))
            ->assertOk()->assertSee($message)->assertSee('data-toast-type="success"', false);
        Http::assertNothingSent();
    }

    public function test_duplicate_form_submission_does_not_create_or_queue_again(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        $payload = $this->payload($resident);

        $this->actingAs($admin)->post(route('announcements.store'), $payload)->assertRedirect();
        $announcement = Announcement::query()->sole();
        $this->actingAs($admin)->post(route('announcements.store'), $payload)
            ->assertRedirect(route('announcements.show', $announcement))
            ->assertSessionHas('info', 'This announcement has already been published.');

        $this->assertDatabaseCount('announcements', 1);
        $this->assertDatabaseCount('announcement_sms_deliveries', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(1, $admin->notifications()->count());
        Http::assertNothingSent();
    }

    #[TestWith(['queue.connections.database.connection', 'missing-queue-connection'])]
    #[TestWith(['queue.connections.database.table', 'missing_queue_table'])]
    public function test_queue_failure_keeps_the_announcement_and_reports_the_problem(string $setting, string $value): void
    {
        config([$setting => $value]);
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();

        $response = $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident));

        $announcement = Announcement::query()->sole();
        $message = 'Announcement published successfully, but SMS processing could not be started.';
        $response->assertRedirect(route('announcements.show', $announcement))->assertSessionHas('warning', $message);
        $this->assertSame('Published', $announcement->status);
        $this->assertNull($announcement->smsDeliveries()->sole()->queue_token);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(1, $admin->notifications()->count());
        $this->withoutVite()->get(route('announcements.show', $announcement))
            ->assertOk()->assertSee($message)->assertSee('data-toast-type="warning"', false);
        Http::assertNothingSent();
    }

    public function test_queued_delivery_is_submitted_once_and_accepted_sms_is_not_reported_as_delivered(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        Http::fake(['unismsapi.com/api/sms' => Http::response(['message' => [
            'reference_id' => 'msg_publish_test',
            'status' => 'pending',
        ]], 201)]);
        $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident))->assertRedirect();
        $announcement = Announcement::query()->sole();
        $delivery = $announcement->smsDeliveries()->sole();
        $job = new SendAnnouncementSms($delivery->id, $delivery->queue_token);

        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        $this->assertSame('Pending', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->queue_token);
        $this->assertSame('Sending', $announcement->fresh()->smsStatus());
        Http::assertSentCount(1);

        $delivery->update(['status' => 'Delivered']);
        $this->assertSame('Sent', $announcement->fresh()->smsStatus());
    }

    public function test_database_worker_processes_the_queued_delivery(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        Http::fake(['unismsapi.com/api/sms' => Http::response(['message' => [
            'reference_id' => 'msg_worker_test',
            'status' => 'pending',
        ]], 201)]);
        $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident))->assertRedirect();
        $delivery = Announcement::query()->sole()->smsDeliveries()->sole();

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();

        $this->assertSame('Pending', $delivery->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(1);
    }

    public function test_uncertain_job_outcome_is_not_resent(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        Http::fake(['unismsapi.com/api/sms' => Http::failedConnection()]);
        $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident))->assertRedirect();
        $announcement = Announcement::query()->sole();
        $delivery = $announcement->smsDeliveries()->sole();
        $job = new SendAnnouncementSms($delivery->id, $delivery->queue_token);

        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        $this->assertSame('Unknown', $delivery->fresh()->status);
        $this->assertSame('Sending', $announcement->fresh()->smsStatus());
        Http::assertSentCount(1);
    }

    public function test_queued_delivery_respects_sms_being_disabled_before_processing(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident))->assertRedirect();
        $announcement = Announcement::query()->sole();
        $delivery = $announcement->smsDeliveries()->sole();
        $job = new SendAnnouncementSms($delivery->id, $delivery->queue_token);
        config(['services.unisms.enabled' => false]);

        app()->call([$job, 'handle']);

        $this->assertSame('Prepared', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->queue_token);
        $this->assertSame('Published', $announcement->fresh()->smsStatus());
        Http::assertNothingSent();
    }

    public function test_failed_job_marks_only_unattempted_delivery_as_failed(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident))->assertRedirect();
        $announcement = Announcement::query()->sole();
        $delivery = $announcement->smsDeliveries()->sole();
        $job = new SendAnnouncementSms($delivery->id, $delivery->queue_token);

        $job->failed(new \RuntimeException('Queue failure'));

        $this->assertSame('Failed', $delivery->fresh()->status);
        $this->assertSame('Failed', $announcement->fresh()->smsStatus());
        $this->assertNull($delivery->fresh()->attempt_started_at);

        $delivery->update(['status' => 'Unknown', 'attempt_started_at' => now()]);
        $job->failed(new \RuntimeException('Queue failure after submission started'));
        $this->assertSame('Unknown', $delivery->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_old_queued_job_does_not_send_a_manually_prepared_retry(): void
    {
        $admin = User::factory()->create(['role' => 'System Administrator', 'status' => 'active']);
        $resident = $this->resident();
        Http::fake(['unismsapi.com/api/sms' => Http::response(['error' => 'Unauthorized'], 401)]);
        $this->actingAs($admin)->post(route('announcements.store'), $this->payload($resident))->assertRedirect();
        $announcement = Announcement::query()->sole();
        $delivery = $announcement->smsDeliveries()->sole();
        $oldJob = new SendAnnouncementSms($delivery->id, $delivery->queue_token);

        $this->actingAs($admin)->post(route('announcements.sms.send', $announcement))->assertRedirect();
        $this->actingAs($admin)->post(route('announcements.sms.prepare-retry', [$announcement, $delivery->id]))->assertRedirect();
        app()->call([$oldJob, 'handle']);

        $this->assertSame('Prepared', $delivery->fresh()->status);
        $this->assertNull($delivery->fresh()->attempt_started_at);
        Http::assertSentCount(1);
    }

    private function resident(?string $number = '09171234567'): Resident
    {
        return Resident::create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'status' => 'Active',
            'contact_number' => $number,
        ]);
    }

    private function payload(Resident $resident): array
    {
        return [
            'title' => 'Clinic notice',
            'message' => 'Please visit the clinic.',
            'target_type' => 'specific',
            'resident_ids' => [$resident->id],
            'priority' => 'Normal',
            'submission_token' => (string) Str::uuid(),
        ];
    }
}
