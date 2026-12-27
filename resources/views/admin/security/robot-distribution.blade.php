<div data-robot-version="{{ $distribution['version'] }}">
    @if(!$distribution['total'])
        <p class="bot-share-empty">Aucun passage de robot sur les 48 dernières heures.</p>
    @else
        @foreach(['owners' => 'Propriétaire ou service', 'robots' => 'Robot'] as $mode => $heading)
            @php
                $slices = $distribution[$mode];
            @endphp
            <div class="bot-share-view" data-robot-view="{{ $mode }}">
                <div class="bot-ring" aria-hidden="true">
                    <svg viewBox="0 0 120 120" focusable="false">
                        @foreach($slices as $i => $slice)
                            @php
                                $gap = count($slices) > 1 ? min(.42, $slice['size'] * .08) : 0;
                            @endphp
                            <circle cx="60" cy="60" r="48" pathLength="100" fill="none" stroke-width="18"
                                    stroke="{{ $slice['color'] }}" transform="rotate(-90 60 60)"
                                    stroke-dasharray="{{ $slice['size'] - $gap }} 100"
                                    stroke-dashoffset="-{{ $slice['offset'] + $gap / 2 }}" data-sector="{{ $i }}"/>
                        @endforeach
                    </svg>
                    <div class="bot-ring-center">
                        <strong>{{ number_format($distribution['total'], 0, ',', ' ') }}</strong>
                        <span>{{ $distribution['total'] > 1 ? 'passages' : 'passage' }}</span>
                    </div>
                    <div class="bot-ring-center" data-sector-info hidden><strong></strong><span></span></div>
                </div>
                <div class="bot-share-list">
                    <div class="bot-share-line bot-share-columns" aria-hidden="true"><span>{{ $heading }}</span><span>Passages</span><span>Part</span></div>
                    <ul>
                        @foreach($slices as $i => $slice)
                            @php
                                $key = array_key_first($slice['agents']);
                                $disputed = $slice['label'] === 'Origine non concordante';
                                $expand = count($slice['agents']) > 1;
                            @endphp
                            <li data-slice="{{ $i }}">
                                @if($expand)
                                    <details data-owner="{{ $slice['label'] }}">
                                    <summary class="bot-share-line">
                                @else
                                    <a class="bot-share-line" href="{{ route('admin.security-activity', $base + ['robot' => $key] + ($disputed ? ['activity' => 'review'] : [])) }}#service-{{ $key }}">
                                @endif
                                    <span class="bot-share-name">
                                        <svg width="12" height="12" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="6" fill="{{ $slice['color'] }}"/></svg>
                                        <span data-slice-label>{{ $slice['label'] }}</span>
                                        <i aria-hidden="true" class="fas {{ $expand ? 'fa-chevron-down' : 'fa-arrow-right' }}"></i>
                                    </span>
                                    <span>{{ number_format($slice['hits'], 0, ',', ' ') }}<span class="visually-hidden"> passages</span></span>
                                    <strong data-slice-percent>{{ $slice['percent'] }}</strong>
                                @if($expand)
                                    </summary>
                                    @foreach($slice['agents'] as $code => $hits)
                                        <a class="bot-share-line bot-share-child" href="{{ route('admin.security-activity', $base + ['robot' => $code] + ($disputed ? ['activity' => 'review'] : [])) }}#service-{{ $code }}">
                                            <span>{{ \App\Support\AutomatedTraffic::LABELS[$code] }}</span>
                                            <span>{{ $hits }}<span class="visually-hidden"> passages</span></span>
                                            <span>{{ \App\Support\RobotDistribution::percent($hits, $distribution['total']) }}</span>
                                        </a>
                                    @endforeach
                                    </details>
                                @else
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if(count($slices) > 5)
                        <button class="bot-share-more" type="button" aria-expanded="false" hidden>
                            <span>Tout afficher ({{ count($slices) }})</span><span>Réduire la liste</span>
                            <i aria-hidden="true" class="fas fa-chevron-down"></i>
                        </button>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
</div>
