{{-- Remnant labels, 100 × 50 mm, one per page (RemnantController::labels). --}}
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ __('Remnant labels') }}</title>
    <style>
        @page { size: 100mm 50mm; margin: 0; }
        html, body { margin: 0; padding: 0; font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #000; }
        /* DomPDF treats width/height as content-box: page size minus the 3 mm padding on each side. */
        .label { width: 94mm; height: 43.5mm; padding: 3mm; overflow: hidden; }
        table { border-collapse: collapse; width: 100%; }
        td { vertical-align: top; padding: 0; }
        .no { font-size: 13pt; font-weight: bold; }
        .grade { font-size: 11pt; font-weight: bold; margin-top: 1mm; }
        .muted { color: #333; }
        .qr { width: 21mm; height: 21mm; }
        .barcode { height: 9mm; width: 70mm; margin-top: 1.5mm; }
        .page-break { page-break-after: always; }
    </style>
</head>
<body>
@foreach($labels as $label)
    <div class="label">
        <table>
            <tr>
                <td>
                    <div class="no">{{ $label['remnant_no'] }}</div>
                    <div class="grade">{{ $label['grade'] }}</div>
                    <div>{{ $label['size'] }}</div>
                    @if($label['heat'])<div>{{ __('Heat') }}: <strong>{{ $label['heat'] }}</strong></div>@endif
                    <div class="muted">{{ __('Lot') }}: {{ $label['lot'] }}@if($label['nest']) · {{ __('Nest') }}: {{ $label['nest'] }}@endif</div>
                </td>
                <td style="width: 22mm; text-align: right;"><img src="{{ $label['qr'] }}" class="qr" /></td>
            </tr>
        </table>
        @if($label['barcode'])<img src="{{ $label['barcode'] }}" class="barcode" />@endif
    </div>
    @if(!$loop->last)<div class="page-break"></div>@endif
@endforeach
</body>
</html>
