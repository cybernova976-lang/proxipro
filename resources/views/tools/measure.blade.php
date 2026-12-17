<script defer src="{{ asset('js/tool-usage.js') }}?v={{ filemtime(public_path('js/tool-usage.js')) }}"
        data-endpoint="{{ route('tool-usage.store') }}" data-token="{{ csrf_token() }}"
        data-page="{{ $tool }}" data-public="{{ (int) !($privateDocument ?? false) }}"></script>
