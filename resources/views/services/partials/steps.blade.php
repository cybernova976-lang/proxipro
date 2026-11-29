{{-- Les trois étapes d'une demande, communes à toutes les pages Services. --}}
@if(! empty($steps))
    <section class="pk-svc-section" aria-labelledby="pkSvcSteps">
        <h2 id="pkSvcSteps" class="pk-svc-title">Comment ça marche</h2>
        <ol class="pk-svc-steps">
            @foreach($steps as $step)
                <li>
                    <span class="pk-svc-steps__num" aria-hidden="true">{{ $loop->iteration }}</span>
                    <div>
                        <strong>{{ $step['title'] }}</strong>
                        <p>{{ $step['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>
@endif
