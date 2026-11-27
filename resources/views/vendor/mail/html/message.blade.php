<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')" />
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
<span class="tagline">Zachráň jedlo. Ušetri peniaze.</span>

Nepredané jedlo z bistier, pekární a kaviarní pri škole za zlomok ceny.<br>
[campusbox.sk]({{ config('app.url') }}) · [Obchodné podmienky]({{ route('legal.terms') }}) · [Ochrana osobných údajov]({{ route('legal.privacy') }})

© {{ date('Y') }} CampusBox · [ahoj@campusbox.sk](mailto:ahoj@campusbox.sk)
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
