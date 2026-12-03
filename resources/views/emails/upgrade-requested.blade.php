<x-mail::message>
@if ($forAdmin)
# Request Upgrade Paket Baru

Ada permintaan upgrade paket baru dari pengguna Ruangin yang menunggu konfirmasi manual Anda:

<x-mail::panel>
- **Pengguna:** {{ $user?->name }} ({{ $user?->email }})
- **No. WhatsApp:** {{ $user?->phone ?: '-' }}
- **Paket Diminta:** {{ $package?->name }} ({{ $package?->formattedPrice() }})
- **Catatan User:** {{ $upgradeRequest->user_note ?: '-' }}
</x-mail::panel>

Setelah konfirmasi pembayaran diterima via WhatsApp, klik tombol di bawah untuk menyetujui dan mengaktifkan paket:

<x-mail::button :url="$adminUrl">
Buka Antrean Request Upgrade
</x-mail::button>
@else
# Permintaan Upgrade Diterima

Halo **{{ $user?->name }}**, permintaan upgrade Anda ke paket **{{ $package?->name }} ({{ $package?->formattedPrice() }})** sudah kami catat.

@if ($paymentInfo)
<x-mail::panel>
**Instruksi Pembayaran Manual:**

{{ $paymentInfo }}
</x-mail::panel>
@endif

Silakan kirim konfirmasi pembayaran ke WhatsApp Admin agar paket Pro Anda langsung diaktifkan:

@if ($whatsappUrl)
<x-mail::button :url="$whatsappUrl">
Konfirmasi via WhatsApp Admin
</x-mail::button>
@endif
@endif

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
