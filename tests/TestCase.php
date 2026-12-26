<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Explicit actingAs fixtures stand in for an already verified administrator.
    // Real password, Google and reset requests always run the authentication checks.
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        if ($user instanceof \App\Models\User && $user->isPrincipalAdmin()) {
            $this->withoutMiddleware(\App\Http\Middleware\ProtectPrincipal::class);
        }

        return parent::actingAs($user, $guard);
    }
}
