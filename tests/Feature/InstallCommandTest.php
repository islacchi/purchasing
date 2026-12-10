<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_command_completes_on_an_existing_database(): void
    {
        // The command only writes .env when it is missing; never do that from
        // a test. CI without a local .env simply skips this check.
        if (! file_exists(base_path('.env'))) {
            $this->markTestSkipped('The installer test needs an existing .env so it never writes one.');
        }

        // Keep key:generate out of the test: the in-memory config already has
        // a key in a normal installation, but a fresh checkout might not.
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);

        $this->artisan('app:install', ['--force' => true, '--no-seed' => true])
            ->expectsOutputToContain('Ready')
            ->assertSuccessful();
    }
}
