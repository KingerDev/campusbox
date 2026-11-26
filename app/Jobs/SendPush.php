<?php

namespace App\Jobs;

use App\Models\PushToken;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** Odošle push správu cez Expo Push API a zmaže tokeny, ktoré už neplatia. */
class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  list<string>  $tokens
     * @param  array<string, mixed>  $data
     */
    public function __construct(public array $tokens, public string $title, public string $body, public array $data = []) {}

    public function handle(): void
    {
        foreach (array_chunk($this->tokens, 100) as $chunk) {
            $messages = array_map(fn (string $token) => [
                'to' => $token, 'title' => $this->title, 'body' => $this->body, 'data' => (object) $this->data, 'sound' => 'default',
            ], $chunk);

            $response = Http::acceptJson()->timeout(10)->post('https://exp.host/--/api/v2/push/send', $messages)->throw();

            foreach ($response->json('data', []) as $i => $ticket) {
                if (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($chunk[$i])) {
                    PushToken::where('token', $chunk[$i])->delete();
                }
            }
        }
    }
}
