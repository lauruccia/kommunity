@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
{{-- Kommunity: colori inline + bgcolor sulla cella, perché Outlook ignora i colori dei link nel CSS --}}
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td bgcolor="#8bc53f" style="background-color: #8bc53f; border-radius: 10px; mso-padding-alt: 12px 26px;">
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" style="display: inline-block; background-color: #8bc53f; color: #020b12; font-weight: 700; font-size: 16px; text-decoration: none; padding: 12px 26px; border-radius: 10px; border: 0;"><span style="color: #020b12;">{!! $slot !!}</span></a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
