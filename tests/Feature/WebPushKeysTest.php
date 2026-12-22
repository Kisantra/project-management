<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebPushKeysTest extends TestCase
{
    public function test_it_creates_one_private_key_pair_and_keeps_it_on_redeploy(): void
    {
        $disk = Storage::fake('webpush-keys');
        $path = 'private/webpush-vapid.json';
        config(['webpush.key_file' => $disk->path($path)]);

        $this->artisan('webpush:keys')->assertSuccessful();
        $keys = $disk->json($path);
        $this->assertNotEmpty($keys['publicKey']);
        $this->assertNotEmpty($keys['privateKey']);
        $this->assertSame(0, fileperms($disk->path($path)) & 0077);

        $this->artisan('webpush:keys')->assertSuccessful();
        $this->assertTrue($keys === $disk->json($path));
        $this->assertSame([$path], $disk->allFiles());
    }

    public function test_it_reports_a_read_only_key_directory_without_falling_back_to_system_temp(): void
    {
        $disk = Storage::fake('webpush-keys');
        $disk->makeDirectory('private');
        $directory = $disk->path('private');
        config(['webpush.key_file' => $directory.'/webpush-vapid.json']);

        chmod($directory, 0500);
        try {
            if (is_writable($directory)) {
                $this->markTestSkipped('This account can write to read-only directories.');
            }

            $this->artisan('webpush:keys')
                ->expectsOutputToContain('WEBPUSH_KEY_FILE')
                ->assertFailed();
            $this->assertSame([], $disk->allFiles());
        } finally {
            chmod($directory, 0700);
        }
    }

    public function test_it_reports_a_parent_path_that_cannot_be_created(): void
    {
        $disk = Storage::fake('webpush-keys');
        $disk->put('file', 'keep');
        config(['webpush.key_file' => $disk->path('file/private/webpush-vapid.json')]);

        $this->artisan('webpush:keys')
            ->expectsOutputToContain('WEBPUSH_KEY_FILE')
            ->assertFailed();
        $this->assertSame('keep', $disk->get('file'));
    }
}
