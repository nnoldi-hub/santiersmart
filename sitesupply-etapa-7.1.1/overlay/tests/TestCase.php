<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Testele nu au nevoie de fișierele compilate de Vite (npm run build)
        $this->withoutVite();
    }
}
