# Aanmelden bij de aanmeldserver

Laravel-pakket voor de apps van de school. De app stuurt een bezoeker naar de aanmeldserver en krijgt terug wie het is. Rechten regelt de app zelf.

## Installeren

1. Registreer de app op de aanmeldserver met `php artisan client:register`.
2. Voeg het pakket toe met `composer require tabrasschaat/laravel-auth-client`.
3. Zet de gegevens in `.env`:

   ```dotenv
   AUTH_SERVER_URL=https://auth.example.be
   AUTH_CLIENT_ID=
   AUTH_CLIENT_SECRET=
   AUTH_REDIRECT_URI="${APP_URL}/auth/callback"
   ```

4. Kies in `config/auth-client.php` de scopes: `php artisan vendor:publish --tag=auth-client-config`.

## Gebruiken

```php
use Tabrasschaat\AuthClient\AuthServer;

public function redirect(Request $request, AuthServer $server)
{
    return $server->redirect($request->session());
}

public function callback(Request $request, AuthServer $server)
{
    $identity = $server->identity($request); // gooit AuthServerException bij problemen

    $user = User::updateOrCreate(['auth_id' => $identity->id], ['name' => $identity->name]);
    Auth::login($user);
    $request->session()->regenerate();

    return redirect()->intended('/');
}

public function logout(Request $request, AuthServer $server)
{
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->away($server->logoutUrl(route('home')));
}
```

Koppel gebruikers altijd aan `$identity->id`, nooit aan naam of e-mailadres. Dit ID is per app verschillend.

`$server->classes()` geeft alle klassen zonder personen, `$server->roster()` geeft klassen met personen. Een fout geeft altijd een `AuthServerException`, nooit een lege lijst.
