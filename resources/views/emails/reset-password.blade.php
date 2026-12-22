<x-mail::message>
# Halo, {{ $user->name }}!

Kami menerima permintaan untuk mengganti password akun **SketYuk!** dengan email {{ $user->email }}.

<x-mail::button :url="$url">
Ganti Password
</x-mail::button>

Link ini berlaku {{ $expireMinutes }} menit. Setelah password diganti, kamu akan keluar dari aplikasi di semua perangkat, lalu bisa masuk lagi dengan password baru.

Kalau kamu tidak meminta ganti password, abaikan email ini. Password kamu tidak berubah.

Kalau tombol di atas tidak bisa diklik, salin link ini ke browser:<br>
<span class="break-all">[{{ $url }}]({{ $url }})</span>

Terima kasih,<br>
**Tim SketYuk!**
</x-mail::message>
