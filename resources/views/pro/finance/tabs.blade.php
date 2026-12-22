<nav class="fx-tabs" aria-label="Finances">
    @foreach(['finance.index'=>'Vue financière','einvoices.purchases'=>'Achats','finance.reminders'=>'Rappels','accounts.index'=>'Comptable'] as $name=>$title)
        <a href="{{ route('pro.'.$name) }}" @if(request()->routeIs($name==='accounts.index'?'pro.accounts.*':'pro.'.$name)) aria-current="page" @endif>{{ $title }}</a>
    @endforeach
</nav>
