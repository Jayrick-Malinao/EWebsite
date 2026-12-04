<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Event;
use App\Models\HealthVisit;
use App\Models\Household;
use App\Models\Immunization;
use App\Models\MedicalInventory;
use App\Models\Resident;
use App\Models\SeniorCitizen;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DatabaseAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_all_authorized_role_dashboards_render_the_assistant_controls(): void
    {
        $dashboards = [
            ['System Administrator', 'adminSidebar'],
            ['Health Worker', 'healthworkerSidebar'],
            ['Official', 'officialSidebar'],
        ];

        foreach ($dashboards as [$role, $sidebarId]) {
            $this->actingAs($this->user($role));
            $sidebar = view('dashboard.sidebar')->render();

            $this->assertStringContainsString('id="'.$sidebarId.'"', $sidebar);
            $this->assertStringContainsString('id="database-assistant-help"', $sidebar);
            $this->assertStringContainsString('id="database-assistant-panel"', $sidebar);
        }
    }

    public function test_resident_and_household_counts_use_current_database_fixtures_in_english_and_tagalog(): void
    {
        $admin = $this->user('System Administrator');

        Resident::create([
            'first_name' => 'Aira',
            'last_name' => 'Santos',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'status' => 'Active',
        ]);
        Resident::create([
            'first_name' => 'Marco',
            'last_name' => 'Reyes',
            'birth_date' => '1985-03-12',
            'gender' => 'Male',
            'status' => 'Inactive',
        ]);
        Household::create([
            'household_code' => 'TEST-HH-0001',
            'household_head_name' => 'Aira Santos',
            'address' => 'Test Street',
            'status' => 'Active',
        ]);

        Http::fake();

        $residentCount = $this->chat($admin, 'How many residents are registered?');
        $residentCount->assertOk();
        $this->assertStringContainsString(
            'Registered residents: 2',
            $residentCount->json('reply')
        );

        $tagalogResidentCount = $this->chat($admin, 'Ilan ang registered residents?');
        $tagalogResidentCount->assertOk();
        $this->assertStringContainsString(
            'Mga rehistradong residente: 2',
            $tagalogResidentCount->json('reply')
        );

        $householdCount = $this->chat($admin, 'How many households are registered?');
        $this->assertStringContainsString(
            'There are 1 registered household',
            $householdCount->json('reply')
        );

        $tagalogHouseholdCount = $this->chat($admin, 'Ilang sambahayan ang rehistrado?');
        $this->assertStringContainsString(
            'May 1 na nakarehistrong sambahayan',
            $tagalogHouseholdCount->json('reply')
        );

        Http::assertNothingSent();
    }

    public function test_household_membership_search_returns_linked_residents_and_actual_member_count(): void
    {
        $official = $this->user('Official');
        $household = Household::create([
            'household_code' => 'TEST-HH-0002',
            'household_head_name' => 'Mika Example',
            'address' => 'Membership Test Street',
            'status' => 'Active',
        ]);
        Resident::create([
            'household_id' => $household->id,
            'is_household_head' => true,
            'relationship_to_head' => 'Self',
            'first_name' => 'Mika',
            'last_name' => 'Example',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
        Resident::create([
            'household_id' => $household->id,
            'is_household_head' => false,
            'relationship_to_head' => 'Child',
            'first_name' => 'Noah',
            'last_name' => 'Example',
            'birth_date' => '2015-01-01',
            'gender' => 'Male',
        ]);

        Http::fake();

        $members = $this->chat(
            $official,
            'List household members for TEST-HH-0002'
        );
        $this->assertStringContainsString('Mika Example', $members->json('reply'));
        $this->assertStringContainsString('Noah Example', $members->json('reply'));

        $count = $this->chat(
            $official,
            'How many residents are in household TEST-HH-0002?'
        );
        $this->assertStringContainsString(
            'Registered household members: 2',
            $count->json('reply')
        );

        Http::assertNothingSent();
    }

    public function test_upcoming_schedule_this_week_and_expiring_inventory_use_database_results(): void
    {
        Carbon::setTestNow('2026-10-24 10:00:00');
        $healthWorker = $this->user('Health Worker');

        Event::create([
            'title' => 'This Week Clinic',
            'event_type' => 'Clinic',
            'event_date' => Carbon::today()->addDay(),
            'location' => 'Health Center',
        ]);
        Event::create([
            'title' => 'Next Week Clinic',
            'event_type' => 'Clinic',
            'event_date' => Carbon::today()->endOfWeek()->addDay(),
            'location' => 'Health Center',
        ]);
        MedicalInventory::create([
            'medicine_name' => 'Amoxicillin Soon',
            'expiry_date' => Carbon::today()->addDays(12),
            'quantity' => 16,
        ]);
        MedicalInventory::create([
            'medicine_name' => 'Amoxicillin Later',
            'expiry_date' => Carbon::today()->addDays(45),
            'quantity' => 8,
        ]);
        MedicalInventory::create([
            'medicine_name' => 'Amoxicillin Today',
            'expiry_date' => Carbon::today(),
            'quantity' => 4,
        ]);

        Http::fake();

        $schedules = $this->chat($healthWorker, 'May upcoming schedules ba this week?');
        $schedules->assertOk();
        $this->assertStringContainsString('This Week Clinic', $schedules->json('reply'));
        $this->assertStringNotContainsString('Next Week Clinic', $schedules->json('reply'));

        $inventory = $this->chat(
            $healthWorker,
            'Which medical items are expiring soon?'
        );
        $inventory->assertOk();
        $this->assertStringContainsString('Amoxicillin Soon', $inventory->json('reply'));
        $this->assertStringNotContainsString('Amoxicillin Later', $inventory->json('reply'));
        $this->assertStringNotContainsString('Amoxicillin Today', $inventory->json('reply'));

        $expired = $this->chat($healthWorker, 'Which medical inventory items are expired?');
        $expired->assertOk();
        $this->assertStringContainsString('Amoxicillin Today', $expired->json('reply'));

        Http::assertNothingSent();
    }

    public function test_published_announcements_are_read_from_the_database(): void
    {
        $official = $this->user('Official');

        Announcement::create([
            'title' => 'Published Notice',
            'message' => 'Current public notice.',
            'target_type' => 'general',
            'status' => 'Published',
            'published_at' => now(),
        ]);
        Announcement::create([
            'title' => 'Draft Notice',
            'message' => 'Not yet published.',
            'target_type' => 'general',
            'status' => 'Draft',
        ]);

        Http::fake();

        $announcements = $this->chat($official, 'Show published announcements');
        $this->assertStringContainsString('Published Notice', $announcements->json('reply'));
        $this->assertStringNotContainsString('Draft Notice', $announcements->json('reply'));

        Http::assertNothingSent();
    }

    public function test_zero_inventory_results_are_distinct_from_database_query_failures(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();

        $empty = $this->chat($admin, 'Which medicines are expiring soon?');
        $this->assertStringContainsString(
            'No inventory items are recorded',
            $empty->json('reply')
        );

        Schema::dropIfExists('medical_inventories');
        $failed = $this->chat($admin, 'Which medicines are expiring soon?');
        $this->assertStringContainsString(
            'No result was assumed',
            $failed->json('reply')
        );
        $this->assertStringNotContainsString(
            'No inventory items are recorded',
            $failed->json('reply')
        );
    }

    public function test_inventory_is_hidden_from_roles_without_inventory_page_access(): void
    {
        $official = $this->user('Official');
        MedicalInventory::create([
            'medicine_name' => 'Restricted Inventory Item',
            'expiry_date' => Carbon::today()->addDays(10),
            'quantity' => 10,
        ]);

        Http::fake();

        $response = $this->chat(
            $official,
            'Which medical items are expiring soon?'
        );

        $this->assertStringContainsString(
            'available only to authorized health personnel',
            $response->json('reply')
        );
        $this->assertStringNotContainsString(
            'Restricted Inventory Item',
            $response->json('reply')
        );
        Http::assertNothingSent();
    }

    public function test_roles_without_assistant_route_access_cannot_read_clinical_records(): void
    {
        $unauthorized = $this->user('Resident');

        $this->chat($unauthorized, 'How many health visits?')
            ->assertForbidden();
    }

    public function test_official_can_read_clinical_records_permitted_by_the_system_routes(): void
    {
        $official = $this->user('Official');
        $resident = $this->resident();
        Immunization::create([
            'resident_id' => $resident->id,
            'vaccine_name' => 'Test Vaccine',
            'date_administered' => now()->toDateString(),
        ]);

        Http::fake();

        $response = $this->chat(
            $official,
            'Show immunizations for Test Resident'
        );

        $this->assertStringContainsString(
            'Test Vaccine',
            $response->json('reply')
        );
        Http::assertNothingSent();
    }

    public function test_health_visit_count_reports_missing_schema_as_unavailable_not_zero(): void
    {
        $official = $this->user('Official');
        $this->resident();
        Http::fake();
        Schema::partialMock()->shouldReceive('hasTable')
            ->with('health_records')->once()->andReturn(false);
        Schema::partialMock()->shouldReceive('hasTable')
            ->with('health_visits')->once()->andReturn(false);

        $healthRecord = $this->chat(
            $official,
            'Show health records for Test Resident'
        );
        $this->assertStringContainsString(
            'Health records are not available in the current database schema',
            $healthRecord->json('reply')
        );

        $response = $this->chat($official, 'How many health visits?');

        $this->assertStringContainsString(
            'not available in the current database schema',
            $response->json('reply')
        );
        $this->assertStringNotContainsString(
            'There are 0 health visit',
            $response->json('reply')
        );
        Http::assertNothingSent();
    }

    public function test_health_visit_count_uses_existing_database_records(): void
    {
        $official = $this->user('Official');
        $resident = $this->resident();
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now()]);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now()]);
        Http::fake();

        $response = $this->chat($official, 'How many health visits?');

        $response->assertOk();
        $this->assertStringContainsString('There are 2 health visit record(s)', $response->json('reply'));
        Http::assertNothingSent();
    }

    public function test_health_visit_count_reports_a_missing_table_in_an_empty_database(): void
    {
        $official = $this->user('Official');
        Http::fake();
        $this->actingAs($official);
        $originalConnection = DB::getDefaultConnection();
        config(['database.connections.missing_health_schema' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);

        try {
            DB::setDefaultConnection('missing_health_schema');
            $response = $this->postJson(route('assistant.chat'), ['message' => 'How many health visits?']);
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::disconnect('missing_health_schema');
        }

        $response->assertOk();
        $this->assertStringContainsString('not available in the current database schema', $response->json('reply'));
        $this->assertStringNotContainsString('There are 0 health visit', $response->json('reply'));
        Http::assertNothingSent();
    }

    public function test_health_visit_count_reports_schema_inspection_failure_without_assuming_a_count(): void
    {
        $official = $this->user('Official');
        Http::fake();
        Schema::partialMock()->shouldReceive('hasTable')
            ->with('health_visits')->once()->andThrow(new QueryException(
                'sqlite',
                'schema inspection',
                [],
                new \PDOException('Database unavailable'),
            ));

        $response = $this->chat($official, 'How many health visits?');

        $response->assertOk();
        $this->assertStringContainsString('could not read the requested records', $response->json('reply'));
        $this->assertStringContainsString('No result was assumed', $response->json('reply'));
        $this->assertStringNotContainsString('There are 0 health visit', $response->json('reply'));
        Http::assertNothingSent();
    }

    public function test_resident_list_does_not_include_unrequested_contact_or_identifier_data(): void
    {
        $official = $this->user('Official');

        Resident::create([
            'first_name' => 'Privacy',
            'last_name' => 'Example',
            'birth_date' => '1991-02-03',
            'gender' => 'Female',
            'contact_number' => '09171234567',
            'email' => 'private@example.test',
            'household_address' => 'Private Address',
            'philhealth_number' => 'PH-PRIVATE-001',
        ]);

        $response = $this->chat($official, 'List all residents');
        $reply = $response->json('reply');

        $this->assertStringContainsString('Privacy Example', $reply);
        $this->assertStringNotContainsString('09171234567', $reply);
        $this->assertStringNotContainsString('private@example.test', $reply);
        $this->assertStringNotContainsString('Private Address', $reply);
        $this->assertStringNotContainsString('PH-PRIVATE-001', $reply);
    }

    public function test_ambiguous_record_question_requests_a_clarification_without_querying_ollama(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();

        $response = $this->chat($admin, 'Show records for a resident');

        $this->assertStringContainsString(
            'Which record do you mean',
            $response->json('reply')
        );
        Http::assertNothingSent();
    }

    public function test_flexible_planner_rejects_private_columns_and_unlisted_tables(): void
    {
        $admin = $this->user('System Administrator');
        $plans = Http::sequence()
            ->push([
                'message' => [
                    'content' => json_encode([
                        'type' => 'database',
                        'table' => 'residents',
                        'select' => ['residents.philhealth_number'],
                        'joins' => [],
                        'filters' => [],
                        'order_by' => [],
                        'limit' => 10,
                        'aggregate' => null,
                    ]),
                ],
            ])
            ->push([
                'message' => [
                    'content' => json_encode([
                        'type' => 'database',
                        'table' => 'system_settings',
                        'select' => ['system_settings.key'],
                        'joins' => [],
                        'filters' => [],
                        'order_by' => [],
                        'limit' => 10,
                        'aggregate' => null,
                    ]),
                ],
            ])
            ->push([
                'message' => [
                    'content' => json_encode([
                        'type' => 'database',
                        'table' => 'certificates',
                        'select' => ['certificates.certificate_number'],
                        'joins' => [],
                        'filters' => [],
                        'order_by' => [],
                        'limit' => 10,
                        'aggregate' => null,
                    ]),
                ],
            ]);
        Http::fake(['*api/chat' => $plans]);

        $privateColumn = $this->chat($admin, 'Query resident registry fields');
        $this->assertStringContainsString(
            'could not safely run',
            $privateColumn->json('reply')
        );

        $unlistedTable = $this->chat($admin, 'Query internal settings fields');
        $this->assertStringContainsString(
            'could not safely run',
            $unlistedTable->json('reply')
        );

        $retiredTable = $this->chat($admin, 'Query archived registry entries');
        $this->assertStringContainsString(
            'could not safely run',
            $retiredTable->json('reply')
        );

        Http::assertSentCount(3);
    }

    public function test_flexible_results_are_formatted_without_a_second_model_call(): void
    {
        $admin = $this->user('System Administrator');
        $this->resident('Current', 'Record');
        Http::fake([
            '*api/chat' => Http::response([
                'message' => [
                    'content' => json_encode([
                        'type' => 'database',
                        'table' => 'residents',
                        'select' => [
                            'residents.first_name',
                            'residents.last_name',
                        ],
                        'joins' => [],
                        'filters' => [],
                        'order_by' => [],
                        'limit' => 10,
                        'aggregate' => null,
                    ]),
                ],
            ]),
        ]);

        $response = $this->chat($admin, 'Query resident directory entries');

        $this->assertStringContainsString('Current', $response->json('reply'));
        $this->assertStringContainsString('Record', $response->json('reply'));
        $response->assertJsonPath('columns.0', 'residents__first_name')
            ->assertJsonPath('data.0.residents__first_name', 'Current')
            ->assertJsonPath('data.0.residents__last_name', 'Record');
        Http::assertSentCount(1);
    }

    public function test_unsupported_flexible_question_returns_a_clear_safe_response(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake([
            '*api/chat' => Http::response([
                'message' => [
                    'content' => json_encode([
                        'type' => 'unsupported',
                        'reason' => 'Model-generated unsupported explanation.',
                    ]),
                ],
            ]),
        ]);

        $response = $this->chat($admin, 'Query the future system module');

        $this->assertStringContainsString(
            'not available through the assistant',
            $response->json('reply')
        );
        $this->assertStringNotContainsString(
            'Model-generated',
            $response->json('reply')
        );
        Http::assertSentCount(1);
    }

    public function test_ollama_connection_timeout_returns_a_safe_unavailable_message(): void
    {
        $admin = $this->user('System Administrator');
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('Connection timed out.');
        });

        $response = $this->chat($admin, 'What are healthy sleep habits?');

        $this->assertStringContainsString(
            'temporarily unavailable',
            $response->json('reply')
        );
        $this->assertSame(1, $attempts);
    }

    public function test_flexible_planner_uses_the_configured_ollama_endpoint_and_model(): void
    {
        $admin = $this->user('System Administrator');
        config(['services.ollama.url' => 'http://127.0.0.1:11435', 'services.ollama.model' => 'test-model']);
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:11435/api/chat' => Http::response(['message' => ['content' => '{"type":"unsupported"}']])]);

        $this->chat($admin, 'Query unknown registry data')->assertJsonPath('type', 'unsupported');

        Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:11435/api/chat'
            && $request['model'] === 'test-model');
    }

    public function test_patient_count_clarification_counts_distinct_residents_with_visits(): void
    {
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        $this->resident('Other', 'Resident');
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now()]);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now()]);
        Http::fake();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->chat($admin, 'How many patients do we have?');

        $response->assertOk()->assertJsonPath('type', 'clarification')
            ->assertJsonPath('choices.1', 'Residents with health visits');
        $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($query) => str_contains(strtolower($query['query']), 'health_visits')));
        DB::disableQueryLog();

        $this->chat($admin, 'Residents with health visits')
            ->assertOk()->assertJsonPath('type', 'database')->assertJsonPath('result_count', 1);
        Http::assertNothingSent();
    }

    public function test_ambiguous_record_counts_ask_for_a_type_without_querying_clinical_records(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach (['How many health records?', 'Count medical records', 'How many health records are there?'] as $index => $question) {
            $this->chat($admin, $question, 'records-'.$index)
                ->assertOk()
                ->assertJsonPath('type', 'clarification')
                ->assertJsonPath('choices.0', 'Individual health records')
                ->assertJsonPath('choices.1', 'Health visits')
                ->assertJsonPath('choices.4', 'Child health records');
        }

        $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($query) => preg_match('/\b(health_records|health_visits|immunizations|maternal_cares|child_healths)\b/i', $query['query']) === 1));
        DB::disableQueryLog();
        Http::assertNothingSent();
    }

    public function test_record_count_clarification_counts_the_selected_type_and_accepts_typed_answers(): void
    {
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        DB::table('health_records')->insert(['resident_id' => $resident->id]);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now()]);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now()]);
        DB::table('immunizations')->insert(array_fill(0, 3, ['resident_id' => $resident->id, 'vaccine_name' => 'Vaccine', 'date_administered' => '2026-03-01']));
        DB::table('maternal_cares')->insert(array_fill(0, 4, ['resident_id' => $resident->id]));
        DB::table('child_healths')->insert(array_fill(0, 5, ['resident_id' => $resident->id, 'assessment_date' => '2026-03-01']));
        Http::fake();

        foreach ([
            ['Individual health records', 1],
            ['Health visits', 2],
            ['Immunization records', 3],
            ['I mean immunizations', 3],
            ['Maternal care records', 4],
            ['Child health records', 5],
            ['health records', 1],
        ] as [$choice, $count]) {
            $this->chat($admin, 'How many health records?')->assertJsonPath('type', 'clarification');
            $this->chat($admin, $choice)
                ->assertOk()
                ->assertJsonPath('type', 'database')
                ->assertJsonPath('result_count', $count);
        }

        Http::assertNothingSent();
    }

    public function test_record_count_clarification_does_not_ignore_a_filter_in_the_answer(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();

        $this->chat($admin, 'How many health records?')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'immunizations last month')->assertJsonPath('type', 'clarification');
        Http::assertNothingSent();
    }

    public function test_record_count_clarification_reports_missing_schema(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();
        Schema::partialMock()->shouldReceive('hasTable')->with('health_records')->once()->andReturn(false);

        $this->chat($admin, 'How many health records?')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'Individual health records')
            ->assertJsonPath('type', 'unsupported')
            ->assertSee('not available in the current database schema');
        Http::assertNothingSent();
    }

    public function test_record_count_clarification_requires_an_authorized_account(): void
    {
        Http::fake();

        $this->postJson(route('assistant.chat'), ['message' => 'How many health records?'])->assertUnauthorized();
        $this->chat($this->user('Resident'), 'How many health records?')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_model_can_request_a_complete_rephrasing_without_treating_invalid_queries_as_ambiguity(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"type":"clarification"}']])
            ->push(['message' => ['content' => '{"type":"database","table":"residents"}']])]);

        $this->chat($admin, 'Which ones are relevant?')
            ->assertJsonPath('type', 'clarification')
            ->assertSee('record type');
        $this->chat($admin, 'Query unknown registry data')->assertJsonPath('type', 'error');
        Http::assertSentCount(2);
    }

    public function test_model_clarification_combines_the_original_question_and_typed_answer(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-02-02']);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-03-02']);
        Http::fake(['*api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"type":"clarification"}']])
            ->push(['message' => ['content' => json_encode([
                'type' => 'database',
                'table' => 'health_visits',
                'filters' => [
                    ['column' => 'health_visits.visit_date', 'operator' => '>=', 'value' => '2026-02-01'],
                    ['column' => 'health_visits.visit_date', 'operator' => '<', 'value' => '2026-03-01'],
                ],
                'aggregate' => ['function' => 'count', 'column' => 'health_visits.id'],
            ])]])]);

        $this->chat($admin, 'How many records from last month?')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'health visits')
            ->assertJsonPath('type', 'database')
            ->assertJsonPath('metric.value', 1);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request['messages'][1]['content'], "How many records from last month?\nClarification: health visits"));
    }

    public function test_model_clarification_expires_without_reusing_the_previous_question(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"type":"clarification"}']])
            ->push(['message' => ['content' => '{"type":"unsupported"}']])]);

        $this->chat($admin, 'How many records from last month?')->assertJsonPath('type', 'clarification');
        $this->travel(31)->minutes();
        $this->chat($admin, 'immunization records')->assertJsonPath('type', 'unsupported');

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['messages'][1]['content'] === 'immunization records');
    }

    public function test_model_clarification_is_not_reused_by_another_user(): void
    {
        $admin = $this->user('System Administrator');
        $official = $this->user('Official');
        Http::fake(['*api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"type":"clarification"}']])
            ->push(['message' => ['content' => '{"type":"unsupported"}']])]);

        $this->chat($admin, 'How many records from last month?', 'shared')->assertJsonPath('type', 'clarification');
        $this->chat($official, 'immunization records', 'shared')->assertJsonPath('type', 'unsupported');

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request['messages'][1]['content'] === 'immunization records');
    }

    public function test_repeated_model_clarifications_stop_after_the_configured_attempts(): void
    {
        $admin = $this->user('System Administrator');
        config(['database_assistant.max_clarification_attempts' => 2]);
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => '{"type":"clarification"}']])]);

        $this->chat($admin, 'How many records from last month?')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'health visits')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'consultations')->assertJsonPath('type', 'unsupported')->assertSee('ask your question again');
        Http::assertSentCount(3);
    }

    public function test_counting_registered_people_accepts_a_common_paraphrase(): void
    {
        $admin = $this->user('System Administrator');
        $this->resident();
        Http::fake();

        $this->chat($admin, 'How many people are currently registered in our barangay?')
            ->assertJsonPath('type', 'database')
            ->assertSee('Registered residents: 1');
        Http::assertNothingSent();
    }

    public function test_filtered_health_visit_counts_do_not_fall_back_to_an_unfiltered_total(): void
    {
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now(), 'visit_type' => 'Consultation']);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => now(), 'visit_type' => 'Other']);
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => json_encode([
            'type' => 'database',
            'table' => 'health_visits',
            'filters' => [['column' => 'health_visits.visit_type', 'operator' => '=', 'value' => 'Consultation']],
            'aggregate' => ['function' => 'count', 'column' => 'health_visits.id'],
        ])]])]);

        $this->chat($admin, 'How many health visits were consultations?')
            ->assertJsonPath('type', 'database')
            ->assertJsonPath('metric.value', 1);
        Http::assertSentCount(1);
    }

    public function test_model_general_answer_cannot_supply_an_unverified_database_count(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => json_encode([
            'type' => 'general',
            'answer' => 'There are 999 consultation visits.',
        ])]])]);

        $this->chat($admin, 'How many health visits were consultations?')
            ->assertJsonPath('type', 'error')
            ->assertDontSee('999');
        Http::assertSentCount(1);
    }

    public function test_model_query_cannot_drop_an_explicit_relative_date_filter(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => json_encode([
            'type' => 'database',
            'table' => 'health_visits',
            'aggregate' => ['function' => 'count', 'column' => 'health_visits.id'],
        ])]])]);

        $this->chat($admin, 'How many consultation visits happened last month?')
            ->assertJsonPath('type', 'error')
            ->assertSee('could not verify the requested date filter');
        Http::assertSentCount(1);
    }

    public function test_filtered_household_and_senior_counts_do_not_return_unfiltered_totals(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => '{"type":"unsupported"}']])]);

        $this->chat($admin, 'How many active households are registered?')->assertJsonPath('type', 'unsupported');
        $this->chat($admin, 'How many senior citizens are inactive?')->assertJsonPath('type', 'unsupported');
        Http::assertSentCount(2);
    }

    public function test_website_usage_guidance_uses_existing_features_and_respects_inventory_access(): void
    {
        $official = $this->user('Official');
        $healthWorker = $this->user('Health Worker');
        Http::fake();

        $this->chat($official, 'How do I record a health visit?')->assertJsonPath('type', 'general')->assertSee('Record Health Visit');
        $this->chat($official, 'How do I publish an announcement?')->assertSee('does not send SMS');
        $this->chat($official, 'How do I check medicine expiration?')->assertJsonPath('type', 'unsupported');
        $this->chat($healthWorker, 'How do I check medicine expiration?')->assertJsonPath('type', 'general')->assertSee('Expiry Status');
        Http::assertNothingSent();
    }

    public function test_senior_information_asks_for_the_required_output_format(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();

        $this->chat($admin, 'Show me the senior citizen information.')
            ->assertJsonPath('type', 'clarification')
            ->assertJsonPath('choices.0', 'Total count')
            ->assertJsonPath('choices.1', 'List of senior citizens');
        Http::assertNothingSent();
    }

    public function test_clarification_filters_residents_and_invalid_answers_do_not_run_a_query(): void
    {
        $admin = $this->user('System Administrator');
        $this->resident('Active', 'Person');
        Resident::create([
            'first_name' => 'Inactive',
            'last_name' => 'Person',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'status' => 'Inactive',
        ]);
        Http::fake();

        $this->chat($admin, 'Show me the residents')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'perhaps')->assertJsonPath('type', 'clarification');
        $response = $this->chat($admin, 'Only active');

        $response->assertJsonPath('type', 'database')->assertSee('Active Person')->assertDontSee('Inactive Person');
        Http::assertNothingSent();
    }

    public function test_senior_and_date_follow_ups_use_the_previous_subject(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $admin = $this->user('System Administrator');
        $resident = $this->resident('Senior', 'Person');
        SeniorCitizen::create(['resident_id' => $resident->id]);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-03-03']);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-02-02']);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-02-03']);
        Http::fake();

        $this->chat($admin, 'How many senior citizens are registered?')->assertJsonPath('type', 'database');
        $this->chat($admin, 'Show me their names')->assertSee('Senior Person');
        $this->chat($admin, 'How many health visits happened this month?')->assertJsonPath('result_count', 1);
        $this->chat($admin, 'What about last month?')->assertJsonPath('result_count', 2);
        Http::assertNothingSent();
    }

    public function test_recent_visit_clarification_validates_custom_dates_and_returns_only_matching_rows(): void
    {
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-03-03', 'visit_type' => 'Follow-up']);
        HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-04-03', 'visit_type' => 'Other']);
        Http::fake();

        $this->chat($admin, 'Show me the recent health visits')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'Custom date range')->assertJsonPath('type', 'clarification');
        $this->chat($admin, '2026-02-31 to 2026-03-31')->assertJsonPath('type', 'clarification');
        $this->chat($admin, '2026-03-01 to 2026-03-31')
            ->assertJsonPath('type', 'database')
            ->assertJsonPath('result_count', 1)
            ->assertJsonPath('data.0.type', 'Follow-up');
        Http::assertNothingSent();
    }

    public function test_context_isolated_by_user_and_conversation_and_expires(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $admin = $this->user('System Administrator');
        $other = $this->user('Official');
        Http::fake();

        $this->chat($admin, 'How many health visits this month?', 'first')->assertJsonPath('type', 'database');
        $this->chat($admin, 'What about last month?', 'second')->assertJsonPath('type', 'unsupported');
        $this->chat($other, 'What about last month?', 'first')->assertJsonPath('type', 'unsupported');
        $this->chat($admin, 'How many health visits this month?', 'first')->assertJsonPath('type', 'database');
        $this->travel(31)->minutes();
        $this->chat($admin, 'What about last month?', 'first')->assertJsonPath('type', 'unsupported');
        Http::assertNothingSent();
    }

    public function test_write_requests_and_invalid_model_plans_are_not_executed(): void
    {
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => json_encode([
            'type' => 'database', 'table' => 'residents', 'select' => ['residents.first_name'],
            'action' => 'delete',
        ])]])]);

        $this->chat($admin, 'Delete all residents')->assertJsonPath('type', 'unsupported');
        $this->chat($admin, 'Query the resident registry')->assertJsonPath('type', 'error');
        $this->assertModelExists($resident);
        Http::assertSentCount(1);
    }

    public function test_record_type_clarification_uses_the_selected_records_and_date(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15 12:00:00'));
        $admin = $this->user('System Administrator');
        $resident = $this->resident();
        Immunization::create(['resident_id' => $resident->id, 'vaccine_name' => 'Vaccine A', 'date_administered' => '2026-02-02']);
        Immunization::create(['resident_id' => $resident->id, 'vaccine_name' => 'Vaccine B', 'date_administered' => '2026-03-02']);
        Http::fake();

        $this->chat($admin, 'Show me the records from last month')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'Immunization records')
            ->assertJsonPath('type', 'database')
            ->assertJsonPath('result_count', 1)
            ->assertJsonPath('data.0.date', '2026-02-02');
        Http::assertNothingSent();
    }

    public function test_grouping_a_filtered_resident_list_preserves_the_filter(): void
    {
        $admin = $this->user('System Administrator');
        $household = Household::create([
            'household_code' => 'TEST-HH-01',
            'household_head_name' => 'Test Head',
            'address' => 'Test Street',
            'status' => 'Active',
        ]);
        Resident::create(['first_name' => 'Active', 'last_name' => 'Resident', 'birth_date' => '1990-01-01', 'gender' => 'Female', 'status' => 'Active', 'household_id' => $household->id]);
        Resident::create(['first_name' => 'Inactive', 'last_name' => 'Resident', 'birth_date' => '1990-01-01', 'gender' => 'Female', 'status' => 'Inactive', 'household_id' => $household->id]);
        Http::fake();

        $this->chat($admin, 'List active residents')->assertJsonPath('type', 'database');
        $this->chat($admin, 'Group them by household')
            ->assertJsonPath('type', 'database')
            ->assertJsonPath('data.0.household', 'TEST-HH-01')
            ->assertJsonPath('data.0.residents', 1);
        Http::assertNothingSent();
    }

    public function test_published_announcement_count_excludes_drafts(): void
    {
        $admin = $this->user('System Administrator');
        Announcement::create(['title' => 'Published', 'message' => 'Notice', 'target_type' => 'general', 'status' => 'Published', 'published_at' => now()]);
        Announcement::create(['title' => 'Draft', 'message' => 'Notice', 'target_type' => 'general', 'status' => 'Draft']);
        Http::fake();

        $this->chat($admin, 'How many announcements have been published?')->assertJsonPath('result_count', 1);
        Http::assertNothingSent();
    }

    public function test_low_stock_results_respect_inventory_permissions(): void
    {
        MedicalInventory::create(['medicine_name' => 'Low Stock', 'quantity' => 10, 'expiry_date' => '2027-01-01']);
        MedicalInventory::create(['medicine_name' => 'Enough Stock', 'quantity' => 11, 'expiry_date' => '2027-01-01']);
        Http::fake();

        $this->chat($this->user('Health Worker'), 'Which medicines have low stock?')
            ->assertJsonPath('type', 'database')
            ->assertJsonPath('result_count', 1)
            ->assertJsonPath('data.0.medicine', 'Low Stock');
        $this->chat($this->user('Official'), 'Which medicines have low stock?')
            ->assertJsonPath('type', 'unsupported')
            ->assertDontSee('Low Stock');
        Http::assertNothingSent();
    }

    public function test_unrelated_question_clears_previous_follow_up_context(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();

        $this->chat($admin, 'How many health visits this month?')->assertJsonPath('type', 'database');
        $this->chat($admin, 'How many households are registered?')->assertJsonPath('type', 'database');
        $this->chat($admin, 'What about last month?')->assertJsonPath('type', 'unsupported');
        Http::assertNothingSent();
    }

    public function test_filtered_resident_count_does_not_return_the_unfiltered_total(): void
    {
        $admin = $this->user('System Administrator');
        $this->resident();
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => '{"type":"unsupported"}']])]);

        $this->chat($admin, 'How many residents have diabetes?')
            ->assertJsonPath('type', 'unsupported')
            ->assertDontSee('Registered residents: 1');
        Http::assertSentCount(1);
    }

    public function test_diagnosis_requests_are_not_sent_to_the_model(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake();

        $this->chat($admin, 'Do I have diabetes?')
            ->assertJsonPath('type', 'general')
            ->assertSee('cannot diagnose');
        Http::assertNothingSent();
    }

    public function test_invalid_model_output_and_sensitive_audit_columns_are_rejected(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::sequence()
            ->push(['message' => ['content' => 'not JSON']])
            ->push(['message' => ['content' => json_encode([
                'type' => 'database', 'table' => 'audit_logs', 'select' => ['audit_logs.old_values'],
            ])]])]);

        $this->chat($admin, 'Query unknown registry data')->assertJsonPath('type', 'error');
        $this->chat($admin, 'Query historical log values')->assertJsonPath('type', 'error');
        Http::assertSentCount(2);
    }

    public function test_unrelated_question_cancels_pending_clarification(): void
    {
        $admin = $this->user('System Administrator');
        Http::fake(['*api/chat' => Http::response(['message' => ['content' => '{"type":"unsupported"}']])]);

        $this->chat($admin, 'How many patients do we have?')->assertJsonPath('type', 'clarification');
        $this->chat($admin, 'What is the weather?')->assertJsonPath('type', 'unsupported');
        $this->chat($admin, 'How many households are registered?')->assertJsonPath('type', 'database');
        Http::assertSentCount(1);
    }

    private function user(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function resident(
        string $firstName = 'Test',
        string $lastName = 'Resident'
    ): Resident {
        return Resident::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
            'status' => 'Active',
        ]);
    }

    private function chat(User $user, string $message, ?string $conversationId = null): TestResponse
    {
        return $this->actingAs($user)->postJson(
            route('assistant.chat'),
            array_filter(['message' => $message, 'conversation_id' => $conversationId])
        );
    }
}
