<?php

namespace Tabrasschaat\AuthClient\Tests;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Tabrasschaat\AuthClient\AuthClientServiceProvider;
use Tabrasschaat\AuthClient\AuthServer;
use Tabrasschaat\AuthClient\AuthServerException;

class AuthServerTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AuthClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth-client', ['url' => 'https://auth.example/', 'client_id' => 'app', 'client_secret' => 'geheim',
            'redirect' => 'https://app.example/callback', 'scopes' => ['profile', 'email']]);
        $app['config']->set('session.driver', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** @return array<string, string> */
    private function start(): array
    {
        parse_str(parse_url($this->server()->redirect(session()->driver())->getTargetUrl(), PHP_URL_QUERY), $query);

        return $query;
    }

    private function server(): AuthServer
    {
        return $this->app->make(AuthServer::class);
    }

    private function back(array $query): Request
    {
        $request = Request::create('/callback', 'GET', $query);
        $request->setLaravelSession(session()->driver());

        return $request;
    }

    public function test_login_uses_state_and_pkce(): void
    {
        $query = $this->start();
        Http::fake([
            '*/oauth/token' => Http::response(['access_token' => 'token']),
            '*/api/userinfo' => Http::response(['sub' => 'x1', 'account_type' => 'teacher', 'name' => 'An Peeters']),
        ]);

        $identity = $this->server()->identity($this->back(['code' => 'c', 'state' => $query['state']]));

        $this->assertSame(['x1', 'An Peeters', null, null], [$identity->id, $identity->name, $identity->email, $identity->classes]);
        $this->assertTrue($identity->isTeacher());
        Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/oauth/token')
            && $query['code_challenge'] === rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '='));
        Http::assertSent(fn (ClientRequest $request) => $request->hasHeader('Authorization', 'Bearer token'));
    }

    public function test_a_login_works_once_and_only_with_its_own_state(): void
    {
        $query = $this->start();
        foreach ([['code' => 'c', 'state' => 'fout'], ['code' => 'c', 'state' => $query['state']]] as $attempt) {
            try {
                $this->server()->identity($this->back($attempt));
                $this->fail('De aanmelding had geweigerd moeten worden.');
            } catch (AuthServerException) {
            }
        }
        Http::assertNothingSent();
    }

    public function test_expired_login_is_refused(): void
    {
        $query = $this->start();
        session()->put('auth_client.expires', time() - 1);
        $this->expectException(AuthServerException::class);
        $this->server()->identity($this->back(['code' => 'c', 'state' => $query['state']]));
    }

    public function test_incomplete_identity_is_refused(): void
    {
        $query = $this->start();
        Http::fake(['*/oauth/token' => Http::response(['access_token' => 't']), '*/api/userinfo' => Http::response(['sub' => 'x1'])]);
        $this->expectException(AuthServerException::class);
        $this->server()->identity($this->back(['code' => 'c', 'state' => $query['state']]));
    }

    public function test_classes_and_errors(): void
    {
        Http::fake(['*/oauth/token' => Http::response(['access_token' => 't']), '*/api/classes' => Http::sequence()
            ->push(['classes' => [['id' => 'k1', 'name' => '1A']]])->push([], 403)->pushFailedConnection()]);
        $this->assertSame([['id' => 'k1', 'name' => '1A']], $this->server()->classes());
        for ($i = 0; $i < 2; $i++) {
            try {
                $this->server()->classes();
                $this->fail('Een fout van de server mag geen lege lijst worden.');
            } catch (AuthServerException) {
            }
        }
    }

    public function test_production_requires_https(): void
    {
        $this->app['env'] = 'production';
        config(['auth-client.url' => 'http://auth.example']);
        $this->expectException(AuthServerException::class);
        $this->server()->classes();
    }

    public function test_logout_url(): void
    {
        $this->assertSame('https://auth.example/afmelden?client_id=app&redirect=https%3A%2F%2Fapp.example%2F', $this->server()->logoutUrl('https://app.example/'));
    }
}
