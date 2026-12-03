<x-mail::message>
# Masa Aktif {{ $previousPackage->name }} Telah Berakhir

Halo **{{ $user->name }}**, masa aktif paket **{{ $previousPackage->name }}** Anda telah berakhir, sehingga sistem secara otomatis mengembalikan akun Anda ke paket **Ruangin Gratis (Free)**.

Tenang saja — seluruh data proyek yang sudah Anda buat tetap tersimpan dengan aman. Anda dapat mengaktifkan kembali fitur Pro kapan saja dengan menghubungi Admin via WhatsApp:

<x-mail::button :url="$whatsappUrl">
Aktifkan Kembali via WhatsApp
</x-mail::button>

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
