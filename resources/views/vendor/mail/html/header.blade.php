@props(['url'])
{{-- The e-mail header (password resets and every other Laravel mail; overrides illuminate/mail's header): the one-line
     logo (web v2, client 2026-12-03), a 2x PNG on the black of the site's header, 367 × 40 on screen. An absolute https
     URL on the production host, so mail clients can load it; alt text for clients that block images. --}}
<tr>
<td class="header" style="padding: 0;">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#0B0B0C" style="background-color: #0B0B0C;">
<tr>
<td align="center" style="padding: 28px 16px;">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ \App\Support\SiteUrl::canonical('images/brand/v2/logo-a-40@2x.v2.png') }}" width="{{ \App\Design\D2\Logo::size('a', 40)[0] }}" height="40" alt="Summit Legal Consultancy" style="display: block; border: 0; width: {{ \App\Design\D2\Logo::size('a', 40)[0] }}px; height: 40px; max-width: 100%;">
</a>
</td>
</tr>
</table>
</td>
</tr>
