<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeletedAccountPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_activity_and_lifecycle_events_are_separate_on_the_card(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $member = User::factory()->create();
        DB::table('deleted_accounts')->insert([
            'user_id' => $member->id,
            'email' => $member->email,
            'data_summary' => json_encode(['ads_count' => 3, 'messages_count' => 4, 'reviews_received' => 0]),
        ]);
        $member->delete();
        $withoutHistory = User::factory()->create();
        $withoutHistory->delete();

        $html = $this->actingAs($admin)->get(route('admin.deleted-accounts'))->assertOk()->getContent();
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $card = "//article[header//h3[@id='deleted-name-{$member->id}']]";
        $this->assertSame(0, $xpath->query($card.'/header//dl')->length);
        $this->assertSame('3', $xpath->evaluate("string({$card}/section/dl/div[dt='Annonces']/dd)"));
        $this->assertSame('4', $xpath->evaluate("string({$card}/section/dl/div[dt='Messages']/dd)"));
        $this->assertSame('0', $xpath->evaluate("string({$card}/section/dl/div[dt='Avis reçus']/dd)"));
        $this->assertSame(1, $xpath->query($card."/section/dl/div[dt='Inscription' and dd/time]/following-sibling::div[dt='Suppression' and dd/time]")->length);
        $this->assertSame(0, $xpath->query("//article[header//h3[@id='deleted-name-{$withoutHistory->id}']]//dt[.='Annonces']")->length);
    }
}
