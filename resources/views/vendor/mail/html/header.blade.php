@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; color: #123b7a; text-decoration: none;">
@if (is_readable(public_path(\App\Support\Branding::LOGO_JPEG)))
<img src="cid:{{ \App\Support\Branding::EMAIL_LOGO_CID }}" alt="{{ config('app.name') }}" width="240" height="63" style="display: block; margin: 0 auto; width: 240px; max-width: 100%; height: auto; border: 0;" />
@else
<span style="display: block; font-size: 18px; font-weight: bold;">{{ config('app.name') }}</span>
@endif
<span style="display: block; max-width: 480px; margin: 8px auto 0; padding: 0 16px; font-size: 12px; font-weight: normal; line-height: 1.6;">{{ __(config('app.tagline')) }}</span>
</a>
</td>
</tr>
