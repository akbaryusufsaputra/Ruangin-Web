/* wa.me link with a leading 0 turned into 62, as the Filament "WA" action did. */
export function waLink(user) {
  let digits = String(user.phone ?? "").replace(/\D+/g, "");
  if (digits.startsWith("0")) digits = "62" + digits.slice(1);
  const pkg = user.package?.name ?? "Free";
  const msg = `Halo ${user.name}, paket SketYuk! Anda (*${pkg}*) sudah aktif. Silakan buka aplikasi SketYuk! untuk sinkronisasi.`;
  return `https://wa.me/${digits}?text=${encodeURIComponent(msg)}`;
}

/* Lifetime Founder owner (gets Bantuan Prioritas). */
export function isFounder(user) {
  return user?.package?.code === "ruangin_pro_lifetime";
}

export function packageBadge(user) {
  const expired = user.package_expires_at && new Date(user.package_expires_at) < new Date();
  if (expired && user.package) return { text: `${user.package.name} (Expired)`, cls: "badge-danger" };
  if (!user.package) return { text: "Gratis (Free)", cls: "badge-neutral" };
  return { text: user.package.name, cls: user.package.is_pro ? "badge-success" : "badge-neutral" };
}
