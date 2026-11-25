<?php

namespace Tests\Feature\Telemetry;

use App\Models\User;
use App\Support\TelemetrySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Offline deployments set OPENMES_TELEMETRY=false. Reporting is then off no
 * matter what an admin ticks, so the installer and Settings → System must not
 * offer a toggle that would do nothing.
 */
class TelemetryForcedOffUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');

        return $admin;
    }

    /** The data InstallController::showAdminForm() hands the view on a fresh install. */
    private function installerViewData(): array
    {
        return [
            'adminConfig' => [
                'site_name' => 'OpenMES',
                'site_url' => 'http://localhost',
                'admin_username' => '',
                'admin_email' => '',
            ],
            'preset' => false,
        ];
    }

    public function test_forced_off_follows_the_env_switch(): void
    {
        config()->set('telemetry.enabled', false);
        $this->assertTrue(TelemetrySettings::forcedOff());

        config()->set('telemetry.enabled', 'false');
        $this->assertTrue(TelemetrySettings::forcedOff());

        config()->set('telemetry.enabled', null);
        $this->assertFalse(TelemetrySettings::forcedOff(), 'Unset env leaves the choice to the admin.');

        config()->set('telemetry.enabled', true);
        $this->assertFalse(TelemetrySettings::forcedOff());
    }

    public function test_system_settings_report_the_toggle_as_forced_off(): void
    {
        config()->set('telemetry.enabled', false);

        $response = $this->actingAs($this->admin())->get('/settings/system')->assertOk();

        $this->assertTrue($response->viewData('page')['props']['settings']['telemetry_forced_off']);
    }

    public function test_system_settings_offer_the_toggle_when_env_is_unset(): void
    {
        config()->set('telemetry.enabled', null);

        $response = $this->actingAs($this->admin())->get('/settings/system')->assertOk();

        $this->assertFalse($response->viewData('page')['props']['settings']['telemetry_forced_off']);
    }

    public function test_installer_omits_the_checkbox_when_forced_off(): void
    {
        config()->set('telemetry.enabled', false);

        $this->withViewErrors([])->view('install.admin', $this->installerViewData())
            ->assertDontSee('Send anonymous usage reports')
            ->assertDontSee('name="telemetry_enabled"', false);
    }

    public function test_installer_shows_the_checkbox_when_env_is_unset(): void
    {
        config()->set('telemetry.enabled', null);

        $this->withViewErrors([])->view('install.admin', $this->installerViewData())
            ->assertSee('Send anonymous usage reports')
            ->assertSee('name="telemetry_enabled"', false);
    }
}
