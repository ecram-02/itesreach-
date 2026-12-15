@props([
    'url',
    'label' => 'Continue',
    'color' => '#2563eb',
    'textColor' => '#ffffff',
])
<table role="presentation" class="email-button" border="0" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:separate;border-spacing:0;">
    <tr>
        <td align="center" bgcolor="{{ $color }}" style="border-radius:7px;background:{{ $color }};">
            <a href="{{ $url }}" target="_blank" rel="noopener" class="email-button-link" style="display:inline-block;padding:11px 20px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,Helvetica,sans-serif;font-size:13px;font-weight:700;line-height:1.2;color:{{ $textColor }};text-decoration:none;border-radius:7px;">
                {{ $label }}
            </a>
        </td>
    </tr>
</table>
