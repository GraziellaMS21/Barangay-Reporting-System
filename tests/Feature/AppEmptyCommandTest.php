<?php

namespace Tests\Feature;

use Tests\TestCase;

class AppEmptyCommandTest extends TestCase
{
    protected bool $seedSetup = false;

    public function test_app_empty_command_sets_incomplete_and_redirects_all_pages_to_step1(): void
    {
        $this->artisan('app:empty', ['--force' => true])->assertSuccessful();

        $this->assertFalse(setting('system.setup_completed'));
        $this->assertNotNull(setting('system.setup_token'));

        // When setup is not completed, visiting any public/auth page redirects to step 1
        $this->get('/')->assertRedirect(route('setup.step', ['step' => 1]));
        $this->get('/login')->assertRedirect(route('setup.step', ['step' => 1]));
        $this->get('/reports/create')->assertRedirect(route('setup.step', ['step' => 1]));
        $this->get('/track')->assertRedirect(route('setup.step', ['step' => 1]));

        // Visiting /setup redirects to step 1
        $this->get('/setup')->assertRedirect(route('setup.step', ['step' => 1]));

        // Visiting /setup/step1 or /setup/1 loads step 1 with resident header
        $step1 = $this->get('/setup/step1');
        $step1->assertOk();
        $step1->assertSee('site-header');
        $step1->assertSee('Barangay Calarian Reports');
        $step1->assertSee('System Verification');

        $numericStep1 = $this->get('/setup/1');
        $numericStep1->assertOk();
        $numericStep1->assertSee('site-header');
        $numericStep1->assertSee('Barangay Calarian Reports');
    }
}
