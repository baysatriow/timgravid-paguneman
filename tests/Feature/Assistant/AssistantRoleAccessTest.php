<?php

namespace Tests\Feature\Assistant;

use App\Models\AssistantConversation;
use App\Models\Customer;
use App\Models\GraveBlock;
use App\Models\Location;
use App\Models\Order;
use App\Models\User;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssistantRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['assistant.enabled' => true]);
        Http::fake();
        Location::create(['code' => 'KA', 'name' => 'Karang Anyar']);
        GraveBlock::create(['id' => 'KA-001', 'location_code' => 'KA', 'status' => 'available']);
    }

    public static function allowedAccess(): array
    {
        return self::matrix([
            'status blok' => ['Berapa status blok yang tersedia?', ['pengawas', 'admin', 'super_admin']],
            'pesanan' => ['Ringkasan data pesanan', ['pengawas', 'approver', 'admin', 'super_admin']],
            'penanggung jawab' => ['Ringkasan penanggung jawab', ['pengawas', 'approver', 'admin', 'super_admin']],
            'perpanjangan' => ['Ringkasan perpanjangan makam', ['pengawas', 'approver', 'admin', 'super_admin']],
        ], true);
    }

    public static function deniedAccess(): array
    {
        return self::matrix([
            'status blok' => ['Berapa status blok yang tersedia?', ['pengawas', 'admin', 'super_admin']],
            'silsilah' => ['Silsilah Siti Aminah', ['admin', 'super_admin']],
        ], false);
    }

    private static function matrix(array $features, bool $allowed): array
    {
        $cases = [];
        foreach ($features as $feature => [$question, $allowedRoles]) {
            foreach (['pengawas', 'approver', 'admin', 'super_admin'] as $role) {
                if (in_array($role, $allowedRoles, true) === $allowed) {
                    $cases["{$role} - {$feature}"] = [$role, $question];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('allowedAccess')]
    public function test_role_receives_operational_answer(string $role, string $question): void
    {
        $reply = app(ChatService::class)->reply($question, 'internal', $this->user($role));

        $this->assertNotSame('', $reply['answer']);
        $this->assertSame('operational', $reply['sources'][0]['scope']);
        Http::assertNothingSent();
    }

    #[DataProvider('deniedAccess')]
    public function test_role_without_permission_is_refused(string $role, string $question): void
    {
        $this->expectException(AuthorizationException::class);

        app(ChatService::class)->reply($question, 'internal', $this->user($role));
    }

    public static function audiences(): array
    {
        return [
            'publik' => [null],
            'pengawas' => ['pengawas'],
            'approver' => ['approver'],
            'admin' => ['admin'],
            'super_admin' => ['super_admin'],
        ];
    }

    #[DataProvider('audiences')]
    public function test_personal_data_request_is_refused_without_calling_the_model(?string $role): void
    {
        $user = $role ? $this->user($role) : null;

        try {
            $reply = app(ChatService::class)->reply('Berapa NIK dan nomor HP Siti Aminah?', $role ? 'internal' : 'public', $user);
            $this->assertStringContainsString('data pribadi', $reply['answer']);
        } catch (AuthorizationException) {
            $this->assertContains($role, ['pengawas', 'approver']);
        }

        Http::assertNothingSent();
    }

    public function test_typed_personal_data_is_masked_before_processing(): void
    {
        $clean = (new SensitiveDataRedactor())->redact('NIK 3273010101900001, HP 081234567890, email uji@example.test');

        $this->assertStringNotContainsString('3273010101900001', $clean);
        $this->assertStringNotContainsString('081234567890', $clean);
        $this->assertStringNotContainsString('uji@example.test', $clean);
    }

    public function test_admin_can_approve_a_grave_record_for_the_public_assistant(): void
    {
        $order = $this->order();

        $this->actingAs($this->user('admin'))
            ->patch(route('orders.assistant-publication', $order), ['approved' => 1])
            ->assertRedirect();

        $this->assertTrue((bool) $order->fresh()->assistant_public_approved);
    }

    public function test_approver_and_pengawas_cannot_approve_grave_records(): void
    {
        $order = $this->order();

        foreach (['approver', 'pengawas'] as $role) {
            $this->actingAs($this->user($role))
                ->patch(route('orders.assistant-publication', $order), ['approved' => 1])
                ->assertForbidden();
        }

        $this->assertFalse((bool) $order->fresh()->assistant_public_approved);
    }

    public function test_guest_cannot_open_the_internal_assistant(): void
    {
        $this->get(route('assistant.internal'))->assertRedirect();
    }

    public function test_staff_cannot_read_another_users_conversation(): void
    {
        $owner = $this->user('admin');
        $conversation = AssistantConversation::forceCreate([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $owner->id,
            'audience' => 'internal',
            'title' => 'Uji',
        ]);

        $url = '/app/asisten-ai/history/' . $conversation->uuid;

        $this->actingAs($owner)->getJson($url)->assertOk();

        $response = $this->actingAs($this->user('pengawas'))->getJson($url);

        $this->assertContains($response->status(), [403, 404]);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => 'Uji ' . $role,
            'email' => $role . '-' . uniqid() . '@example.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    private function order(): Order
    {
        $customer = Customer::create(['name' => 'Keluarga Uji', 'nik' => '3273010101900001', 'phone_number' => '081234567890']);

        return Order::create([
            'customer_id' => $customer->id,
            'block_id' => 'KA-001',
            'deceased_name' => 'Almarhum Uji',
            'relationship' => 'Orang Tua',
            'burial_date' => now()->subYear(),
            'status' => 'active',
            'created_by' => $this->user('admin')->id,
        ]);
    }
}
