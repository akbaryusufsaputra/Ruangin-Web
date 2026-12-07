<x-mail::message>
# Laporan bug baru

**{{ $feedback->title }}**

{{ $feedback->description }}

<x-mail::table>
| | |
|:--|:--|
| Pelapor | {{ $reporter?->name ?? '-' }} ({{ $reporter?->email ?? '-' }}) |
| Versi app | {{ $feedback->app_version ?? '-' }} |
| Perangkat | {{ $feedback->device_model ?? '-' }} ({{ $feedback->platform ?? '-' }}) |
| Lampiran | {{ count($feedback->attachments ?? []) }} screenshot |
</x-mail::table>

<x-mail::button :url="$adminUrl">
Buka di panel admin
</x-mail::button>

**Tim {{ config('app.name') }}**
</x-mail::message>
