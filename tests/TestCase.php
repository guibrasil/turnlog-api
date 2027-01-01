<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\DisposableDatabase;

abstract class TestCase extends BaseTestCase
{
    /** Checked here, because right after this the tests erase every table. */
    public function createApplication(): Application
    {
        return tap(parent::createApplication(), DisposableDatabase::ensure(...));
    }
}
