<svg class="fe-scene" aria-hidden="true" focusable="false" viewBox="0 0 160 110" fill="none" stroke="#283675" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
    <path d="M25 92C-2 68 27 33 51 18c37-23 95 5 88 47-3 15-10 23-22 27Z" fill="#ebedff" stroke="none"/>
    <ellipse cx="80" cy="94" rx="61" ry="5" stroke="none" fill="#dbe2f9"/>
    @switch($scene)
        @case('laptop')
            <rect x="28" y="28" width="102" height="59" rx="6" fill="#5354cf"/>
            <rect x="35" y="35" width="88" height="46" rx="2" fill="#d7f0ff" stroke="none"/>
            <path d="M19 87h120l-6 7H25Z" fill="white"/>
            <path d="M48 80V15h47l12 12v53" fill="white"/>
            <path d="M95 15v13h12M58 31h20m-20 9h33m-33 10h22m-22 10h13" stroke="#5754d8"/>
            <path d="m88 55 31-36 10 8-31 36-14 5Z" fill="#ffce55"/>
            <path d="m119 19 5-6q3-3 6 0l4 4q2 2 0 5l-5 5Z" fill="#ff8589"/>
            <path d="m88 55 10 8-14 5Z" fill="white"/>
            @break
        @case('platform')
            <path d="M25 43h30M105 67h34m-10-10 10 10-10 10M32 33 22 43l10 10" stroke="#5754d8" stroke-width="4"/>
            <path d="M80 12c12 9 23 12 35 13v28c0 18-13 34-35 42-22-8-35-24-35-42V25c12-1 23-4 35-13Z" fill="#5147dc"/>
            <rect x="59" y="32" width="42" height="34" rx="4" fill="white"/>
            <path d="m60 36 20 15 20-15"/>
            <circle cx="97" cy="65" r="15" fill="#00ad93"/>
            <path d="m89 65 6 5 10-11" stroke="white" stroke-width="4"/>
            @break
        @case('shop')
            <path d="M34 41h93v52H34Z" fill="#fff5df"/>
            <path d="M46 54h26v39H46z" fill="#736bed"/>
            <path d="M82 54h35v27H82Z" fill="#d8f6ff"/>
            <path d="m88 68 7-7m1 11 12-11" stroke="white" stroke-width="4"/>
            <path d="M65 74h1M27 37l10-17h87l10 17v4a9 9 0 0 1-18 0 9 9 0 0 1-18 0 9 9 0 0 1-18 0 9 9 0 0 1-18 0 9 9 0 0 1-18 0 8.5 8.5 0 0 1-17 0Z" fill="white"/>
            <path d="M44 41v-4l8-17h14l-4 17v4a9 9 0 0 1-18 0Zm36 0V20h14l4 17v4a9 9 0 0 1-18 0Zm36 0v-4l-7-17h15l10 17v4a9 9 0 0 1-18 0Z" fill="#ff8b79"/>
            <path d="M27 93h108M65 74h1"/>
            <path d="M114 81c-15-16 4-25 6-7 6-19 20-5 8 7" fill="#2ac5a0"/>
            <path d="M111 81h20l-3 12h-14Z" fill="#ffce55"/>
            @break
        @case('home')
            <path d="M39 45h78v48H39z" fill="white"/>
            <path d="M25 48 78 12l54 36-6 9-48-32-47 32Z" fill="#ff9875"/>
            <path d="M52 93V58h20v35M83 56h24v22H83Zm12 0v22m-12-11h24" fill="#b5ecff"/>
            <circle cx="120" cy="60" r="12" fill="#ffd7b8"/>
            <path d="M108 59c-3-18 26-19 25 1-6-1-12-3-14-7-4 4-7 6-11 6Z" fill="#283675"/>
            <path d="M101 93c0-27 37-27 38 0Z" fill="#00b699"/>
            @break
        @case('report')
            <path d="M30 40h100v8H30Zm3 44h94v9H33ZM24 40l56-27 56 27Z" fill="white"/>
            <path d="M40 48h11v36H40Zm23 0h11v36H63Zm23 0h11v36H86Zm23 0h11v36h-11Z" fill="#a5aaf4"/>
            <circle cx="80" cy="29" r="5" fill="#ffd268"/>
            <circle cx="121" cy="73" r="20" fill="#00ad93"/>
            <path d="M111 80v-6m10 6V67m10 13V62" stroke="white" stroke-width="5"/>
            @break
        @case('inbox')
            <path d="M33 59 80 22l47 37v34H33Z" fill="#928af5"/>
            <path d="M47 64V15h65v49" fill="white"/>
            <path d="M57 28h20M57 40h44M57 51h32" stroke="#5956cf"/>
            <path d="M33 58 80 80l47-22v35H33Z" fill="#8adfe0"/>
            <path d="m35 92 32-19m58 19L93 73"/>
            <circle cx="112" cy="29" r="17" fill="#00ad93"/>
            <path d="M112 20v17m-7-6 7 7 7-7" stroke="white" stroke-width="3.5"/>
            @break
    @endswitch
    <path d="M16 58h9m-4-5v10" stroke="#7f79ee" stroke-width="3"/>
    <circle cx="143" cy="39" r="4" fill="#ffc847" stroke="none"/>
</svg>
