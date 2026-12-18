<?php

// Rendu de la vue réelle pour Playwright, avec des profils fictifs non enregistrés.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$profiles = collect(['Yanis Abdallah', 'Nadia Salim', 'Jardins de la baie de Mamoudzou'])
    ->map(fn (string $name, int $index) => (new App\Models\User)->forceFill([
        'id' => $index + 1,
        'name' => $name,
        'city' => 'Mamoudzou',
        'profession' => 'Électricien',
        'specialties' => ['Bricolage & Travaux', 'Serrurier'],
        'identity_verified' => $index === 0,
    ]));

$views = [];
foreach ([1, 2, 3] as $count) {
    $views[$count] = view('feed.partials.providers', [
        'homeProfessionalProfiles' => $profiles->take($count),
        'pkProviderCity' => 'Mamoudzou',
    ])->render();
}
echo json_encode($views, JSON_THROW_ON_ERROR);
