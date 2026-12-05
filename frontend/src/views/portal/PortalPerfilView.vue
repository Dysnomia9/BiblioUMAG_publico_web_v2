<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import PortalLayout from '@/components/layout/PortalLayout.vue'
import DialogoConfirmacion from '@/components/ui/DialogoConfirmacion.vue'
import apiUsuario from '@/services/apiUsuario'
import { useUsuarioAuthStore } from '@/stores/usuarioAuth'
import { useConstancia } from '@/composables/useConstancia'
import type { ActividadPortal, IngresosPortal } from '@/types'

const auth = useUsuarioAuthStore()
const router = useRouter()
const { confirmando: confirmandoConstancia, generando: generandoConstancia, generar: generarConstancia } = useConstancia()

const actividad = ref<ActividadPortal | null>(null)
const ingresosMes = ref<number | null>(null)

const iniciales = computed(() => {
  const letras = `${auth.usuario?.nombre?.charAt(0) ?? ''}${auth.usuario?.apellido?.charAt(0) ?? ''}`
  return letras.toUpperCase() || 'U'
})

const estadoCuenta = computed(() => {
  const u = auth.usuario
  if (u?.inactividad === 'vencida') return { texto: 'Cuenta vencida', punto: 'bg-amber-300' }
  if (u?.inactividad === 'desactivada') return { texto: 'Cuenta desactivada', punto: 'bg-red-400' }
  return { texto: 'Cuenta activa', punto: 'bg-emerald-400' }
})

const multas = computed(() => actividad.value?.multas ?? auth.usuario?.multas_pendientes ?? null)

const cifras = computed(() => [
  { valor: actividad.value?.prestamos.length, etiqueta: 'Préstamos', color: 'text-indigo-600' },
  {
    valor: actividad.value ? actividad.value.reservas_libro.length + actividad.value.reservas_sala.length : undefined,
    etiqueta: 'Reservas',
    color: 'text-[#9a7646]',
  },
  { valor: ingresosMes.value ?? undefined, etiqueta: 'Ingresos del mes', color: 'text-sky-700' },
  { valor: multas.value?.cantidad, etiqueta: 'Multas', color: multas.value?.cantidad ? 'text-red-600' : 'text-emerald-600' },
])

const ETIQUETA_DOCUMENTO = { rut: 'RUT', pasaporte: 'Pasaporte', dni: 'DNI', otro: 'Documento' } as const

const datos = computed(() => {
  const u = auth.usuario
  if (!u) return []
  const filas: { etiqueta: string; valor: string; icono: string }[] = [
    {
      etiqueta: ETIQUETA_DOCUMENTO[u.tipo_documento ?? 'rut'],
      valor: u.pais && u.tipo_documento !== 'rut' ? `${u.rut} (${u.pais})` : u.rut,
      icono: 'M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z',
    },
  ]
  if (u.email) {
    filas.push({
      etiqueta: 'Correo',
      valor: u.email,
      icono: 'M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75',
    })
  }
  for (const c of u.correos ?? []) {
    filas.push({
      etiqueta: 'Otro correo',
      valor: c.email,
      icono: 'M16.5 12a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zm0 0c0 1.657 1.007 3 2.25 3S21 13.657 21 12a9 9 0 10-2.636 6.364M16.5 12V8.25',
    })
  }
  if (u.carrera) {
    filas.push({
      etiqueta: 'Carrera',
      valor: u.anio_ingreso ? `${u.carrera} · ingreso ${u.anio_ingreso}` : u.carrera,
      icono: 'M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5',
    })
  }
  if (u.unidad || u.cargo) {
    filas.push({
      etiqueta: 'Unidad',
      valor: [u.unidad, u.cargo].filter(Boolean).join(' · '),
      icono: 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z',
    })
  }
  filas.push({
    etiqueta: 'Vigencia',
    valor: u.vigente_hasta ? `Hasta el ${fechaLarga(u.vigente_hasta)}` : 'Sin vencimiento',
    icono: 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
  })
  return filas
})

function fechaLarga(fecha: string) {
  return new Date(`${fecha.slice(0, 10)}T12:00:00`).toLocaleDateString('es-CL', { day: 'numeric', month: 'long', year: 'numeric' })
}

function pesos(monto: number) {
  return `$${monto.toLocaleString('es-CL')}`
}

onMounted(async () => {
  const [act, ing] = await Promise.allSettled([
    apiUsuario.get<ActividadPortal>('/mi/actividad'),
    apiUsuario.get<IngresosPortal>('/mi/ingresos'),
  ])
  if (act.status === 'fulfilled') actividad.value = act.value.data
  if (ing.status === 'fulfilled') ingresosMes.value = ing.value.data.este_mes
})

async function cerrarSesion() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <PortalLayout>
    <template #cabecera>
      <div class="px-4 sm:px-8 pt-3 pb-20 lg:pt-6 lg:pb-24 text-white">
        <div class="max-w-4xl mx-auto flex flex-col items-center text-center lg:flex-row lg:items-center lg:gap-6 lg:text-left">
          <span
            class="flex h-24 w-24 lg:h-28 lg:w-28 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-[#d9b97f] to-[#9a7646] font-serif text-3xl lg:text-4xl font-bold text-[#1a2430] shadow-lg shadow-black/20 ring-4 ring-white/25"
          >
            {{ iniciales }}
          </span>
          <div class="mt-3 lg:mt-0 min-w-0">
            <h1 class="text-[26px] lg:text-3xl font-serif font-bold leading-tight">
              {{ auth.usuario?.nombre }} {{ auth.usuario?.apellido }}
            </h1>
            <div class="mt-2.5 flex flex-wrap items-center justify-center lg:justify-start gap-2">
              <span class="inline-flex items-center rounded-full border border-white/20 bg-white/15 px-3 py-1 text-xs font-semibold capitalize">
                {{ auth.usuario?.tipo }}
              </span>
              <span class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/15 px-3 py-1 text-xs font-semibold">
                <span class="h-2 w-2 rounded-full" :class="estadoCuenta.punto"></span>
                {{ estadoCuenta.texto }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </template>

    <div class="relative z-10 -mt-20 lg:-mt-24 max-w-lg lg:max-w-4xl mx-auto">
      <section class="grid grid-cols-4 rounded-2xl border border-gray-100 bg-white py-4 shadow-lg shadow-indigo-900/10">
        <component
          :is="cifra.etiqueta === 'Ingresos del mes' ? 'router-link' : 'div'"
          v-for="(cifra, i) in cifras"
          :key="cifra.etiqueta"
          v-bind="cifra.etiqueta === 'Ingresos del mes' ? { to: { name: 'portal-ingresos' } } : {}"
          class="flex flex-col items-center px-1 text-center"
          :class="i > 0 ? 'border-l border-gray-100' : ''"
        >
          <span class="text-2xl lg:text-3xl font-bold tabular-nums" :class="cifra.valor === undefined ? 'text-gray-300' : cifra.color">
            {{ cifra.valor ?? '–' }}
          </span>
          <span class="mt-0.5 text-[11px] lg:text-xs font-medium leading-tight text-gray-500">{{ cifra.etiqueta }}</span>
        </component>
      </section>

      <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-5">
        <section class="rounded-2xl border border-gray-200 bg-white px-5 pt-4 pb-1 shadow-sm lg:col-span-3">
          <h2 class="font-sans text-base font-bold text-gray-900">Mis datos</h2>
          <dl class="mt-1 divide-y divide-gray-100">
            <div v-for="fila in datos" :key="`${fila.etiqueta}${fila.valor}`" class="flex items-center gap-3.5 py-3">
              <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600">
                <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="fila.icono" />
                </svg>
              </span>
              <div class="min-w-0">
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-gray-400">{{ fila.etiqueta }}</dt>
                <dd class="break-words text-sm font-medium text-gray-900">{{ fila.valor }}</dd>
              </div>
            </div>
          </dl>
        </section>

        <div class="space-y-3 lg:col-span-2">
          <div
            v-if="multas?.cantidad"
            class="flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"
            role="status"
          >
            <svg class="mt-0.5 w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
            <p>
              Tienes {{ multas.cantidad }} {{ multas.cantidad === 1 ? 'multa pendiente' : 'multas pendientes' }}
              por <span class="font-semibold">{{ pesos(multas.monto_total) }}</span>. Mientras no las pagues, no puedes descargar la constancia.
            </p>
          </div>

          <button
            type="button"
            :disabled="generandoConstancia"
            class="flex w-full items-center gap-4 rounded-2xl border border-gray-200 bg-white p-4 text-left shadow-sm hover:border-indigo-300 transition-colors disabled:opacity-60"
            @click="confirmandoConstancia = true"
          >
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
              </svg>
            </span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-gray-900">Constancia de No Multa</span>
              <span class="block text-xs text-gray-500">{{ generandoConstancia ? 'Generando…' : 'Descárgala en PDF' }}</span>
            </span>
            <svg class="w-5 h-5 shrink-0 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
            </svg>
          </button>

          <router-link
            :to="{ name: 'portal-ingresos' }"
            class="flex items-center gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm hover:border-indigo-300 transition-colors"
          >
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700">
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
            </span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-gray-900">Mis ingresos</span>
              <span class="block text-xs text-gray-500">Las veces que registraste tu entrada</span>
            </span>
            <svg class="w-5 h-5 shrink-0 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
            </svg>
          </router-link>

          <button
            type="button"
            class="flex w-full items-center justify-center gap-2 rounded-2xl border border-red-100 bg-white p-3.5 text-sm font-semibold text-red-600 shadow-sm hover:bg-red-50 transition-colors"
            @click="cerrarSesion"
          >
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
            </svg>
            Cerrar sesión
          </button>
        </div>
      </div>
    </div>

    <DialogoConfirmacion
      :abierto="confirmandoConstancia"
      titulo="¿Generar Constancia de No Multa?"
      confirmar="Sí, descargar"
      @confirmar="generarConstancia"
      @cancelar="confirmandoConstancia = false"
    >
      <p>Se descargará un PDF con tu constancia. ¿Continuar?</p>
    </DialogoConfirmacion>
  </PortalLayout>
</template>
