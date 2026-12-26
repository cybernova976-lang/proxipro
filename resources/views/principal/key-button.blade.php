<div data-key="{{ $purpose }}" data-options="{{ route('principal.key.options') }}" data-verify="{{ route('principal.key.verify') }}">
    <button type="button" class="{{ $purpose === 'login' ? 'flex items-center justify-center gap-2 w-full py-2.5 px-4 rounded-lg text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700' : 'secondary' }}" hidden>
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
            <path d="M3 9a9.5 9.5 0 0 1 18 2M2.5 13c0 1.5-.2 2.5-.5 3.5M6 17c.7-2 0-5.7 1.5-7.7a5.7 5.7 0 0 1 10.2 3.5c0 2.4.4 4 1.3 6M6 17l-1 2M9 21c1.6-3 1-7.6 1.5-9a1.8 1.8 0 0 1 3.5.7c0 3 .3 6.5 1.5 9M12 16l-.2 3"/>
        </svg>
        {{ $purpose === 'login' ? 'Connexion par clé d’accès' : 'Vérifier avec ma clé d’accès' }}
    </button>
    <p role="status" aria-live="polite" class="text-sm text-gray-700" hidden></p>
</div>
