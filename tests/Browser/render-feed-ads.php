<?php

use App\Models\Ad;
use App\Models\User;

// Données fictives en mémoire pour rendre les deux variantes de la carte.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
auth()->setUser((new User)->forceFill(['id' => 1]));

$views = [];
foreach (['client' => 'offre', 'provider' => 'demande'] as $role => $type) {
    $author = (new User)->forceFill([
        'id' => 2, 'name' => 'Camille Martin de la Rivière',
        'account_type' => $role === 'client' ? 'professionnel' : 'particulier',
    ]);
    $ad = (new Ad)->forceFill([
        'id' => 3, 'user_id' => 2, 'service_type' => $type,
        'title' => 'Remplacement de la robinetterie et rénovation de la salle de bain',
        'category' => 'Plombier', 'location' => 'Mamoudzou', 'price' => 60,
        'description' => 'Réparation de fuites et installation de sanitaires.',
        'photos' => array_fill(0, 4, 'https://example.test/photo.jpg'),
        'created_at' => now(),
    ])->setRelation('user', $author);
    $views[$role] = view('feed.partials.ad-card', ['pkRole' => $role, 'ad' => $ad])->render();
}
echo json_encode([
    'cards' => $views,
    'invitations' => [
        4 => view('feed.partials.feed-filler', ['pkFillerWide' => true])->render(),
        5 => view('feed.partials.feed-filler', ['pkFillerWide' => false])->render(),
    ],
], JSON_THROW_ON_ERROR);
