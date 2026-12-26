<template>
  <Head title="Hitung biaya renovasi rumah dari HP" />

  <div id="top" class="landing min-h-screen bg-white text-slate-900 text-[15px] leading-relaxed">
    <!-- ================= Navigation ================= -->
    <header class="fixed inset-x-0 top-0 z-50 border-b border-slate-200 bg-white px-5">
      <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4">
        <a href="#top" class="flex items-center gap-2.5">
          <img src="../../../images/sketyuk-logo.png" alt="" width="36" height="36" class="h-9 w-9" />
          <span class="text-lg font-bold tracking-tight text-navy">SketYuk!</span>
        </a>

        <nav aria-label="Utama" class="hidden items-center gap-1 lg:flex">
          <a
            v-for="item in nav"
            :key="item.href"
            :href="item.href"
            class="rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-100 hover:text-navy"
          >{{ item.label }}</a>
        </nav>

        <div class="flex items-center gap-2">
          <a
            :href="webAppUrl"
            class="hidden items-center gap-2 whitespace-nowrap rounded-lg border border-slate-300 px-3.5 py-2 text-sm font-semibold text-navy transition hover:border-navy sm:inline-flex"
          >
            <svg v-bind="svg" class="h-4 w-4"><path :d="icon.pencil" /></svg>
            Gambar di web
          </a>
          <a
            :href="playStoreUrl"
            target="_blank"
            rel="noopener"
            class="hidden whitespace-nowrap rounded-lg bg-orange-700 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-orange-800 sm:inline-flex"
          >Unduh aplikasi</a>
          <button
            type="button"
            class="-mr-2 grid h-11 w-11 place-items-center rounded-lg text-navy hover:bg-slate-100 lg:hidden"
            :aria-expanded="menuOpen"
            :aria-label="menuOpen ? 'Tutup menu' : 'Buka menu'"
            @click="menuOpen = !menuOpen"
          >
            <svg v-bind="svg" class="h-5 w-5"><path :d="menuOpen ? icon.x : icon.menu" /></svg>
          </button>
        </div>
      </div>

      <div v-if="menuOpen" class="-mx-5 max-h-[calc(100dvh-4rem)] overflow-y-auto border-t border-slate-200 bg-white px-5 pb-5 pt-2 lg:hidden">
        <a
          v-for="item in nav"
          :key="item.href"
          :href="item.href"
          class="block rounded-lg px-1 py-3 text-slate-700 hover:text-navy"
          @click="menuOpen = false"
        >{{ item.label }}</a>
        <div class="mt-3 grid gap-2 sm:hidden">
          <a :href="webAppUrl" class="flex items-center justify-center gap-2 rounded-xl border border-slate-300 px-4 py-3 font-semibold text-navy">
            <svg v-bind="svg" class="h-4 w-4"><path :d="icon.pencil" /></svg>
            Gambar di web
          </a>
          <a :href="playStoreUrl" target="_blank" rel="noopener" class="rounded-xl bg-orange-700 px-4 py-3 text-center font-semibold text-white">Unduh aplikasi</a>
        </div>
      </div>
    </header>

    <main>
      <!-- ================= Hero ================= -->
      <section class="relative overflow-hidden bg-[#EEF1F6] px-5 pb-16 pt-28 sm:pb-24 sm:pt-32">
        <div class="mx-auto grid max-w-6xl items-center gap-12 lg:grid-cols-[1fr_1.02fr] lg:gap-14">
          <div>
            <h1 class="text-4xl font-bold leading-[1.12] tracking-tight text-navy text-balance sm:text-5xl xl:text-[3.5rem]">
              Mau renovasi rumah? Hitung dulu biayanya dari HP.
            </h1>
            <p class="mt-5 max-w-xl text-base text-slate-600 sm:text-lg">
              Ukur ruangan, langsung ketahuan butuh berapa keramik, cat, dan semen, plus kira-kira habis berapa.
              Gampang dipakai, dan tetap jalan walau nggak ada sinyal.
            </p>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
              <a
                :href="playStoreUrl"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center justify-center gap-2 rounded-xl bg-orange-700 px-5 py-3.5 font-semibold text-white transition hover:bg-orange-800"
              >Unduh gratis di Google Play</a>
              <a
                :href="webAppUrl"
                class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-5 py-3.5 font-semibold text-navy transition hover:border-navy"
              >
                <svg v-bind="svg" class="h-4 w-4"><path :d="icon.pencil" /></svg>
                Gambar di web
              </a>
            </div>
            <p class="mt-4 text-sm text-slate-600">Sudah punya akun? Lanjutkan denahmu di browser komputer.</p>
          </div>

          <!-- Sample plan, drawn in the style of the logo -->
          <figure class="relative overflow-hidden rounded-3xl bg-navy p-5 text-white sm:p-7">
            <svg viewBox="0 0 200 200" class="pointer-events-none absolute -right-px -top-px w-24 text-coral sm:w-32" aria-hidden="true">
              <path fill="currentColor" d="M200 0v112c-34 4-52-14-60-40-8-28-34-26-58-34C60 30 50 16 52 0Z" />
            </svg>
            <svg viewBox="0 0 520 372" class="relative w-full" role="img" aria-label="Contoh denah rumah 9 x 6 meter dengan empat ruangan">
              <defs>
                <pattern id="hero-tile" width="14" height="14" patternUnits="userSpaceOnUse">
                  <path d="M14 0H0V14" fill="none" stroke="#E4D3BF" stroke-width="1" />
                </pattern>
                <pattern id="hero-hatch" width="9" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                  <path d="M0 0V9" stroke="#E3BF9C" stroke-width="1.6" />
                </pattern>
              </defs>
              <!-- floors: 48 units = 1 m -->
              <rect x="62" y="56" width="432" height="288" fill="#FBF3EA" />
              <rect x="62" y="56" width="240" height="168" fill="#F8E3CF" />
              <rect x="62" y="56" width="240" height="168" fill="url(#hero-hatch)" />
              <rect x="302" y="248" width="192" height="96" fill="url(#hero-tile)" />
              <rect x="62" y="224" width="240" height="120" fill="url(#hero-tile)" />
              <!-- walls -->
              <g fill="none" stroke="#fff" stroke-width="10" stroke-linejoin="round">
                <rect x="62" y="56" width="432" height="288" />
                <path d="M302 56v52M302 156v68M302 224v36M302 306v38M62 224h70M182 224h120M302 248h84M432 248h62" />
              </g>
              <!-- windows -->
              <g stroke="#4DB5FF" stroke-width="6">
                <path d="M130 56h96M366 56h72M62 262v44M494 120v70" />
              </g>
              <!-- doors -->
              <g fill="none" stroke="#F4623A" stroke-width="3" stroke-linecap="round">
                <path d="M302 108h-48a48 48 0 0 0 48 48" />
                <path d="M132 224v50a50 50 0 0 0 50-50" />
                <path d="M386 248v-46a46 46 0 0 1 46 46" />
                <path d="M302 260h-46a46 46 0 0 0 46 46" />
              </g>
              <g font-family="Poppins, sans-serif" text-anchor="middle" fill="#0B1F47">
                <text x="172" y="136" font-size="15" font-weight="600">Ruang tamu</text>
                <text x="172" y="156" font-size="13">17,5 m²</text>
                <text x="400" y="136" font-size="15" font-weight="600">Kamar tidur</text>
                <text x="400" y="156" font-size="13">16,0 m²</text>
                <text x="156" y="300" font-size="15" font-weight="600">Dapur</text>
                <text x="156" y="320" font-size="13">12,5 m²</text>
                <text x="406" y="294" font-size="15" font-weight="600">KM &amp; cuci</text>
                <text x="406" y="314" font-size="13">8,0 m²</text>
              </g>
              <!-- dimensions -->
              <g class="dims" fill="none" stroke="#FFC21A" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path pathLength="1" d="M66 26H490" /><path d="m74 19-8 7 8 7M482 19l8 7-8 7" />
                <path pathLength="1" d="M28 60V340" /><path d="m21 68 7-8 7 8M21 332l7 8 7-8" />
              </g>
              <g font-family="Poppins, sans-serif" font-size="14" font-weight="600" fill="#FFC21A" text-anchor="middle">
                <rect x="244" y="14" width="68" height="24" fill="#0B1F47" /><text x="278" y="31">9,00 m</text>
                <g transform="rotate(-90 28 200)"><rect x="-6" y="188" width="68" height="24" fill="#0B1F47" /><text x="28" y="205">6,00 m</text></g>
              </g>
            </svg>
            <dl class="relative mt-5 grid grid-cols-3 gap-4 border-t border-white/15 pt-4">
              <div v-for="r in heroResult" :key="r.k">
                <dt class="text-xs text-slate-300 sm:text-sm">{{ r.k }}</dt>
                <dd class="mt-0.5 font-semibold tabular-nums sm:text-lg">{{ r.v }}</dd>
              </div>
            </dl>
          </figure>
        </div>

        <dl class="mx-auto mt-14 grid max-w-6xl gap-x-10 gap-y-5 border-t border-slate-300 pt-7 sm:grid-cols-3">
          <div v-for="h in highlights" :key="h.title">
            <dt class="font-semibold text-navy">{{ h.title }}</dt>
            <dd class="text-slate-600">{{ h.text }}</dd>
          </div>
        </dl>
      </section>

      <!-- ================= Cara kerja (dark) ================= -->
      <section id="cara-kerja" class="scroll-mt-24 relative overflow-hidden bg-navy px-5 text-white">
        <div class="relative mx-auto max-w-6xl py-24 sm:py-28">
          <div class="max-w-2xl">
            <h2 class="text-3xl font-semibold leading-tight tracking-tight sm:text-4xl">
              Cukup ukur,<br class="hidden sm:block" /> sisanya biar SketYuk! yang hitung.
            </h2>
            <p class="mt-4 text-slate-400">
              Empat langkah dari ukur ruangan sampai daftar belanja. Nggak perlu rumus, dan semuanya jalan tanpa
              internet.
            </p>
          </div>

          <div class="mt-14 grid items-start gap-12 lg:grid-cols-[1.15fr_1fr]">
            <!-- Steps -->
            <ol class="space-y-3">
              <li v-for="(s, i) in steps" :key="s.title">
                <button
                  type="button"
                  class="group flex w-full gap-4 rounded-2xl border p-5 text-left transition"
                  :class="active === i
                    ? 'border-amber-400/60 bg-white/[0.06]'
                    : 'border-white/5 hover:border-white/15 hover:bg-white/[0.03]'"
                  :aria-expanded="active === i"
                  @click="active = i"
                >
                  <span
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-full text-sm font-semibold transition"
                    :class="active === i ? 'bg-amber-400 text-navy' : 'bg-white/10 text-slate-300'"
                  >{{ i + 1 }}</span>
                  <span class="min-w-0">
                    <span class="block font-semibold">{{ s.title }}</span>
                    <span class="mt-1 block text-sm text-slate-400">{{ s.text }}</span>
                    <span v-if="active === i" class="mt-4 block space-y-2 border-t border-white/10 pt-4">
                      <span v-for="pt in s.points" :key="pt.t" class="flex items-start gap-2.5 text-sm text-slate-300">
                        <svg v-bind="svg" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300"><path :d="icon.check" /></svg>
                        <span>
                          {{ pt.t }}
                          <span v-if="pt.pro" class="ml-1 rounded bg-amber-400 px-1.5 py-0.5 align-middle text-[10px] font-semibold text-navy">Pro</span>
                        </span>
                      </span>
                    </span>
                  </span>
                </button>
              </li>
            </ol>

            <!-- Phone mockup -->
            <div class="relative mx-auto w-full max-w-md lg:sticky lg:top-24">
              <div class="relative mx-auto w-[290px] rounded-[2.6rem] border border-white/15 bg-slate-900 p-2.5 shadow-2xl shadow-black/50">
                <div class="overflow-hidden rounded-[2.1rem] bg-white text-slate-900">
                  <!-- status bar -->
                  <div class="flex items-center justify-between px-6 pb-1 pt-3 text-[10px] font-semibold text-slate-500">
                    <span>09.41</span>
                    <span class="h-4 w-16 rounded-full bg-slate-900"></span>
                    <span>Offline</span>
                  </div>
                  <!-- app bar -->
                  <div class="flex items-center justify-between border-b border-slate-100 px-4 pb-3 pt-2">
                    <div>
                      <div class="text-[10px] text-slate-400">Proyek</div>
                      <div class="text-sm font-semibold">Renovasi Rumah Bu Sari</div>
                    </div>
                    <span class="rounded-md bg-orange-50 px-2 py-0.5 text-[10px] font-semibold text-orange-700">Lt. 1</span>
                  </div>

                  <div class="h-[360px] px-4 py-3">
                    <!-- 1. Buat sket -->
                    <div v-if="active === 0" class="screen">
                      <div class="text-sm font-semibold">Sket Baru</div>
                      <div class="mt-2 rounded-xl bg-slate-50 p-3">
                        <div class="text-xs font-semibold">Mau dipandu?</div>
                        <div class="mt-2 grid grid-cols-2 gap-2 text-center text-[11px] font-semibold">
                          <span class="rounded-lg bg-orange-700 py-2 text-white">Ya, pandu</span>
                          <span class="rounded-lg border border-slate-200 bg-white py-2">Gambar sendiri</span>
                        </div>
                      </div>
                      <div class="mt-4 text-[11px] font-medium text-slate-500">Mulai dari Template</div>
                      <div class="mt-2 grid grid-cols-2 gap-2">
                        <div v-for="t in templates" :key="t.n" class="rounded-xl border border-slate-100 p-2 text-center">
                          <svg viewBox="0 0 60 40" class="mx-auto h-14" fill="#fff7ed" stroke="#0B1F47" stroke-width="2.5" stroke-linejoin="round" aria-hidden="true"><path :d="t.d" /></svg>
                          <div class="mt-1 text-[11px] font-medium">{{ t.n }}</div>
                        </div>
                      </div>
                    </div>

                    <!-- 2. Sesuaikan ukuran -->
                    <div v-else-if="active === 1" class="screen">
                      <div class="flex gap-1 rounded-lg bg-slate-100 p-0.5 text-[10px] font-semibold">
                        <span v-for="t in phoneTabs" :key="t" class="flex-1 rounded-md py-1 text-center" :class="t === 'Denah' ? 'bg-white shadow-sm' : 'text-slate-500'">{{ t }}</span>
                      </div>
                      <svg viewBox="0 0 240 230" class="mt-3 w-full">
                        <defs>
                          <pattern id="pg" width="10" height="10" patternUnits="userSpaceOnUse">
                            <path d="M10 0H0V10" fill="none" stroke="#e2e8f0" stroke-width="0.6" />
                          </pattern>
                        </defs>
                        <rect width="240" height="230" fill="url(#pg)" />
                        <g fill="none" stroke="#0B1F47" stroke-width="4" stroke-linejoin="round">
                          <rect x="20" y="20" width="200" height="180" />
                          <path d="M120 20v70M20 110h70M120 120v80M150 110h70M120 110h10" />
                        </g>
                        <g fill="#fff7ed">
                          <rect x="22" y="22" width="96" height="86" />
                        </g>
                        <g font-size="9" font-family="ui-sans-serif" fill="#0B1F47" text-anchor="middle">
                          <text x="70" y="62" font-weight="600">R. Tamu</text>
                          <text x="70" y="74" fill="#c2410c">4,0 × 3,5</text>
                          <text x="170" y="62" font-weight="600">K. Tidur</text>
                          <text x="170" y="74" fill="#64748b">3,0 × 3,0</text>
                          <text x="68" y="152" font-weight="600">Dapur</text>
                          <text x="68" y="164" fill="#64748b">2,5 × 3,0</text>
                          <text x="170" y="152" font-weight="600">KM</text>
                          <text x="170" y="164" fill="#64748b">1,5 × 2,0</text>
                        </g>
                        <g stroke="#ea580c" stroke-width="1">
                          <path d="M20 10h100M20 6v8M120 6v8" />
                        </g>
                        <text x="70" y="8" font-size="7" text-anchor="middle" fill="#c2410c">4,00 m</text>
                      </svg>
                      <div class="mt-1 flex items-center justify-between rounded-lg border border-orange-600 px-3 py-2 text-xs">
                        <span class="text-slate-500">Panjang dinding</span>
                        <span class="font-semibold tabular-nums">4,00 m</span>
                      </div>
                    </div>

                    <!-- 3. Lihat hasilnya -->
                    <div v-else-if="active === 2" class="screen">
                      <div class="flex gap-1 rounded-lg bg-slate-100 p-0.5 text-[10px] font-semibold">
                        <span v-for="t in phoneTabs" :key="t" class="flex-1 rounded-md py-1 text-center" :class="t === '3D' ? 'bg-white shadow-sm' : 'text-slate-500'">{{ t }}</span>
                      </div>
                      <svg viewBox="0 0 240 216" class="mt-3 w-full" aria-hidden="true">
                        <polygon points="120,108 215,158 120,208 25,158" fill="#f7ead9" />
                        <path d="M135.8 116.3L40.8 166.3M104.2 116.3L199.2 166.3M151.7 124.7L56.7 174.7M88.3 124.7L183.3 174.7M167.5 133L72.5 183M72.5 133L167.5 183M183.3 141.3L88.3 191.3M56.7 141.3L151.7 191.3M199.2 149.7L104.2 199.7M40.8 149.7L135.8 199.7" stroke="#e3c9a8" stroke-width="0.8" />
                        <polygon points="120,108 25,158 25,86 120,36" fill="#dbe4f3" />
                        <polygon points="120,108 215,158 215,86 120,36" fill="#fb846d" stroke="#ea580c" stroke-width="2.5" stroke-linejoin="round" />
                        <polygon points="89.6,100 53.5,119 53.5,87 89.6,68" fill="#8ecbf5" stroke="#fff" stroke-width="2.5" />
                        <polygon points="180.8,140 201.7,151 201.7,97 180.8,86" fill="#7c4a1e" stroke="#fff" stroke-width="2" />
                        <polygon points="120,105 158,125 101,155 63,135" fill="#ffffff" />
                        <polygon points="158,125 101,155 101,170 158,140" fill="#c4d0e4" />
                        <polygon points="63,135 101,155 101,170 63,150" fill="#dfe6f2" />
                        <polygon points="120,104 158,124 142.8,132 104.8,112" fill="#16305f" />
                      </svg>
                      <div class="mt-2 rounded-xl bg-slate-50 p-3">
                        <div class="text-[11px] font-medium text-slate-500">Cat dinding</div>
                        <div class="mt-2 flex gap-2.5">
                          <span
                            v-for="(c, i) in paints"
                            :key="c"
                            class="h-7 w-7 rounded-full ring-1 ring-slate-200"
                            :class="i === 0 ? 'outline-2 outline-offset-2 outline-orange-600' : ''"
                            :style="{ backgroundColor: c }"
                          ></span>
                        </div>
                      </div>
                    </div>

                    <!-- 4. Hitung dan bagikan -->
                    <div v-else class="screen">
                      <div class="flex gap-1 rounded-lg bg-slate-100 p-0.5 text-[10px] font-semibold">
                        <span v-for="t in phoneTabs" :key="t" class="flex-1 rounded-md py-1 text-center" :class="t === 'Material' ? 'bg-white shadow-sm' : 'text-slate-500'">{{ t }}</span>
                      </div>
                      <div class="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-100">
                        <div v-for="m in materials" :key="m.n" class="flex items-center justify-between px-3 py-2 text-xs">
                          <div>
                            <div class="font-medium">{{ m.n }}</div>
                            <div class="text-[10px] text-slate-400">{{ m.q }}</div>
                          </div>
                          <div class="font-semibold tabular-nums">{{ m.p }}</div>
                        </div>
                      </div>
                      <div class="mt-2 rounded-xl bg-navy px-3 py-2 text-white">
                        <div class="flex justify-between text-[10px] text-slate-400"><span>Perkiraan total</span><span>bahan + ongkos tukang</span></div>
                        <div class="text-base font-semibold tabular-nums">Rp 27.500.000</div>
                      </div>
                      <div class="mt-2 flex items-center justify-center gap-2 rounded-xl bg-emerald-700 py-2 text-xs font-semibold text-white">
                        <svg v-bind="svg" class="h-4 w-4"><path :d="icon.chat" /></svg>
                        Kirim lewat WhatsApp
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <p class="relative mt-6 text-center text-xs text-slate-500">Contoh tampilan dengan data ilustrasi.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= Gambar di web ================= -->
      <section id="di-web" class="scroll-mt-16 border-b border-slate-200 px-5 py-20 sm:py-24">
        <div class="mx-auto grid max-w-6xl gap-10 lg:grid-cols-2 lg:gap-16">
          <div>
            <h2 class="text-3xl font-semibold leading-tight tracking-tight text-navy text-balance sm:text-4xl">Mulai di HP, lanjut di komputer.</h2>
            <p class="mt-4 max-w-lg text-slate-600">
              SketYuk! juga bisa dibuka di browser. Masuk dengan akun yang sama, lalu lanjutkan denahmu di layar yang lebih lega.
            </p>
            <a
              :href="webAppUrl"
              class="mt-7 inline-flex items-center gap-2 rounded-xl bg-navy px-5 py-3.5 font-semibold text-white transition hover:bg-navy-light"
            >
              Buka SketYuk! di browser
              <svg v-bind="svg" class="h-4 w-4"><path :d="icon.arrowRight" /></svg>
            </a>
          </div>
          <dl class="divide-y divide-slate-200 border-y border-slate-200">
            <div v-for="w in webPoints" :key="w.title" class="py-4 sm:grid sm:grid-cols-[11rem_1fr] sm:gap-6">
              <dt class="font-semibold text-navy">{{ w.title }}</dt>
              <dd class="mt-1 text-slate-600 sm:mt-0">{{ w.text }}</dd>
            </div>
          </dl>
        </div>
      </section>

      <!-- ================= Fitur ================= -->
      <section id="fitur" class="scroll-mt-24 px-5 py-24 sm:py-28">
        <div class="mx-auto max-w-6xl">
          <SectionHead title="Renovasi jadi lebih tenang." text="Biar nggak kebanyakan beli, nggak kurang bahan, dan nggak kaget sama tagihan akhir." />

          <div class="mt-14 grid gap-px overflow-hidden rounded-2xl border border-slate-200 bg-slate-200 sm:grid-cols-2 lg:grid-cols-3">
            <div v-for="f in features" :key="f.title" class="group bg-white p-7 transition hover:bg-slate-50">
              <span class="grid h-10 w-10 place-items-center rounded-xl bg-orange-50 text-orange-700 ring-1 ring-orange-100">
                <svg v-bind="svg" class="h-5 w-5"><path :d="icon[f.icon]" /></svg>
              </span>
              <h3 class="mt-5 font-semibold text-navy">
                {{ f.title }}
                <span v-if="f.badge" class="ml-1.5 rounded-md bg-slate-100 px-1.5 py-0.5 align-middle text-[10px] font-semibold uppercase tracking-wide text-slate-600">{{ f.badge }}</span>
              </h3>
              <p class="mt-2 text-sm text-slate-600">{{ f.text }}</p>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= Perbandingan ================= -->
      <section id="perbandingan" class="scroll-mt-24 border-y border-slate-200 bg-slate-50 px-5 py-24 sm:py-28">
        <div class="mx-auto max-w-5xl">
          <SectionHead title="Cara lama vs pakai SketYuk!" />

          <div class="mt-12 overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full min-w-[640px] text-left text-sm">
              <thead>
                <tr class="border-b border-slate-200 text-xs uppercase tracking-wide text-slate-500">
                  <th class="px-6 py-4 font-medium">Urusan</th>
                  <th class="px-6 py-4 font-medium">Cara lama</th>
                  <th class="bg-orange-50 px-6 py-4 font-semibold text-orange-800">SketYuk!</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="r in comparison" :key="r[0]">
                  <td class="px-6 py-4 font-medium text-slate-900">{{ r[0] }}</td>
                  <td class="px-6 py-4 text-slate-500">{{ r[1] }}</td>
                  <td class="bg-orange-50/50 px-6 py-4 text-slate-900">
                    <span class="flex items-start gap-2">
                      <svg v-bind="svg" class="mt-0.5 h-4 w-4 shrink-0 text-orange-600"><path :d="icon.check" /></svg>
                      {{ r[2] }}
                    </span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ================= Untuk siapa ================= -->
      <section class="px-5 py-24 sm:py-28">
        <div class="mx-auto max-w-6xl">
          <SectionHead title="Cocok buat siapa saja yang lagi ngurus rumah." />

          <div class="mt-12 grid gap-5 lg:grid-cols-3">
            <div v-for="p in personas" :key="p.title" class="rounded-2xl border border-slate-200 p-7">
              <span class="grid h-10 w-10 place-items-center rounded-xl bg-navy text-white">
                <svg v-bind="svg" class="h-5 w-5"><path :d="icon[p.icon]" /></svg>
              </span>
              <h3 class="mt-5 text-lg font-semibold">{{ p.title }}</h3>
              <p class="mt-1.5 text-sm text-slate-600">{{ p.text }}</p>
              <ul class="mt-5 space-y-2.5">
                <li v-for="b in p.points" :key="b" class="flex gap-2.5 text-sm text-slate-700">
                  <svg v-bind="svg" class="mt-0.5 h-4 w-4 shrink-0 text-orange-600"><path :d="icon.check" /></svg>
                  {{ b }}
                </li>
              </ul>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= Versi Pro (dark) ================= -->
      <section id="pro" class="scroll-mt-24 relative overflow-hidden bg-navy px-5 text-white">
        <div class="relative mx-auto max-w-6xl py-24 sm:py-28">
          <div class="max-w-3xl">
            <h2 class="text-3xl font-semibold leading-tight tracking-tight sm:text-5xl">
              Perlu tools yang profesional?<br />
              <span class="text-amber-300">Ini jauh lebih powerful daripada yang kamu bayangkan!</span>
            </h2>
            <p class="mt-5 text-slate-400">
              Di balik tampilannya yang simpel, SketYuk! menyimpan perlengkapan lengkap untuk kontraktor, pemborong,
              dan desainer: dari survei di lokasi sampai penawaran resmi ke klien.
            </p>
          </div>

          <div class="mt-14">
            <div v-for="g in proGroups" :key="g.title" class="grid gap-x-12 gap-y-7 border-t border-white/15 py-10 lg:grid-cols-[15rem_1fr]">
              <div>
                <h3 class="text-xl font-semibold tracking-tight text-amber-300">{{ g.title }}</h3>
                <p class="mt-2 text-sm text-slate-400">{{ g.text }}</p>
              </div>
              <dl class="grid gap-x-10 gap-y-7 sm:grid-cols-2">
                <div v-for="f in g.items" :key="f.t">
                  <dt class="font-semibold">
                    {{ f.t }}
                    <span v-if="f.baru" class="ml-1 rounded bg-coral px-1.5 py-0.5 align-middle text-[10px] font-semibold text-navy">Baru</span>
                  </dt>
                  <dd class="mt-1.5 text-sm text-slate-400">{{ f.d }}</dd>
                </div>
              </dl>
            </div>
          </div>

          <div class="flex flex-col items-start gap-3 border-t border-white/15 pt-10 sm:flex-row sm:items-center">
            <a
              href="#harga"
              class="inline-flex items-center gap-2 rounded-xl bg-amber-400 px-5 py-3 text-sm font-semibold text-navy transition hover:bg-amber-300"
            >
              Lihat paket Pro
              <svg v-bind="svg" class="h-4 w-4"><path :d="icon.arrowDown" /></svg>
            </a>
            <span class="text-sm text-slate-400">Mulai dari gratis, upgrade kapan saja dari dalam aplikasi.</span>
          </div>
        </div>
      </section>

      <!-- ================= Harga ================= -->
      <section id="harga" class="scroll-mt-24 border-t border-slate-200 bg-slate-50 px-5 py-24 sm:py-28">
        <div class="mx-auto max-w-6xl">
          <SectionHead
           
            title="Mulai gratis, upgrade saat proyek bertambah."
            text="Fitur dasar gratis selamanya. Pembayaran Pro lewat Google Play, langsung dari dalam aplikasi."
          />

          <div class="mt-14 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            <div
              v-for="p in plans"
              :key="p.code"
              class="relative flex flex-col rounded-2xl border p-6"
              :class="p.featured ? 'border-navy bg-navy text-white shadow-xl shadow-slate-900/20' : 'border-slate-200 bg-white'"
            >
              <span
                v-if="p.featured"
                class="absolute -top-3 left-6 rounded-full bg-amber-400 px-2.5 py-0.5 text-[11px] font-semibold text-navy"
              >Paling hemat</span>
              <div class="text-sm font-semibold" :class="p.featured ? 'text-amber-300' : 'text-slate-500'">{{ p.name }}</div>
              <div class="mt-3 flex flex-wrap items-baseline gap-x-1.5">
                <span class="text-3xl font-bold tracking-tight">{{ p.price }}</span>
                <span class="whitespace-nowrap text-sm" :class="p.featured ? 'text-slate-400' : 'text-slate-500'">{{ p.suffix }}</span>
              </div>
              <p class="mt-3 text-sm" :class="p.featured ? 'text-slate-300' : 'text-slate-600'">{{ p.description }}</p>
              <ul class="mt-6 flex-1 space-y-2.5">
                <li v-for="f in p.features" :key="f" class="flex gap-2.5 text-sm" :class="p.featured ? 'text-slate-200' : 'text-slate-700'">
                  <svg v-bind="svg" class="mt-0.5 h-4 w-4 shrink-0" :class="p.featured ? 'text-amber-300' : 'text-orange-600'"><path :d="icon.check" /></svg>
                  {{ f }}
                </li>
              </ul>
              <a
                :href="playStoreUrl"
                target="_blank"
                rel="noopener"
                class="mt-7 rounded-xl px-4 py-2.5 text-center text-sm font-semibold transition"
                :class="p.featured ? 'bg-white text-navy hover:bg-orange-50' : 'bg-slate-100 text-slate-900 hover:bg-slate-200'"
              >{{ p.isFree ? 'Unduh gratis' : 'Pilih di aplikasi' }}</a>
            </div>
          </div>

          <div v-if="addons.length" class="mt-6 grid gap-4 sm:grid-cols-2">
            <div v-for="a in addons" :key="a.code" class="flex items-start justify-between gap-4 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-5">
              <div>
                <div class="text-sm font-semibold text-slate-900">{{ a.name }}</div>
                <p class="mt-1 text-sm text-slate-600">{{ a.description }}</p>
              </div>
              <div class="shrink-0 text-right">
                <div class="font-bold">{{ a.price }}</div>
                <div class="text-xs text-slate-500">{{ a.suffix }}</div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- ================= CTA ================= -->
      <section class="px-5 py-24">
        <div class="relative mx-auto max-w-5xl overflow-hidden rounded-3xl bg-navy px-6 py-16 text-center text-white sm:px-12">
          <svg viewBox="0 0 200 200" class="pointer-events-none absolute -right-px -top-px w-24 text-coral sm:w-40" aria-hidden="true">
            <path fill="currentColor" d="M200 0v112c-34 4-52-14-60-40-8-28-34-26-58-34C60 30 50 16 52 0Z" />
          </svg>
          <svg viewBox="0 0 200 200" class="pointer-events-none absolute -bottom-px -left-px w-20 rotate-180 text-coral sm:w-32" aria-hidden="true">
            <path fill="currentColor" d="M200 0v112c-34 4-52-14-60-40-8-28-34-26-58-34C60 30 50 16 52 0Z" />
          </svg>
          <div class="relative">
            <h2 class="text-balance text-3xl font-semibold leading-tight tracking-tight sm:text-4xl">
              Sebelum keluar duit,<br class="hidden sm:block" /> hitung dulu pakai SketYuk!
            </h2>
            <p class="mx-auto mt-4 max-w-xl text-slate-400">
              Gratis diunduh. Coba ukur kamarmu sendiri, dan lihat hasilnya dalam beberapa menit.
            </p>
            <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
              <a
                :href="playStoreUrl"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-semibold text-navy hover:bg-orange-50"
              >
                Unduh di Google Play
              </a>
              <a
                :href="webAppUrl"
                class="inline-flex items-center gap-2 rounded-xl border border-white/25 px-5 py-3 text-sm font-semibold text-white hover:bg-white/10"
              >
                <svg v-bind="svg" class="h-4 w-4"><path :d="icon.pencil" /></svg>
                Gambar di web
              </a>
            </div>
            <p v-if="contactEmail" class="mt-6 text-sm text-slate-300">
              Ada pertanyaan? <a :href="`mailto:${contactEmail}`" class="font-medium text-white underline underline-offset-4">Tanya lewat email</a>
            </p>
          </div>
        </div>
      </section>

      <!-- ================= FAQ ================= -->
      <section id="tanya" class="scroll-mt-24 px-5 pb-28">
        <div class="mx-auto max-w-3xl">
          <SectionHead title="Yang sering ditanyakan." center />
          <div class="mt-12 divide-y divide-slate-200 border-y border-slate-200">
            <details v-for="q in faqs" :key="q.q" class="faq group py-5">
              <summary class="flex cursor-pointer list-none items-center justify-between gap-6 font-medium text-slate-900">
                {{ q.q }}
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full border border-slate-200 text-slate-500 transition group-open:rotate-45">
                  <svg v-bind="svg" class="h-3.5 w-3.5"><path :d="icon.plus" /></svg>
                </span>
              </summary>
              <p class="mt-3 pr-12 text-sm text-slate-600">{{ q.a }}</p>
            </details>
          </div>
        </div>
      </section>
    </main>

    <!-- ================= Footer ================= -->
    <footer class="border-t border-slate-200 bg-white px-5 py-14">
      <div class="mx-auto grid max-w-6xl gap-10 sm:grid-cols-[1.6fr_1fr_1fr]">
        <div>
          <div class="flex items-center gap-2.5">
            <img src="../../../images/sketyuk-logo.png" alt="" width="36" height="36" class="h-9 w-9" />
            <span class="text-lg font-bold tracking-tight text-navy">SketYuk!</span>
          </div>
          <p class="mt-3 max-w-xs text-sm text-slate-500">
            Ukur ruangan dan hitung biaya renovasi dari HP. Untuk pemilik rumah, tukang, sampai kontraktor.
          </p>
        </div>
        <div>
          <div class="font-semibold text-navy">Produk</div>
          <ul class="mt-4 space-y-2.5 text-sm">
            <li><a :href="webAppUrl" class="text-slate-600 hover:text-navy">Gambar di web</a></li>
            <li><a :href="playStoreUrl" target="_blank" rel="noopener" class="text-slate-600 hover:text-navy">Google Play</a></li>
            <li v-for="item in nav" :key="item.href"><a :href="item.href" class="text-slate-600 hover:text-navy">{{ item.label }}</a></li>
          </ul>
        </div>
        <div>
          <div class="font-semibold text-navy">Bantuan</div>
          <ul class="mt-4 space-y-2.5 text-sm">
            <li v-if="contactEmail"><a :href="`mailto:${contactEmail}`" class="text-slate-600 hover:text-navy">Email bantuan</a></li>
            <li><Link :href="route('privacy')" class="text-slate-600 hover:text-navy">Kebijakan Privasi</Link></li>
            <li><Link :href="route('terms')" class="text-slate-600 hover:text-navy">Syarat &amp; Ketentuan</Link></li>
            <li><Link :href="route('account-deletion')" class="text-slate-600 hover:text-navy">Hapus akun</Link></li>
          </ul>
        </div>
      </div>
      <div class="mx-auto mt-12 max-w-6xl border-t border-slate-100 pt-6 text-xs text-slate-500">
        © {{ year }} SketYuk! Semua hak dilindungi.
      </div>
    </footer>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onBeforeUnmount, onMounted, ref } from "vue";
import { Head, Link } from "@inertiajs/vue3";

const props = defineProps({
  packages: { type: Array, default: () => [] },
  playStoreUrl: { type: String, default: "#" },
  contactEmail: { type: String, default: null },
});

/* Section heading: title and optional lead. */
const SectionHead = defineComponent({
  props: { title: String, text: String, center: Boolean },
  setup(p) {
    return () =>
      h("div", { class: ["max-w-2xl", p.center ? "mx-auto text-center" : ""] }, [
        h("h2", { class: "text-3xl font-semibold leading-tight tracking-tight text-navy text-balance sm:text-4xl" }, p.title),
        p.text ? h("p", { class: "mt-4 text-slate-600" }, p.text) : null,
      ]);
  },
});

/* The Flutter web app in public/gambar: not an Inertia page, so plain links only. */
const webAppUrl = "/gambar/";

const menuOpen = ref(false);
const year = new Date().getFullYear();

const svg = {
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  "stroke-width": 1.8,
  "stroke-linecap": "round",
  "stroke-linejoin": "round",
  "aria-hidden": "true",
};

const icon = {
  menu: "M4 6h16M4 12h16M4 18h16",
  x: "M18 6 6 18M6 6l12 12",
  plus: "M12 5v14M5 12h14",
  check: "M20 6 9 17l-5-5",
  arrowRight: "M5 12h14M12 5l7 7-7 7",
  arrowDown: "M12 5v14M19 12l-7 7-7-7",
  chat: "M7.9 20A9 9 0 1 0 4 16.1L2 22Z",
  camera: "M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3ZM12 10a3 3 0 1 0 0 6 3 3 0 0 0 0-6",
  calculator: "M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2ZM8 6h8M16 14v4M16 10h.01M12 10h.01M8 10h.01M12 14h.01M8 14h.01M12 18h.01M8 18h.01",
  tag: "M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42zM7.5 7.5h.01",
  hardhat: "M2 18a1 1 0 0 0 1 1h18a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1zM10 10V5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v5M4 15v-3a6 6 0 0 1 6-6M14 6a6 6 0 0 1 6 6v3",
  checklist: "M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11",
  home: "m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM9 22V12h6v10",
  pencil: "M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z",
  briefcase: "M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16M4 6h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Z",
};

const nav = [
  { href: "#cara-kerja", label: "Cara kerja" },
  { href: "#fitur", label: "Fitur" },
  { href: "#pro", label: "Versi Pro" },
  { href: "#harga", label: "Harga" },
  { href: "#tanya", label: "Tanya jawab" },
];

const highlights = [
  { title: "Nggak perlu jago gambar", text: "Denah jadi sendiri dari ukuranmu" },
  { title: "Tahu belanjaan dulu", text: "Sebelum berangkat ke toko bangunan" },
  { title: "Jalan tanpa sinyal", text: "Bisa dipakai di mana saja" },
];

/* 54 m2 + 5% waste, 1.44 m2 per box = 40 boxes. */
const heroResult = [
  { k: "Luas lantai", v: "54 m²" },
  { k: "Keramik", v: "40 dus" },
  { k: "Perkiraan", v: "Rp 6,4 jt" },
];

const webPoints = [
  { title: "Akun yang sama", text: "Proyek yang sudah tersimpan di akunmu langsung muncul." },
  { title: "Tersambung ke HP", text: "Perubahan di komputer ikut masuk ke HP, begitu juga sebaliknya." },
  { title: "Mouse dan keyboard", text: "Geser, perbesar, dan ketik ukuran lebih cepat." },
  { title: "Belum punya akun?", text: "Daftar dulu lewat aplikasi di HP, gratis." },
];

/* ---------- How it works: steps + auto-advancing phone screens ---------- */
/* Follows "Cara pakai" in the app (howToStep* in app_id.arb). */
const steps = [
  {
    title: "Buat sket",
    text: "Ketuk Sket Baru, lalu pilih template atau gambar sendiri dari nol. Baru pertama kali? Pilih dipandu, nanti dituntun langkah demi langkah.",
    points: [
      { t: "Template kamar, rumah, dan kos siap pakai" },
      { t: "Gambar dinding cukup diseret, otomatis nempel ke dinding lain" },
      { t: "Satu proyek bisa berisi beberapa sket" },
      { t: "Jiplak denah dari foto, kamera, atau PDF", pro: true },
    ],
  },
  {
    title: "Sesuaikan ukuran",
    text: "Di tab Denah, ketuk dinding untuk mengisi ukurannya. Lalu tambahkan pintu dan jendela.",
    points: [
      { t: "Ketik angkanya, ucapkan, atau foto layar meteran laser" },
      { t: "16 jenis pintu, jendela, dan bouven, tinggal seret ke dinding" },
      { t: "Lengkapi dengan kolom, tangga, atap, kanopi, dan titik listrik" },
      { t: "Ukur lewat kamera atau meteran laser Bluetooth", pro: true },
    ],
  },
  {
    title: "Lihat hasilnya",
    text: "Buka tab 3D untuk melihat bentuk ruangan dan mengganti warna atau keramik.",
    points: [
      { t: "Ketuk dinding atau lantai untuk ganti cat dan keramiknya" },
      { t: "Lihat satu ruangan saja atau seluruh bangunan" },
      { t: "Potong bangunan untuk melihat bagian dalam dan rangka atapnya" },
      { t: "Rumah bertingkat, dari Lantai 1 sampai atap", pro: true },
    ],
  },
  {
    title: "Hitung dan bagikan",
    text: "Tab Material menghitung kebutuhan belanja dan biayanya. Tab Ekspor membuat file untuk dibagikan.",
    points: [
      { t: "Jumlah keramik, bata, semen, cat, dan plafon, per ruangan atau gabungan" },
      { t: "Biaya memakai standar AHSP nasional atau DKI Jakarta 2026" },
      { t: "Keranjang belanja, lengkap dengan jumlah yang belum dibeli" },
      { t: "Kirim daftar bahan lewat WhatsApp, atau buat PDF laporan survei" },
      { t: "Excel, PDF penawaran, dan gambar kerja AutoCAD", pro: true },
    ],
  },
];

const active = ref(0);
onMounted(() => {
  document.documentElement.style.scrollBehavior = "smooth";
});
onBeforeUnmount(() => {
  document.documentElement.style.scrollBehavior = "";
});

/* Phone mockup */
const phoneTabs = ["Denah", "3D", "Material", "Ekspor"];
const templates = [
  { n: "Persegi", d: "M12 6h36v28H12z" },
  { n: "Bentuk L", d: "M12 6h18v13h18v15H12z" },
];
const paints = ["#fb846d", "#f7ead9", "#dbe4f3", "#cfe3d1", "#ffffff"];

const materials = [
  { n: "Keramik 60×60", q: "54,2 m² · 40 dus", p: "Rp 6,4 jt" },
  { n: "Bata ringan 10 cm", q: "96,8 m² · 805 buah", p: "Rp 6,8 jt" },
  { n: "Cat tembok interior", q: "193 m² · 6 pail", p: "Rp 3,9 jt" },
];

/* ---------- Features (everyday language), comparison, personas, FAQ ---------- */
const features = [
  { icon: "camera", title: "Ukur pakai HP", badge: "Pro", text: "Nggak punya meteran panjang? Ukur ruangan langsung lewat kamera HP." },
  { icon: "pencil", title: "Denah jadi sendiri", text: "Nggak perlu bisa menggambar. Masukkan ukuran, gambar ruangannya muncul sendiri." },
  { icon: "calculator", title: "Hitung bahan otomatis", text: "Butuh berapa dus keramik atau berapa kaleng cat? Langsung ketahuan, nggak perlu rumus." },
  { icon: "tag", title: "Perkiraan biaya", text: "Lihat kira-kira habis berapa, termasuk ongkos tukang, sebelum mulai kerja." },
  { icon: "checklist", title: "Daftar belanja", text: "Bawa daftarnya ke toko bangunan, centang satu per satu biar nggak ada yang kelewat." },
  { icon: "chat", title: "Kirim lewat WhatsApp", text: "Bagikan hasil hitungan ke tukang atau keluarga cukup sekali tap." },
];

const comparison = [
  ["Mengukur ruangan", "Dicatat di kertas, sering hilang atau salah baca", "Tersimpan rapi di HP"],
  ["Gambar ruangan", "Corat-coret di kertas", "Denah jadi sendiri, bisa dilihat 3D"],
  ["Hitung bahan", "Tanya sana-sini atau kira-kira", "Jumlah bahan langsung keluar"],
  ["Perkiraan biaya", "Baru ketahuan pas tagihan datang", "Sudah kebayang dari awal"],
  ["Belanja ke toko", "Bolak-balik karena kurang", "Bawa daftar belanja yang pas"],
  ["Ngobrol sama tukang", "Jelasin panjang lebar", "Kirim hasilnya lewat WhatsApp"],
];

const personas = [
  {
    icon: "home",
    title: "Pemilik rumah",
    text: "Mau renovasi atau bangun, tapi nggak mau kebobolan biaya.",
    points: ["Tahu biaya sebelum mulai", "Bandingkan bahan murah vs bagus", "Pantau pengeluaran renovasi"],
  },
  {
    icon: "hardhat",
    title: "Tukang & mandor",
    text: "Tahu pasti berapa yang harus dibeli sebelum ke toko.",
    points: ["Jumlah bahan per pekerjaan", "Perkiraan ongkos kerja", "Daftar belanja di HP"],
  },
  {
    icon: "briefcase",
    title: "Kontraktor & pemborong",
    text: "Bikin penawaran lebih cepat dan lebih rapi.",
    points: ["Penawaran atas nama usaha sendiri", "Hitungan detail per pekerjaan", "Lihat juga fitur Pro di bawah"],
  },
];

/* ---------- Pro section: the technical depth, kept for those who need it ---------- */
/* Follows AppFeature in the app (entitlement_service.dart). */
const proGroups = [
  {
    title: "Survei di lokasi",
    text: "Ukur lebih cepat tanpa bolak-balik mencatat.",
    items: [
      { t: "Ukur pakai kamera & AR", d: "Tiga cara: jalan keliling ruangan sambil menandai tiap pojok, berdiri di tengah lalu bidik pojoknya, atau foto dinding satu per satu." },
      { t: "Meteran laser Bluetooth", d: "Tembak dinding, angkanya langsung terisi di denah tanpa ketik ulang. Mendukung beberapa model Leica, Bosch, dan FNIRSI." },
      { t: "Jiplak denah", d: "Pakai foto denah, coretan kertas, atau PDF sebagai alas, lalu gambar di atasnya dengan skala yang pas." },
      { t: "Foto survei dan catatan", d: "Beri garis ukuran, catatan, dan coretan di foto Before, Progress, dan After." },
    ],
  },
  {
    title: "Gambar bangunan",
    text: "Untuk rumah utuh, bukan cuma satu kamar.",
    items: [
      { t: "Rumah bertingkat", d: "Lantai 1, Lantai 2, sampai atap dalam satu sket, lengkap dengan tampilan 3D dan total belanjanya." },
      { t: "Sket dan ruangan tanpa batas", d: "Versi gratis dibatasi 2 sket dan 2 ruangan per sket. Di Pro tidak ada batasnya." },
      { t: "Isi otomatis titik listrik", d: "Lampu, saklar, dan stop kontak diusulkan sesuai fungsi ruangan. Geser dulu kalau belum pas, baru pasang." },
      { t: "Template dan duplikat sket", d: "Salin sket atau lantai sekali ketuk, dan simpan denah yang sering dipakai sebagai template sendiri." },
    ],
  },
  {
    title: "Hitung biaya",
    text: "Dari satu pekerjaan sampai satu bangunan.",
    items: [
      { t: "Hitung Bangunan Baru", baru: true, d: "Isi ukuran bangunan, jumlah lantai, dan jumlah kamar. Biaya, bahan, dan tenaganya langsung terhitung, termasuk pilihan pondasi footplate atau batu kali." },
      { t: "Kalkulator Cepat Pro", baru: true, d: "Hitung tanpa gambar: atap baja ringan, kanopi, plumbing, elektrikal, vinyl/SPC, cor beton, waterproofing, paving, partisi, dan WPC." },
      { t: "Kebutuhan tenaga dan ongkos tukang", baru: true, d: "Perkiraan hari kerja per jenis tukang dari standar AHSP, plus perbandingan upah harian dan borongan." },
      { t: "Bandingkan pilihan material", d: "Lihat biaya paket Ekonomis, Standar, dan Premium berdampingan dari ukuran ruangan yang sama." },
      { t: "Daftar harga sendiri", d: "Simpan harga toko langgananmu dan koefisien sendiri, lalu pakai di semua proyek berikutnya." },
      { t: "Material buatan sendiri", d: "Buat pekerjaan dan bahan dengan rumusmu sendiri, lalu pakai lagi kapan saja tanpa internet." },
    ],
  },
  {
    title: "Penawaran ke klien",
    text: "Rapi, atas nama usahamu sendiri.",
    items: [
      { t: "Penawaran dan margin", d: "Tambahkan untung dan biaya jasa terpisah dari modal bahan, lalu kirim harga jualnya ke klien." },
      { t: "PDF penawaran resmi (SPH)", d: "PDF A4 dengan kop surat, logo, denah, tabel RAB, termin pembayaran, dan tanda tangan digital." },
      { t: "Nama usaha sendiri", d: "Tampilkan nama usaha, nomor WhatsApp, dan logomu, tanpa tulisan SketYuk! di file yang kamu kirim." },
      { t: "WhatsApp tanpa batas", d: "Kirim rekap dan penawaran sebanyak yang kamu perlu. Versi gratis dibatasi sekali sehari." },
    ],
  },
  {
    title: "File gambar dan RAB",
    text: "Lanjutkan di komputer atau serahkan ke tim.",
    items: [
      { t: "Gambar kerja AutoCAD & PDF", baru: true, d: "Lembar A3 berkop berisi denah, atap dan rangkanya, tampak, potongan, daftar kusen, titik listrik, dan tampak 3D." },
      { t: "Model 3D SketchUp & Blender", baru: true, d: "Model berwarna lengkap dengan pintu dan jendela. Tiap bagian bangunan jadi benda sendiri, jadi mudah diedit." },
      { t: "Excel RAB berumus", baru: true, d: "Ubah harga di Excel, totalnya ikut berubah. Filenya bisa dibuat di HP tanpa internet." },
    ],
  },
  {
    title: "Kelola proyek",
    text: "Pantau dari mulai belanja sampai selesai.",
    items: [
      { t: "Rekap Proyek", d: "Gabungkan RAB, daftar belanja, dan Excel dari semua sket dalam satu proyek. Harga yang berbeda antar sket ditandai." },
      { t: "Daftar belanja dan budget", d: "Centang yang sudah dibeli, catat harga aslinya, dan lihat apakah belanjamu hemat atau melewati anggaran." },
      { t: "Backup dan pulihkan data", d: "Simpan semua proyek, daftar harga, foto, dan logo ke satu file .zip yang mudah dipindahkan." },
    ],
  },
];

const faqs = [
  {
    q: "Apakah bisa dipakai tanpa internet?",
    a: "Bisa. Mengukur, menggambar denah, dan menghitung bahan semuanya jalan di HP tanpa sinyal. Internet cuma perlu untuk menyimpan ke cloud dan membeli paket Pro.",
  },
  {
    q: "Saya bukan orang teknik, bisa pakai?",
    a: "Bisa banget. Kamu cukup masukkan ukuran ruangan dan pilih pekerjaannya, misalnya pasang keramik atau ngecat. Sisanya dihitung otomatis.",
  },
  {
    q: "Bisa dipakai di laptop?",
    a: "Bisa. Buka Gambar di web, lalu masuk dengan akun yang kamu pakai di aplikasi. Akun baru tetap dibuat lewat aplikasi di HP. Ukur pakai kamera juga hanya ada di HP.",
  },
  {
    q: "Harus punya alat ukur khusus?",
    a: "Nggak. Meteran biasa sudah cukup. Kalau punya meteran laser, foto saja layarnya dan angkanya terbaca sendiri, gratis. Ukur lewat kamera HP ada di versi Pro.",
  },
  {
    q: "Seberapa akurat hitungannya?",
    a: "Hitungan memakai standar pekerjaan bangunan ditambah cadangan untuk sisa potongan. Hasilnya perkiraan, jadi tetap diskusikan dengan tukangmu untuk kondisi khusus di lapangan.",
  },
  {
    q: "Apa bedanya versi gratis dan Pro?",
    a: "Versi gratis cukup untuk mencoba dan proyek kecil. Pro membuka proyek tanpa batas, bangunan bertingkat, export Excel/PDF/CAD, dan penawaran atas nama usahamu. Pembayaran lewat Google Play dari dalam aplikasi.",
  },
  {
    q: "Apakah tersedia untuk iPhone?",
    a: "Saat ini SketYuk! tersedia untuk Android melalui Google Play.",
  },
];

/* ---------- Pricing (from active master packages, with a fallback) ---------- */
const FALLBACK = [
  { code: "free", type: "free", name: "Gratis", price_idr: 0, description: "Untuk mencoba ukur ruangan, Quick Calc, dan scan laser meter.", features: ["2 proyek, 2 ruangan per proyek", "Bangunan 1 lantai", "Scan laser meter gratis"] },
  { code: "ruangin_pro_monthly", type: "subscription", name: "Pro Bulanan", price_idr: 39000, duration_days: 30, description: "Akses penuh seluruh fitur Pro selama 30 hari.", features: ["Proyek, ruangan & lantai tanpa batas", "Export Excel, PDF, DXF & OBJ", "White-label nama & logo usaha"] },
  { code: "ruangin_pro_yearly", type: "subscription", name: "Pro Tahunan", price_idr: 249000, duration_days: 365, description: "Pilihan paling hemat untuk kontraktor aktif sepanjang tahun.", features: ["Semua fitur Pro selama 365 hari", "Hemat lebih dari 45%", "Sinkronisasi proyek & pricebook"] },
  { code: "ruangin_pro_lifetime", type: "lifetime", name: "Lifetime Founder", price_idr: 899000, description: "Sekali bayar, Pro selamanya. Hanya 250 slot Founder.", features: ["Akses Pro selamanya", "Tanpa tagihan berulang", "Bantuan Prioritas via WhatsApp"] },
];

const rupiah = (n) => "Rp" + Number(n || 0).toLocaleString("id-ID");

function suffixFor(p) {
  if (!p.price_idr) return "";
  if (p.type === "lifetime" || p.type === "one_time_unlock") return "sekali bayar";
  if (p.duration_days === 30) return "/ bulan";
  if (p.duration_days === 365) return "/ tahun";
  if (p.duration_days) return `/ ${p.duration_days} hari`;
  return "";
}

const source = computed(() => (props.packages.length ? props.packages : FALLBACK));
const isAddon = (p) => p.type === "pass" || p.type === "one_time_unlock";

const plans = computed(() =>
  source.value
    .filter((p) => !isAddon(p))
    .map((p) => ({
      ...p,
      isFree: !p.price_idr,
      price: p.price_idr ? rupiah(p.price_idr) : "Rp0",
      suffix: suffixFor(p),
      featured: p.duration_days === 365 || /yearly|tahun/i.test(p.code),
      features: (p.features || []).slice(0, 4),
    }))
);

const addons = computed(() =>
  source.value.filter(isAddon).map((p) => ({ ...p, price: rupiah(p.price_idr), suffix: suffixFor(p) }))
);
</script>

<style scoped>
.landing {
  font-family: Poppins, ui-sans-serif, system-ui, sans-serif;
}
.dims path[pathLength] {
  stroke-dasharray: 1;
  animation: draw 0.9s ease-out both;
}
@keyframes draw {
  from { stroke-dashoffset: 1; }
}
.screen {
  animation: screen-in 0.35s ease-out;
}
@keyframes screen-in {
  from { opacity: 0; transform: translateY(6px); }
  to { opacity: 1; transform: none; }
}
.faq summary::-webkit-details-marker {
  display: none;
}
@media (prefers-reduced-motion: reduce) {
  .screen, .dims path[pathLength] { animation: none; }
}
</style>
