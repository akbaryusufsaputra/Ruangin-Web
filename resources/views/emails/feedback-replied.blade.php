<x-mail::message>
# {{ $reply === null ? 'Masukan kamu sudah selesai' : 'Ada balasan untuk masukan kamu' }}

Halo **{{ $user?->name }}**,

@if ($reply === null)
Masukan kamu **{{ $feedback->title }}** sudah ditandai **Selesai** oleh Tim SketYuk!. Terima kasih sudah membantu kami memperbaiki aplikasi.
@else
Tim SketYuk! membalas masukan kamu **{{ $feedback->title }}**:

<x-mail::panel>
{{ $reply }}
</x-mail::panel>
@endif

Buka aplikasi **SketYuk!**, lalu masuk ke menu **Saran & Masukan** untuk melihat detailnya atau membalas.

Terima kasih,<br>
**Tim SketYuk!**
</x-mail::message>
