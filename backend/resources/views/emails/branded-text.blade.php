{!! $greeting !!}

{!! $title !!}

{!! $intro !!}

@if ($button)
{!! $button['label'] !!}: {!! $button['url'] !!}

@endif
@foreach ($features as $i => $feature)
{!! $i + 1 !!}. {!! $feature !!}
@endforeach
@if (! empty($features))

@endif
@if ($notice)
{!! $notice !!}

@endif
{!! $footnote !!}

--
{!! $appName !!} · Cleaner environment, brighter future.
