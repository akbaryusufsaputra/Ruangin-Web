<x-mail::message>
# {{ $comment ? 'Balasan baru dari pengirim' : 'Masukan baru' }}: {{ $category }}

**{{ $feedback->title }}**

@if ($comment)
<x-mail::panel>
{{ $comment->body }}
</x-mail::panel>
@else
{{ $feedback->description }}
@endif

<x-mail::table>
| | |
|:--|:--|
| Pengirim | {{ $reporter?->name ?? '-' }} ({{ $reporter?->email ?? '-' }}) |
| Prioritas | {{ \App\Models\Feedback::PRIORITIES[$feedback->priority] ?? '-' }} |
| Versi app | {{ $feedback->app_version ?? '-' }} |
| Perangkat | {{ $feedback->device_model ?? '-' }} ({{ $feedback->platform ?? '-' }}) |
| Lampiran | {{ count($feedback->attachments ?? []) }} screenshot |
</x-mail::table>

<x-mail::button :url="$adminUrl">
Buka di panel admin
</x-mail::button>

**Tim {{ config('app.name') }}**
</x-mail::message>
