<?php

namespace Tests\Feature\Resident;

use App\Events\ReportSubmitted;
use App\Models\Category;
use App\Models\Purok;
use App\Models\Report;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PurokSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResidentVoiceAndAiAssistanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
        $this->seed(PurokSeeder::class);
    }

    public function test_resident_create_page_renders_step1_layout_with_voice_assistant_and_ai_assistance(): void
    {
        $response = $this->get(route('reports.create'));

        $response->assertOk();

        // 1. Voice Reporting Assistant strip
        $response->assertSee('id="voice-intake-strip"', false);
        $response->assertSee('Voice Reporting Assistant');
        $response->assertSee('Report your concern through an automated voice session.');

        // 2. Problem description
        $response->assertSee('id="description"', false);
        $response->assertSee('id="desc-char-count"', false);

        // 3. Optional category
        $response->assertSee('id="category-heading"', false);
        $response->assertSee('class="cat-chips-wrap"', false);

        // 4. AI Assistance
        $response->assertSee('id="ai-assist-section"', false);
        $response->assertSeeText("Here's what we understood");
        // Numerical confidence must remain hidden on resident UI
        $response->assertSee('id="ai-assist-confidence" hidden', false);

        // 5. Existing category questions
        $response->assertSee('id="dynamic-questions-container"', false);

        // 6. Emergency indicator
        $response->assertSee('class="danger-callout-box"', false);
        $response->assertSee('id="inline-emergency"', false);

        // Simulated voice recorder component & consent markup
        $response->assertSee('voice-instruction-box');
        $response->assertSee('Welcome to the Voice Reporting Assistant');
        $response->assertSee('voice-tts-toggle');
        $response->assertSee('voice-btn-agree');
        $response->assertSee('voice-btn-decline');

        // Modal layout expansion & review screen elements
        $response->assertSee('#voice-recorder-modal.legend-modal', false);
        $response->assertSee('max-width: 900px', false);
        $response->assertSee('Please press the button to start recording your concern.');
        $response->assertSee('voice-review-state');
        $response->assertSee('Review Transcribed Concern');
        $response->assertSee('voice-transcription-preview');
        $response->assertSee('voice-btn-accept');
        $response->assertSee('voice-btn-retry');
        $response->assertSee('voice-btn-not-accept');

        // Sound wave visualizer & sequenced speech consent waiting indicator
        $response->assertSee('voice-soundwave-container');
        $response->assertSee('vwave-bar');
        $response->assertSee('Waiting for your Response', false);
        $response->assertSee('Please say Yes or No, or select an option on your screen.');
    }

    public function test_manual_reporting_submits_cleanly_without_ai_or_voice(): void
    {
        Event::fake([ReportSubmitted::class]);

        $drainage = Category::where('slug', 'drainage')->firstOrFail();
        $purok = Purok::firstOrFail();

        $response = $this->post(route('reports.store'), [
            'description' => 'Clogged ditch along the main street causing water to back up onto sidewalk.',
            'category_id' => $drainage->id,
            'purok_id' => $purok->id,
            'landmark' => 'Near elementary school',
            'answers' => [
                'water_present' => '1',
            ],
            'is_anonymous' => '1',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('reports', [
            'category_id' => $drainage->id,
            'purok_id' => $purok->id,
            'landmark' => 'Near elementary school',
            'is_anonymous' => true,
        ]);

        $report = Report::latest('id')->first();
        $this->assertNotNull($report->resident_access_token_hash);
        $this->assertNull($report->voice_recording_id);
    }

    public function test_ai_assist_analyzes_description_and_suggests_category(): void
    {
        config(['services.gemini.key' => 'test-gemini-key']);
        $drainage = Category::where('slug', 'drainage')->firstOrFail();

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'classification' => 'community_problem',
                                'suggested_category' => 'drainage',
                                'summary' => 'A clogged drainage ditch is backing up on the sidewalk.',
                                'clarification_questions' => ['Is water currently overflowing onto private property?'],
                                'is_emergency' => false,
                                'confidence' => 0.94,
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->postJson(route('reports.analyze-concern'), [
            'description' => 'May baradong kanal dito at umaapaw na ang maruming tubig.',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'classification' => 'community_problem',
                    'suggested_category' => [
                        'id' => $drainage->id,
                        'slug' => 'drainage',
                    ],
                    'summary' => 'A clogged drainage ditch is backing up on the sidewalk.',
                ],
            ]);
    }

    public function test_ai_assist_falls_back_gracefully_when_gemini_fails(): void
    {
        config(['services.gemini.key' => 'test-gemini-key']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response('Server Error', 500),
        ]);

        $response = $this->postJson(route('reports.analyze-concern'), [
            'description' => 'May baradong kanal dito at umaapaw na ang maruming tubig.',
        ]);

        $response->assertStatus(503)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_voice_analyze_endpoint_extracts_category_questions_without_fabricating_unmentioned_answers(): void
    {
        config(['services.gemini.key' => 'test-gemini-key']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'transcript' => 'May baradong kanal sa Purok 2. Umaapaw ang maruming tubig sa kalsada.',
                                'description' => 'May baradong kanal sa Purok 2. Umaapaw ang maruming tubig sa kalsada.',
                                'language' => 'fil',
                                'clarity' => 'clear',
                                'category' => 'drainage',
                                'emergency' => false,
                                'purok' => 'Purok 2',
                                'landmark' => 'Purok 2 canal',
                                'confidence' => 0.91,
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $audioFile = UploadedFile::fake()->create('recording.webm', 100, 'audio/webm');

        $response = $this->postJson(route('reports.voice.analyze'), [
            'audio' => $audioFile,
            'origin' => 'resident',
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'status' => 'done',
                'clarity' => 'clear',
                'summary' => 'May baradong kanal sa Purok 2. Umaapaw ang maruming tubig sa kalsada.',
                'classification' => 'community_problem',
                'question_answers' => [
                    'water_blocked' => 'Yes',
                ],
            ]);

        $qa = $response->json('question_answers');
        // Unmentioned questions like people_affected or garbage_type must NOT be fabricated
        $this->assertArrayNotHasKey('people_affected', $qa);
        $this->assertArrayNotHasKey('garbage_type', $qa);
    }

    public function test_voice_analyze_prefills_garbage_question_deterministically(): void
    {
        config(['services.gemini.key' => 'test-gemini-key']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'transcript' => 'Maraming nabubulok na basura at plastic na nakatambak at may masamang amoy.',
                                'description' => 'Maraming nabubulok na basura at plastic na nakatambak at may masamang amoy.',
                                'language' => 'fil',
                                'clarity' => 'clear',
                                'category' => 'garbage',
                                'emergency' => false,
                                'confidence' => 0.90,
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $audioFile = UploadedFile::fake()->create('recording.webm', 100, 'audio/webm');

        $response = $this->postJson(route('reports.voice.analyze'), [
            'audio' => $audioFile,
            'origin' => 'resident',
        ]);

        $response->assertOk();
        $qa = $response->json('question_answers');
        $this->assertIsArray($qa);
        $this->assertSame('Dumped pile', $qa['garbage_type']);
        $this->assertArrayNotHasKey('water_present', $qa);
    }

    public function test_three_step_form_layout_and_navigation_alignment(): void
    {
        $response = $this->get(route('reports.create'));

        $response->assertOk();

        // Step 1: Issue Details
        $response->assertSee('data-step="1"', false);
        $response->assertSee('Issue Details');

        // Step 2: Location
        $response->assertSee('data-step="2"', false);
        $response->assertSee('Location');
        $response->assertSee('data-wizard-panel="2"', false);
        $response->assertSee('id="purok_id"', false);
        $response->assertSee('id="landmark"', false);
        $response->assertSee('id="btn-quick-locate"', false);

        // Step 3: Photo, Contact & Submit
        $response->assertSee('data-step="3"', false);
        $response->assertSee('Photo, Contact &amp; Submit', false);
        $response->assertSee('data-wizard-panel="3"', false);
        $response->assertSee('id="photo-dropzone"', false);
        $response->assertSee('id="contact-collapsible"', false);
        $response->assertSee('id="is_anonymous"', false);
        $response->assertSee('id="consent_checkbox"', false);
        $response->assertSee('id="btn-final-submit"', false);
    }

    public function test_submission_delivers_private_access_key_on_success_page(): void
    {
        Event::fake([ReportSubmitted::class]);

        $purok = Purok::firstOrFail();
        $drainage = Category::where('slug', 'drainage')->firstOrFail();

        $response = $this->post(route('reports.store'), [
            'description' => 'Severe drainage blockage overflowing into the community basketball court.',
            'category_id' => $drainage->id,
            'purok_id' => $purok->id,
            'landmark' => 'Behind basketball court',
            'is_anonymous' => '0',
            'reporter_name' => 'Maria Clara',
            'reporter_contact' => '09179876543',
            'has_consent_field' => '1',
            'consent' => '1',
        ]);

        $response->assertRedirect();
        $report = Report::latest('id')->firstOrFail();
        $this->assertNotNull($report->resident_access_token_hash);

        // Follow redirect to success page
        $successUrl = route('reports.success', $report->tracking_code);
        $successResponse = $this->get($successUrl);
        $successResponse->assertOk();
        $successResponse->assertSee($report->tracking_code);
        $successResponse->assertSee('tracking-code-display');
        $this->assertSame('no-referrer', $successResponse->headers->get('Referrer-Policy'));
    }

    public function test_success_page_denies_direct_access_without_session_token(): void
    {
        $purok = Purok::firstOrFail();
        $report = Report::factory()->create([
            'purok_id' => $purok->id,
            'resident_access_token_hash' => hash('sha256', 'random-token'),
        ]);

        // Attempt direct access without the session authorization
        $response = $this->get(route('reports.success', $report->tracking_code));
        $response->assertNotFound();
    }

    public function test_duplicate_submission_within_20_seconds_prevents_duplicate_records(): void
    {
        Event::fake([ReportSubmitted::class]);

        $purok = Purok::firstOrFail();
        $drainage = Category::where('slug', 'drainage')->firstOrFail();

        $payload = [
            'description' => 'Exact duplicate text submitted rapidly by resident clicking multiple times.',
            'category_id' => $drainage->id,
            'purok_id' => $purok->id,
            'landmark' => 'Purok 1 center',
            'is_anonymous' => '1',
            'has_consent_field' => '1',
            'consent' => '1',
        ];

        // First submission
        $first = $this->post(route('reports.store'), $payload);
        $first->assertRedirect();
        $initialCount = Report::count();

        // Second immediate submission
        $second = $this->post(route('reports.store'), $payload);
        $second->assertRedirect();

        // Count must remain unchanged
        $this->assertSame($initialCount, Report::count());
    }
}
