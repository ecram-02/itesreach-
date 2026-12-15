@props([
    'url',
    'label' => 'Continue',
    'color' => '#2563eb',
    'textColor' => '#ffffff',
])
<table role="presentation" class="email-button" border="0" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border-collapse:separate;border-spacing:0;">
    <tr>
        <td align="center" bgcolor="{{ $color }}" style="border-radius:9px;background:{{ $color }};">
            <a href="{{ $url }}" target="_blank" rel="noopener" class="email-button-link" style="display:inline-block;padding:14px 28px;font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;line-height:1.2;color:{{ $textColor }};text-decoration:none;border-radius:9px;">
                {{ $label }}
            </a>
        </td>
    </tr>
</table>
