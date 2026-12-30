<?php

namespace Tabrasschaat\AuthClient;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AuthServer
{
    private const SESSION_KEY = 'auth_client';

    private const LOGIN_MINUTES = 10;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly Factory $http, private readonly array $config, private readonly bool $production) {}

    /** Stuurt de bezoeker naar de aanmeldserver. */
    public function redirect(Session $session): RedirectResponse
    {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(48));
        $session->put(self::SESSION_KEY, ['state' => $state, 'verifier' => $verifier, 'expires' => time() + self::LOGIN_MINUTES * 60]);

        return new RedirectResponse($this->url('/oauth/authorize').'?'.http_build_query([
            'client_id' => $this->setting('client_id'),
            'redirect_uri' => $this->setting('redirect'),
            'response_type' => 'code',
            'scope' => implode(' ', $this->config['scopes'] ?? []),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986));
    }

    /** Handelt de terugkeer af. Meld de gebruiker daarna zelf aan en vernieuw de sessie. */
    public function identity(Request $request): Identity
    {
        // Eenmalig: ook na een mislukte poging is deze aanmelding voorbij.
        $login = $request->session()->pull(self::SESSION_KEY);
        $state = $request->query('state');
        if (! is_array($login) || ! is_string($state) || ! hash_equals($login['state'], $state) || $login['expires'] < time()) {
            throw new AuthServerException('De aanmelding is verlopen of hoort niet bij deze sessie.');
        }
        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            throw new AuthServerException('De aanmeldserver gaf geen code terug.');
        }

        $token = $this->token(['grant_type' => 'authorization_code', 'redirect_uri' => $this->setting('redirect'), 'code' => $code, 'code_verifier' => $login['verifier']]);
        $data = $this->get('/api/userinfo', $token);
        if (! is_string($data['sub'] ?? null) || $data['sub'] === '' || ! in_array($data['account_type'] ?? null, ['teacher', 'student'], true)) {
            throw new AuthServerException('De aanmeldserver gaf onvolledige gegevens terug.');
        }

        return new Identity(
            $data['sub'], $data['account_type'], $data['name'] ?? null, $data['given_name'] ?? null,
            $data['family_name'] ?? null, $data['email'] ?? null, $data['classes'] ?? null,
        );
    }

    /**
     * Alle klassen van de school, zonder personen. Vereist de scope classes.
     *
     * @return list<array{id: string, name: string}>
     */
    public function classes(): array
    {
        $classes = $this->get('/api/classes', $this->token(['grant_type' => 'client_credentials', 'scope' => 'classes']))['classes'] ?? null;

        return is_array($classes) ? $classes : throw new AuthServerException('De aanmeldserver gaf geen klassen terug.');
    }

    /**
     * Klassen met hun leerlingen en leerkrachten. Vereist de scope roster.
     *
     * @return array{people: list<array<string, mixed>>, classes: list<array<string, mixed>>}
     */
    public function roster(): array
    {
        $roster = $this->get('/api/roster', $this->token(['grant_type' => 'client_credentials', 'scope' => 'roster']));

        return is_array($roster['people'] ?? null) && is_array($roster['classes'] ?? null)
            ? $roster : throw new AuthServerException('De aanmeldserver gaf geen klassen met personen terug.');
    }

    /** Meldt ook op de aanmeldserver af. Zonder dit is iemand met één klik weer aangemeld. */
    public function logoutUrl(string $returnTo): string
    {
        return $this->url('/afmelden').'?'.http_build_query(['client_id' => $this->setting('client_id'), 'redirect' => $returnTo]);
    }

    /** @param array<string, string> $data */
    private function token(array $data): string
    {
        $token = $this->send(fn (PendingRequest $http) => $http->asForm()->post($this->url('/oauth/token'), [
            'client_id' => $this->setting('client_id'), 'client_secret' => $this->setting('client_secret'), ...$data,
        ]))['access_token'] ?? null;

        return is_string($token) && $token !== '' ? $token : throw new AuthServerException('De aanmeldserver gaf geen token terug.');
    }

    /** @return array<string, mixed> */
    private function get(string $path, string $token): array
    {
        return $this->send(fn (PendingRequest $http) => $http->withToken($token)->get($this->url($path)));
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(callable $request): array
    {
        try {
            $response = $request($this->http->acceptJson()->withoutRedirecting()->timeout((int) ($this->config['timeout'] ?? 10)));
        } catch (ConnectionException $exception) {
            throw new AuthServerException('De aanmeldserver is niet bereikbaar.', previous: $exception);
        }
        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new AuthServerException("De aanmeldserver weigerde het verzoek (HTTP {$response->status()}).");
        }

        return $data;
    }

    private function url(string $path): string
    {
        $url = rtrim($this->setting('url'), '/');
        if ($this->production && ! str_starts_with($url, 'https://')) {
            throw new AuthServerException('AUTH_SERVER_URL moet in productie met https:// beginnen.');
        }

        return $url.$path;
    }

    private function setting(string $key): string
    {
        $value = $this->config[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : throw new AuthServerException("De instelling auth-client.{$key} ontbreekt.");
    }
}
