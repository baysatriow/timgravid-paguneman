<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\AssistantChatRouter;
use App\Services\Assistant\AssistantServiceUnavailable;
use App\Services\Assistant\DeepSeekClient;
use App\Services\Assistant\OllamaClient;
use Tests\TestCase;

class AssistantChatRouterTest extends TestCase
{
    public function test_it_selects_a_provider_per_audience(): void
    {
        config([
            'assistant.chat.providers.public' => 'deepseek',
            'assistant.chat.providers.internal' => 'ollama',
        ]);

        $messages = [['role' => 'user', 'content' => 'Pertanyaan uji']];
        $ollama = $this->createMock(OllamaClient::class);
        $ollama->expects($this->once())
            ->method('chat')
            ->with($messages)
            ->willReturn('Jawaban lokal');
        $deepseek = $this->createMock(DeepSeekClient::class);
        $deepseek->expects($this->once())
            ->method('chat')
            ->with($messages)
            ->willReturn('Jawaban DeepSeek');

        $router = new AssistantChatRouter($ollama, $deepseek);

        $this->assertSame('Jawaban DeepSeek', $router->chat('public', $messages));
        $this->assertSame('Jawaban lokal', $router->chat('internal', $messages));
    }

    public function test_it_rejects_an_unknown_provider_instead_of_falling_back_silently(): void
    {
        config(['assistant.chat.providers.public' => 'unknown-provider']);
        $router = new AssistantChatRouter(
            $this->createMock(OllamaClient::class),
            $this->createMock(DeepSeekClient::class),
        );

        try {
            $router->chat('public', [['role' => 'user', 'content' => 'Pertanyaan uji']]);
            $this->fail('An unknown provider must fail closed.');
        } catch (AssistantServiceUnavailable $exception) {
            $this->assertSame('Provider AI tidak dikenali.', $exception->getMessage());
        }
    }
}
