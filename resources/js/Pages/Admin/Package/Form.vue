<template>
  <FormPage :breadcrumbs="breadcrumbs" :title="package ? 'Edit Paket' : 'Tambah Paket'" subtitle="Identitas, harga, kuota, dan fitur yang terbuka" :back-route="route('admin.packages.index')" :form="form" @submit="submit">
    <section class="space-y-4">
      <h2 class="font-nav font-semibold text-ink-strong">Identitas & Harga Paket</h2>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <Field v-model="form.name" name="name" label="Nama Paket" placeholder="Contoh: Pro Bulanan" :form="form" required />
        <Field v-model="form.code" name="code" label="Kode SKU Internal" :disabled="codeLocked" hint="Dipakai untuk sinkronisasi status paket dengan aplikasi Flutter." :form="form" required />
        <Field v-model="form.product_type" name="product_type" label="Tipe Produk / Monetisasi" type="select" :options="productTypes" :placeholder="null" :form="form" required />
        <Field v-model="form.store_product_id" name="store_product_id" label="Google Play / RevenueCat Product ID" hint="Opsional — siap untuk integrasi billing." :form="form" />
        <Field v-model="form.price_idr" name="price_idr" label="Harga (Rp)" type="number" min="0" :form="form" required />
        <Field v-model="form.price_label" name="price_label" label="Label Harga di Mobile" :form="form" />
        <Field v-model="form.duration_days" name="duration_days" label="Durasi Aktif (Hari)" type="number" min="1" hint="30 = bulanan, 365 = tahunan, kosong = selamanya." :form="form" />
        <Field v-model="form.sort_order" name="sort_order" label="Urutan Tampil" type="number" :form="form" required />
        <Field v-model="form.is_pro" name="is_pro" label="Buka Semua Fitur Pro (All-in-One Pro)" type="switch" on-label="Pro" off-label="Bukan Pro" :form="form" />
        <Field v-model="form.is_active" name="is_active" label="Tampilkan Paket" type="switch" :form="form" />
      </div>
    </section>

    <section class="space-y-4">
      <h2 class="font-nav font-semibold text-ink-strong">Batas Kuota & Benefit</h2>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <Field v-model="form.max_projects" name="max_projects" label="Maks. Proyek" type="number" min="0" :disabled="form.is_pro" :form="form" />
        <Field v-model="form.max_rooms_per_project" name="max_rooms_per_project" label="Maks. Ruangan/Proyek" type="number" min="0" :disabled="form.is_pro" :form="form" />
        <Field v-model="form.max_floors_per_project" name="max_floors_per_project" label="Maks. Lantai/Proyek" type="number" min="0" :disabled="form.is_pro" :form="form" />
        <Field v-model="form.max_wa_shares_per_day" name="max_wa_shares_per_day" label="Share WA / Hari" type="number" min="0" :disabled="form.is_pro" :form="form" />
      </div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <Field v-model="form.description" name="description" label="Deskripsi Singkat" type="textarea" :rows="3" :form="form" />
        <FormField name="features" label="Highlight Poin Marketing (Paywall)" :error="form.errors.features" hint="Tekan Enter untuk menambah poin.">
          <TagInput v-model="form.features" placeholder="Tambah poin…" />
        </FormField>
      </div>
    </section>

    <section class="space-y-4">
      <h2 class="font-nav font-semibold text-ink-strong">Fitur yang Terbuka pada Paket Ini</h2>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2">
        <label v-for="f in features" :key="f.id" class="inline-flex items-start gap-2 text-sm text-ink">
          <input v-model="form.entitled_features" type="checkbox" :value="f.id" class="mt-0.5 rounded border-hairline text-primary focus:ring-primary/20" :disabled="form.processing" />
          <span>{{ f.name }} <span class="text-xs text-ink-faint">· {{ f.category }}</span></span>
        </label>
      </div>
    </section>
  </FormPage>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import FormPage from "@/Components/Admin/FormPage.vue";
import Field from "@/Components/Admin/Field.vue";
import FormField from "@/Components/Input/FormField.vue";
import TagInput from "@/Components/Input/TagInput.vue";

const props = defineProps({
  breadcrumbs: Array,
  package: Object,
  codeLocked: Boolean,
  productTypes: Array,
  features: Array,
});

const p = props.package ?? {};
const form = useForm({
  name: p.name ?? "",
  code: p.code ?? "",
  product_type: p.product_type ?? "subscription",
  store_product_id: p.store_product_id ?? "",
  price_idr: p.price_idr ?? 0,
  price_label: p.price_label ?? "",
  duration_days: p.duration_days ?? null,
  sort_order: p.sort_order ?? 0,
  is_pro: p.is_pro ?? true,
  is_active: p.is_active ?? true,
  max_projects: p.max_projects ?? null,
  max_rooms_per_project: p.max_rooms_per_project ?? null,
  max_floors_per_project: p.max_floors_per_project ?? null,
  max_wa_shares_per_day: p.max_wa_shares_per_day ?? null,
  description: p.description ?? "",
  features: p.features ?? [],
  entitled_features: (p.entitled_features ?? []).map((f) => f.id),
});

function submit() {
  props.package ? form.put(route("admin.packages.update", { package: props.package.id })) : form.post(route("admin.packages.store"));
}
</script>
