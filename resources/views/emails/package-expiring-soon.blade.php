<x-mail::message>
# Masa Aktif {{ $package->name }} Akan Segera Berakhir

Halo **{{ $user->name }}**, paket **{{ $package->name }}** Anda akan berakhir dalam **{{ $daysRemaining }} hari lagi** ({{ $expiresAt?->format('d M Y H:i') }}).

Setelah masa aktif berakhir, akun Anda akan otomatis kembali ke paket **Gratis (Free)**. Semua data proyek lama Anda tetap aman, namun fitur Pro akan terkunci sementara hingga diperpanjang.

Perpanjang paket langsung dari aplikasi SketYuk! (pembayaran lewat Google Play). Kalau Anda berlangganan, perpanjangan berjalan otomatis.

<x-mail::button :url="$renewUrl">
Buka SketYuk! di Google Play
</x-mail::button>

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
