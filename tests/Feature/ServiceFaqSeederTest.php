<?php

namespace Tests\Feature;

use App\Models\{BotFaq, Service, User};
use App\Services\WhatsappConsultationBot;
use Database\Seeders\ServiceFaqSeeder;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

/**
 * Seeder test must not wipe a shared *_test database (RefreshDatabase did).
 * Every fixture is rolled back after the test; existing QA data stays intact.
 */
class ServiceFaqSeederTest extends TestCase
{
    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        if (! str_ends_with((string) $connection->getDatabaseName(), '_test')) {
            $this->markTestSkipped('Dedicated test database required; refusing to touch '.$connection->getDatabaseName());
        }
        if (! Schema::hasTable('services') || ! Schema::hasTable('bot_faqs') || ! Schema::hasTable('users')) {
            $this->markTestSkipped('Test database must be migrated before running feature tests.');
        }
        $connection->beginTransaction();
        $this->transactionStarted = true;
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) DB::rollBack();
        parent::tearDown();
    }

    public function test_seeding_is_idempotent_and_preserves_existing_content_and_accounts(): void
    {
        $service = Service::create(['name' => 'Poster Acara', 'category' => 'Kategori pribadi', 'active' => false]);
        $faq = BotFaq::create(['question' => 'Bagaimana memulai konsultasi atau permintaan pesanan?', 'answer' => 'Jawaban pengguna', 'active' => false]);
        $custom = BotFaq::create(['question' => 'Pertanyaan khusus', 'answer' => 'Tetap utuh', 'active' => true]);
        $other = Service::create(['name' => 'Layanan pribadi', 'category' => 'Khusus', 'active' => true]);
        $user = User::factory()->create();
        $before = [$service->fresh()->getAttributes(), $faq->fresh()->getAttributes(), $custom->fresh()->getAttributes(), $other->fresh()->getAttributes(), $user->fresh()->getAttributes()];
        $servicesBefore = Service::count();
        $faqsBefore = BotFaq::count();
        $usersBefore = User::count();

        $seeder = new ServiceFaqSeeder();
        $newServices = collect(array_keys($seeder->services()))->reject(fn ($name) => Service::where('name', $name)->exists())->count();
        $newFaqs = collect(array_keys($seeder->faqs()))->reject(fn ($question) => BotFaq::where('question', $question)->exists())->count();

        $this->seed(ServiceFaqSeeder::class);
        $this->seed(ServiceFaqSeeder::class);

        $this->assertSame($servicesBefore + $newServices, Service::count());
        $this->assertSame($faqsBefore + $newFaqs, BotFaq::count());
        $this->assertSame($usersBefore, User::count());
        $this->assertSame($before, [$service->fresh()->getAttributes(), $faq->fresh()->getAttributes(), $custom->fresh()->getAttributes(), $other->fresh()->getAttributes(), $user->fresh()->getAttributes()]);
    }

    public function test_all_seeded_faqs_are_accessible_by_their_menu_number(): void
    {
        $servicesBefore = Service::count();
        $faqsBefore = BotFaq::count();
        $seeder = new ServiceFaqSeeder();
        $newServices = collect(array_keys($seeder->services()))->reject(fn ($name) => Service::where('name', $name)->exists())->count();
        $newFaqs = collect(array_keys($seeder->faqs()))->reject(fn ($question) => BotFaq::where('question', $question)->exists())->count();

        $this->seed(ServiceFaqSeeder::class);

        $this->assertSame($servicesBefore + $newServices, Service::count());
        $this->assertSame($faqsBefore + $newFaqs, BotFaq::count());
        $bot = app(WhatsappConsultationBot::class);
        $phone = '6281234567890';
        $menu = $bot->receive($phone, 'seed-faq-menu', '2');
        foreach (BotFaq::where('active', true)->orderBy('id')->get() as $index => $faq) {
            $this->assertStringContainsString('*'.($index + 1).'.* '.$faq->question, $menu);
            $this->assertLessThanOrEqual(255, mb_strlen($faq->question));
            $this->assertLessThanOrEqual(3000, mb_strlen($faq->answer));
            $reply = $bot->receive($phone, 'seed-faq-answer-'.$index, (string) ($index + 1));
            $this->assertStringContainsString($faq->answer, $reply);
        }
    }
}
