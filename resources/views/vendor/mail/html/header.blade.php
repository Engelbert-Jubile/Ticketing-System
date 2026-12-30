@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; color: #123b7a; text-decoration: none;">
<img src="{{ asset(\App\Support\Branding::LOGO) }}" alt="{{ config('app.name') }}" class="logo" width="240" height="120" style="display: block; margin: 0 auto; width: 240px; height: 120px; max-height: none;" />
<span style="display: block; font-size: 18px; font-weight: bold;">{{ config('app.name') }}</span>
<span style="display: block; max-width: 480px; margin: 8px auto 0; padding: 0 16px; font-size: 12px; font-weight: normal; line-height: 1.6;">{{ __(config('app.tagline')) }}</span>
</a>
</td>
</tr>
