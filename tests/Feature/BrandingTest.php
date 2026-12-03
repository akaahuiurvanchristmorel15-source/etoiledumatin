<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake('public');
        $this->admin = User::where('role', 'super_admin')->firstOrFail();
    }

    public function test_store_admin_replaces_the_logo_everywhere(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.branding'))
            ->assertOk()
            ->assertSee('Nom et logo du site');

        $this->actingAs($this->admin)
            ->put(route('admin.settings.branding.update'), [
                'mark' => UploadedFile::fake()->image('symbole.png', 300, 300),
                'favicon' => UploadedFile::fake()->image('icone.png', 512, 512),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $mark = Setting::brandAsset('mark');
        $favicon = Setting::brandAsset('favicon');

        $this->assertStringStartsWith('storage/branding/', $mark);
        Storage::disk('public')->assertExists(Str::after($mark, 'storage/'));
        $this->assertSame(Setting::BRAND_DEFAULTS['logo'], Setting::brandAsset('logo'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(asset($mark), false)
            ->assertSee('<link rel="icon" type="image/png" href="'.asset($favicon).'">', false)
            ->assertDontSee('nsoromma-mark.png', false)
            ->assertDontSee('favicon.ico', false);

        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->admin->id, 'action' => 'branding_updated']);
    }

    public function test_dark_logos_are_lightened_in_night_mode_and_light_ones_are_left_alone(): void
    {
        // Logos d'origine : noirs, donc éclaircis
        $this->get(route('home'))->assertSee('brand-invert-dark', false);

        $this->actingAs($this->admin)->put(route('admin.settings.branding.update'), ['mark' => $this->solidPng(255, 255, 255)]);
        $this->assertFalse(Setting::brandInvertsInDark('mark'));
        auth()->logout();
        $this->get(route('login'))->assertDontSee('pg-auth-mark brand-invert-dark', false);

        $this->actingAs($this->admin)->put(route('admin.settings.branding.update'), ['mark' => $this->solidPng(20, 20, 30)]);
        $this->assertTrue(Setting::brandInvertsInDark('mark'));
        auth()->logout();
        $this->get(route('login'))->assertSee('pg-auth-mark brand-invert-dark', false);
    }

    public function test_the_original_logo_can_be_restored(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.branding.update'), [
            'logo' => UploadedFile::fake()->image('logo.png', 600, 300),
        ]);
        $uploaded = Str::after(Setting::brandAsset('logo'), 'storage/');

        $this->actingAs($this->admin)
            ->put(route('admin.settings.branding.update'), ['reset' => ['logo']])
            ->assertSessionHas('success');

        $this->assertSame(Setting::BRAND_DEFAULTS['logo'], Setting::brandAsset('logo'));
        Storage::disk('public')->assertMissing($uploaded);
    }

    public function test_store_admin_renames_the_site_and_can_restore_the_original_name(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.branding.update'), ['site_name' => 'Étoile du Matin'])
            ->assertSessionHas('success');

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('<title>Panier — Étoile du Matin</title>', false)
            ->assertSee('<meta property="og:site_name" content="Étoile du Matin">', false)
            ->assertSee('© '.date('Y').' Étoile du Matin', false);

        $this->assertSame('Étoile du Matin', config('mail.from.name'));

        $this->actingAs($this->admin)->put(route('admin.settings.branding.update'), ['site_name' => '']);

        $this->get(route('cart.index'))->assertSee('<title>Panier — NSOROMMA</title>', false);
    }

    public function test_the_site_name_cannot_carry_markup(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.branding.update'), ['site_name' => '{{ 7*7 }}'])
            ->assertSessionHasErrors('site_name');

        $this->assertNull(Setting::get('branding.site_name'));
    }

    public function test_unsuitable_files_are_refused(): void
    {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.branding.update'), [
                'favicon' => UploadedFile::fake()->image('icone.png', 300, 100),
                'mark' => UploadedFile::fake()->create('symbole.svg', 10, 'image/svg+xml'),
            ])
            ->assertSessionHasErrors(['favicon', 'mark']);

        $this->assertFalse(Setting::hasCustomBrand('favicon'));
        $this->assertFalse(Setting::hasCustomBrand('mark'));
    }

    private function solidPng(int $red, int $green, int $blue): UploadedFile
    {
        $image = imagecreatetruecolor(200, 200);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent('symbole.png', $bytes);
    }

    public function test_only_store_managers_can_change_the_logo(): void
    {
        $logistics = User::where('role', 'logistics')->firstOrFail();

        $this->actingAs($logistics)->get(route('admin.settings.branding'))->assertForbidden();
        $this->actingAs($logistics)
            ->put(route('admin.settings.branding.update'), ['mark' => UploadedFile::fake()->image('symbole.png', 300, 300)])
            ->assertForbidden();
    }
}
