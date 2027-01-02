<?php

namespace Tests\Concerns;

use App\Services\GoogleIdTokenVerifier;

/** Google sign-in without real tokens: the id_token "sub|email" is accepted as that Google account. */
trait FakesGoogleSignIn
{
    protected function fakeGoogleSignIn(): void
    {
        $this->app->bind(GoogleIdTokenVerifier::class, fn () => new class extends GoogleIdTokenVerifier
        {
            public function __construct() {}

            public function verify(string $idToken): ?array
            {
                [$sub, $email] = explode('|', $idToken) + [1 => null];

                return $email ? ['sub' => $sub, 'email' => $email, 'name' => ucfirst(strtok($email, '@'))] : null;
            }
        });
    }
}
