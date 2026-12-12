{!! $company !!} - Stores Management System

{!! $heading !!}
@if ($body !== '')

{!! $body !!}
@endif
@if ($facts)

@foreach ($facts as $name => $value)
{!! $name !!}: {!! $value !!}
@endforeach
@endif

{!! $action !!}: {!! $link !!}

This is an automated message. Please don't reply to it.
