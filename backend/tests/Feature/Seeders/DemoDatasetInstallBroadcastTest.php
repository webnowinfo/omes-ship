<?php

namespace Tests\Feature\Seeders;

use App\Extension\FilterRegistry;
use App\Models\Line;
use App\Support\DemoDatasetRegistry;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

/**
 * Loading an example company writes thousands of rows. Each one used to send
 * its own live delta synchronously, and with Reverb down every send waited
 * for a connection timeout — the onboarding request hung until the web server
 * gave up on it. The install now runs on the `null` broadcast connection.
 */
class DemoDatasetInstallBroadcastTest extends TestCase
{
    use RefreshDatabase;

    /** Every broadcast that reached the spy connection. */
    private \ArrayObject $sent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sent = $sent = new \ArrayObject;
        Broadcast::extend('spy', fn () => new class($sent) extends Broadcaster
        {
            public function __construct(private \ArrayObject $sent) {}

            public function auth($request) {}

            public function validAuthenticationResponse($request, $result) {}

            public function broadcast(array $channels, $event, array $payload = [])
            {
                $this->sent[] = $event;
            }
        });

        config([
            'broadcasting.connections.spy' => ['driver' => 'spy'],
            'broadcasting.default' => 'spy',
        ]);
    }

    public function test_installing_an_example_company_broadcasts_nothing(): void
    {
        DemoDatasetRegistry::install('shipyard');

        $this->assertGreaterThan(0, Line::count(), 'The dataset was not installed.');
        $this->assertCount(0, $this->sent, 'Seeding sent live deltas.');
        $this->assertSame('spy', config('broadcasting.default'));

        // Control: the spy is wired up, so the silence above is real.
        Line::factory()->create();
        $this->assertNotCount(0, $this->sent, 'A normal write after the install should broadcast again.');
    }

    public function test_the_connection_is_restored_when_a_seeder_fails(): void
    {
        app(FilterRegistry::class)->addFilter('demo.datasets', fn (array $sets) => $sets + [
            'broken' => [
                'label' => 'Broken',
                'description' => 'Throws.',
                'industry' => 'Test',
                'seeders' => [ThrowingDemoSeeder::class],
            ],
        ]);

        try {
            DemoDatasetRegistry::install('broken');
            $this->fail('The seeder exception should propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('seeder failed', $e->getMessage());
        }

        $this->assertSame('spy', config('broadcasting.default'));
    }
}

class ThrowingDemoSeeder extends Seeder
{
    public function run(): void
    {
        throw new \RuntimeException('seeder failed');
    }
}
