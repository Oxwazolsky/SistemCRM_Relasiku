<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\WhatsappBotConversation;
use App\Services\WhatsappConsultationBot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class GreetingResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! str_ends_with(DB::connection()->getDatabaseName(), '_test')) $this->markTestSkipped('Dedicated test database required.');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel()) DB::rollBack();
        parent::tearDown();
    }

    private function bot(): WhatsappConsultationBot
    {
        Service::create(['name' => 'Layanan Uji', 'category' => 'Test', 'active' => true]);

        return app(WhatsappConsultationBot::class);
    }

    private function phone(): string
    {
        return '628'.random_int(100000000, 999999999);
    }

    /** Walk a fresh conversation up to the "Siapa nama Anda?" prompt. */
    private function stuckAtNamePrompt(WhatsappConsultationBot $bot, string $phone): void
    {
        foreach (['MENU', '1', '1'] as $text) $bot->receive($phone, (string) Str::uuid(), $text);
        $this->assertSame('name', WhatsappBotConversation::where('phone', $phone)->firstOrFail()->step);
    }

    public function test_greeting_arriving_mid_flow_resets_the_pending_question(): void
    {
        $bot = $this->bot();
        $phone = $this->phone();
        $this->stuckAtNamePrompt($bot, $phone);

        // The exact scenario from the demo: "hii hello" used to be eaten as the name.
        $reply = $bot->receive($phone, (string) Str::uuid(), 'hii hello');

        $this->assertStringContainsString('selamat datang', $reply);
        $this->assertStringContainsString('MENU', $reply);
        $conversation = WhatsappBotConversation::where('phone', $phone)->firstOrFail();
        $this->assertSame('menu', $conversation->step);
        $this->assertSame([], $conversation->answers);
    }

    public function test_stretched_and_multi_word_greetings_are_recognised(): void
    {
        $bot = $this->bot();
        foreach (['halooo', 'hai hai', 'hi hi', 'Hellooo', 'assalamu alaikum', 'pagi pagi'] as $greeting) {
            $phone = $this->phone();
            $this->stuckAtNamePrompt($bot, $phone);
            $reply = $bot->receive($phone, (string) Str::uuid(), $greeting);
            $this->assertStringContainsString('selamat datang', $reply, "Greeting not recognised: {$greeting}");
            $this->assertSame('menu', WhatsappBotConversation::where('phone', $phone)->firstOrFail()->step, "State not reset by: {$greeting}");
        }
    }

    public function test_a_name_merely_starting_like_a_greeting_is_still_taken_as_the_name(): void
    {
        $bot = $this->bot();
        foreach (['Hilmi', 'Hai Budi', 'Hello Kitty'] as $name) {
            $phone = $this->phone();
            $this->stuckAtNamePrompt($bot, $phone);
            $reply = $bot->receive($phone, (string) Str::uuid(), $name);

            $this->assertStringContainsString('Terima kasih, *'.$name.'*', $reply, "Name mistaken for a greeting: {$name}");
            $conversation = WhatsappBotConversation::where('phone', $phone)->firstOrFail();
            $this->assertSame('email', $conversation->step, "Name not accepted: {$name}");
        }
    }

    public function test_greeting_still_welcomes_from_the_menu_step(): void
    {
        $bot = $this->bot();
        $phone = $this->phone();
        $bot->receive($phone, (string) Str::uuid(), 'MENU');

        $this->assertStringContainsString('selamat datang', $bot->receive($phone, (string) Str::uuid(), 'halo'));
    }

    public function test_greeting_does_not_resume_a_chat_handed_over_to_cs(): void
    {
        $bot = $this->bot();
        $phone = $this->phone();
        $bot->receive($phone, (string) Str::uuid(), 'MENU');
        $bot->receive($phone, (string) Str::uuid(), 'CS');

        // While CS owns the chat only MENU resumes the bot, greeting included.
        $this->assertSame('', $bot->receive($phone, (string) Str::uuid(), 'hii hello'));
        $this->assertTrue(WhatsappBotConversation::where('phone', $phone)->firstOrFail()->handed_off);
    }
}
