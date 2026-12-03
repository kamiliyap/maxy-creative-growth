<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_home_redirects_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_dashboard_pages_render_and_mark_the_active_navigation(): void
    {
        $this->withoutVite();

        foreach ([
            '/dashboard' => 'Social Media Analytics',
            '/analytics/daily' => 'Daily Analytics',
            '/analytics/monthly' => 'Monthly Analytics',
            '/analytics/growth' => 'Growth Analysis',
            '/analytics/anomalies' => 'Data Anomalies',
            '/import-history' => 'Import History',
        ] as $path => $heading) {
            $this->get($path)->assertOk()->assertSee('<h1>'.$heading.'</h1>', false)->assertSee('aria-current="page"', false);
        }
    }
}
