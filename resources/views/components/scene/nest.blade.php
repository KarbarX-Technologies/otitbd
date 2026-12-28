{{-- One shared branch. The feet stay on the rim as the bird leans from its ankles. --}}
<div class="nest-branch" aria-hidden="true">
    <div class="bulbul off" data-live>
        <svg viewBox="0 0 480 390" focusable="false">
            <defs>
                <linearGradient id="bulbul-breast" x2=".3" y2="1">
                    <stop stop-color="#a59077"/><stop offset=".36" stop-color="#fff9e7"/>
                    <stop offset=".72" stop-color="#e6d4b7"/><stop offset="1" stop-color="#a48868"/>
                </linearGradient>
                <linearGradient id="bulbul-wing" x1=".8" y1="0" x2=".2" y2="1">
                    <stop stop-color="#c3a57d"/><stop offset=".6" stop-color="#78553b"/><stop offset="1" stop-color="#422e25"/>
                </linearGradient>
                <linearGradient id="bulbul-cap" x2=".5" y2="1">
                    <stop stop-color="#756d63"/><stop offset=".7" stop-color="#262423"/><stop offset="1" stop-color="#483a32"/>
                </linearGradient>
                <radialGradient id="nestling" cx=".65" cy=".6" r=".6">
                    <stop stop-color="#fff6db"/><stop offset=".5" stop-color="#c6aa86"/><stop offset="1" stop-color="#685246"/>
                </radialGradient>
                <linearGradient id="nest-bark" x1="0" y1="0" x2=".35" y2=".6">
                    <stop stop-color="#b19b72"/><stop offset=".5" stop-color="#d7bd91"/>
                    <stop offset=".8" stop-color="#92774c"/><stop offset="1" stop-color="#695138"/>
                </linearGradient>
                <clipPath id="nest-rim"><path d="M95 212V96H264V197Q200 218 95 212Z"/></clipPath>
            </defs>
            <path fill="url(#nest-bark)" d="M287 235L311 211L318 210L344 191L352 189L378 168L385 169L413 151L404 175L385 188L379 188L345 214L337 215L322 227L316 226L293 244Z"/>
            <path fill="none" stroke="#6f583e" stroke-width="3" opacity=".65" d="M308 222l16 -8m-9 10l21 -15m-3 -4l17 -12m31 -14l22 -14m-9 12l-9 5"/>
            <path fill="none" stroke="#efdbb0" stroke-width="3" d="M324 210l11 -8m5 -4l12 -7m29 -16l18 -11"/>
            <path fill="#634732" d="M100 195Q185 152 302 185Q241 229 110 211Z"/>
            <path fill="none" stroke="#9d7955" stroke-width="5" d="M100 195Q184 155 304 186M104 204Q168 165 290 189"/>
            <g clip-path="url(#nest-rim)">
                @foreach ([['138 160', '1'], ['181 174', '.84']] as [$offset, $size])
                    <g transform="translate({{ $offset }}) scale({{ $size }})">
                        <g class="nestling nestling-{{ $loop->iteration }}">
                            <path fill="url(#nestling)" d="M-32 75Q-32 49 4 27Q0 5 23 -5L39 -13L47 6Q42 21 48 34Q63 54 52 83Z"/>
                            <path fill="#6c5144" d="M6 30Q8 4 37 -6L42 3L27 17L20 35L19 26L13 34L14 26Z"/>
                            <circle cx="28" cy="8" r="5.5" stroke="#c5a783" stroke-width="2" fill="#221e1b"/>
                            <circle cx="29" cy="6" r="1.6" fill="#fff"/>
                            <path fill="#eda039" stroke="#ffdd90" stroke-width="2" d="M33 0L61 -23L43 6Z"/>
                            <path class="chick-bill" fill="#f5b64b" stroke="#ffdd90" stroke-width="2" d="M35 1L61 -19L44 10Z"/>
                            <path fill="none" stroke="#f5e9ca" stroke-width="2" d="M11 7l-1 -7m6 3l1 -9m4 6l4 -9M31 24l-5 8m12 -7l-3 10"/>
                        </g>
                    </g>
                @endforeach
            </g>
            <g fill="none" stroke-linecap="round">
                <path stroke="#85603b" stroke-width="8" d="M105 203Q153 236 301 188"/>
                <path stroke="#c49d6a" stroke-width="4" d="M101 199Q166 245 307 182M119 218Q194 189 265 212M197 218Q245 184 306 194"/>
                <path stroke="#ebd1a2" stroke-width="3" d="M98 208Q209 233 294 182M104 194Q151 222 209 207M225 213Q253 188 311 187"/>
                <path stroke="#98764c" stroke-width="3" d="M119 202L163 225M186 219L221 204M243 207L288 191M281 201L297 176"/>
            </g>
            <g fill="none" stroke="#554641" stroke-width="4" stroke-linecap="round">
                <path d="M304 155L271 182l-12 4m12 -4l-7 9M324 157L290 184l-12 5m12 -5l-7 10"/>
            </g>
            <g class="bulbul-body">
                <g class="bulbul-tail">
                    <path fill="#513c32" d="M324 155L353 164Q389 223 406 285L390 279L385 284Z"/>
                    <path fill="#906d53" d="M330 157L347 163L398 281L389 276Z"/>
                    <path fill="#efd7aa" d="M382 274L393 275L399 270L403 271L406 285L391 280L385 284Z"/>
                    <path stroke="#c19971" fill="none" stroke-width="2" d="M348 168L394 275M356 174L401 269"/>
                </g>
                <path fill="#cf4e2e" d="M300 161L331 183L333 178L345 193L341 165L329 150Z"/>
                <path fill="url(#bulbul-breast)" d="M219 82Q247 45 279 67Q319 89 346 159Q326 194 269 161Q222 139 219 82Z"/>
                <path fill="none" stroke="#b99976" stroke-width="2" opacity=".55" d="M240 114q4 12 12 14m-3 -12q3 14 11 17m2 1q7 10 16 12m-15 -5q4 6 10 8m8 -5q6 8 11 8"/>
                <g class="bulbul-wing">
                    <path fill="url(#bulbul-wing)" d="M256 68Q307 53 347 117L383 181L357 163L363 173Q303 141 281 127Q250 108 256 68Z"/>
                    <path fill="#62402d" d="M267 94Q306 97 344 124L374 171Q295 126 267 94Z"/>
                    <path fill="none" stroke="#d0ac7d" stroke-width="2.3" d="M275 101Q302 121 350 130M284 114Q329 133 367 161M287 123L354 163M331 113L377 173"/>
                    <path fill="url(#bulbul-wing)" d="M256 74Q281 58 309 82L338 112L317 106L326 117L303 110L307 118Q267 110 256 74Z"/>
                    <path fill="none" stroke="#d6b88d" stroke-width="2" d="M269 85q12 16 29 18m-13 -16q8 10 20 12m-4 -10l15 10"/>
                </g>
                <g class="bulbul-head">
                    <path fill="url(#bulbul-cap)" d="M207 85Q222 57 242 12L241 34L246 26L244 46Q273 53 278 79L269 74L277 87L266 83L278 111L263 105L263 116L250 101L221 92Z"/>
                    <path fill="#fff8e8" d="M213 89Q230 84 247 87Q258 72 265 82Q264 93 249 94L256 100L245 98L249 109L232 102L237 110Z"/>
                    <path fill="#d83e27" d="M239 78L262 69L258 77L242 84Z"/>
                    <path fill="none" stroke="#988a7a" stroke-width="1.5" d="M220 68L238 32M229 60L239 44M243 55L253 58"/>
                    <path fill="#292725" d="M215 77Q195 83 186 95L218 87Z"/>
                    <path fill="#84746a" d="M215 79L193 91L215 83Z"/>
                    <path class="bulbul-bill" fill="#4b3931" d="M190 94L218 85L221 90Z"/>
                    <g class="bulbul-eye">
                        <circle cx="233" cy="76" r="7.5" fill="#171612" stroke="#b89973" stroke-width="2"/>
                        <circle cx="231" cy="74" r="2.4" fill="white"/>
                    </g>
                </g>
            </g>
        </svg>
    </div>
</div>
