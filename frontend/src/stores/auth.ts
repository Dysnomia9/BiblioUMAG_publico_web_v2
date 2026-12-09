import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '@/services/api'
import type { Staff } from '@/types'
import { recordarSede } from '@/utils/sedes'

export const useAuthStore = defineStore('auth', () => {
  const staff = ref<Staff | null>(null)
  const token = ref<string | null>(localStorage.getItem('token'))
  // Evita repetir la validación contra /auth/me en cada navegación dentro de
  // la misma sesión del SPA. Pasados unos minutos se vuelven a pedir los permisos
  // por detrás (sin esperar): si cambian los del rol, o se agrega uno nuevo, se ven
  // sin tener que recargar la página.
  const validated = ref(false)
  let validadoEn = 0
  const REFRESCAR_PERMISOS_MS = 5 * 60 * 1000

  const permisos = computed(() => new Set(staff.value?.permisos ?? []))

  /**
   * Solo decide qué se muestra: el backend vuelve a verificar cada permiso en
   * cada request (middleware 'permiso'), así que ocultar un botón no es la
   * protección real.
   */
  function puede(permiso: string): boolean {
    return permisos.value.has(permiso)
  }

  function puedeAlguno(requeridos: string | string[] | undefined): boolean {
    if (!requeridos || (Array.isArray(requeridos) && requeridos.length === 0)) return true
    return (Array.isArray(requeridos) ? requeridos : [requeridos]).some(puede)
  }

  /**
   * Guarda la sesión que emitió el login (LoginView.vue: correo, Google o LDAP).
   * staff se completa en la próxima validar()/GET /auth/me.
   */
  function establecerToken(nuevoToken: string) {
    token.value = nuevoToken
    validated.value = false
    localStorage.setItem('token', nuevoToken)
  }

  /** El lugar donde trabaja en esta sesión: lo que registre desde ahora queda con esa sede. */
  async function cambiarSede(sede: string) {
    const { data } = await api.patch<{ sede: string }>('/auth/sede', { sede })
    if (staff.value) staff.value = { ...staff.value, sede: data.sede }
    recordarSede(data.sede)
  }

  async function logout() {
    try {
      await api.post('/auth/logout')
    } finally {
      token.value = null
      staff.value = null
      validated.value = false
      localStorage.removeItem('token')
    }
  }

  /**
   * Confirma contra el backend que el token guardado en localStorage sigue
   * siendo válido, y de paso trae los permisos vigentes del rol. Devuelve false
   * solo cuando el backend responde 401 explícitamente: si la API no responde
   * (caída/desconexión) se deja pasar la navegación para que la vista muestre
   * el ApiErrorBanner en vez de expulsar al usuario.
   */
  async function validar(): Promise<boolean> {
    if (!token.value) return false
    if (validated.value) {
      if (Date.now() - validadoEn > REFRESCAR_PERMISOS_MS) {
        validadoEn = Date.now()
        api.get<Staff>('/auth/me').then(({ data }) => (staff.value = data), () => {})
      }
      return true
    }

    try {
      const { data } = await api.get<Staff>('/auth/me')
      staff.value = data
      validated.value = true
      validadoEn = Date.now()
      return true
    } catch (e: any) {
      if (e?.response?.status === 401) {
        // Se borra el token, no basta con devolver false: si queda guardado, el
        // router rebota sin fin entre el login y el panel.
        token.value = null
        staff.value = null
        validated.value = false
        localStorage.removeItem('token')
        return false
      }
      return true
    }
  }

  return { staff, token, permisos, puede, puedeAlguno, establecerToken, cambiarSede, logout, validar }
})
