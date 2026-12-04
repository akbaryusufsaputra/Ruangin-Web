<x-mail::message>
# Halo, {{ $user->name }}!

Selamat datang di **Sketyuk**. Akun Anda telah berhasil dibuat dan siap digunakan di aplikasi Mobile Sketyuk.

<x-mail::panel>
**Detail Akun Anda:**
- **Email:** {{ $user->email }}
- **Paket Aktif:** {{ $packageName }}
@if ($temporaryPassword)
- **Password Awal:** `{{ $temporaryPassword }}` *(segera ganti setelah login)*
@endif
</x-mail::panel>

Anda sudah bisa langsung login di aplikasi Sketyuk untuk mulai mengukur ruangan, membuat sketsa 2D/3D, dan menghitung estimasi material secara offline maupun online.

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
