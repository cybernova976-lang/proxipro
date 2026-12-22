<?php

namespace App\Http\Controllers;

use App\Models\AccountantAccess as Access;
use App\Models\ElectronicDocument;
use App\Models\User;
use App\Notifications\AccountantInvitation;
use App\Notifications\AccountantNotice;
use App\Services\DocumentAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AccountantController extends Controller
{
    private function screen(string $name, array $data)
    {
        return response()->view('pro.finance.'.$name, $data)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $own = Access::where('owner_id', $user->id)->withCount(['questions' => fn ($q) => $q->whereNull('answer')])
            ->latest('id')->paginate(10);
        $shared = Access::where('reader_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())
            ->with('owner')->get()->filter(fn ($row) => $row->allows($user));
        $access = DocumentAccess::for($user);

        return $this->screen('accounts', compact('own', 'shared', 'access'));
    }

    public function invite(Request $request)
    {
        $user = $request->user();
        abort_unless($user->is_active && $user->email_verified_at && ! DocumentAccess::for($user)['readonly'], 403);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:254', 'scope' => ['required', Rule::in(array_keys(Access::SCOPES))],
            'from_date' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01',
            'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date|before:2100-01-01',
            'days' => 'required|integer|in:30,90,365', 'consent' => 'accepted',
        ]);
        $recipient = mb_strtolower($data['email']);
        if ($recipient === mb_strtolower($user->email)) {
            throw ValidationException::withMessages(['email' => 'Utilisez l’adresse de votre comptable.']);
        }
        $code = Str::random(24);
        $grant = Access::create([
            'owner_id' => $user->id, 'recipient' => $recipient, 'code_digest' => hash('sha256', $code),
            'scope' => $data['scope'], 'from_date' => $data['from_date'], 'to_date' => $data['to_date'],
            'expires_at' => now()->addDays((int) $data['days']),
        ]);
        try {
            Notification::route('mail', $recipient)->notify(new AccountantInvitation($code));
        } catch (\Throwable $e) {
            $grant->delete();
            report($e);

            return back()->with('error', 'L’invitation n’a pas pu être envoyée. Aucun accès accordé.');
        }
        DocumentAccess::begin($user);

        return to_route('pro.accounts.index')->with('success', 'Invitation envoyée. Le code expire dans sept jours.');
    }

    public function accept(Request $request)
    {
        $reader = $request->user();
        $code = $request->input('access_code');
        $grant = DB::transaction(function () use ($code, $reader) {
            $grant = is_string($code) && strlen($code) === 24
                ? Access::where('code_digest', hash('sha256', $code))->lockForUpdate()->first() : null;
            if (! $grant?->allows($reader, true)) {
                return null;
            }
            $grant->forceFill(['reader_id' => $reader->id, 'accepted_at' => now(), 'code_digest' => null])->save();

            return $grant;
        });

        return $grant ? to_route('pro.accounts.show', $grant)
            : back()->with('error', 'Code invalide, expiré ou destiné à une autre adresse.');
    }

    public function revoke(Request $request, int $id)
    {
        Access::where('owner_id', $request->user()->id)->findOrFail($id)
            ->forceFill(['revoked_at' => now(), 'code_digest' => null])->save();

        return to_route('pro.accounts.index')->with('success', 'Accès révoqué. Les fichiers déjà téléchargés restent chez leur destinataire.');
    }

    private function access(Request $request, int $id, bool $lock = false): Access
    {
        $user = $request->user();
        $grant = Access::query()->when($lock, fn ($q) => $q->lockForUpdate())
            ->where(fn ($q) => $q->where('reader_id', $user->id)->orWhere('owner_id', $user->id))->findOrFail($id);
        abort_unless($user->is_active && ($grant->owner_id === $user->id || $grant->allows($user)), 404);

        return $grant;
    }

    public function show(Request $request, int $id)
    {
        $grant = $this->access($request, $id);
        $owner = $grant->owner_id === $request->user()->id;
        $questions = $grant->questions()->latest('id')->paginate(12, ['*'], 'notes')->withQueryString();
        $kind = $request->query('kind', $grant->scope === 'sales' ? 'sales' : 'purchases');
        abort_unless(in_array($kind, ['purchases', 'sales'], true), 404);
        if ($kind === 'sales') {
            $items = $grant->sales()->orderByDesc('finalized_at')->orderByDesc('id')
                ->paginate(12, ['id', 'client_name', 'invoice_number', 'total', 'currency', 'kind', 'finalized_at', 'status'])->withQueryString()
                ->through(fn ($i) => ['id' => $i->id, 'party' => $i->client_name, 'number' => $i->invoice_number, 'date' => $i->finalized_at->format('d/m/Y'),
                    'total' => $i->total, 'currency' => $i->currency, 'type' => $i->documentLabel()]);
        } else {
            // Purchase dates are encrypted. Filter before counting and paginating, without loading the PDF.
            $page = LengthAwarePaginator::resolveCurrentPage();
            $rows = $grant->purchases()->select('id', 'metadata')->lazyById(100)
                ->filter(fn ($doc) => $grant->includesPurchase($doc))->map(function ($doc) {
                    $meta = $doc->metadata;

                    return ['id' => $doc->id, 'party' => $meta['counterparty'], 'number' => $meta['number'],
                        'date' => implode('/', array_reverse(explode('-', $meta['issue_date']))),
                        'total' => $meta['total'], 'currency' => $meta['currency'],
                        'type' => in_array($meta['type_code'] ?? '380', ['381', '396', '261']) ? 'Avoir' : 'Achat'];
                })->collect()->reverse()->values();
            $items = (new LengthAwarePaginator($rows->forPage($page, 12), $rows->count(), 12, $page, ['path' => $request->url()]))->withQueryString();
        }

        return $this->screen('shared', compact('grant', 'owner', 'questions', 'kind', 'items'));
    }

    public function download(Request $request, int $id, string $kind, int $piece)
    {
        $grant = $this->access($request, $id);
        $item = $grant->piece($kind, $piece);
        if ($item instanceof ElectronicDocument) {
            try {
                $content = $item->bytes();
            } catch (\DomainException) {
                abort(409, 'Intégrité de la pièce à vérifier.');
            }
            $ext = $item->format === 'pdf' ? 'pdf' : 'xml';
        } else {
            $content = Pdf::loadView('pro.invoice-pdf', ['user' => $grant->owner, 'invoice' => $item])->setPaper('a4')->output();
            $ext = 'pdf';
        }
        if ($request->user()->id === $grant->reader_id) {
            $this->access($request, $id)->forceFill(['last_download_at' => now()])->save();
        }

        return response($content, 200, [
            'Content-Disposition' => 'attachment; filename="prokejem-'.$kind.'-'.$piece.'.'.$ext.'"',
            'Content-Type' => $ext === 'pdf' ? 'application/pdf' : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function ask(Request $request, int $id, string $kind, int $piece)
    {
        $text = $request->validate(['question' => 'required|string|max:800'])['question'];
        DB::transaction(function () use ($request, $id, $kind, $piece, $text) {
            $grant = $this->access($request, $id, true);
            abort_unless($grant->reader_id === $request->user()->id, 404);
            $item = $grant->piece($kind, $piece);
            $number = $kind === 'sales' ? $item->invoice_number : $item->metadata['number'];
            $grant->questions()->create(['kind' => $kind, 'item_id' => $piece, 'question' => $number.' · '.$text]);
            $grant->owner->notify(new AccountantNotice($id));
        });

        return back()->with('success', 'Question transmise dans Prokejem.');
    }

    public function answer(Request $request, int $id, int $question)
    {
        $text = $request->validate(['answer' => 'required|string|max:800'])['answer'];
        DB::transaction(function () use ($request, $id, $question, $text) {
            $grant = $this->access($request, $id, true);
            abort_unless($grant->owner_id === $request->user()->id, 404);
            $reader = User::findOrFail($grant->reader_id);
            abort_unless($grant->allows($reader), 404);
            $grant->questions()->whereNull('answer')->findOrFail($question)->update(['answer' => $text]);
            $reader->notify(new AccountantNotice($grant->id,true));
        });

        return back()->with('success','Réponse transmise dans Prokejem.');
    }
}
