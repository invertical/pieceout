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
}
