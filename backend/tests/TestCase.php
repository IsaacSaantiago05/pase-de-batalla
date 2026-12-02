<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Deja el correo de la cuenta como verificado, como si su dueño ya hubiera escrito el codigo que le llego.
     * Las cuentas de cliente lo necesitan para canjear recompensas.
     */
    protected function verified(User $user): User
    {
        $user->markEmailAsVerified();

        return $user;
    }
}
