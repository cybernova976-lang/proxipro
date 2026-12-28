@if($technical)
    @include('admin.security.technical', ['scope' => []])
@else
    <h3 class="h5 fw-bold">{{ $loginBreakdown ? 'Connexions réussies' : 'Connexions non abouties' }}</h3>
    @include('admin.security.account-events')
@endif
