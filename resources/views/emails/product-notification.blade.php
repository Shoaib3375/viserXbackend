<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Product {{ $operation->value }}</title>
</head>
<body style="margin: 0; padding: 24px; background-color: #f1f5f9; font-family: Arial, Helvetica, sans-serif; color: #0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
           style="max-width: 560px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px;">
        <tr>
            <td style="padding: 24px;">
                <h1 style="margin: 0 0 8px; font-size: 20px;">Product {{ $operation->value }}</h1>
                <p style="margin: 0 0 20px; font-size: 14px; color: #475569;">
                    A product was {{ $operation->value }} in {{ config('app.name') }}.
                </p>

                <table role="presentation" width="100%" cellpadding="8" cellspacing="0"
                       style="border-collapse: collapse; font-size: 14px;">
                    <tr>
                        <th align="left" style="width: 30%; border-bottom: 1px solid #e2e8f0; color: #475569;">Name</th>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ $product->name }}</td>
                    </tr>
                    @if (filled($product->description))
                        <tr>
                            <th align="left" style="border-bottom: 1px solid #e2e8f0; color: #475569;">Description</th>
                            <td style="border-bottom: 1px solid #e2e8f0;">{!! nl2br(e($product->description)) !!}</td>
                        </tr>
                    @endif
                    <tr>
                        <th align="left" style="border-bottom: 1px solid #e2e8f0; color: #475569;">Price</th>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ number_format((float) $product->price, 2) }}</td>
                    </tr>
                    <tr>
                        <th align="left" style="border-bottom: 1px solid #e2e8f0; color: #475569;">Category</th>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ $product->categoryName ?? 'Unknown' }}</td>
                    </tr>
                    <tr>
                        <th align="left" style="border-bottom: 1px solid #e2e8f0; color: #475569;">Operation</th>
                        <td style="border-bottom: 1px solid #e2e8f0;">{{ $operation->label() }}</td>
                    </tr>
                    <tr>
                        <th align="left" style="color: #475569;">Timestamp</th>
                        <td>{{ $occurredAt->format('Y-m-d H:i:s T') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
