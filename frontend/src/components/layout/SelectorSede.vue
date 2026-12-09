<script setup lang="ts">
import { ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { mensajeDeError, useToast } from '@/composables/useToast'
import { SEDES, ultimaSede } from '@/utils/sedes'
import Modal from '@/components/ui/Modal.vue'

/**
 * Elegir el lugar donde se trabaja. Al entrar es obligatorio (no se cierra sin elegir);
 * desde la barra superior se abre para cambiarlo.
 */
const props = defineProps<{ abierto: boolean; obligatorio?: boolean }>()
const emit = defineEmits<{ cerrar: [] }>()

const auth = useAuthStore()
const toast = useToast()
const elegida = ref<string | null>(null)
const guardando = ref(false)

watch(
  () => props.abierto,
  (abierto) => {
    if (abierto) elegida.value = auth.staff?.sede ?? ultimaSede()
  },
  { immediate: true },
)

async function confirmar() {
  if (!elegida.value) return
  if (elegida.value === auth.staff?.sede) {
    emit('cerrar')
    return
  }
  guardando.value = true
  try {
    await auth.cambiarSede(elegida.value)
    toast.success(`Estás trabajando en ${SEDES.find((s) => s.clave === elegida.value)?.nombre}`)
    emit('cerrar')
  } catch (e) {
    toast.error(mensajeDeError(e, 'No se pudo guardar el lugar de trabajo'))
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <Modal
    :abierto="abierto"
    titulo="¿Dónde estás trabajando?"
    descripcion="Lo que registres (entradas, préstamos, reservas) quedará con este lugar y los reportes se filtran por él."
    ancho="md"
    destacado
    :bloqueado="obligatorio || guardando"
    :cerrar-al-clic-afuera="!obligatorio"
    @cerrar="emit('cerrar')"
  >
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Lugar de trabajo">
      <button
        v-for="sede in SEDES"
        :key="sede.clave"
        type="button"
        role="radio"
        :aria-checked="elegida === sede.clave"
        class="flex items-center gap-2.5 rounded-xl border-2 px-3 py-2.5 text-left transition-colors"
        :class="elegida === sede.clave ? 'border-indigo-600 bg-indigo-50/60' : 'border-gray-200 hover:border-gray-300'"
        @click="elegida = sede.clave"
        @dblclick="confirmar"
      >
        <span
          class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
          :class="elegida === sede.clave ? 'bg-indigo-600 text-white' : 'bg-indigo-50 text-indigo-700'"
          aria-hidden="true"
        >
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" /></svg>
        </span>
        <span class="text-sm font-semibold" :class="elegida === sede.clave ? 'text-indigo-700' : 'text-gray-900'">{{ sede.nombre }}</span>
      </button>
    </div>
    <template #pie>
      <button
        v-if="!obligatorio"
        type="button"
        class="flex-1 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-gray-800 shadow-sm transition-colors hover:bg-gray-100"
        :disabled="guardando"
        @click="emit('cerrar')"
      >
        Cancelar
      </button>
      <button
        type="button"
        class="flex-1 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-indigo-700 disabled:opacity-60"
        :disabled="!elegida || guardando"
        @click="confirmar"
      >
        {{ guardando ? 'Guardando…' : 'Confirmar lugar' }}
      </button>
    </template>
  </Modal>
</template>
