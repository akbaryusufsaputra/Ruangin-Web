<x-mail::message>
# Masa Aktif {{ $package->name }} Akan Segera Berakhir

Halo **{{ $user->name }}**, paket **{{ $package->name }}** Anda akan berakhir dalam **{{ $daysRemaining }} hari lagi** ({{ $expiresAt?->format('d M Y H:i') }}).

Setelah masa aktif berakhir, akun Anda akan otomatis kembali ke paket **Gratis (Free)**. Semua data proyek lama Anda tetap aman, namun fitur Pro akan terkunci sementara hingga diperpanjang.

Klik tombol di bawah untuk memperpanjang paket melalui WhatsApp Admin:

<x-mail::button :url="$whatsappUrl">
Perpanjang Paket via WhatsApp
</x-mail::button>

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
