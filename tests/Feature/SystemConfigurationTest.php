<?php

use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    seedPermissions();
});

test('viewing and saving each need their own permission', function () {
    $this->get('/system-configuration')->assertRedirect('/login');
    $this->actingAs(userWith())->get('/system-configuration')->assertForbidden();

    $viewer = userWith('view system configuration');
    $this->actingAs($viewer)->get('/system-configuration')->assertOk()->assertDontSee('type="file"', false);
    $this->actingAs($viewer)->put('/system-configuration', ['name' => 'Hijacked'])->assertForbidden();

    expect(Setting::values())->toBe([]);
});

test('the saved name and logo show on every page, signed out too', function () {
    $this->actingAs(userWith('view system configuration', 'edit system configuration'))
        ->put('/system-configuration', ['name' => 'Merge Hub', 'logo' => UploadedFile::fake()->image('logo.png')])
        ->assertRedirect('/system-configuration')
        ->assertSessionHasNoErrors();

    $logo = Setting::values()['logo'];
    Storage::disk('public')->assertExists($logo);

    auth()->logout();
    $this->get('/login')->assertSee('<title>Merge Hub</title>', false)->assertSee('storage/'.$logo, false);
});

test('a new logo replaces the old file, a name-only save keeps it, and it can be removed', function () {
    $admin = userWith('edit system configuration');
    $save = fn (array $extra) => $this->actingAs($admin)
        ->put('/system-configuration', ['name' => 'Hub'] + $extra)->assertSessionHasNoErrors();

    $save(['logo' => UploadedFile::fake()->image('a.png')]);
    $first = Setting::values()['logo'];

    $save([]);
    expect(Setting::values()['logo'])->toBe($first);

    $save(['logo' => UploadedFile::fake()->image('b.png')]);
    $second = Setting::values()['logo'];
    Storage::disk('public')->assertMissing($first)->assertExists($second);

    $save(['remove_logo' => '1']);
    expect(Setting::values()['logo'])->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

test('a blank name, a script-capable or oversized logo is refused', function () {
    $admin = userWith('edit system configuration');

    foreach ([
        UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
        UploadedFile::fake()->create('logo.php', 1, 'application/x-php'),
        UploadedFile::fake()->image('big.png')->size(2048),
    ] as $file) {
        $this->actingAs($admin)->put('/system-configuration', ['name' => 'Hub', 'logo' => $file])->assertSessionHasErrors('logo');
    }

    $this->actingAs($admin)->put('/system-configuration', ['name' => ''])->assertSessionHasErrors('name');

    expect(Setting::values())->toBe([]);
});
