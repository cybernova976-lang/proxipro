<?php

namespace Tests\Feature\Pro;

use App\Models\Ad;
use App\Models\PhotoProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoProjectTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['filesystems.default' => 'public']);
        Storage::fake('local');
        Storage::fake('public');
        Http::fake(['*' => Http::response([], 200)]);
        $this->user = User::factory()->create([
            'user_type' => 'professionnel', 'is_service_provider' => true,
            'is_active' => true, 'profile_public' => true, 'plan' => 'FREE',
        ]);
    }

    private function payload(int $revision = 0): array
    {
        $base = [
            'w' => 96, 'h' => 60, 'matrix' => [1, 0, 0, 1, 0, 0],
            'visible' => true, 'opacity' => 1, 'scale' => 100,
        ];

        return [
            'name' => 'Affiche privée', 'revision' => $revision,
            'manifest' => json_encode(['format' => 1, 'layers' => [
                ['id' => 0, 'kind' => 'draw', 'asset' => 'layer0'] + $base,
                ['id' => 3, 'kind' => 'image', 'asset' => 'layer1', 'visible' => false] + $base,
                ['id' => 1, 'kind' => 'label', 'text' => 'Texte privé', 'color' => '#000000',
                    'opacity' => 0.6, 'matrix' => [0, -1, 1, 0, 24.5, 10]] + $base,
            ]]),
            'images' => [
                'base' => UploadedFile::fake()->image('background.png', 96, 60),
                'layer0' => UploadedFile::fake()->image('ink.png', 96, 60),
                'layer1' => UploadedFile::fake()->image('source.png', 22, 16),
            ],
            'render' => UploadedFile::fake()->image('render.jpg', 96, 60),
        ];
    }

    private function save(): PhotoProject
    {
        $this->actingAs($this->user)->post('/pro/creations', $this->payload(), ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('revision', 1);

        return PhotoProject::sole();
    }

    private function ad(User $user, array $photos = []): Ad
    {
        return Ad::create([
            'user_id' => $user->id, 'title' => 'Prestations de plomberie',
            'description' => 'Test de publication', 'category' => 'Plombier',
            'location' => 'Mamoudzou', 'country' => 'Mayotte', 'service_type' => 'offre',
            'status' => 'active', 'visibility' => 'public', 'photos' => $photos,
        ]);
    }

    public function test_annotations_round_trip_without_bitmaps_and_reject_invalid_geometry_or_style(): void
    {
        $body = $this->payload();
        $manifest = json_decode($body['manifest'], true);
        $annotation = [
            'kind' => 'annotation', 'name' => 'Flèche', 'text' => '',
            'art' => [
                'tool' => 'arrow', 'variant' => 'fade', 'points' => [['x' => 0, 'y' => 16], ['x' => 32, 'y' => 0]],
                'color' => '#ab1254', 'ink' => '#ffffff', 'glowColor' => '#001234',
                'size' => 3, 'number' => 1, 'fontSize' => 12, 'zoom' => 2.5, 'shadow' => 6, 'glow' => 0,
                'font' => 'sans', 'align' => 'center', 'fill' => false, 'bold' => true, 'italic' => false, 'underline' => false,
            ],
        ] + $manifest['layers'][2];
        for ($i = 4; $i <= 24; $i++) {
            $manifest['layers'][] = ['id' => $i] + $annotation;
        }
        $manifest['layers'][3]['group'] = 7;
        $manifest['layers'][4]['group'] = 7;
        $manifest['layers'][5]['art'] = ['variant' => 'taper', 'pattern' => 'dot'] + $annotation['art'];
        $manifest['layers'][6]['art'] = ['tool' => 'bubble', 'variant' => 'round', 'points' => [['x' => 3, 'y' => 32]],
            'fillOpacity' => 35, 'halo' => 2] + $annotation['art'];
        $manifest['layers'][4]['art'] = ['gradient' => true, 'endColor' => '#2574af', 'focus' => 35] + $annotation['art'];
        $this->actingAs($this->user);
        foreach ([
            ['pattern' => 'other'], ['pattern' => []], ['halo' => 1], ['fillOpacity' => 25],
            ['tool' => 'bubble', 'variant' => 'round', 'points' => [['x' => 3, 'y' => 32]], 'fillOpacity' => 101],
            ['tool' => 'bubble', 'variant' => 'round', 'points' => [['x' => 3, 'y' => 32]], 'halo' => -1],
            ['focus' => 91], ['gradient' => true], ['gradient' => 'off', 'endColor' => '#445522'],
            ['gradient' => true, 'endColor' => 'invalid'], ['points' => []], ['points' => [['x' => 0, 'y' => []], ['x' => 0, 'y' => 2]]],
            ['zoom' => 900], ['color' => 'url(example)'], ['variant' => 'unknown'], ['html' => 'invalid'],
        ] as $invalid) {
            $bad = $manifest;
            $bad['layers'][3]['art'] = $invalid + $annotation['art'];
            $body['manifest'] = json_encode($bad);
            $this->post('/pro/creations', $body, ['Accept' => 'application/json'])->assertUnprocessable();
        }
        foreach ([0, -1, 1000001, 'abc'] as $invalidGroup) {
            $bad = $manifest;
            $bad['layers'][3]['group'] = $invalidGroup;
            $body['manifest'] = json_encode($bad);
            $this->post('/pro/creations', $body, ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $body['manifest'] = json_encode($manifest);
        $this->post('/pro/creations', $body, ['Accept' => 'application/json'])->assertOk();
        $this->getJson('/pro/creations/'.PhotoProject::sole()->id)
            ->assertOk()->assertJsonCount(24, 'manifest.layers')
            ->assertJsonPath('manifest.layers.4.art.endColor', '#2574af')
            ->assertJsonPath('manifest.layers.4.art.focus', 35)
            ->assertJsonPath('manifest.layers.5.art.variant', 'taper')
            ->assertJsonPath('manifest.layers.5.art.pattern', 'dot')
            ->assertJsonPath('manifest.layers.6.art.fillOpacity', 35)
            ->assertJsonPath('manifest.layers.6.art.halo', 2)
            ->assertJsonPath('manifest.layers.3.group', 7)
            ->assertJsonPath('manifest.layers.4.group', 7)
            ->assertJsonPath('manifest.layers.23.art.variant', 'fade')
            ->assertJsonPath('manifest.layers.23.art.points.1.x', 32);
    }

    public function test_private_layer_round_trip_and_concurrent_save_protection(): void
    {
        $this->getJson('/pro/creations/session')->assertUnauthorized();
        $project = $this->save();
        $path = '/pro/creations/'.$project->id;
        $this->get('/pro/creations')->assertOk()->assertSee($project->name)->assertSee('#creation-'.$project->id);
        $this->getJson($path)->assertOk()->assertJsonPath('manifest.layers.2.text', 'Texte privé')
            ->assertJsonPath('manifest.layers.2.matrix.4', 24.5)->assertJsonPath('manifest.layers.2.opacity', 0.6)
            ->assertJsonPath('manifest.layers.1.visible', false)->assertJsonMissingPath('directory');
        $ink = $this->get("$path/1/layer0")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $ink->getContent());
        $this->assertNotSame($ink->getContent(), Storage::disk('local')->get($project->directory.'/layer0'));
        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->getJson("$path/1/layer3")->assertNotFound();
        $this->post($path, $this->payload(1), ['Accept' => 'application/json'])->assertOk()->assertJsonPath('revision', 2);
        $this->post($path, $this->payload(1), ['Accept' => 'application/json'])->assertConflict();
        $this->deleteJson($path, ['revision' => 1])->assertConflict();
        $this->getJson("$path/1/base")->assertConflict();
        $this->postJson("$path/publish", ['target' => 'profile', 'revision' => 1])->assertConflict();
        $this->assertSame(2, $project->refresh()->revision);
    }

    public function test_other_accounts_cannot_view_change_publish_or_attach_project(): void
    {
        $project = $this->save();
        $path = '/pro/creations/'.$project->id;
        $this->actingAs(User::factory()->create());
        $this->get('/pro/creations')->assertOk()->assertDontSee($project->name);
        $this->getJson($path)->assertNotFound();
        $this->getJson("$path/1/base")->assertNotFound();
        $this->post($path, $this->payload(1), ['Accept' => 'application/json'])->assertNotFound();
        $this->postJson("$path/publish", ['revision' => 1, 'target' => 'profile'])->assertNotFound();
        $this->deleteJson($path, ['revision' => 1])->assertNotFound();
        $this->get(route('ads.create', ['creation' => $project->id, 'revision' => 1]))->assertNotFound();
    }

    public function test_malformed_projects_do_not_write_files(): void
    {
        $this->actingAs($this->user);
        $bad = $this->payload();
        unset($bad['images']['layer1']);
        $this->post('/pro/creations', $bad, ['Accept' => 'application/json'])->assertUnprocessable();
        $bad = $this->payload();
        $bad['manifest'] = str_replace('layer0', '../other', $bad['manifest']);
        $this->post('/pro/creations', $bad, ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertEmpty(Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('photo_projects', 0);
    }

    public function test_profile_publication_is_independent_and_replaces_only_its_own_image(): void
    {
        $project = $this->save();
        $path = '/pro/creations/'.$project->id;
        $payload = ['revision' => 1, 'target' => 'profile', 'caption' => 'Réalisation'];
        $this->user->update(['profile_public' => false]);
        $this->postJson("$path/publish", $payload)->assertForbidden();
        $this->user->update(['profile_public' => true]);
        $this->postJson("$path/publish", $payload)->assertOk();
        $first = $this->user->professionalRealizations()->sole();
        $this->assertStringStartsWith("\xff\xd8", Storage::disk('public')->get($first->photo_path));
        $this->post($path, $this->payload(1), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($first->photo_path, $first->fresh()->photo_path);
        $payload['revision'] = 2;
        $this->postJson("$path/publish", $payload)->assertOk();
        $copy = $this->user->professionalRealizations()->sole();
        $this->assertNotSame($first->photo_path, $copy->photo_path);
        $this->assertSame('Réalisation', $copy->caption);
        $this->delete($path, ['revision' => 2])->assertRedirect(route('pro.creations.index'));
        $this->assertDatabaseCount('photo_projects', 0);
        Storage::disk('public')->assertExists($copy->photo_path);
    }

    public function test_personal_account_can_save_but_cannot_publish_in_a_provider_gallery(): void
    {
        $this->user = User::factory()->create([
            'user_type' => 'particulier', 'is_service_provider' => false, 'is_active' => true,
            'profile_public' => true, 'plan' => 'FREE',
        ]);
        $project = $this->save();
        $this->getJson('/pro/creations/session?project='.$project->id)->assertOk()
            ->assertJsonPath('targets.profile', false)->assertJsonPath('targets.offer', false);
        $this->postJson('/pro/creations/'.$project->id.'/publish', [
            'target' => 'profile', 'revision' => 1,
        ])->assertForbidden();
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_full_profile_and_expired_ads_cannot_be_used_as_new_destinations(): void
    {
        $project = $this->save();
        $path = '/pro/creations/'.$project->id;
        foreach (range(1, 6) as $position) {
            $this->user->professionalRealizations()->create(['position' => $position, 'photo_path' => "$position.jpg"]);
        }
        $expired = $this->ad($this->user);
        $expired->forceFill(['expires_at' => now()->subDay()])->save();
        $this->getJson('/pro/creations/session?project='.$project->id)->assertOk()
            ->assertJsonPath('targets.full', true)->assertJsonCount(0, 'targets.ads');
        $this->postJson("$path/publish", ['target' => 'profile', 'revision' => 1])->assertUnprocessable();
        $this->postJson("$path/publish", ['target' => 'ad', 'ad' => $expired->id, 'revision' => 1])->assertNotFound();
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_existing_ad_must_be_owned_active_and_have_room(): void
    {
        $project = $this->save();
        $url = '/pro/creations/'.$project->id.'/publish';
        $payload = ['revision' => 1, 'target' => 'ad'];
        $other = $this->ad(User::factory()->create());
        $this->postJson($url, $payload + ['ad' => $other->id])->assertNotFound();
        $full = $this->ad($this->user, array_fill(0, $this->user->maxPhotosPerAd(), 'old.jpg'));
        $this->postJson($url, $payload + ['ad' => $full->id])->assertUnprocessable();
        $ad = $this->ad($this->user, ['untouched.jpg']);
        $payload['ad'] = $ad->id;
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('url', route('ads.show', $ad));
        $previous = $ad->refresh()->photos[0];
        $this->postJson($url, $payload)->assertOk();
        $this->assertCount(2, $ad->refresh()->photos);
        $this->assertNotSame($previous, $ad->photos[0]);
        $this->assertSame('untouched.jpg', $ad->photos[1]);
        $ad->delete();
        $this->postJson($url, $payload)->assertNotFound();
    }

    public function test_new_ad_is_prefilled_and_only_created_after_the_normal_submission(): void
    {
        $project = $this->save();
        $this->get(route('ads.create', ['creation' => $project->id, 'revision' => 1]))
            ->assertOk()->assertSee('name="photo_project"', false);
        $this->assertDatabaseCount('ads', 0);
        $data = [
            'photo_project' => $project->id, 'photo_revision' => 1,
            'title' => 'Réparation de plomberie', 'description' => 'Une description suffisamment détaillée du besoin.',
            'category' => 'Plombier', 'country' => 'Mayotte', 'city' => 'Mamoudzou',
            'location' => 'Mamoudzou', 'price' => 120, 'service_type' => 'demande',
            'visibility' => 'public', 'reply_restriction' => 'everyone',
        ];
        $this->post(route('ads.store'), $data)->assertSessionHasErrors('accept_conditions');
        $this->assertDatabaseCount('ads', 0);
        $this->post(route('ads.store'), $data + ['accept_conditions' => '1'])->assertSessionHasNoErrors();
        $ad = Ad::sole();
        $this->assertSame([$project->refresh()->publications['ad'.$ad->id]], $ad->photos);
        Storage::disk('public')->assertExists($ad->photos[0]);
    }
}
