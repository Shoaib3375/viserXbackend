{{-- Plain-text part (text/plain): values are printed unescaped on purpose, because HTML entities such as &amp; would show up literally. --}}
Product {{ $operation->value }}

A product was {{ $operation->value }} in {!! config('app.name') !!}.

Name: {!! $product->name !!}
@if (filled($product->description))
Description: {!! $product->description !!}
@endif
Price: {{ number_format((float) $product->price, 2) }}
Category: {!! $product->categoryName ?? 'Unknown' !!}
Operation: {{ $operation->label() }}
Timestamp: {{ $occurredAt->format('Y-m-d H:i:s T') }}
