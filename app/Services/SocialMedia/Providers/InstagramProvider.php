<?php

namespace App\Services\SocialMedia\Providers;

use App\Contracts\SocialMediaProviderInterface;
use App\Services\SocialMedia\InstagramProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

abstract class InstagramProvider implements SocialMediaProviderInterface
{
    protected function client(string $token, int $timeout = 15): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout($timeout)->withoutRedirecting();
    }

    protected function read(callable $request): array
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new InstagramProviderException('Provider Instagram tidak merespons.');
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new InstagramProviderException($response->status() === 429
                ? 'Kuota provider Instagram tercapai.'
                : 'Provider Instagram menolak permintaan atau mengirim respons yang tidak valid.');
        }

        return $response->json();
    }
}
