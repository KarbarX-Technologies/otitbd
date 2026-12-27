@props(['weatherCredit' => false])
<footer class="flex justify-center border-t border-line px-5 pt-7 pb-9 md:px-10 md:pt-8 md:pb-10">
    <div class="flex w-full max-w-280 flex-col gap-3.5 md:grid md:grid-cols-[1fr_auto] md:items-center md:gap-x-10 md:gap-y-1.5">
        <div class="flex items-center gap-2.5 text-sage">
            <x-logo class="h-[29px] w-6.5" />
            <span lang="en" class="font-serif text-[19px] leading-[1.4] font-medium tracking-[0.01em]">OtitBD</span>
        </div>

        <nav aria-label="{{ __('site.footer_menu') }}" class="grid grid-cols-2 gap-x-3 md:row-span-2 md:flex md:flex-wrap md:gap-x-8">
            <button type="button" hidden data-install-option data-install class="min-h-11 text-left text-base font-medium text-sage">{{ __('site.install') }}</button>
            @foreach (['about', 'ledger', 'privacy', 'contact'] as $page)
                <a href="{{ route($page) }}" class="inline-flex min-h-11 items-center text-base text-body hover:text-sage">{{ __("site.$page") }}</a>
            @endforeach
        </nav>

        <p class="text-[15px] leading-[1.6] text-muted">{{ __('site.nonprofit') }}</p>

        {{-- The upazila borders (CC BY 3.0 IGO) ask for a credit. --}}
        <a href="https://data.humdata.org/dataset/administrative-boundaries-of-bangladesh-as-of-2015" target="_blank" rel="noopener"
            class="inline-flex min-h-11 items-center text-label leading-[1.6] text-muted underline-offset-4 hover:text-sage hover:underline md:col-span-2">{{ __('site.boundary_credit') }}</a>

        {{-- Open-Meteo (CC BY 4.0) asks for a credit where its data is shown. --}}
        @if ($weatherCredit)
            <a href="https://open-meteo.com/" target="_blank" rel="noopener" lang="en"
                class="inline-flex min-h-11 items-center text-label leading-[1.6] text-muted underline-offset-4 hover:text-sage hover:underline md:col-span-2">Weather data by Open-Meteo.com</a>
        @endif
    </div>
</footer>
