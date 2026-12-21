<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureFakeDiskRootsAreShared();
    }

    /**
     * Storage::fake() lets Flysystem create storage/framework/testing/disks/*
     * with "private" directory visibility (0700). Under Sail with rootless
     * Podman/Docker, container root and the `sail` user map to different host
     * uids, so whichever user runs the suite first locks the other one out.
     * Pre-create the roots as world-writable so the suite runs as either user.
     */
    private function ensureFakeDiskRootsAreShared(): void
    {
        $base = storage_path('framework/testing/disks');

        foreach ([$base, $base.'/local', $base.'/public'] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }

            if (is_dir($dir) && (! function_exists('posix_geteuid') || @fileowner($dir) === posix_geteuid())) {
                @chmod($dir, 0777);
            }
        }
    }
}
