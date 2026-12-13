<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing') && ! app()->configurationIsCached());
        $this->assertSame(['file', 'file', 'sync'], [config('session.driver'), config('cache.default'), config('queue.default')]);
        $dir = storage_path('framework/testing/nara-'.bin2hex(random_bytes(12)));
        File::ensureDirectoryExists($dir.'/sessions');
        File::ensureDirectoryExists($dir.'/logs');
        $this->app->useStoragePath($dir);
        config(['session.files' => $dir.'/sessions', 'cache.stores.file.path' => $dir.'/cache', 'cache.stores.file.lock_path' => $dir.'/locks']);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));
    }
}
