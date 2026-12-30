<!doctype html>
<html lang="it">
<body style="font: 16px/1.6 Arial, sans-serif; color: #2e2a24;">
    <h1 style="font-size: 24px;">{{ $purpose }}</h1>
    <dl>
        <dt><strong>Nominativo</strong></dt><dd>{{ $inquiry->contact_name }}</dd>
        <dt><strong>Email</strong></dt><dd>{{ $inquiry->email }}</dd>
        @if ($inquiry->company_name)<dt><strong>Ragione sociale</strong></dt><dd>{{ $inquiry->company_name }}</dd>@endif
        @if ($inquiry->vat_number)<dt><strong>Partita IVA</strong></dt><dd>{{ $inquiry->vat_number }}</dd>@endif
        @if ($inquiry->phone)<dt><strong>Cellulare</strong></dt><dd>{{ $inquiry->phone }}</dd>@endif
    </dl>
    @if ($inquiry->message)
        <p><strong>Messaggio</strong></p>
        <p>{!! nl2br(e($inquiry->message)) !!}</p>
    @endif
    <p><a href="{{ $reviewUrl }}">{{ $inquiry->isTrial() ? 'Esamina e attiva il trial dal pannello' : 'Apri la richiesta nel pannello' }}</a></p>
</body>
</html>
