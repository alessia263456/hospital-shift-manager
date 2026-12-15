<?php

namespace Tests;

use App\Support\TestDatabaseSafetyGuard;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        TestDatabaseSafetyGuard::assertSafe();

        return parent::setUpTraits();
    }
}
