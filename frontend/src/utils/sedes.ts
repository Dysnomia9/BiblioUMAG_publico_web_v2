/** Lugares de trabajo del personal: los mismos de App\Support\Sedes en el backend. */
export const SEDES = [
  { clave: 'campus_central', nombre: 'Biblioteca Campus Central' },
  { clave: 'hcm', nombre: 'Biblioteca HCM' },
  { clave: 'instituto_patagonia', nombre: 'Biblioteca Instituto de la Patagonia' },
  { clave: 'puerto_natales', nombre: 'Biblioteca Puerto Natales' },
  { clave: 'puerto_williams', nombre: 'Campus Puerto Williams' },
  { clave: 'cadi', nombre: 'CADI' },
] as const

/** Valor del filtro de reportes para lo registrado sin sede (lo anterior a las sedes). */
export const SIN_SEDE = 'sin_sede'

export type ClaveSede = (typeof SEDES)[number]['clave']

/** «Campus Central» para 'campus_central'; null sin sede (registros anteriores o del portal). */
export function nombreSede(clave: string | null | undefined): string | null {
  return SEDES.find((s) => s.clave === clave)?.nombre ?? null
}

const CLAVE_ULTIMA = 'sede-ultima'

/** La última sede elegida en este computador, para dejarla marcada al volver a entrar. */
export function ultimaSede(): string | null {
  try {
    return localStorage.getItem(CLAVE_ULTIMA)
  } catch {
    return null
  }
}

export function recordarSede(clave: string) {
  try {
    localStorage.setItem(CLAVE_ULTIMA, clave)
  } catch {
    // Sin almacenamiento: la próxima vez no queda marcada, pero se elige igual.
  }
}
