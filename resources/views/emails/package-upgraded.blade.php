<x-mail::message>
# Paket {{ $package->name }} Anda Sudah Aktif!

Halo **{{ $user->name }}**, terima kasih atas konfirmasi Anda. Admin telah mengaktifkan paket **{{ $package->name }}** untuk akun Anda.

<x-mail::panel>
**Detail Aktivasi Paket:**
- **Paket:** {{ $package->name }}
- **Nominal Tercatat:** Rp{{ number_format($history->amount_paid_idr, 0, ',', '.') }}
- **Mulai Aktif:** {{ $history->started_at?->format('d M Y H:i') }}
- **Berlaku Sampai:** {{ $history->expires_at ? $history->expires_at->format('d M Y H:i') : 'Selamanya (Lifetime)' }}
@if ($history->notes)
- **Catatan Admin:** {{ $history->notes }}
@endif
</x-mail::panel>

Silakan buka aplikasi **SketYuk!** di smartphone Anda (pastikan terhubung internet sebentar untuk sinkronisasi) agar seluruh fitur Pro langsung terbuka.

Terima kasih,<br>
**Tim {{ config('app.name') }}**
</x-mail::message>
