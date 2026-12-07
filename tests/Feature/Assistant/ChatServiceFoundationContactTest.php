<?php

namespace Tests\Feature\Assistant;

use App\Models\AssistantConversation;
use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\FamilyGraphService;
use App\Services\Assistant\KnowledgeSearch;
use App\Services\Assistant\OpenAiClient;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatServiceFoundationContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_contacts_are_returned_without_redaction_for_public_and_staff(): void
    {
        config([
            'assistant.enabled' => true,
            'assistant.foundation_contacts.address' => 'Jl. Contoh No. 12, Bandung',
            'assistant.foundation_contacts.phone' => '081234567890',
            'assistant.foundation_contacts.email' => 'kantor@example.test',
        ]);
        $service = $this->service();

        foreach (['public' => null, 'internal' => new User(['role' => 'approver'])] as $audience => $user) {
            foreach ([
                'Di mana alamat yayasan?' => 'Alamat yayasan: Jl. Contoh No. 12, Bandung',
                'Berapa nomor telepon yayasan?' => 'Nomor telepon yayasan: 081234567890',
                'Apa email yayasan?' => 'Email yayasan: kantor@example.test',
                'Apa alamat email kantor?' => 'Email yayasan: kantor@example.test',
                'Apa alamat yayasan Sajarah Timbanganten?' => 'Alamat yayasan: Jl. Contoh No. 12, Bandung',
                'Apa alamat yayasan TIMGRAVID?' => 'Alamat yayasan: Jl. Contoh No. 12, Bandung',
            ] as $question => $answer) {
                $this->assertSame($answer, $service->reply($question, $audience, $user)['answer']);
            }
        }
    }

    public function test_unapproved_or_missing_contacts_are_not_invented(): void
    {
        config(['assistant.enabled' => true, 'assistant.foundation_contacts.email' => null]);

        $this->assertSame(
            'Email yayasan belum tersedia sebagai informasi publik yang disetujui.',
            $this->service()->reply('Apa email yayasan?', 'public', null)['answer'],
        );
    }

    public function test_personal_contacts_are_refused_even_when_the_foundation_is_mentioned_or_in_a_follow_up(): void
    {
        config(['assistant.enabled' => true, 'assistant.foundation_contacts.phone' => '081234567890']);
        $service = $this->service();
        $user = User::create([
            'name' => 'Admin Uji',
            'email' => 'contact-test@example.test',
            'password' => 'test-password',
            'role' => 'admin',
        ]);

        foreach (['public' => null, 'internal' => $user] as $audience => $actor) {
            $conversation = AssistantConversation::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'user_id' => $actor?->id,
                'session_hash' => $audience === 'public' ? 'test-session' : null,
                'audience' => $audience,
                'title' => 'Siti Aminah',
            ]);
            $conversation->messages()->create(['role' => 'user', 'content' => 'Siapa Siti Aminah?']);
            $conversation->messages()->create(['role' => 'assistant', 'content' => 'Siti Aminah.', 'sources' => []]);

            foreach (['Nomor telepon Siti Aminah?', 'Alamat Siti Aminah di yayasan?', 'Alamat yayasan Sajarah Timbanganten dan Siti?', 'Bagaimana dengan alamatnya?', 'Bagaimana dengan nomornya?'] as $question) {
                $reply = $service->reply($question, $audience, $actor, $conversation->uuid, 'test-session');
                $this->assertStringContainsString('data pribadi', $reply['answer']);
                $this->assertStringNotContainsString('081234567890', $reply['answer']);
            }
        }
    }

    private function service(): ChatService
    {
        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');
        $redactor = new SensitiveDataRedactor();

        return new ChatService(
            new KnowledgeSearch($redactor),
            $openAi,
            $redactor,
            new FamilyGraphService(),
            new AvailabilityRecommendationService(),
        );
    }
}
