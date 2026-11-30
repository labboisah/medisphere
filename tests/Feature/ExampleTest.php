<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_serves_the_portal(): void
    {
        config(['platform.synthetic_management_enabled' => false]);
        $this->withoutVite()->get('/')
            ->assertOk()
            ->assertSee('id="root"', false)
            ->assertSee('data-public-environment="non-production"', false)
            ->assertSee('data-portal-access="disabled"', false)
            ->assertSee('MediSphere | Connected Healthcare for Sokoto and Beyond')
            ->assertSee('<meta name="robots" content="noindex, nofollow" />', false)
            ->assertSee('Loading MediSphere...')
            ->assertDontSee('MediSphere Platform');
    }

    public function test_login_route_renders_the_dedicated_branded_login_shell(): void
    {
        config(['platform.synthetic_management_enabled' => true]);
        $this->app['env'] = 'local';

        $this->withoutVite()->get('/login')
            ->assertOk()
            ->assertSee('data-app-page="login"', false)
            ->assertSee('Sign in | MediSphere')
            ->assertSee('<meta name="robots" content="noindex, nofollow" />', false);
    }

    public function test_login_route_keeps_portal_access_disabled_in_production(): void
    {
        config(['platform.synthetic_management_enabled' => true]);
        $this->app['env'] = 'production';

        $this->withoutVite()->get('/login')
            ->assertOk()
            ->assertSee('data-app-page="login"', false)
            ->assertSee('data-portal-access="disabled"', false);
    }

    public function test_unknown_web_routes_render_the_branded_not_found_page(): void
    {
        $this->get('/page-that-does-not-exist')
            ->assertNotFound()
            ->assertSee('<title>404 | MediSphere</title>', false)
            ->assertSee('We could not find that page.');
    }

    public function test_forbidden_web_responses_render_the_branded_access_error_page(): void
    {
        Route::get('/test-errors/forbidden', function (): void {
            abort(403);
        });

        $this->get('/test-errors/forbidden')
            ->assertForbidden()
            ->assertSee('403')
            ->assertSee('You do not have access to this page.');
    }

    public function test_production_portal_does_not_advertise_synthetic_sign_in(): void
    {
        config(['platform.synthetic_management_enabled' => true]);
        $this->app['env'] = 'production';
        $this->withoutVite()->get('/')
            ->assertOk()
            ->assertSee('data-public-environment="production"', false)
            ->assertSee('data-portal-access="disabled"', false)
            ->assertSee('<meta name="robots" content="index, follow" />', false);
    }

    public function test_unknown_api_routes_are_not_served_the_portal(): void
    {
        $this->getJson('/api/v1/not-a-route')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }
}
