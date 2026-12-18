<?php

namespace App\Http\Controllers;

use App\Models\IdentityVerification;
use App\Models\IdentityVerificationDocument;
use App\Models\User;
use App\Services\IdentityVerificationPaymentService;
use App\Support\ClientSpaceNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\Stripe;

/**
 * Vérification de profil. Depuis le 20/11/2026 elle est gratuite et ne demande
 * plus de selfie : les documents envoyés partent directement en examen. Le
 * retour de paiement Stripe ne sert plus qu'aux paiements ouverts avant cette date.
 */
use Throwable;

class VerificationController extends Controller
{
    private const SUBMITTED_MESSAGE = 'Votre demande de vérification a été envoyée. Vous serez notifié dès qu’elle aura été examinée.';

    public function __construct(private readonly IdentityVerificationPaymentService $verificationPayments)
    {
        $this->middleware('auth');
    }

    private function verificationPage(): RedirectResponse
    {
        $guided = ClientSpaceNavigation::inProviderSetup(request(), Auth::user());

        return redirect()->route('verification.index', $guided ? ['parcours' => 'prestataire'] : []);
    }

    /**
     * Show verification form
     */
    public function index()
    {
        $user = Auth::user();
        $verification = IdentityVerification::where('user_id', $user->id)
            ->latest()
            ->first();

        // Check profile completeness
        $missingFields = $this->getProfileMissingFields($user);
        $requiresProDoc = IdentityVerification::requiresProfessionalDocument($user);
        $proDocType = IdentityVerification::getRequiredProfessionalDocumentType($user);

        // Mark related notifications as read
        $user->unreadNotifications()
            ->where('type', 'App\\Notifications\\VerificationDocumentRejected')
            ->get()
            ->each(function ($notification) use ($verification) {
                if ($verification && isset($notification->data['verification_id']) && $notification->data['verification_id'] == $verification->id) {
                    $notification->markAsRead();
                }
            });

        return view('verification.index', compact('user', 'verification', 'missingFields', 'requiresProDoc', 'proDocType'));
    }

    /**
     * Get missing profile fields
     */
    private function getProfileMissingFields($user): array
    {
        return $user->verificationProfileMissingFields();
    }

    /**
     * API: Get verification status
     */
    public function getStatus()
    {
        $user = Auth::user();

        $pendingVerification = IdentityVerification::where('user_id', $user->id)
            ->where('status', 'pending')
            ->first();

        $returnedVerification = IdentityVerification::where('user_id', $user->id)
            ->where('status', 'returned')
            ->first();

        $pendingPayment = IdentityVerification::where('user_id', $user->id)
            ->where('payment_status', 'pending')
            ->whereIn('status', ['awaiting_payment', 'pending'])
            ->first();

        return response()->json([
            'is_verified' => $user->is_verified,
            'is_service_provider' => $user->is_service_provider,
            'service_provider_verified' => $user->service_provider_verified,
            'has_pending_verification' => (bool) $pendingVerification,
            'has_returned_verification' => (bool) $returnedVerification,
            'has_pending_payment' => (bool) $pendingPayment,
            'pending_verification_id' => $pendingPayment?->id,
            'profile_verification_price' => IdentityVerification::getVerificationPrice('profile_verification'),
            'profile_verification_payment_methods' => [],
        ]);
    }

    public function showDocument(string $document)
    {
        $storedDocument = IdentityVerificationDocument::findOrFail($document);
        $user = Auth::user();

        abort_unless($storedDocument->user_id === $user->id || $user->hasAdminPrivilege('manage_users'), 403);

        $content = base64_decode($storedDocument->content, true);
        abort_if($content === false, 404);

        $fileName = str_replace(['"', "\r", "\n"], '', $storedDocument->original_name);

        return response($content, 200, [
            'Content-Type' => $storedDocument->mime_type,
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Store verification documents (AJAX)
     */
    public function storeAjax(Request $request)
    {
        $user = Auth::user();
        $missingFields = $this->getProfileMissingFields($user);

        if ($missingFields !== []) {
            return response()->json([
                'success' => false,
                'message' => 'Complétez toutes les informations de votre profil avant de demander sa vérification.',
                'missing_profile_fields' => array_column($missingFields, 'label'),
                'redirect' => route('profile.edit'),
            ], 422);
        }

        $files = $this->validateVerificationSubmission($request, $user, includeType: true);

        // Vérifier si une demande est déjà en cours
        $existingVerification = IdentityVerification::where('user_id', $user->id)
            ->where('type', $request->type)
            ->whereIn('status', ['awaiting_payment', 'pending'])
            ->first();

        if ($existingVerification) {
            return response()->json([
                'success' => false,
                'message' => 'Vous avez déjà une demande de vérification en cours.',
            ], 400);
        }

        try {
            $verification = $this->createSubmittedVerification(
                $user,
                $request->type,
                $request->document_type,
                $files
            );
        } catch (Throwable $e) {
            Log::error('Unable to prepare identity verification.', [
                'user_id' => $user->id,
                'storage' => 'database',
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Impossible d’enregistrer vos documents. Veuillez réessayer.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'verification_id' => $verification->id,
            'message' => self::SUBMITTED_MESSAGE,
            'submitted' => true,
            'price' => 0,
        ]);
    }

    /**
     * Resubmit corrected documents on a returned verification
     */
    public function resubmit(Request $request)
    {
        $user = Auth::user();
        $missingFields = $this->getProfileMissingFields($user);

        if ($missingFields !== []) {
            return $this->verificationPage()
                ->with('error', 'Complétez toutes les informations de votre profil avant de renvoyer votre demande.');
        }

        $verification = IdentityVerification::where('user_id', $user->id)
            ->where('status', 'returned')
            ->latest()
            ->firstOrFail();

        $rejectedDocs = $verification->getRejectedDocuments();
        $rejectedFields = array_column($rejectedDocs, 'field');

        // If no specific documents are rejected (fallback full resubmit), allow all main docs
        if (empty($rejectedFields)) {
            $rejectedFields = ['document_front'];
            if ($verification->document_back) {
                $rejectedFields[] = 'document_back';
            }
            if ($verification->professional_document) {
                $rejectedFields[] = 'professional_document';
            }
        }

        // Build validation rules only for rejected documents
        $rules = [];
        foreach ($rejectedFields as $field) {
            $rules[$field] = 'required|file|mimes:jpeg,png,jpg,pdf|max:8192';
        }

        $request->validate($rules);

        DB::transaction(function () use ($request, $rejectedFields, $verification, $user) {
            foreach ($rejectedFields as $field) {
                if (! $request->hasFile($field)) {
                    continue;
                }

                $this->deleteVerificationPath($verification->$field);
                $prepared = $this->prepareDatabaseDocument($request->file($field), $field);
                $verification->$field = $prepared['path'];
                $verification->{$field.'_status'} = 'pending';
                $verification->{$field.'_rejection_reason'} = null;
                $this->createDatabaseDocument($verification, $user->id, $field, $prepared);
            }

            $verification->status = 'pending';
            $verification->admin_message = null;
            $verification->resubmitted_at = now();
            $verification->resubmission_count = ($verification->resubmission_count ?? 0) + 1;
            $verification->submitted_at = now();
            $verification->save();
        });

        // Marquer les anciennes notifications de vérification comme lues
        $user->unreadNotifications()
            ->where('type', \App\Notifications\VerificationDocumentRejected::class)
            ->update(['read_at' => now()]);

        return $this->verificationPage()->with('success', 'Vos documents corrigés ont été renvoyés avec succès ! Notre équipe les réexaminera dans les plus brefs délais.');
    }

    /**
     * Demande enregistrée avant la gratuité et restée « en attente de paiement » :
     * son auteur l'envoie à l'administration, sans frais.
     */
    public function submitAwaiting()
    {
        $user = Auth::user();
        if ($this->getProfileMissingFields($user) !== []) {
            return $this->verificationPage()
                ->with('error', 'Complétez toutes les informations de votre profil avant d’envoyer votre demande.');
        }

        $verification = IdentityVerification::where('user_id', $user->id)
            ->where('status', 'awaiting_payment')->latest()->first();
        if (! $verification) {
            return $this->verificationPage()->with('error', 'Aucune demande n’attend d’être envoyée.');
        }

        $verification->forceFill([
            'payment_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'pending',
            'submitted_at' => now(),
        ])->save();

        return $this->verificationPage()->with('success', self::SUBMITTED_MESSAGE);
    }

    /**
     * Pay eligible verification types with points.
     */
    public function payWithPoints(Request $request)
    {
        abort(410, \App\Support\RetiredPoints::MESSAGE);
    }

    /**
     * Payment success callback
     */
    public function paymentSuccess(Request $request, $id)
    {
        $verification = IdentityVerification::findOrFail($id);
        if ($verification->user_id !== Auth::id()) {
            abort(403);
        }

        if ($request->has('session_id')) {
            try {
                $stripeSecret = config('services.stripe.secret');
                if (! $stripeSecret) {
                    throw new \RuntimeException('Stripe is not configured.');
                }

                Stripe::setApiKey($stripeSecret);
                $session = Session::retrieve($request->session_id);
                $this->verificationPayments->fulfill($session, Auth::id(), $verification->id);
            } catch (\Throwable $e) {
                Log::warning('Identity verification Stripe confirmation refused.', [
                    'verification_id' => $verification->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $verification->refresh();
        if ($verification->payment_status !== 'paid') {
            return redirect()->route('profile.show')->with('error', 'Le paiement n\'a pas pu être validé. Votre demande n\'a pas été envoyée à l\'administration.');
        }

        return redirect()->route('profile.show')
            ->with('success', 'Paiement reçu ! Votre demande de vérification de profil a été envoyée. Vous serez notifié une fois validée.');
    }

    /**
     * Payment cancel callback
     */
    public function paymentCancel($id)
    {
        $verification = IdentityVerification::findOrFail($id);

        if ($verification->user_id !== Auth::id()) {
            abort(403);
        }

        if ($verification->payment_status === 'paid') {
            return redirect()->route('profile.show')
                ->with('error', 'Cette demande a déjà été transmise à l’administration.');
        }

        return redirect()->route('verification.index')
            ->with('success', 'Paiement annulé. La vérification est désormais gratuite : envoyez votre demande sans rien payer.');
    }

    /**
     * Store verification documents (form submit)
     */
    public function store(Request $request)
    {
        $user = Auth::user();

        // Check profile completeness first
        $missingFields = $this->getProfileMissingFields($user);
        if (! empty($missingFields)) {
            return redirect()->back()->with(
                'error',
                'Complétez toutes les informations de votre profil avant de soumettre votre vérification.'
            );
        }

        $files = $this->validateVerificationSubmission($request, $user);

        $existingVerification = IdentityVerification::where('user_id', $user->id)
            ->whereIn('status', ['awaiting_payment', 'pending'])
            ->first();

        if ($existingVerification) {
            return redirect()->back()->with('error', 'Vous avez déjà une demande de vérification en cours.');
        }

        try {
            $this->createSubmittedVerification($user, 'profile_verification', $request->document_type, $files);
        } catch (Throwable $e) {
            Log::error('Unable to prepare identity verification.', [
                'user_id' => $user->id,
                'storage' => 'database',
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Impossible d’enregistrer vos documents. Veuillez réessayer.');
        }

        return $this->verificationPage()->with('success', self::SUBMITTED_MESSAGE);
    }

    /**
     * Cancel pending verification
     */
    public function cancel()
    {
        $user = Auth::user();

        $verification = IdentityVerification::where('user_id', $user->id)
            ->whereIn('status', ['awaiting_payment', 'pending'])
            ->first();

        if ($verification) {
            if ($verification->payment_status === 'paid') {
                return $this->verificationPage()
                    ->with('error', 'Une demande transmise à l’administration ne peut plus être annulée.');
            }

            $this->deleteVerificationFiles($verification);
            $verification->delete();
        }

        return $this->verificationPage()->with('success', 'Votre demande de vérification a été annulée.');
    }

    private function validateVerificationSubmission(Request $request, $user, bool $includeType = false): array
    {
        $imageOrPdf = 'nullable|file|mimes:jpeg,png,jpg,pdf,webp,heic,heif|max:15360';
        $image = 'nullable|file|mimes:jpeg,png,jpg,webp,heic,heif|max:15360';
        $rules = [
            'document_type' => 'required|in:id_card,passport,driver_license,cni,permis,carte_sejour',
            'document_front' => $imageOrPdf,
            'document_front_camera' => $image,
            'document_back' => $imageOrPdf,
            'document_back_camera' => $image,
        ];

        if ($includeType) {
            $rules['type'] = 'required|in:profile_verification';
        }

        if (IdentityVerification::requiresProfessionalDocument($user)) {
            $rules['professional_document'] = 'required|file|mimes:jpeg,png,jpg,pdf,webp|max:15360';
            $rules['professional_document_type'] = 'required|in:kbis,sirene';
        }

        $request->validate($rules, [
            '*.mimes' => 'Le fichier doit être une image compatible ou un PDF.',
            '*.max' => 'Chaque fichier ne doit pas dépasser 15 Mo.',
            'professional_document.required' => 'Le justificatif de votre entreprise est obligatoire.',
        ]);

        $front = $request->file('document_front') ?: $request->file('document_front_camera');
        $back = $request->document_type === 'passport'
            ? null
            : ($request->file('document_back') ?: $request->file('document_back_camera'));

        $errors = [];
        if (! $front) {
            $errors['document_front'] = 'Ajoutez la page d’identité ou le recto de votre document.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'document_front' => $front,
            'document_back' => $back,
            'professional_document' => $request->file('professional_document'),
            'professional_document_type' => IdentityVerification::getRequiredProfessionalDocumentType($user),
        ];
    }

    /**
     * Enregistre la demande et la transmet aussitôt à l'administration : gratuite,
     * sans étape de paiement, sans selfie.
     */
    private function createSubmittedVerification($user, string $type, string $documentType, array $files): IdentityVerification
    {
        $preparedDocuments = [];
        foreach (['document_front', 'document_back', 'professional_document'] as $field) {
            if ($files[$field]) {
                $preparedDocuments[$field] = $this->prepareDatabaseDocument($files[$field], $field);
            }
        }

        return DB::transaction(function () use ($user, $type, $documentType, $files, $preparedDocuments) {
            $verification = IdentityVerification::create([
                'user_id' => $user->id,
                'type' => $type,
                'document_type' => $documentType,
                'document_front' => $preparedDocuments['document_front']['path'],
                'document_front_status' => 'pending',
                'document_back' => $preparedDocuments['document_back']['path'] ?? null,
                'document_back_status' => 'pending',
                'professional_document' => $preparedDocuments['professional_document']['path'] ?? null,
                'professional_document_type' => $files['professional_document_type'],
                'professional_document_status' => 'pending',
                // Rien à régler : la demande entre directement dans la file d'examen.
                'payment_amount' => 0,
                'payment_status' => 'paid',
                'status' => 'pending',
                'submitted_at' => now(),
            ]);

            foreach ($preparedDocuments as $field => $prepared) {
                $this->createDatabaseDocument($verification, $user->id, $field, $prepared);
            }

            return $verification;
        });
    }

    private function prepareDatabaseDocument($file, string $field): array
    {
        $content = file_get_contents($file->getRealPath());
        if ($content === false) {
            throw new \RuntimeException("Unable to read {$field}.");
        }

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $id = (string) Str::uuid();

        return [
            'id' => $id,
            'path' => IdentityVerificationDocument::path($id, $extension),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'extension' => $extension,
            'size' => strlen($content),
            'content' => base64_encode($content),
        ];
    }

    private function createDatabaseDocument(
        IdentityVerification $verification,
        int $userId,
        string $field,
        array $prepared
    ): void {
        IdentityVerificationDocument::create([
            'id' => $prepared['id'],
            'identity_verification_id' => $verification->id,
            'user_id' => $userId,
            'field' => $field,
            'original_name' => $prepared['original_name'],
            'mime_type' => $prepared['mime_type'],
            'extension' => $prepared['extension'],
            'size' => $prepared['size'],
            'content' => $prepared['content'],
        ]);
    }

    private function deleteVerificationFiles(IdentityVerification $verification): void
    {
        foreach (['document_front', 'document_back', 'selfie', 'professional_document'] as $field) {
            $this->deleteVerificationPath($verification->$field);
        }
    }

    private function deleteVerificationPath(?string $path): void
    {
        $databaseId = IdentityVerificationDocument::idFromPath($path);
        if ($databaseId) {
            IdentityVerificationDocument::whereKey($databaseId)->delete();

            return;
        }

        if ($path) {
            Storage::disk(config('filesystems.default', 'public'))->delete($path);
        }
    }
}
