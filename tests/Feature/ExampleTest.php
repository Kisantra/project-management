<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guest_dashboard_redirects_to_panel_login(): void
    {
        $this->get('/')->assertRedirect(route('filament.admin.auth.login'));
    }
}
