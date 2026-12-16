<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\Resident;
use App\Models\SeniorCitizen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ToastNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_update_and_delete_show_their_success_messages(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'Health Worker', 'status' => 'active']));
        $resident = Resident::create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'birth_date' => '1950-01-01',
            'gender' => 'Female',
        ]);

        $this->post(route('senior-citizens.store'), [
            'resident_id' => $resident->id,
            'osca_id_number' => 'SC-123',
            'senior_status' => 'Active',
        ])->assertRedirect(route('senior-citizens.index'));
        $this->assertToast($this->get(route('senior-citizens.index'))->assertOk(), 'success', 'Senior Citizen record added successfully.');

        $senior = SeniorCitizen::query()->where('resident_id', $resident->id)->firstOrFail();
        $this->put(route('senior-citizens.update', $senior), [
            'osca_id_number' => 'SC-123',
            'senior_status' => 'Inactive',
        ])->assertRedirect(route('senior-citizens.show', $senior));
        $this->assertToast($this->get(route('senior-citizens.show', $senior))->assertOk(), 'success', 'Senior Citizen record updated successfully.');

        $this->delete(route('senior-citizens.destroy', $senior))
            ->assertRedirect(route('senior-citizens.index'));
        $this->assertToast($this->get(route('senior-citizens.index'))->assertOk(), 'delete', 'Senior Citizen record deleted successfully.');
        $this->assertModelMissing($senior);
    }

    public function test_a_failed_deletion_shows_an_error_instead_of_a_delete_toast(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'Health Worker', 'status' => 'active']));
        $household = Household::create([
            'household_code' => 'HH-000001',
            'household_head_name' => 'Household Head',
            'address' => 'Purok 1, Esperanza',
            'status' => 'Active',
        ]);
        $head = $household->residents()->create([
            'first_name' => 'Household',
            'last_name' => 'Head',
            'birth_date' => '1980-01-01',
            'gender' => 'Female',
            'is_household_head' => true,
        ]);
        $household->residents()->create([
            'first_name' => 'Family',
            'last_name' => 'Member',
            'birth_date' => '2010-01-01',
            'gender' => 'Female',
        ]);

        $this->withSession([
            'success' => 'A previous operation succeeded.',
            '_flash.old' => ['success'],
        ])->from(route('residents.index'))->delete(route('residents.destroy', $head))
            ->assertRedirect(route('residents.index'));
        $this->assertToast(
            $this->get(route('residents.index'))->assertOk(),
            'error',
            'This household head cannot be deleted while family members are still connected to the household.',
        );
        $this->assertModelExists($head);
    }

    public function test_validation_error_shows_an_error_toast_and_keeps_form_details(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'Health Worker', 'status' => 'active']));
        $response = $this->from(route('senior-citizens.create'))
            ->followingRedirects()
            ->post(route('senior-citizens.store'), [])
            ->assertOk();

        $response->assertSee('The resident id field is required.');
        $this->assertToast($response, 'error', 'Please review and correct the form errors.');
    }

    public function test_unsuccessful_search_shows_info_but_an_unfiltered_page_does_not(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'System Administrator', 'status' => 'active']));
        $this->assertNoToast($this->get(route('residents.index'))->assertOk());

        foreach ([
            'residents.index', 'households.index', 'health-records.index', 'health-visits.index',
            'immunizations.index', 'maternal-care.index', 'child-health.index', 'senior-citizens.index',
            'users.index', 'audit-logs.index',
        ] as $route) {
            $response = $this->get(route($route, ['search' => 'UnmatchedName']))->assertOk();
            $this->assertToast($response, 'info', 'No records matched your search.');
        }
    }

    public function test_named_validation_errors_also_show_an_error_toast(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'System Administrator', 'status' => 'active']));

        $response = $this->from(route('settings.index'))
            ->followingRedirects()
            ->put(route('account.profile.update'), [])
            ->assertOk();

        $this->assertToast($response, 'error', 'Please review and correct the form errors.');
        $response->assertSee('The first name field is required.');
    }

    #[DataProvider('flashMessages')]
    public function test_server_feedback_uses_the_matching_toast_type(string $type, string $message): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'Health Worker', 'status' => 'active']));

        $response = $this->withSession([$type => $message])
            ->get(route('senior-citizens.index'))
            ->assertOk();

        $this->assertToast($response, $type, $message);
    }

    public static function flashMessages(): array
    {
        return [
            'server error' => ['error', 'The record could not be deleted.'],
            'warning' => ['warning', 'The operation needs attention.'],
            'information' => ['info', 'No records are available.'],
        ];
    }

    public function test_unexpected_server_errors_show_an_error_toast_without_exposing_details(): void
    {
        config(['app.debug' => false]);
        $this->withoutVite();
        Route::middleware('web')->post('/toast-test-error', function (): void {
            throw new \RuntimeException('private exception details');
        });

        $response = $this->post('/toast-test-error')->assertStatus(500);

        $this->assertToast($response, 'error', 'The operation could not be completed. Please try again.');
        $response->assertDontSee('private exception details');
    }

    public function test_server_errors_remain_json_for_json_requests(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->post('/toast-test-json-error', function (): void {
            throw new \RuntimeException('private exception details');
        });

        $this->postJson('/toast-test-json-error')
            ->assertStatus(500)
            ->assertJson(['message' => 'Server Error'])
            ->assertDontSee('data-toast-viewport', false);
    }

    public function test_flashes_appear_on_detail_pages_and_are_html_escaped(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'Health Worker', 'status' => 'active']));
        $household = Household::create([
            'household_code' => 'HH-000001',
            'household_head_name' => 'Household Head',
            'address' => 'Purok 1, Esperanza',
            'status' => 'Active',
        ]);

        $response = $this->withSession(['error' => 'Could not save <script>alert(1)</script>'])
            ->get(route('households.show', $household))
            ->assertOk();

        $this->assertToast($response, 'error', 'Could not save <script>alert(1)</script>');
        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    private function assertToast(TestResponse $response, string $type, string $message): void
    {
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $toasts = $xpath->query('//*[@data-toast-viewport]/*[@data-toast]');

        $this->assertCount(1, $toasts);
        $this->assertSame($type, $toasts->item(0)->attributes->getNamedItem('data-toast-type')->value);
        $this->assertSame($message, trim($xpath->query('.//p', $toasts->item(0))->item(0)->textContent));
        if ($type === 'delete') {
            $this->assertCount(1, $xpath->query('.//*[local-name()="svg"]', $toasts->item(0)));
        } elseif (in_array($type, ['success', 'info'], true)) {
            $this->assertSame('✓', trim($xpath->query('.//*[contains(@class, "toast__icon")]', $toasts->item(0))->item(0)->textContent));
        }
    }

    private function assertNoToast(TestResponse $response): void
    {
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->assertCount(0, (new \DOMXPath($document))->query('//*[@data-toast-viewport]/*[@data-toast]'));
    }
}
