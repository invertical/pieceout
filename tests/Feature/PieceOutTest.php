<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Tile;
use App\Models\User;
use App\Support\Mosaic;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PieceOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function project(array $attrs = []): Project
    {
        $p = new Project(array_merge([
            'title' => 'Test Wave', 'slug' => 'test-wave', 'columns' => 3, 'rows' => 2, 'tile_length' => 100,
            'is_listed' => true, 'participants_choose' => true, 'max_tiles_per_person' => 3, 'max_open_tiles_per_person' => 2,
        ], $attrs));
        $p->save();
        $img = imagecreatetruecolor(300, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 60, 200));
        Mosaic::saveJpeg($img, "projects/{$p->id}-source.jpg");
        $p->forceFill(['source_path' => "projects/{$p->id}-source.jpg"])->save();
        for ($r = 0; $r < $p->rows; $r++) {
            for ($c = 0; $c < $p->columns; $c++) {
                $p->tiles()->create(['row' => $r, 'col' => $c]);
            }
        }

        return $p;
    }

    public function test_imported_account_without_password_is_sent_to_reset(): void
    {
        $u = User::factory()->create(['password' => null]);
        $this->post('/login', ['login' => $u->username, 'password' => 'anything'])
            ->assertRedirect()->assertSessionHas('needs_reset');
        $this->assertGuest();
    }

    public function test_sign_in_with_username_or_email(): void
    {
        $u = User::factory()->create(['password' => 'correct horse battery']);
        $this->post('/login', ['login' => strtoupper($u->email), 'password' => 'correct horse battery'])->assertRedirect('/my-tiles');
        $this->assertAuthenticatedAs($u);
    }

    public function test_wrong_password_fails(): void
    {
        $u = User::factory()->create(['password' => 'correct horse battery']);
        $this->post('/login', ['login' => $u->username, 'password' => 'nope'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_reset_link_and_new_password(): void
    {
        Notification::fake();
        $u = User::factory()->create(['password' => null]);
        $this->post('/forgot-password', ['email' => $u->email])->assertSessionHas('status');
        Notification::assertSentTo($u, ResetPassword::class);

        $token = Password::createToken($u);
        $this->post('/reset-password', ['token' => $token, 'email' => $u->email,
            'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])->assertRedirect('/my-tiles');
        $this->assertTrue(Hash::check('a brand new password', $u->fresh()->password));
        $this->assertAuthenticatedAs($u);
    }

    public function test_unknown_email_gets_the_same_answer(): void
    {
        Notification::fake();
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_register_rejects_email_as_username_and_honeypot(): void
    {
        $this->post('/join', ['username' => 'me@example.com', 'email' => 'me@example.com', 'password' => 'long enough pw', 'password_confirmation' => 'long enough pw'])
            ->assertSessionHasErrors('username');
        $this->post('/join', ['username' => 'bot', 'email' => 'bot@example.com', 'password' => 'long enough pw', 'password_confirmation' => 'long enough pw', 'website' => 'http://spam'])
            ->assertRedirect('/');
        $this->assertDatabaseCount('users', 0);
        $this->post('/join', ['username' => 'painter_1', 'email' => 'P@Example.com', 'password' => 'long enough pw', 'password_confirmation' => 'long enough pw'])
            ->assertRedirect('/');
        $this->assertDatabaseHas('users', ['username' => 'painter_1', 'email' => 'p@example.com']);
    }

    public function test_random_tile_respects_limits(): void
    {
        $p = $this->project();
        $u = User::factory()->create();
        $this->actingAs($u)->post("/projects/{$p->slug}/tiles/random")->assertRedirect('/my-tiles');
        $this->actingAs($u)->post("/projects/{$p->slug}/tiles/random")->assertRedirect('/my-tiles');
        $this->actingAs($u)->post("/projects/{$p->slug}/tiles/random")->assertSessionHasErrors('tiles'); // 2 open max
        $this->assertSame(2, Tile::where('assigned_to', $u->id)->count());
    }

    public function test_claim_specific_tile_and_not_someone_elses(): void
    {
        $p = $this->project();
        [$a, $b] = User::factory()->count(2)->create();
        $tile = $p->tiles()->first();
        $this->actingAs($a)->post("/projects/{$p->slug}/tiles/{$tile->id}/claim")->assertRedirect('/my-tiles');
        $this->actingAs($b)->post("/projects/{$p->slug}/tiles/{$tile->id}/claim")->assertSessionHasErrors('tiles');
        $this->assertSame($a->id, $tile->fresh()->assigned_to);
    }

    public function test_claim_blocked_when_random_only(): void
    {
        $p = $this->project(['participants_choose' => false]);
        $tile = $p->tiles()->first();
        $this->actingAs(User::factory()->create())->post("/projects/{$p->slug}/tiles/{$tile->id}/claim")->assertForbidden();
    }

    public function test_password_project_needs_unlock(): void
    {
        $p = $this->project();
        $p->join_password = 'secret-word';
        $p->save();
        $u = User::factory()->create();
        $this->actingAs($u)->post("/projects/{$p->slug}/tiles/random")->assertRedirect("/projects/{$p->slug}");
        $this->actingAs($u)->post("/projects/{$p->slug}/unlock", ['join_password' => 'wrong'])->assertSessionHasErrors('join_password');
        $this->actingAs($u)->post("/projects/{$p->slug}/unlock", ['join_password' => 'secret-word']);
        $this->actingAs($u)->post("/projects/{$p->slug}/tiles/random")->assertRedirect('/my-tiles');
    }

    public function test_upload_reencodes_and_renders(): void
    {
        $p = $this->project();
        $u = User::factory()->create();
        $tile = $p->tiles()->first();
        $tile->forceFill(['assigned_to' => $u->id, 'assigned_at' => now()])->save();

        $this->actingAs($u)->post("/tiles/{$tile->id}/upload", ['image' => UploadedFile::fake()->image('art.jpg', 800, 800)])
            ->assertRedirect('/my-tiles');
        $tile->refresh();
        $this->assertNotNull($tile->added_at);
        $this->assertSame($u->id, $tile->added_by);
        Storage::disk('local')->assertExists($tile->image_path);
        $this->assertSame(1, $p->fresh()->render_tile_count); // rendered after the response
    }

    public function test_cannot_upload_to_tile_you_do_not_hold(): void
    {
        $p = $this->project();
        $tile = $p->tiles()->first();
        $this->actingAs(User::factory()->create())
            ->post("/tiles/{$tile->id}/upload", ['image' => UploadedFile::fake()->image('a.jpg', 800, 800)])->assertForbidden();
    }

    public function test_non_image_upload_is_rejected(): void
    {
        $p = $this->project();
        $u = User::factory()->create();
        $tile = $p->tiles()->first();
        $tile->forceFill(['assigned_to' => $u->id])->save();
        $fake = UploadedFile::fake()->createWithContent('shell.php.jpg', '<?php system($_GET["c"]); ?>');
        $this->actingAs($u)->post("/tiles/{$tile->id}/upload", ['image' => $fake])->assertSessionHasErrors('image');
        $this->assertNull($tile->fresh()->added_at);
    }

    public function test_release_tile(): void
    {
        $p = $this->project();
        $u = User::factory()->create();
        $tile = $p->tiles()->first();
        $tile->forceFill(['assigned_to' => $u->id])->save();
        $this->actingAs($u)->post("/tiles/{$tile->id}/release");
        $this->assertNull($tile->fresh()->assigned_to);
    }

    public function test_reference_piece_only_for_tile_holder(): void
    {
        $p = $this->project();
        [$a, $b] = User::factory()->count(2)->create();
        $tile = $p->tiles()->first();
        $tile->forceFill(['assigned_to' => $a->id])->save();
        $this->actingAs($a)->get("/tiles/{$tile->id}/piece.jpg")->assertOk();
        $this->actingAs($b)->get("/tiles/{$tile->id}/piece.jpg")->assertForbidden();
    }

    public function test_hidden_projects_and_admin_pages(): void
    {
        $p = $this->project(['is_listed' => false]);
        $this->get("/projects/{$p->slug}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/projects/{$p->slug}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin/projects/new')->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get("/projects/{$p->slug}")->assertOk();
        $this->actingAs($admin)->get('/admin/projects/new')->assertOk();
    }

    public function test_creator_sees_own_hidden_project(): void
    {
        $creator = User::factory()->create();
        $other = User::factory()->create();
        $p = $this->project(['is_listed' => false, 'title' => 'Secret Wave']);
        $p->forceFill(['created_by' => $creator->id])->save();
        $this->actingAs($creator)->get("/projects/{$p->slug}")->assertOk();
        $this->actingAs($creator)->get('/')->assertSee('Secret Wave');
        $this->actingAs($creator)->get('/my-projects')->assertOk()->assertSee('Secret Wave')->assertSee('Hidden');
        $this->actingAs($other)->get("/projects/{$p->slug}")->assertNotFound();
        $this->actingAs($other)->get('/')->assertDontSee('Secret Wave');
        $this->actingAs($other)->get('/my-projects')->assertOk()->assertDontSee('Secret Wave');
        $this->actingAs(User::factory()->admin()->create())->get('/my-projects')->assertSee('Secret Wave');
        $this->post('/logout');
        $this->get('/my-projects')->assertRedirect('/login');
    }

    public function test_admin_creates_project_with_grid(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/projects', [
            'title' => 'New Wave', 'columns' => 4, 'rows' => 3, 'tile_length' => 200,
            'max_tiles_per_person' => 5, 'max_open_tiles_per_person' => 2,
            'source' => UploadedFile::fake()->image('src.jpg', 800, 600),
        ])->assertRedirect('/projects/new-wave');
        $p = Project::where('slug', 'new-wave')->firstOrFail();
        $this->assertSame(12, $p->tiles()->count());
        $this->assertFalse($p->is_listed);
        $this->assertNotNull($p->render_web_path);
    }

    public function test_public_pages_never_show_emails(): void
    {
        $p = $this->project();
        $u = User::factory()->create(['email' => 'private@example.com', 'username' => 'LightFan']);
        $tile = $p->tiles()->first();
        Mosaic::saveJpeg(imagecreatetruecolor(400, 400), 'tiles/x.jpg');
        $tile->forceFill(['image_path' => 'tiles/x.jpg', 'added_by' => $u->id, 'added_at' => now()])->save();
        foreach (['/', "/projects/{$p->slug}", "/projects/{$p->slug}/tiles", '/people/LightFan'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('private@example.com');
        }
        $this->get("/projects/{$p->slug}")->assertSee('LightFan');
    }

    private function jpegBytes(int $r, int $g, int $b, int $w = 200, int $h = 150): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $b));
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    public function test_photo_mosaic_from_images_and_zip(): void
    {
        $admin = User::factory()->admin()->create();
        $zipPath = tempnam(sys_get_temp_dir(), 'z').'.zip';
        $zip = new \ZipArchive;
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addFromString('set/red.jpg', $this->jpegBytes(220, 20, 20));
        $zip->addFromString('set/green.JPG', $this->jpegBytes(20, 200, 30));
        $zip->addFromString('__MACOSX/set/._red.jpg', 'junk');
        $zip->addFromString('notes.txt', 'not an image');
        $zip->addFromString('set/fake.jpg', '<?php echo 1; ?>');
        $zip->close();
        $blue = UploadedFile::fake()->createWithContent('blue.jpg', $this->jpegBytes(20, 40, 230));

        $this->actingAs($admin)->post('/admin/projects', [
            'type' => 'photo', 'title' => 'Photo Wave', 'columns' => 4, 'rows' => 3, 'tile_length' => 100,
            'source' => UploadedFile::fake()->image('ref.jpg', 400, 300),
            'photos' => [$blue, new UploadedFile($zipPath, 'set.zip', 'application/zip', null, true)],
        ])->assertRedirect('/projects/photo-wave');

        $p = Project::where('slug', 'photo-wave')->firstOrFail();
        $this->assertTrue($p->isPhoto());
        $this->assertSame(3, $p->photo_count);                        // blue + red + green; junk and the fake skipped
        $this->assertSame(0, $p->photos()->count());                  // the set is not kept once built
        $this->assertSame([], Storage::disk('local')->allFiles("photos/{$p->id}"));
        $this->assertSame(12, $p->tiles()->whereNotNull('added_at')->count());
        $this->assertSame(0, $p->tiles()->whereNotNull('image_path')->count());
        $this->assertSame(0, $p->processing_total);
        $this->assertStringContainsString('skipped 1', $p->processing_note);
        $this->assertNotNull($p->render_path);
        Storage::disk('local')->assertExists("projects/{$p->id}-sheet.jpg");
        $this->assertSame([], Storage::disk('local')->files("incoming/{$p->id}"));

        $this->actingAs(User::factory()->create())->get('/projects/photo-wave')->assertNotFound();  // hidden until listed
        $page = $this->actingAs($admin)->get('/projects/photo-wave');
        $page->assertOk()->assertSee('Built from 3 photos')->assertDontSee('Get a random tile')->assertSee('/media/projects/photo-wave/tiles.jpg', false);
        $this->get('/media/projects/photo-wave/tiles.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $user = User::factory()->create();
        $p->forceFill(['is_listed' => true])->save();
        $this->actingAs($user)->post("/projects/photo-wave/tiles/random")->assertNotFound();

        // the result survives a re-render (render-all), and there is no rebuild for photo mosaics
        $rendered = $p->fresh()->rendered_at;
        Mosaic::render($p->fresh());
        $this->assertEquals($rendered, $p->fresh()->rendered_at);
        $this->actingAs($admin)->post('/admin/projects/photo-wave/render')->assertNotFound();

        // a new set builds a new mosaic
        $this->actingAs($admin)->put('/admin/projects/photo-wave', [
            'title' => 'Photo Wave', 'tile_length' => 100,
            'photos' => [UploadedFile::fake()->createWithContent('y.jpg', $this->jpegBytes(230, 220, 20))],
        ])->assertRedirect('/projects/photo-wave');
        $this->assertSame(1, $p->fresh()->photo_count);
        $this->assertSame(12, $p->tiles()->whereNotNull('added_at')->count());
    }

    public function test_photo_project_needs_photos_and_paint_project_does_not(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/admin/projects', [
            'type' => 'photo', 'title' => 'Empty', 'columns' => 3, 'rows' => 3, 'tile_length' => 100,
            'source' => UploadedFile::fake()->image('ref.jpg', 300, 300),
        ])->assertSessionHasErrors('photos');
        $this->actingAs($admin)->post('/admin/projects', [
            'title' => 'Paint', 'columns' => 3, 'rows' => 3, 'tile_length' => 100,
            'max_tiles_per_person' => 2, 'max_open_tiles_per_person' => 1,
            'source' => UploadedFile::fake()->image('ref.jpg', 300, 300),
        ])->assertRedirect('/projects/paint');
        $this->assertFalse(Project::where('slug', 'paint')->first()->isPhoto());
    }

    public function test_backups_page_images_archive_and_safe_downloads(): void
    {
        $dir = sys_get_temp_dir().'/pieceout-backups-'.uniqid();
        mkdir($dir, 0700);
        config(['filesystems.disks.backups.root' => $dir]);
        $this->project();   // puts a source image on the (fake) local disk
        Storage::disk('local')->put('thumbs/160/x.jpg', 'cache');
        $admin = User::factory()->admin()->create();

        $this->actingAs(User::factory()->create())->get('/admin/backups')->assertForbidden();
        $this->actingAs($admin)->get('/admin/backups')->assertOk()->assertSee('Back up images now');

        // queue runs inline in tests: the archive is written right away
        $this->actingAs($admin)->post('/admin/backups', ['kind' => 'images'])->assertRedirect('/admin/backups');
        $zips = glob("$dir/pieceout-images-*.zip");
        $this->assertCount(1, $zips);
        $zip = new \ZipArchive;
        $zip->open($zips[0]);
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $zip->close();
        $this->assertContains('MANIFEST.txt', $names);
        $this->assertNotEmpty(array_filter($names, fn ($n) => str_starts_with($n, 'projects/')));
        $this->assertEmpty(array_filter($names, fn ($n) => str_starts_with($n, 'thumbs/')));
        $this->actingAs($admin)->get('/admin/backups')->assertSee('Images backed up');

        $name = basename($zips[0]);
        $this->actingAs($admin)->get("/admin/backups/$name")->assertOk()->assertDownload($name);
        file_put_contents("$dir/notes.txt", 'secret');
        $this->actingAs($admin)->get('/admin/backups/notes.txt')->assertNotFound();
        $this->actingAs($admin)->get('/admin/backups/..%2F.env')->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/admin/backups/$name")->assertForbidden();

        $this->actingAs($admin)->post('/admin/backups', ['kind' => 'database']);   // sqlite in tests: fails cleanly
        $this->actingAs($admin)->get('/admin/backups')->assertSee('Backup failed');

        $this->actingAs($admin)->delete("/admin/backups/$name")->assertRedirect();
        $this->assertFileDoesNotExist($zips[0]);
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }
}

