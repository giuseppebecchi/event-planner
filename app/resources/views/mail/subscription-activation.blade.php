<x-mail::message>
{{ $intro }}

<x-mail::button :url="$actionUrl">
{{ $actionLabel }}
</x-mail::button>

@if (isset($passwordHelp))
{{ $passwordHelp }}

@endif
{{ __('Subscription documents (PDF)') }}

@foreach ($documents as $document)
- [{{ $document['title'] }}]({{ $document['url'] }})
@endforeach
</x-mail::message>
