<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    public function test_password_policy_requires_a_nonempty_password_of_at_least_fifteen_characters(): void
    {
        foreach ([[], ['password' => ''], ['password' => str_repeat('a', 14)]] as $input) {
            $validator = Validator::make($input, [
                'password' => ['required', Password::min(15)],
            ]);

            $this->assertTrue($validator->fails());
        }

        $this->assertTrue(Validator::make(['password' => str_repeat('a', 15)], [
            'password' => ['required', Password::min(15)],
        ])->passes());
    }

    public function test_password_policy_accepts_spaces_and_does_not_require_character_composition(): void
    {
        $validator = Validator::make(['password' => 'correct horse battery'], [
            'password' => ['required', Password::min(15)],
        ]);

        $this->assertTrue($validator->passes());
    }

    public function test_application_hash_driver_is_argon2id_and_round_trips_a_64_character_multibyte_password(): void
    {
        $password = str_repeat('é', 64);

        $this->assertSame(64, mb_strlen($password));
        $this->assertGreaterThan(72, strlen($password));
        $this->assertSame('argon2id', Hash::getDefaultDriver());

        $hash = Hash::make($password);

        $this->assertSame(PASSWORD_ARGON2ID, Hash::info($hash)['algo']);
        $this->assertTrue(Hash::check($password, $hash));
    }

    public function test_passwords_differing_after_bcrypts_72_byte_boundary_are_not_equivalent(): void
    {
        $first = str_repeat('a', 72).'x';
        $second = str_repeat('a', 72).'y';
        $hash = Hash::make($first);

        $this->assertTrue(Hash::check($first, $hash));
        $this->assertFalse(Hash::check($second, $hash));
    }
}
