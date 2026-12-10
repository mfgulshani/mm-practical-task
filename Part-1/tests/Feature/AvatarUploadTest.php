<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * NOTE: these tests deliberately build real files on disk and wrap them in a plain
 * UploadedFile. Laravel's UploadedFile::fake() reports a MIME type based on the file
 * *name*, which would make "evil.php renamed to .jpg" look like a JPEG and hide bugs.
 * A real UploadedFile sniffs the bytes, exactly like a production upload.
 */
class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PHP_PAYLOAD = '<?php echo shell_exec($_GET["cmd"]); ?>';

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('avatars');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    #[Test]
    public function a_php_file_renamed_to_jpg_is_rejected(): void
    {
        $user = User::factory()->create();
        $upload = $this->upload(self::PHP_PAYLOAD, 'avatar.jpg', 'image/jpeg');

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $upload])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('avatars')->allFiles());
    }

    #[Test]
    public function a_php_file_with_a_fake_gif_header_is_rejected(): void
    {
        // Classic bypass for naive "check the magic bytes" filters.
        $user = User::factory()->create();
        $upload = $this->upload("GIF89a\n".self::PHP_PAYLOAD, 'avatar.jpg', 'image/jpeg');

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $upload])
            ->assertSessionHasErrors('avatar');

        $this->assertSame([], Storage::disk('avatars')->allFiles());
    }

    #[Test]
    public function a_file_with_a_php_extension_is_rejected_even_if_it_is_a_real_image(): void
    {
        $user = User::factory()->create();
        $upload = $this->upload($this->realJpeg(), 'avatar.php', 'image/jpeg');

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $upload])
            ->assertSessionHasErrors('avatar');

        $this->assertSame([], Storage::disk('avatars')->allFiles());
    }

    #[Test]
    public function an_svg_is_rejected(): void
    {
        $user = User::factory()->create();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>';

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload($svg, 'avatar.svg', 'image/svg+xml')])
            ->assertSessionHasErrors('avatar');

        $this->assertSame([], Storage::disk('avatars')->allFiles());
    }

    #[Test]
    public function a_real_jpeg_with_php_appended_is_neutralised_by_re_encoding(): void
    {
        // A polyglot: a genuine, decodable JPEG with PHP code appended after the image data.
        // It passes MIME sniffing, so the defence here is re-encoding, not rejection.
        $polyglot = $this->realJpeg().self::PHP_PAYLOAD;
        $this->assertStringContainsString('<?php', $polyglot);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload($polyglot, 'shell.php.jpg', 'image/jpeg')])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->avatar_path;
        $stored = Storage::disk('avatars')->get($path);

        // Random, server-chosen name; the client's "shell.php.jpg" is never used.
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.jpg$/', $path);
        $this->assertStringNotContainsString('shell', $path);

        // The payload is gone; what's left is a clean, freshly encoded 256x256 JPEG.
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('shell_exec', $stored);
        $this->assertNotSame($polyglot, $stored);
        $this->assertSame("\xFF\xD8\xFF", substr($stored, 0, 3));
        $info = getimagesizefromstring($stored);
        $this->assertSame([256, 256, IMAGETYPE_JPEG], [$info[0], $info[1], $info[2]]);
    }

    #[Test]
    public function php_hidden_in_a_png_text_chunk_is_stripped(): void
    {
        $png = $this->realPng();
        // Insert a tEXt chunk carrying PHP right after the IHDR chunk (8 byte signature + 25 byte IHDR).
        $data = "Comment\0".self::PHP_PAYLOAD;
        $chunk = pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));
        $evilPng = substr($png, 0, 33).$chunk.substr($png, 33);
        $this->assertNotFalse(getimagesizefromstring($evilPng));

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $this->upload($evilPng, 'avatar.png', 'image/png')])
            ->assertSessionHasNoErrors();

        $stored = Storage::disk('avatars')->get($user->fresh()->avatar_path);
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($stored)[2]);
    }

    #[Test]
    public function the_avatar_is_served_through_the_app_with_a_forced_image_type(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('profile.avatar.update'), ['avatar' => $this->upload($this->realJpeg(), 'me.jpg', 'image/jpeg')]);

        $response = $this->get(route('profile.avatar.show'))->assertOk();

        $response->assertHeader('Content-Type', 'image/jpeg');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));
    }

    #[Test]
    public function uploading_a_new_avatar_deletes_the_old_file(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('profile.avatar.update'), ['avatar' => $this->upload($this->realJpeg(), 'a.jpg', 'image/jpeg')]);
        $first = $user->fresh()->avatar_path;
        $this->post(route('profile.avatar.update'), ['avatar' => $this->upload($this->realPng(), 'b.png', 'image/png')]);
        $second = $user->fresh()->avatar_path;

        $this->assertNotSame($first, $second);
        $this->assertSame([$second], Storage::disk('avatars')->allFiles());
    }

    #[Test]
    public function guests_cannot_upload_or_view_avatars(): void
    {
        $this->post(route('profile.avatar.update'), ['avatar' => $this->upload($this->realJpeg(), 'a.jpg', 'image/jpeg')])
            ->assertRedirect(route('login'));
        $this->get(route('profile.avatar.show'))->assertRedirect(route('login'));
        $this->assertSame([], Storage::disk('avatars')->allFiles());
    }

    // ---------------------------------------------------------------------

    private function upload(string $bytes, string $clientName, string $clientMime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $bytes);
        $this->tempFiles[] = $path;

        // test: true lets Laravel accept a file that didn't come through a real HTTP upload.
        return new UploadedFile($path, $clientName, $clientMime, null, true);
    }

    private function realJpeg(int $w = 400, int $h = 300): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 40));
        ob_start();
        imagejpeg($img);

        return (string) ob_get_clean();
    }

    private function realPng(int $w = 300, int $h = 300): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 200));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
