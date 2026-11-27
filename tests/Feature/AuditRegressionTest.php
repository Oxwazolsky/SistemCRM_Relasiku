<?php

namespace Tests\Feature;

use App\Models\{Contact, Inquiry, Opportunity, Order, Service, Ticket, User};
use App\Services\HandlingWorkflow;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression coverage for audit fixes. Uses the dedicated *_test database and
 * rolls every fixture back; production data is never touched.
 */
class AuditRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_test')) {
            $this->markTestSkipped('Dedicated test database required.');
        }
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel()) DB::rollBack();
        parent::tearDown();
    }

    public function test_public_complaint_creates_a_linked_ticket(): void
    {
        $service = Service::create(['name' => 'Audit complaint', 'category' => 'Desain', 'active' => true]);
        $this->post(route('inquiry.store'), ['name' => 'Complainant', 'phone' => '08125551111',
            'service_id' => $service->id, 'requirement' => 'Cetak rusak', 'intent' => 'complaint', 'consent' => 'on'])
            ->assertRedirect();

        $inquiry = Inquiry::where('submitted_phone', '08125551111')->firstOrFail();
        $ticket = Ticket::where('inquiry_id', $inquiry->id)->sole();
        $this->assertSame('baru', $ticket->status);
        $this->assertSame('active', app(HandlingWorkflow::class)->state($inquiry));

        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $this->actingAs($cs)->get(route('inquiries.show', $inquiry))->assertOk()->assertSee('Tiket #'.$ticket->id);
        $this->get(route('tickets.index'))->assertOk()->assertSee($ticket->subject);
    }

    public function test_owner_verification_requires_an_active_cs_assignment(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $service = Service::create(['name' => 'Audit verify', 'category' => 'Desain', 'active' => true]);
        $inquiry = Inquiry::create(['service_id' => $service->id, 'submitted_name' => 'Belum ditugaskan',
            'submitted_phone' => '08127771111', 'requirement' => 'Cetak', 'status' => 'baru',
            'source' => 'website', 'intent' => 'order']);

        $this->actingAs($owner)->put(route('inquiries.verify', $inquiry), ['identity_confirmed' => 1])
            ->assertRedirect()->assertSessionHasErrors('contact_id');
        $this->assertSame('baru', $inquiry->fresh()->status);

        $this->put(route('inquiries.assign', $inquiry), ['assigned_to' => $cs->id])->assertRedirect();
        $this->put(route('inquiries.verify', $inquiry->fresh()), ['identity_confirmed' => 1])->assertRedirect();
        $this->assertSame('terverifikasi', $inquiry->fresh()->status);
    }

    public function test_report_owner_filter_includes_inquiries_without_a_contact(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $service = Service::create(['name' => 'Audit filter', 'category' => 'Desain', 'active' => true]);
        Inquiry::create(['service_id' => $service->id, 'assigned_to' => $cs->id, 'status' => 'baru',
            'submitted_name' => 'Tanpa kontak', 'submitted_phone' => '08128881111',
            'requirement' => 'Konsultasi', 'source' => 'whatsapp', 'intent' => 'consultation']);

        $this->actingAs($owner)->get(route('reports.index', ['owner_id' => $cs->id]))
            ->assertOk()
            ->assertViewHas('metrics', fn ($m) => (int) $m['inquiries'] === 1)
            ->assertViewHas('leadSeries', fn ($series) => $series->sum('value') >= 1);
    }

    public function test_monthly_lead_chart_keeps_zero_months(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $service = Service::create(['name' => 'Audit chart', 'category' => 'Desain', 'active' => true]);
        $inquiry = Inquiry::create(['service_id' => $service->id, 'submitted_name' => 'Chart',
            'requirement' => 'Lead', 'source' => 'website', 'status' => 'baru', 'consent_at' => now()]);
        $inquiry->created_at = now()->subMonths(2);
        $inquiry->save();

        $this->actingAs($owner)->get(route('reports.index', [
            'from' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'to' => now()->endOfMonth()->toDateString(),
        ]))->assertOk()->assertViewHas('leadSeries', function ($series) {
            return $series->count() >= 4 && $series->contains(fn ($point) => $point['value'] === 0);
        });
    }

    public function test_missing_attachment_feature_returns_not_found_instead_of_500(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $this->actingAs($cs)->get('/inquiry-attachments/1')->assertNotFound();
    }

    public function test_repeated_confirmation_does_not_claim_a_new_order(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $contact = Contact::create(['name' => 'Repeat buyer', 'phone' => '08128880009', 'owner_id' => $cs->id, 'stage' => 'pelanggan']);
        $service = Service::create(['name' => 'Repeat service', 'category' => 'Cetak', 'active' => true]);
        $inquiry = Inquiry::create(['contact_id' => $contact->id, 'assigned_to' => $cs->id, 'service_id' => $service->id,
            'requirement' => 'Cetak', 'status' => 'terverifikasi', 'verified_at' => now(), 'intent' => 'order']);

        $this->actingAs($cs);
        $this->post(route('inquiries.confirm-order', $inquiry), ['final_value' => 100000, 'customer_confirmed' => 1])
            ->assertRedirect()->assertSessionHas('success', 'Pesanan dikonfirmasi.');
        $this->post(route('inquiries.confirm-order', $inquiry), ['final_value' => 200000, 'customer_confirmed' => 1])
            ->assertRedirect()->assertSessionHas('success', 'Pesanan ini sudah dikonfirmasi sebelumnya. Nilai pesanan tidak diubah.');

        $order = Order::where('opportunity_id', $inquiry->fresh()->opportunity_id)->sole();
        $this->assertEquals(100000, $order->final_value);
    }

    public function test_cancelled_order_makes_inquiry_state_cancelled(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $service = Service::create(['name' => 'Cancel state service', 'category' => 'Cetak', 'active' => true]);
        $contact = Contact::create(['name' => 'Cancel state buyer', 'phone' => '08127770009', 'owner_id' => $cs->id, 'stage' => 'pelanggan']);
        $opportunity = Opportunity::create(['contact_id' => $contact->id, 'owner_id' => $cs->id, 'service_id' => $service->id,
            'title' => 'Cancel state', 'stage' => 'berhasil', 'estimated_value' => 500000]);
        $inquiry = Inquiry::create(['contact_id' => $contact->id, 'assigned_to' => $cs->id, 'service_id' => $service->id,
            'requirement' => 'Cetak', 'status' => 'terverifikasi', 'opportunity_id' => $opportunity->id, 'intent' => 'order']);
        $order = Order::create(['order_code' => 'CANCEL-STATE-1', 'contact_id' => $contact->id,
            'opportunity_id' => $opportunity->id, 'final_value' => 500000, 'status' => 'baru']);

        $this->assertSame('converted', app(HandlingWorkflow::class)->state($inquiry));
        $this->actingAs($owner)->put(route('orders.update', $order), [
            'status' => 'dibatalkan', 'cancellation_reason' => 'Regresi status inbox',
        ])->assertRedirect();

        $this->assertSame('cancelled', app(HandlingWorkflow::class)->state($inquiry->fresh()));
    }

    public function test_staff_created_inquiry_does_not_claim_customer_consent(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $contact = Contact::create(['name' => 'Staff inquiry', 'phone' => '08126660009', 'owner_id' => $cs->id, 'stage' => 'lead']);
        $service = Service::create(['name' => 'Staff service', 'category' => 'Cetak', 'active' => true]);

        $this->actingAs($cs)->post(route('inquiries.store'), [
            'contact_id' => $contact->id, 'service_id' => $service->id, 'requirement' => 'Catatan staf',
        ])->assertRedirect();

        $this->assertNull(Inquiry::where('requirement', 'Catatan staf')->sole()->consent_at);
    }

    public function test_blank_select_options_do_not_block_contact_creation(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $this->actingAs($cs)->post(route('contacts.store'), [
            'name' => 'Blank selects', 'phone' => '08129990005', 'stage' => '',
            'owner_id' => '', 'source' => '', 'email' => '', 'organization' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('contacts', ['name' => 'Blank selects', 'stage' => 'lead']);
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $this->actingAs($cs)->post(route('contacts.store'), [
            'name' => 'Bad phone', 'phone' => 'abc-xyz-!!',
        ])->assertSessionHasErrors('phone');
        $this->assertDatabaseMissing('contacts', ['name' => 'Bad phone']);
    }

    public function test_admin_can_create_service_without_choosing_active(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'active' => true]);
        $this->actingAs($admin)->post(route('admin.services.store'), [
            'name' => 'Blank active', 'category' => 'Cetak', 'active' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('services', ['name' => 'Blank active']);
    }

    public function test_transfer_reassigns_linked_whatsapp_conversation(): void
    {
        $csA = User::factory()->create(['role' => 'cs', 'active' => true]);
        $csB = User::factory()->create(['role' => 'cs', 'active' => true]);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $service = Service::create(['name' => 'Audit transfer', 'category' => 'Desain', 'active' => true]);
        $contact = Contact::create(['name' => 'Transfer buyer', 'phone' => '08124441111', 'owner_id' => $csA->id, 'stage' => 'pelanggan']);
        $inquiry = Inquiry::create(['contact_id' => $contact->id, 'assigned_to' => $csA->id,
            'service_id' => $service->id, 'requirement' => 'Cetak', 'status' => 'terverifikasi', 'intent' => 'order']);
        $conversation = \App\Models\WhatsappBotConversation::create(['phone' => '08124441111',
            'handed_off' => true, 'inquiry_id' => $inquiry->id, 'assigned_to' => $csA->id, 'handling_status' => 'active']);

        $this->actingAs($owner);
        $transfer = app(\App\Services\ContactTransfer::class);
        $transfer->transfer($contact, $csB, $transfer->preview($contact));

        $this->assertSame($csB->id, (int) $inquiry->fresh()->assigned_to);
        $this->assertSame($csB->id, (int) $conversation->fresh()->assigned_to);
    }

    public function test_order_cancellation_syncs_opportunity_stage(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $owner = User::factory()->create(['role' => 'owner', 'active' => true]);
        $service = Service::create(['name' => 'Audit cancel', 'category' => 'Desain', 'active' => true]);
        $contact = Contact::create(['name' => 'Audit buyer', 'phone' => '08129991111', 'owner_id' => $cs->id, 'stage' => 'pelanggan']);
        $opportunity = Opportunity::create(['contact_id' => $contact->id, 'service_id' => $service->id,
            'owner_id' => $cs->id, 'title' => 'Audit deal', 'estimated_value' => 500000, 'stage' => 'berhasil']);
        $order = Order::create(['order_code' => 'AUDIT-1', 'contact_id' => $contact->id,
            'opportunity_id' => $opportunity->id, 'final_value' => 500000, 'status' => 'baru']);

        $this->actingAs($owner)->put(route('orders.update', $order), [
            'status' => 'dibatalkan', 'cancellation_reason' => 'Audit pembatalan',
        ])->assertRedirect();

        $this->assertSame('dibatalkan', $order->fresh()->status);
        $this->assertSame('gagal', $opportunity->fresh()->stage);
    }
}
