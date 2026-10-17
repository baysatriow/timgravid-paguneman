<?php

namespace App\Services\Assistant;

interface ChatCompletionClient
{
    public function chat(array $messages): string;
}
