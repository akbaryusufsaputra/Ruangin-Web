<x-mail::message>
# Masa Aktif {{ $previousPackage->name }} Telah Berakhir

Halo **{{ $user->name }}**, masa aktif paket **{{ $previousPackage->name }}** Anda telah berakhir, sehingga sistem secara otomatis mengembalikan akun Anda ke paket **{{ $currentPackageName }}**.

Tenang saja — seluruh data proyek yang sudah Anda buat tetap tersimpan dengan aman. Anda dapat mengaktifkan kembali fitur Pro kapan saja langsung dari aplikasi SketYuk! (pembayaran lewat Google Play):

<x-mail::button :url="$renewUrl">
Buka SketYuk! di Google Play
</x-mail::button>

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
