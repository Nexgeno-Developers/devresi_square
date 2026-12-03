{{-- Company details block used in the legal pages. $withNumber adds the company number line. --}}
<p>
    {{ config('legal.company_name') }}<br>
    @if($withNumber ?? true)Company number: {{ config('legal.company_number') }}<br>@endif
    Registered office: {{ config('legal.registered_office') }}<br>
    Email: <a href="mailto:{{ config('legal.email') }}">{{ config('legal.email') }}</a>
</p>
