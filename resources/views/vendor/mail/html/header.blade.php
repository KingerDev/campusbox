@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/images/email-logo.png" class="logo" width="220" height="41" alt="CampusBox">
</a>
</td>
</tr>
