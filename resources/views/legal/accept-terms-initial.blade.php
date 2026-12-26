@extends('layouts.auth')

@section('title', 'Conditions d’utilisation')

@section('content')
{{-- Fin d'une inscription avec Google : même carte que les pages de connexion et d'inscription. --}}
<div class="flex-1 flex flex-col items-center justify-center px-4 py-10">
    <div class="w-full max-w-[440px] fade-in">
        <a href="{{ url('/') }}" class="flex items-center justify-center gap-2.5 mb-10">
            <x-brand-mark :size="40" class="w-10 h-10 rounded-xl bg-white shadow-md" :decorative="false" />
            <span class="text-xl font-extrabold tracking-tight text-gray-900">{{ config('app.name', 'Prokejem') }}</span>
        </a>

        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8" data-terms-initial>
            <h1 class="text-xl font-bold text-gray-900">Une dernière étape</h1>
            <p class="text-sm text-gray-500 mt-1">Acceptez nos conditions pour utiliser {{ config('app.name', 'Prokejem') }} avec ce compte :</p>
            <p class="text-sm font-semibold text-gray-700 break-words mt-1 mb-6">{{ $email }}</p>

            <form action="{{ route('terms.accept.store') }}" method="POST" class="space-y-5">
                @csrf
                <div>
                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="checkbox" name="accept" value="1" required class="mt-0.5 w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="text-sm text-gray-600 leading-relaxed">
                            J'accepte les <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline whitespace-nowrap">Conditions d'utilisation</a> et la <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener" class="text-indigo-600 hover:underline whitespace-nowrap">Politique de confidentialité</a>
                        </span>
                    </label>
                    @error('accept')
                        <p class="text-xs text-red-500 mt-1" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                @include('auth.partials.email-choices')
                <button type="submit" class="w-full py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
                    J'accepte et je continue
                </button>
            </form>
        </div>

        <div class="text-center text-xs text-gray-500 leading-relaxed mt-6">
            Vous ne souhaitez pas accepter ?
            <form action="{{ route('logout') }}" method="POST" class="inline">@csrf<button type="submit" class="font-semibold text-indigo-600 hover:text-indigo-700">Se déconnecter</button></form>
            ou <a href="{{ route('contact.index') }}" class="font-semibold text-indigo-600 hover:text-indigo-700">nous écrire</a> pour supprimer le compte.
        </div>
    </div>
</div>
@endsection
