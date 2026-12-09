<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import StaffLayout from '@/components/layout/StaffLayout.vue'
import ApiErrorBanner from '@/components/ApiErrorBanner.vue'
import DialogoConfirmacion from '@/components/ui/DialogoConfirmacion.vue'
import GraficoColumnas from '@/components/reportes/GraficoColumnas.vue'
import BarrasRanking from '@/components/reportes/BarrasRanking.vue'
import SeccionReporte from '@/components/reportes/SeccionReporte.vue'
import FondoReportes from '@/components/reportes/FondoReportes.vue'
import BarraApilada from '@/components/reportes/BarraApilada.vue'
import TablaReporte from '@/components/reportes/TablaReporte.vue'
import Heatmap from '@/components/reportes/Heatmap.vue'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { SEDES, nombreSede } from '@/utils/sedes'
import { useToast } from '@/composables/useToast'
import { useTema } from '@/composables/useTema'
import { descargarExcel } from '@/utils/excel'
import { construirCsv, descargarCsv } from '@/utils/csv'
import { diaIso, textoHorarioSemana } from '@/utils/horario'
import type { Periodo, ReporteOpciones, ReporteResumen, ReporteTab, SerieItem } from '@/types'

const toast = useToast()
const apiError = ref(false)

const tab = ref<ReporteTab>('prestamos')
const periodo = ref<Periodo>('mes')
const vista = ref<'grafico' | 'tabla'>('grafico')
const hoy = new Date().toLocaleDateString('sv-SE')
// Fecha de referencia: el reporte muestra el día, semana, mes, semestre o año que la contiene.
const fecha = ref(hoy)

const auth = useAuthStore()

const filtros = reactive({
  // Parte en el lugar donde se está trabajando; «Todas las sedes» incluye lo anterior a las sedes.
  sede: auth.staff?.sede ?? '',
  carrera: '',
  anio_ingreso: '',
  sexo: '',
  tipo_usuario: '',
  // Solo en la pestaña Préstamos: bibliografico | en_sala | recursos_apoyo | interbibliotecario | sin_rut.
  tipo_prestamo: '',
  recurso: '',
  // Préstamos y material más prestado: id del tipo de material (libro, tesis, juego…).
  tipo_material: '',
})

const opciones = ref<ReporteOpciones>({ carreras: [], aniosIngreso: [], sexos: [], tiposUsuario: ['estudiante', 'docente', 'funcionario'], recursos: { libro: 'Material de la colección' }, tiposMaterial: [] })

const resumenVacio: ReporteResumen = {
  rango: { desde: hoy, hasta: hoy },
  total: 0,
  totalAnterior: 0,
  promedioPorPeriodo: 0,
  categoriaMasFrecuente: '—',
  horarioPico: null,
  horario: {},
  serie: [],
  porCarrera: [],
  porSexo: [],
  porAnioIngreso: [],
  porTipoUsuario: [],
  porHora: [],
  porTipoPrestamo: [],
  porRecurso: [],
  porTipoMaterial: [],
  porSala: [],
  porSalaDetalle: [],
  porLibro: [],
  porHoraPorSala: [],
  interbibliotecario: null,
}

const resumen = ref<ReporteResumen>({ ...resumenVacio })
const cargando = ref(true)

const TABS: { id: ReporteTab; label: string; d: string }[] = [
  { id: 'prestamos', label: 'Préstamos', d: 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25' },
  { id: 'ingresos', label: 'Ingresos', d: 'M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75' },
  { id: 'logias', label: 'Uso de salas', d: 'M5.25 21V4.5A1.5 1.5 0 016.75 3h10.5a1.5 1.5 0 011.5 1.5V21M3 21h18M14.25 12h.008v.008h-.008V12z' },
  { id: 'libros', label: 'Material más prestado', d: 'M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.562.562 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z' },
]

const PERIODOS: { id: Periodo; label: string }[] = [
  { id: 'dia', label: 'Día' },
  { id: 'semana', label: 'Semana' },
  { id: 'mes', label: 'Mes' },
  { id: 'semestre', label: 'Semestre' },
  { id: 'anio', label: 'Año' },
]

const { oscuro } = useTema()

// Los tres colores de las series, validados contra daltonismo y contraste en cada modo.
const INDIGO = computed(() => (oscuro.value ? '#7A78EE' : '#4F46E5'))
const DORADO = '#B5883F'
const VERDE_AZULADO = computed(() => (oscuro.value ? '#0FA090' : '#0D9488'))
const PIZARRA = '#3F5F8A'
// La primera barra del ranking resalta más oscura en modo claro y más clara en oscuro;
// las columnas suaves (fines de semana, horas que no son pico) quedan apagadas en oscuro.
// Columnas del período: las normales en un índigo medio y la del máximo en el fuerte.
const INDIGO_COLUMNA = computed(() => (oscuro.value ? '#5650C9' : '#7F78EE'))
const INDIGO_PICO = computed(() => (oscuro.value ? '#A5B4FC' : '#4338CA'))
const INDIGO_DESTACADO = computed(() => (oscuro.value ? '#818CF8' : '#3730A3'))
const INDIGO_SUAVE = computed(() => (oscuro.value ? '#34378a' : '#C7D2FE'))
const DORADO_DESTACADO = computed(() => (oscuro.value ? '#D6B67C' : '#8A6A3B'))
const DORADO_SUAVE = computed(() => (oscuro.value ? '#5c4f3b' : '#EADFC9'))

const UNIDAD: Record<ReporteTab, { plural: string; titulo: string; quien: string }> = {
  prestamos: { plural: 'préstamos', titulo: 'Préstamos', quien: 'pidió el préstamo' },
  ingresos: { plural: 'ingresos', titulo: 'Ingresos', quien: 'ingresó' },
  logias: { plural: 'usos', titulo: 'Usos confirmados', quien: 'usó la sala' },
  libros: { plural: 'préstamos', titulo: 'Préstamos de material', quien: 'pidió el material' },
}
const unidad = computed(() => UNIDAD[tab.value])

const DEL_PERIODO: Record<Periodo, string> = { dia: 'del día', semana: 'de la semana', mes: 'del mes', semestre: 'del semestre', anio: 'del año' }
const SUBUNIDAD: Record<Periodo, string> = { dia: 'hora', semana: 'día', mes: 'semana', semestre: 'mes', anio: 'mes' }
const MAYOR_SUBUNIDAD: Record<Periodo, string> = { dia: 'la hora', semana: 'el día', mes: 'la semana', semestre: 'el mes', anio: 'el mes' }
const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']
// sin_rut: libros usados y dejados en la mesa sin préstamo (no hay persona).
const NOMBRES_TIPO: Record<string, string> = { estudiante: 'Estudiantes', docente: 'Docentes', funcionario: 'Funcionarios', sin_rut: 'Sin RUT (uso en sala)' }
const COLORES_TIPO = computed<Record<string, string>>(() => ({ estudiante: INDIGO.value, funcionario: DORADO, docente: VERDE_AZULADO.value, sin_rut: PIZARRA }))
const COLORES_SEXO = computed<Record<string, string>>(() => ({ Femenino: INDIGO.value, Masculino: DORADO }))
// En el gráfico la colección va partida en lo que se llevan y lo que leen en la biblioteca.
// «Sin RUT»: libros que alguien usó y dejó en la mesa sin pedirlos, pistoleados en el mesón.
const NOMBRES_TIPO_PRESTAMO: Record<string, string> = { bibliografico: 'Colección a domicilio', en_sala: 'Colección en sala', recursos_apoyo: 'Recursos de apoyo', sin_rut: 'Sin RUT (dejado en la mesa)' }
const COLORES_TIPO_PRESTAMO = computed<Record<string, string>>(() => ({ bibliografico: INDIGO.value, en_sala: VERDE_AZULADO.value, recursos_apoyo: DORADO, sin_rut: PIZARRA }))
// En el filtro, «Colección» es toda (a domicilio y en sala) y «Uso en sala» solo lo leído aquí.
// «Interbibliotecario»: lo que otra biblioteca nos prestó (a domicilio o en sala), también lo que ya volvió a ella.
const FILTROS_TIPO_PRESTAMO: Record<string, string> = { bibliografico: 'Colección (catálogo)', en_sala: 'Uso en sala', recursos_apoyo: 'Recursos de apoyo', interbibliotecario: 'Interbibliotecario', sin_rut: 'Sin RUT' }
// Cada categoría de recurso de apoyo (bicicletas…), con el nombre del catálogo; el material
// de la colección ya llega con el nombre de su tipo (Libro, Tesis, Juego educativo…).
const NOMBRES_RECURSO = computed(() => opciones.value.recursos)
const conNombres = (datos: SerieItem[], nombres: Record<string, string>) => datos.map((d) => ({ ...d, label: nombres[d.label] ?? d.label }))

const capital = (texto: string) => texto.charAt(0).toUpperCase() + texto.slice(1)
const fechaLocal = (iso: string) => new Date(`${iso}T12:00:00`)
const porcentaje = (valor: number, total: number) => (total ? Math.round((valor / total) * 100) : 0)

const VISTAS = [
  { id: 'grafico' as const, label: 'Gráfico', d: 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z' },
  { id: 'tabla' as const, label: 'Tabla', d: 'M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 01-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0112 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25m-17.25 0h7.5c.621 0 1.125.504 1.125 1.125M3.375 8.25c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125m17.25-3.75h-7.5c-.621 0-1.125.504-1.125 1.125m8.625-1.125c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125M12 10.875v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 10.875c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125M13.125 12h7.5m-7.5 0c-.621 0-1.125.504-1.125 1.125M20.625 12c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h7.5M12 14.625v-1.5m0 1.5c0 .621-.504 1.125-1.125 1.125M12 14.625c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125m0 1.5v-1.5m0 0c0-.621.504-1.125 1.125-1.125m0 0h7.5' },
]

// Al cambiar de lugar de trabajo (botón «SEDE:» de la barra), el reporte lo sigue.
watch(() => auth.staff?.sede, (sede) => {
  if (sede) filtros.sede = sede
})

const filtrosPildora = computed(() => [
  { campo: 'sede' as const, nombre: 'Sede', todos: 'Todas las sedes', valores: SEDES.map((x) => ({ valor: x.clave as string, texto: x.nombre as string })) },
  ...(['prestamos', 'libros'].includes(tab.value)
    ? [{ campo: 'tipo_prestamo' as const, nombre: 'Préstamo', todos: 'Todos', valores: Object.entries(FILTROS_TIPO_PRESTAMO).map(([valor, texto]) => ({ valor, texto })) }]
    : []),
  ...(['prestamos', 'libros'].includes(tab.value) && filtros.tipo_prestamo === 'recursos_apoyo'
    ? [{ campo: 'recurso' as const, nombre: 'Recurso', todos: 'Todos', valores: Object.entries(opciones.value.recursos).filter(([clave]) => clave !== 'libro').map(([valor, texto]) => ({ valor, texto })) }]
    : []),
  { campo: 'carrera' as const, nombre: 'Carrera', todos: 'Todas', valores: opciones.value.carreras.map((c) => ({ valor: c, texto: c })) },
  { campo: 'anio_ingreso' as const, nombre: 'Ingreso', todos: 'Todos', valores: opciones.value.aniosIngreso.map((a) => ({ valor: String(a), texto: String(a) })) },
  { campo: 'sexo' as const, nombre: 'Sexo', todos: 'Todos', valores: opciones.value.sexos.map((x) => ({ valor: x, texto: x })) },
].filter((f) => !soloSinCarrera.value || (f.campo !== 'carrera' && f.campo !== 'anio_ingreso')))

// «Quiénes»: para acreditación se piden los números de estudiantes, docentes y funcionarios por
// separado. Los externos y visitas solo están en Ingresos (para prestar o reservar hay que estar registrado).
const QUIENES: Record<string, string> = {
  '': 'Todos',
  estudiante: 'Estudiantes',
  docente: 'Docentes',
  funcionario: 'Funcionarios',
  docente_funcionario: 'Docentes y funcionarios',
  externo: 'Externos y visitas',
}
const opcionesQuienes = computed(() =>
  Object.entries(QUIENES)
    .filter(([valor]) => valor !== 'externo' || tab.value === 'ingresos')
    .map(([valor, texto]) => ({ valor, texto })),
)
// Docentes, funcionarios y externos no tienen carrera ni año de ingreso: esos filtros no aplican.
const soloSinCarrera = computed(() => ['docente', 'funcionario', 'docente_funcionario', 'externo'].includes(filtros.tipo_usuario))
watch(soloSinCarrera, (sinCarrera) => {
  if (!sinCarrera) return
  filtros.carrera = ''
  filtros.anio_ingreso = ''
})
// «Externos y visitas» no existe fuera de Ingresos: al cambiar de pestaña vuelve a «Todos».
watch(tab, (t) => {
  if (t !== 'ingresos' && filtros.tipo_usuario === 'externo') filtros.tipo_usuario = ''
})
watch(() => filtros.tipo_prestamo, (tipo) => {
  if (tipo === 'recursos_apoyo') filtros.tipo_material = ''
  else filtros.recurso = ''
})

// Botones de tipo de material: «Todo» y cada tipo, con Libro y Juego educativo primero (los más consultados).
const mostrarMaterial = computed(() => ['prestamos', 'libros'].includes(tab.value) && filtros.tipo_prestamo !== 'recursos_apoyo')
const opcionesMaterial = computed(() => {
  const primeros = ['Libro', 'Juego educativo']
  const peso = (nombre: string) => (primeros.includes(nombre) ? primeros.indexOf(nombre) : primeros.length)
  const tipos = [...opciones.value.tiposMaterial].sort((a, b) => peso(a.nombre) - peso(b.nombre) || a.nombre.localeCompare(b.nombre, 'es'))
  return [{ valor: '', texto: 'Todo' }, ...tipos.map((t) => ({ valor: String(t.id), texto: t.nombre }))]
})

const etiquetaPeriodo = computed(() => {
  const desde = fechaLocal(resumen.value.rango.desde)
  const hasta = fechaLocal(resumen.value.rango.hasta)
  switch (periodo.value) {
    case 'dia':
      return capital(desde.toLocaleDateString('es-CL', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }))
    case 'semana':
      return `Semana del ${desde.getDate()} ${MESES[desde.getMonth()].slice(0, 3)} al ${hasta.getDate()} ${MESES[hasta.getMonth()].slice(0, 3)} ${hasta.getFullYear()}`
    case 'semestre':
      return `${desde.getMonth() < 6 ? '1er' : '2º'} semestre ${desde.getFullYear()}`
    case 'anio':
      return String(desde.getFullYear())
    default:
      return `${capital(MESES[desde.getMonth()])} ${desde.getFullYear()}`
  }
})

const etiquetaAnterior = computed(() => {
  const desde = fechaLocal(resumen.value.rango.desde)
  switch (periodo.value) {
    case 'dia':
      return 'el día anterior'
    case 'semana':
      return 'la semana anterior'
    case 'semestre':
      return 'el semestre anterior'
    case 'anio':
      return String(desde.getFullYear() - 1)
    default:
      return MESES[(desde.getMonth() + 11) % 12]
  }
})

function moverPeriodo(paso: -1 | 1) {
  const f = fechaLocal(fecha.value)
  if (periodo.value === 'dia') f.setDate(f.getDate() + paso)
  else if (periodo.value === 'semana') f.setDate(f.getDate() + 7 * paso)
  else {
    f.setDate(1)
    f.setMonth(f.getMonth() + paso * (periodo.value === 'semestre' ? 6 : periodo.value === 'anio' ? 12 : 1))
  }
  fecha.value = f.toLocaleDateString('sv-SE')
}
const hayPeriodoSiguiente = computed(() => resumen.value.rango.hasta < hoy)

async function cargarOpciones() {
  try {
    const { data } = await api.get<ReporteOpciones>('/reportes/opciones')
    opciones.value = data
  } catch {
    apiError.value = true
  }
}

async function cargarResumen() {
  cargando.value = true
  try {
    const { data } = await api.get<ReporteResumen>('/reportes/resumen', {
      params: {
        tab: tab.value,
        periodo: periodo.value,
        fecha: fecha.value,
        sede: filtros.sede || undefined,
        carrera: filtros.carrera || undefined,
        anio_ingreso: filtros.anio_ingreso || undefined,
        sexo: filtros.sexo || undefined,
        tipo_usuario: filtros.tipo_usuario || undefined,
        tipo_prestamo: (['prestamos', 'libros'].includes(tab.value) && filtros.tipo_prestamo) || undefined,
        recurso: (['prestamos', 'libros'].includes(tab.value) && filtros.tipo_prestamo === 'recursos_apoyo' && filtros.recurso) || undefined,
        tipo_material: ((tab.value === 'prestamos' || tab.value === 'libros') && filtros.tipo_material) || undefined,
      },
    })
    resumen.value = data
    apiError.value = false
  } catch {
    apiError.value = true
    resumen.value = { ...resumenVacio }
  } finally {
    cargando.value = false
  }
}

onMounted(async () => {
  await cargarOpciones()
  await cargarResumen()
})

watch([tab, periodo, fecha, filtros], cargarResumen, { deep: true })

// --- Indicadores ---
const diferencia = computed(() => resumen.value.total - resumen.value.totalAnterior)
// En Uso de salas, carrera, tipo, sexo y año de ingreso cuentan a cada integrante (no solo a
// quien reservó): sus porcentajes van sobre las personas, no sobre las reservas.
const totalPersonas = computed(() => resumen.value.personas ?? resumen.value.total)
// En Préstamos, el ranking de títulos es solo de la colección: sus porcentajes, sobre esos préstamos.
const prestamosDeColeccion = computed(() => resumen.value.porLibro.reduce((suma, d) => suma + d.value, 0))
const prestamosDeRecursos = computed(() => (resumen.value.porEquipo ?? []).reduce((suma, d) => suma + d.value, 0))
const rankingMaterial = computed(() => [...resumen.value.porLibro, ...(resumen.value.porEquipo ?? [])].sort((a, b) => b.value - a.value || a.label.localeCompare(b.label, 'es')))
// El préstamo interbibliotecario se muestra si hubo movimiento en el período o se está filtrando por él.
const interbibliotecario = computed(() => resumen.value.interbibliotecario ?? null)
const verInterbibliotecario = computed(() => {
  const i = interbibliotecario.value
  return !!i && (i.recibidos + i.devueltos + i.prestamos > 0 || filtros.tipo_prestamo === 'interbibliotecario')
})

const destacado = computed(() => {
  const r = resumen.value
  if (tab.value === 'logias') return { titulo: 'Sala más usada', item: r.porSala[0] ?? null }
  if (tab.value === 'libros') return { titulo: 'Material más prestado', item: rankingMaterial.value[0] ?? null }
  return { titulo: `Carrera con más ${unidad.value.plural}`, item: r.porCarrera[0] ?? null }
})

/** Acorta nombres largos de carrera para la tarjeta (el nombre completo queda en el título). */
function abreviar(texto: string) {
  if (texto.length <= 18) return texto
  return texto
    .replace(/^Medicina /, 'Med. ')
    .replace(/^Ingeniería /, 'Ing. ')
    .replace(/^Pedagogía /, 'Ped. ')
    .replace(/ en Educación /, ' en Ed. ')
}

// --- Gráficos ---
const etiquetaHora = (label: string) => label.replace('h', '')
// Las horas del reloj que toca el horario de mayor uso: «15:00–17:00» son las 15 y 16; en salas
// puede ser «16:30–18:30», que toca las 16, 17 y 18.
const horasPico = computed(() => {
  const pico = resumen.value.horarioPico
  if (!pico) return []
  const [desde] = pico.desde.split(':').map(Number)
  const [hasta, minutos] = pico.hasta.split(':').map(Number)
  const ultima = minutos > 0 ? hasta : hasta - 1
  return Array.from({ length: Math.max(1, ultima - desde + 1) }, (_, i) => `${String(desde + i).padStart(2, '0')}h`)
})
// En el reporte de un día, el horario de ese día; en los demás, el de la semana.
const horarioDelDia = computed(() => resumen.value.horario[diaIso(fechaLocal(resumen.value.rango.desde))] ?? null)
const diaSinAtencion = computed(() => periodo.value === 'dia' && Object.keys(resumen.value.horario).length > 0 && !horarioDelDia.value)
const textoHorario = computed(() => {
  if (!Object.keys(resumen.value.horario).length) return ''
  if (periodo.value !== 'dia') return textoHorarioSemana(resumen.value.horario)
  return horarioDelDia.value ? `Atención de ${horarioDelDia.value[0]} a ${horarioDelDia.value[1]}` : 'Sin atención este día'
})
const serieTieneFinesDeSemana = computed(() => resumen.value.serie.some((d) => d.finDeSemana))
const serieTieneDiasCerrados = computed(() => resumen.value.serie.some((d) => d.cerrado))

// --- Vista tabla ---
type Agrupacion = { id: string; label: string; color: string; datos: SerieItem[]; columna: string; ordenPropio?: boolean; porPersona?: boolean }

function etiquetaTramo(label: string) {
  if (periodo.value === 'mes') return `${label} ${MESES[fechaLocal(resumen.value.rango.desde).getMonth()].slice(0, 3)}`
  return capital(label)
}

const agrupaciones = computed<Agrupacion[]>(() => {
  const r = resumen.value
  const porPersona = tab.value === 'logias'
  const lista: Agrupacion[] = [
    { id: 'carrera', label: 'Carrera', color: INDIGO.value, datos: r.porCarrera, columna: 'Carrera', porPersona },
    {
      id: 'tipo',
      label: 'Tipo de usuario',
      color: PIZARRA,
      datos: r.porTipoUsuario.map((d) => ({ ...d, label: NOMBRES_TIPO[d.label] ?? d.label })),
      columna: 'Tipo de usuario',
      porPersona,
    },
    { id: 'sexo', label: 'Sexo', color: DORADO, datos: r.porSexo, columna: 'Sexo', porPersona },
    { id: 'anio', label: 'Año de ingreso', color: VERDE_AZULADO.value, datos: r.porAnioIngreso, columna: 'Año de ingreso', ordenPropio: true, porPersona },
    {
      id: 'hora',
      label: 'Hora del día',
      color: DORADO,
      datos: r.porHora.map((d) => ({ ...d, label: `${etiquetaHora(d.label)}:00` })),
      columna: 'Hora',
      ordenPropio: true,
    },
  ]
  if (periodo.value !== 'dia') {
    const nombre = capital(SUBUNIDAD[periodo.value])
    lista.push({ id: 'serie', label: nombre, color: INDIGO.value, datos: r.serie.map((d) => ({ label: etiquetaTramo(d.label), value: d.value })), columna: nombre, ordenPropio: true })
  }
  if (tab.value === 'prestamos') {
    lista.unshift(
      { id: 'tipoPrestamo', label: 'Tipo de préstamo', color: PIZARRA, datos: conNombres(r.porTipoPrestamo, NOMBRES_TIPO_PRESTAMO), columna: 'Tipo de préstamo' },
      { id: 'tipoMaterial', label: 'Tipo de material', color: INDIGO.value, datos: r.porTipoMaterial, columna: 'Tipo de material' },
      { id: 'recurso', label: 'Recurso', color: DORADO, datos: conNombres(r.porRecurso, NOMBRES_RECURSO.value), columna: 'Recurso' },
      { id: 'libro', label: 'Título', color: INDIGO.value, datos: r.porLibro, columna: 'Título' },
      { id: 'equipo', label: 'Recurso de apoyo', color: DORADO, datos: r.porEquipo ?? [], columna: 'Recurso de apoyo' },
    )
  }
  if (tab.value === 'logias') lista.push({ id: 'sala', label: 'Sala', color: DORADO, datos: r.porSala, columna: 'Sala' })
  if (tab.value === 'libros') {
    lista.push(
      { id: 'tipoMaterial', label: 'Tipo de material', color: DORADO, datos: r.porTipoMaterial, columna: 'Tipo de material' },
      { id: 'recurso', label: 'Categoría de recurso', color: DORADO, datos: conNombres(r.porRecurso, NOMBRES_RECURSO.value), columna: 'Categoría de recurso' },
      { id: 'libro', label: 'Material o recurso', color: INDIGO.value, datos: rankingMaterial.value, columna: 'Material o recurso' },
      { id: 'equipo', label: 'Recurso de apoyo', color: DORADO, datos: r.porEquipo ?? [], columna: 'Recurso de apoyo' },
    )
  }
  return lista
})

const agrupacionId = ref('carrera')
const agrupacion = computed(() => agrupaciones.value.find((a) => a.id === agrupacionId.value) ?? agrupaciones.value[0])
/** Sobre qué total va el porcentaje de una agrupación, y cómo se llama lo que cuenta. */
const totalDe = (a: Agrupacion) => (a.porPersona ? totalPersonas.value : resumen.value.total)
const unidadDe = (a: Agrupacion) => (a.porPersona ? 'Personas' : capital(unidad.value.plural))
const tituloTabla = computed(() => `${agrupacion.value.porPersona ? 'Personas' : unidad.value.titulo} por ${agrupacion.value.label.toLowerCase()}`)
const subtituloTabla = computed(() => {
  const filas = agrupacion.value.datos.length
  return `${filas} ${filas === 1 ? 'fila' : 'filas'} · haz clic en un encabezado para ordenar`
})

const confirmandoTabla = ref(false)
const exportandoTabla = ref(false)

async function exportarTabla() {
  const a = agrupacion.value
  exportandoTabla.value = true
  try {
    await descargarExcel(`reporte-${tab.value}-${a.id}-${resumen.value.rango.desde}.xlsx`, [
      {
        titulo: tituloTabla.value,
        columnas: [a.columna, unidadDe(a), '% del total'],
        filas: a.datos.map((d) => [d.label, d.value, porcentaje(d.value, totalDe(a))]),
      },
    ])
    toast.success('Tabla exportada')
  } catch {
    toast.error('No se pudo generar el archivo Excel')
  } finally {
    exportandoTabla.value = false
    confirmandoTabla.value = false
  }
}

// --- Exportar el reporte completo ---
const menuExportar = ref(false)
const formatoExportar = ref<'excel' | 'csv' | null>(null)
const exportando = ref(false)

/** «12,5 h» de los minutos de uso de una sala. */
const horasDeUso = (minutos: number) => `${(minutos / 60).toLocaleString('es-CL', { maximumFractionDigits: 1 })} h`
/** Asistencia entre resultados conocidos; las reservas pendientes no entran al porcentaje. */
const asistencia = (s: { presentes: number; no_llegaron: number }) => (s.presentes + s.no_llegaron ? Math.round((s.presentes / (s.presentes + s.no_llegaron)) * 100) : 0)

const descripcionFiltros = computed(() => {
  const partes: string[] = []
  if (filtros.sede) partes.push(`sede ${nombreSede(filtros.sede)}`)
  if (['prestamos', 'libros'].includes(tab.value) && filtros.tipo_prestamo) partes.push(`préstamo ${FILTROS_TIPO_PRESTAMO[filtros.tipo_prestamo].toLowerCase()}`)
  if (['prestamos', 'libros'].includes(tab.value) && filtros.tipo_prestamo === 'recursos_apoyo' && filtros.recurso) partes.push(`recurso "${opciones.value.recursos[filtros.recurso] ?? filtros.recurso}"`)
  if ((tab.value === 'prestamos' || tab.value === 'libros') && filtros.tipo_material) {
    const tipo = opciones.value.tiposMaterial.find((t) => String(t.id) === filtros.tipo_material)
    if (tipo) partes.push(`material "${tipo.nombre}"`)
  }
  if (filtros.carrera) partes.push(`carrera "${filtros.carrera}"`)
  if (filtros.anio_ingreso) partes.push(`año de ingreso ${filtros.anio_ingreso}`)
  if (filtros.sexo) partes.push(`sexo ${filtros.sexo}`)
  if (filtros.tipo_usuario) partes.push(`solo ${(QUIENES[filtros.tipo_usuario] ?? filtros.tipo_usuario).toLowerCase()}`)
  return partes.length ? partes.join(', ') : 'sin filtros'
})

function pedirExportar(formato: 'excel' | 'csv') {
  menuExportar.value = false
  formatoExportar.value = formato
}

async function confirmarExportar() {
  const formato = formatoExportar.value
  if (!formato) return
  const r = resumen.value
  const tabLabel = TABS.find((t) => t.id === tab.value)?.label ?? tab.value
  const tabla = (titulo: string, columna: string, datos: SerieItem[], total = r.total) => ({
    titulo,
    columnas: [columna, 'Cantidad', '%'],
    filas: datos.map((d) => [d.label, d.value, porcentaje(d.value, total)]),
  })

  const secciones = [
    {
      titulo: 'Resumen del reporte',
      columnas: ['Campo', 'Valor'],
      filas: [
        ['Reporte', tabLabel],
        ['Período', etiquetaPeriodo.value],
        ['Filtros aplicados', descripcionFiltros.value],
        ['Total', r.total],
        ...(tab.value === 'logias' ? [['Personas (todos los integrantes)', r.personas ?? r.total]] : []),
        ...(r.usosSinRut ? [['Sin RUT (libros dejados en la mesa)', r.usosSinRut]] : []),
        ...(r.usosHorizon ? [[`De Horizon (${tab.value === 'ingresos' ? 'puestos de estudio' : 'logias, sin sala'})`, r.usosHorizon]] : []),
        ...(r.interbibliotecario
          ? [
              ['Préstamo interbibliotecario: material recibido', r.interbibliotecario.recibidos],
              ['Préstamo interbibliotecario: devuelto a su biblioteca', r.interbibliotecario.devueltos],
              ['Préstamo interbibliotecario: préstamos a usuarios', r.interbibliotecario.prestamos],
            ]
          : []),
        [`Total ${etiquetaAnterior.value}`, r.totalAnterior],
        ['Horario de mayor uso', r.horarioPico ? `${r.horarioPico.desde}–${r.horarioPico.hasta} (${r.horarioPico.value})` : '—'],
        ['Horario de atención', textoHorario.value || '—'],
      ] as (string | number)[][],
    },
    ...agrupaciones.value.map((a) => tabla(a.porPersona ? `Personas por ${a.label.toLowerCase()}` : `Por ${a.label.toLowerCase()}`, a.columna, a.datos, totalDe(a))),
  ]
  if (r.interbibliotecario?.porBiblioteca.length) {
    secciones.push(tabla('Préstamo interbibliotecario: material recibido por biblioteca', 'Biblioteca', r.interbibliotecario.porBiblioteca, r.interbibliotecario.recibidos))
  }
  if (tab.value === 'logias') {
    secciones.push({
      titulo: 'Detalle por sala',
      columnas: ['Código', 'Sala', 'Programadas', 'Usos confirmados', 'Sin confirmar', 'No llegaron', 'Horas de uso', 'Liberadas antes'],
      filas: r.porSalaDetalle.map((s) => [s.codigo, s.nombre, s.reservas, s.presentes, s.pendientes ?? 0, s.no_llegaron, horasDeUso(s.minutos_uso), s.liberadas]),
    })
    secciones.push({
      titulo: 'Horas por sala',
      columnas: ['Sala y hora', 'Cantidad', '%'],
      filas: r.porHoraPorSala
        .flatMap((fila) => fila.horas.map((h) => ({ label: `${fila.sala} · ${etiquetaHora(h.label)}:00`, value: h.value })))
        .filter((d) => d.value > 0)
        .sort((a, b) => b.value - a.value)
        .map((d) => [d.label, d.value, porcentaje(d.value, r.total)]),
    })
  }

  const nombre = `reporte-${tab.value}-${periodo.value}-${r.rango.desde}`
  exportando.value = true
  try {
    if (formato === 'excel') await descargarExcel(`${nombre}.xlsx`, secciones)
    else descargarCsv(`${nombre}.csv`, construirCsv(secciones))
    toast.success('Reporte exportado')
    formatoExportar.value = null
  } catch {
    toast.error(formato === 'excel' ? 'No se pudo generar el archivo Excel' : 'No se pudo generar el archivo CSV')
  } finally {
    exportando.value = false
  }
}
</script>

<template>
  <StaffLayout>
    <div class="mx-auto max-w-6xl">
      <!-- Caja de título con la textura de Salas y Préstamos: las pestañas van sobre ella, como en el Listado, y los filtros unidos debajo. Las capas se recortan aparte para que el menú de Exportar pueda salir de la caja. -->
      <section class="mb-5 rounded-2xl border border-gray-200 bg-white shadow-md">
        <div class="relative rounded-t-2xl" style="background: linear-gradient(135deg, #2D1B69 0%, #3B28A3 30%, #4338CA 60%, #4F46E5 100%);">
          <FondoReportes />
          <div class="relative flex flex-wrap items-center justify-between gap-3 px-6 pt-4">
            <div>
              <h1 class="font-serif text-2xl font-bold tracking-tight text-white">Reportes</h1>
              <p class="mt-0.5 text-sm text-white/75">Estadísticas de uso de la biblioteca</p>
            </div>
            <div class="relative flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-1 rounded-xl bg-white/15 p-1">
              <button
                v-for="v in VISTAS"
                :key="v.id"
                type="button"
                class="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors"
                :class="vista === v.id ? 'bg-white text-gray-900 shadow-sm' : 'text-white/80 hover:text-white'"
                :aria-pressed="vista === v.id"
                @click="vista = v.id"
              >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="v.d" />
                </svg>
                {{ v.label }}
              </button>
            </div>
            <div class="relative">
              <button
                type="button"
                class="flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-gray-900 shadow-sm transition-colors hover:bg-gray-50"
                :aria-expanded="menuExportar"
                @click="menuExportar = !menuExportar"
              >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                Exportar
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
              </button>
              <template v-if="menuExportar">
                <div class="fixed inset-0 z-10" @click="menuExportar = false"></div>
                <div class="absolute right-0 z-20 mt-2 w-52 rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg">
                  <button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" @click="pedirExportar('excel')">
                    Excel (.xlsx)
                  </button>
                  <button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm text-gray-700 hover:bg-gray-50" @click="pedirExportar('csv')">
                    CSV
                  </button>
                </div>
              </template>
            </div>
          </div>
          </div>
          <div class="relative mt-3 max-w-full overflow-x-auto px-5">
            <div class="flex w-max gap-1">
              <button
                v-for="t in TABS"
                :key="t.id"
                type="button"
                class="flex items-center gap-2 whitespace-nowrap rounded-t-xl px-4 py-2 text-sm font-semibold transition-colors"
                :class="tab === t.id ? 'bg-white text-indigo-700' : 'bg-white/10 text-white hover:bg-white/20'"
                :aria-pressed="tab === t.id"
                @click="tab = t.id"
              >
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" :d="t.d" />
                </svg>
                {{ t.label }}
              </button>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-x-8 gap-y-3 rounded-b-2xl p-4 lg:grid-cols-2">
          <div :class="mostrarMaterial ? 'border-b border-dashed border-gray-200 pb-3' : ''" role="group" aria-label="Quiénes">
            <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-gray-600"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg> Quiénes</p>
            <div class="flex w-fit max-w-full flex-wrap gap-0.5 rounded-xl border border-gray-200 bg-gray-50 p-1">
              <button
                v-for="q in opcionesQuienes"
                :key="q.valor"
                type="button"
                class="rounded-lg px-3 py-1 text-xs font-semibold transition-colors"
                :class="filtros.tipo_usuario === q.valor ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-600 hover:text-gray-900'"
                :aria-pressed="filtros.tipo_usuario === q.valor"
                @click="filtros.tipo_usuario = q.valor"
              >
                {{ q.texto }}
              </button>
            </div>
          </div>

          <div :class="mostrarMaterial ? 'border-b border-dashed border-gray-200 pb-3' : ''" role="group" aria-label="Período">
            <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-gray-600"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg> Período</p>
            <div class="flex flex-wrap items-center gap-2">
              <div class="flex w-fit max-w-full flex-wrap gap-0.5 rounded-xl border border-gray-200 bg-gray-50 p-1">
                <button
                  v-for="p in PERIODOS"
                  :key="p.id"
                  type="button"
                  class="rounded-lg px-3 py-1 text-xs font-semibold transition-colors"
                  :class="periodo === p.id ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-600 hover:text-gray-900'"
                  :aria-pressed="periodo === p.id"
                  @click="periodo = p.id"
                >
                  {{ p.label }}
                </button>
              </div>
              <div class="flex items-center gap-1 rounded-xl border border-gray-200 bg-white p-1">
                <button type="button" class="rounded-md p-1 text-gray-500 hover:bg-gray-100 hover:text-gray-800" aria-label="Período anterior" @click="moverPeriodo(-1)">
                  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
                </button>
                <span class="min-w-[5rem] px-1 text-center text-sm font-semibold text-gray-900">{{ etiquetaPeriodo }}</span>
                <button
                  type="button"
                  class="rounded-md p-1 text-gray-500 hover:bg-gray-100 hover:text-gray-800 disabled:opacity-30 disabled:hover:bg-transparent"
                  aria-label="Período siguiente"
                  :disabled="!hayPeriodoSiguiente"
                  @click="moverPeriodo(1)"
                >
                  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                </button>
              </div>
            </div>
          </div>

          <div v-if="mostrarMaterial" role="group" aria-label="Tipo de material">
            <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-gray-600"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" /></svg> Material</p>
            <div class="flex w-fit max-w-full flex-wrap gap-0.5 rounded-xl border border-gray-200 bg-gray-50 p-1">
              <button
                v-for="m in opcionesMaterial"
                :key="m.valor"
                type="button"
                class="rounded-lg px-3 py-1 text-xs font-semibold transition-colors"
                :class="filtros.tipo_material === m.valor ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-600 hover:text-gray-900'"
                :aria-pressed="filtros.tipo_material === m.valor"
                @click="filtros.tipo_material = m.valor"
              >
                {{ m.texto }}
              </button>
            </div>
          </div>

          <div>
            <p class="mb-1.5 flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-gray-600"><svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3c2.755 0 5.455.232 8.083.678.533.09.917.556.917 1.096v1.044a2.25 2.25 0 01-.659 1.591l-5.432 5.432a2.25 2.25 0 00-.659 1.591v2.927a2.25 2.25 0 01-1.244 2.013L9.75 21v-6.568a2.25 2.25 0 00-.659-1.591L3.659 7.409A2.25 2.25 0 013 5.818V4.774c0-.54.384-1.006.917-1.096A48.32 48.32 0 0112 3z" /></svg> Detalle</p>
            <div class="flex flex-wrap gap-2">
              <label
                v-for="f in filtrosPildora"
                :key="f.campo"
                class="relative inline-flex cursor-pointer items-center gap-1 rounded-lg border border-gray-200 bg-white py-1.5 pl-3 pr-7 text-xs text-gray-500 hover:border-gray-400 focus-within:ring-2 focus-within:ring-indigo-500"
              >
                {{ f.nombre }}:
                <span class="max-w-[9rem] truncate font-semibold text-gray-900">
                  {{ f.valores.find((o) => o.valor === filtros[f.campo])?.texto ?? f.todos }}
                </span>
                <svg class="pointer-events-none absolute right-2 w-3.5 h-3.5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                </svg>
                <select v-model="filtros[f.campo]" class="absolute inset-0 cursor-pointer opacity-0" :aria-label="`Filtrar por ${f.nombre.toLowerCase()}`">
                  <option value="">{{ f.todos }}</option>
                  <option v-for="o in f.valores" :key="o.valor" :value="o.valor">{{ o.texto }}</option>
                </select>
              </label>
            </div>
          </div>
        </div>
      </section>

      <ApiErrorBanner v-if="apiError" />

      <div class="transition-opacity" :class="cargando ? 'opacity-60' : ''">
        <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div class="rounded-xl border border-t-[3px] border-gray-200 bg-white p-4 shadow-sm" :style="{ borderTopColor: INDIGO }">
            <div class="flex items-start justify-between gap-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-gray-600">{{ unidad.titulo }} {{ DEL_PERIODO[periodo] }}</p>
              <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white" :style="{ backgroundColor: INDIGO }">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" /></svg>
              </span>
            </div>
            <p class="mt-1 font-serif text-3xl font-bold tabular-nums text-gray-900">{{ resumen.total }}</p>
            <p v-if="tab === 'logias'" class="text-xs text-gray-500">{{ totalPersonas }} {{ totalPersonas === 1 ? 'persona' : 'personas' }}, contando a los integrantes</p>
            <p v-if="resumen.usosSinRut" class="text-xs text-gray-500">{{ resumen.usosSinRut.toLocaleString('es-CL') }} sin RUT (libros dejados en la mesa)</p>
            <p v-if="resumen.usosHorizon" class="text-xs text-gray-500">
              {{ resumen.usosHorizon.toLocaleString('es-CL') }} de Horizon, antes de BiblioUMAG ({{ tab === 'ingresos' ? 'puestos de estudio' : 'logias, sin sala' }})
            </p>
            <p class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-gray-500">
              <span
                class="inline-flex items-center gap-0.5 rounded-full px-2 font-semibold tabular-nums"
                :class="diferencia > 0 ? 'bg-emerald-50 text-emerald-700' : diferencia < 0 ? 'bg-red-50 text-red-700' : 'bg-gray-100 text-gray-600'"
              >
                <svg v-if="diferencia" class="h-3 w-3" :class="diferencia < 0 ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
                <span class="sr-only">{{ diferencia > 0 ? 'Subió ' : diferencia < 0 ? 'Bajó ' : 'Igual ' }}</span>
                {{ diferencia ? Math.abs(diferencia) : '=' }}
              </span>
              vs. {{ etiquetaAnterior }} ({{ resumen.totalAnterior }})
            </p>
          </div>

          <div class="rounded-xl border border-t-[3px] border-gray-200 bg-white bg-gradient-to-br from-white to-amber-50 p-4 shadow-sm" :style="{ borderTopColor: DORADO }">
            <div class="flex items-start justify-between gap-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-gray-600">{{ destacado.titulo }}</p>
              <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white" :style="{ backgroundColor: DORADO }">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342" /></svg>
              </span>
            </div>
            <p class="mt-1 truncate font-serif text-2xl font-bold text-gray-900" :title="destacado.item?.label">
              {{ destacado.item ? abreviar(destacado.item.label) : '—' }}
            </p>
            <p class="mt-1 text-xs text-gray-500">
              <template v-if="destacado.item"><strong class="font-semibold text-gray-700">{{ destacado.item.value }} {{ unidad.plural }}</strong> · {{ porcentaje(destacado.item.value, resumen.total) }}%</template>
              <template v-else>Sin {{ unidad.plural }} en este período</template>
            </p>
          </div>

          <div class="rounded-xl border border-t-[3px] border-gray-200 bg-white bg-gradient-to-br from-white to-teal-50 p-4 shadow-sm" :style="{ borderTopColor: VERDE_AZULADO }">
            <div class="flex items-start justify-between gap-3">
              <p class="text-[11px] font-bold uppercase tracking-wider text-gray-600">Horario de mayor uso</p>
              <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white" :style="{ backgroundColor: VERDE_AZULADO }">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
              </span>
            </div>
            <p class="mt-1 font-serif text-2xl font-bold tabular-nums text-gray-900">
              {{ resumen.horarioPico ? `${resumen.horarioPico.desde} a ${resumen.horarioPico.hasta}` : '—' }}
            </p>
            <p class="mt-1 text-xs text-gray-500">
              <template v-if="resumen.horarioPico">{{ resumen.horarioPico.value }} de {{ resumen.total }} {{ unidad.plural }}<template v-if="tab === 'logias'"> · más salas ocupadas a la vez</template></template>
              <template v-else>Sin {{ unidad.plural }} en este período</template>
            </p>
          </div>
        </div>
        <div v-if="vista === 'grafico'" class="mb-5 space-y-5">
          <SeccionReporte :titulo="`${unidad.titulo} por ${SUBUNIDAD[periodo]}`">
            <template #subtitulo>
              {{ etiquetaPeriodo }}<template v-if="periodo === 'dia' && textoHorario"> · {{ textoHorario.toLowerCase() }}</template>
              <template v-if="resumen.total"> · en color fuerte, {{ MAYOR_SUBUNIDAD[periodo] }} con más {{ unidad.plural }}</template>
              <template v-if="serieTieneFinesDeSemana"> · en tono claro, los fines de semana</template>
              <template v-if="serieTieneDiasCerrados"> · rayados, los días sin atención</template>
            </template>
            <div class="h-56">
              <GraficoColumnas
                :datos="resumen.serie"
                :color="INDIGO_COLUMNA"
                :color-suave="INDIGO_SUAVE"
                :color-pico="INDIGO_PICO"
                :unidad="unidad.plural"
                :mensaje-vacio="diaSinAtencion ? 'La biblioteca no atiende este día.' : undefined"
              />
            </div>
          </SeccionReporte>

          <SeccionReporte
            v-if="tab === 'prestamos' || tab === 'libros'"
            titulo="Por tipo de préstamo"
            subtitulo="Material de la colección (libros, tesis, revistas, juegos…) que se llevan o leen en la sala, o recursos de apoyo (notebooks, audífonos, bicicletas…)"
          >
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-[2fr_3fr]">
              <div class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                <p class="mb-3 text-[11px] font-bold uppercase tracking-wider text-gray-500">Modalidad</p>
                <BarraApilada :datos="resumen.porTipoPrestamo" :colores="COLORES_TIPO_PRESTAMO" :nombres="NOMBRES_TIPO_PRESTAMO" />
              </div>
              <div>
                <p class="mb-2 text-[11px] font-bold uppercase tracking-wider text-gray-500">Por tipo de material o recurso</p>
                <BarrasRanking :datos="conNombres(resumen.porRecurso, NOMBRES_RECURSO)" :total="resumen.total" :color="DORADO" :color-primero="DORADO_DESTACADO" :color-fondo="DORADO_SUAVE" />
              </div>
            </div>
          </SeccionReporte>

          <SeccionReporte v-if="tab === 'prestamos' || tab === 'libros'" titulo="Recursos de apoyo más prestados" subtitulo="PCs, bicicletas, mouse y demás recursos: cantidad de préstamos registrados en BiblioUMAG durante el período">
            <BarrasRanking v-if="prestamosDeRecursos" :datos="resumen.porEquipo ?? []" :total="prestamosDeRecursos" :color="DORADO" :color-primero="DORADO_DESTACADO" :limite="10" numerado />
            <p v-else class="text-sm text-gray-500">No hay préstamos de recursos de apoyo con estos filtros.</p>
          </SeccionReporte>

          <SeccionReporte v-if="tab === 'prestamos' && resumen.porLibro.length" titulo="Material más prestado">
            <template #subtitulo>
              Libros, tesis, revistas, juegos y demás de la colección, sin los recursos de apoyo: % sobre {{ prestamosDeColeccion }}
              {{ prestamosDeColeccion === 1 ? 'préstamo' : 'préstamos' }} de la colección<template v-if="resumen.porLibro.length > 10"> · los 10 con más préstamos (todos en la vista Tabla)</template>
            </template>
            <BarrasRanking :datos="resumen.porLibro" :total="prestamosDeColeccion" :color="INDIGO" :color-primero="INDIGO_DESTACADO" :limite="10" numerado />
          </SeccionReporte>

          <SeccionReporte v-if="tab === 'prestamos' && verInterbibliotecario && interbibliotecario" titulo="Préstamo interbibliotecario">
            <template #subtitulo>
              Material que otras bibliotecas le prestaron a la nuestra: lo que llegó y lo que se les devolvió {{ DEL_PERIODO[periodo] }}, y cuántos de los préstamos
              del reporte fueron de ese material (con los filtros, y aunque ya haya vuelto a su biblioteca)
            </template>
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <dl class="grid grid-cols-3 gap-3">
                <div class="rounded-xl bg-gray-50 p-3">
                  <dt class="text-xs text-gray-500">Recibido</dt>
                  <dd class="mt-1 text-2xl font-serif font-bold tabular-nums text-gray-900">{{ interbibliotecario.recibidos }}</dd>
                </div>
                <div class="rounded-xl bg-gray-50 p-3">
                  <dt class="text-xs text-gray-500">Devuelto</dt>
                  <dd class="mt-1 text-2xl font-serif font-bold tabular-nums text-gray-900">{{ interbibliotecario.devueltos }}</dd>
                </div>
                <div class="rounded-xl bg-gray-50 p-3">
                  <dt class="text-xs text-gray-500">Préstamos</dt>
                  <dd class="mt-1 text-2xl font-serif font-bold tabular-nums text-gray-900">{{ interbibliotecario.prestamos }}</dd>
                </div>
              </dl>
              <div>
                <p class="mb-2 text-xs font-semibold text-gray-600">Recibido por biblioteca</p>
                <BarrasRanking
                  v-if="interbibliotecario.porBiblioteca.length"
                  :datos="interbibliotecario.porBiblioteca"
                  :total="interbibliotecario.recibidos"
                  :color="VERDE_AZULADO"
                  :color-primero="VERDE_AZULADO"
                />
                <p v-else class="text-sm text-gray-400">No llegó material de otras bibliotecas {{ DEL_PERIODO[periodo] }}.</p>
              </div>
            </div>
          </SeccionReporte>

          <div class="grid grid-cols-1 gap-5 lg:grid-cols-5">
            <SeccionReporte class="lg:col-span-3" titulo="Por carrera">
              <template #subtitulo>
                <template v-if="tab === 'logias'">Integrantes de las reservas con asistencia confirmada · </template>Ordenado de mayor a menor<template v-if="resumen.porCarrera.length > 8"> · las 8 con más {{ tab === 'logias' ? 'personas' : unidad.plural }} (todas en la vista Tabla)</template>
              </template>
              <BarrasRanking :datos="resumen.porCarrera" :total="totalPersonas" :color="INDIGO" :color-primero="INDIGO_DESTACADO" />
            </SeccionReporte>

            <div class="space-y-5 lg:col-span-2">
              <SeccionReporte titulo="Por tipo de usuario">
                <BarraApilada :datos="resumen.porTipoUsuario" :colores="COLORES_TIPO" :nombres="NOMBRES_TIPO" />
              </SeccionReporte>
              <SeccionReporte titulo="Por sexo">
                <BarraApilada :datos="resumen.porSexo" :colores="COLORES_SEXO" />
              </SeccionReporte>
            </div>
          </div>

          <div class="grid grid-cols-1 gap-5 lg:grid-cols-5">
            <SeccionReporte class="lg:col-span-2" titulo="Por año de ingreso" :subtitulo="`Cohorte de quien ${unidad.quien}`">
              <div class="h-48">
                <GraficoColumnas :datos="resumen.porAnioIngreso" :color="VERDE_AZULADO" :color-suave="VERDE_AZULADO" mostrar-valores :unidad="tab === 'logias' ? 'personas' : unidad.plural" />
              </div>
            </SeccionReporte>
            <SeccionReporte class="lg:col-span-3" titulo="Por hora del día">
              <template #subtitulo>
                {{ textoHorario }}<template v-if="tab === 'logias'"> · solo los horarios de reservas con asistencia confirmada</template><template v-if="horasPico.length"> · en color fuerte, las horas de mayor uso</template>
              </template>
              <div class="h-48">
                <GraficoColumnas
                  :datos="resumen.porHora"
                  :color="DORADO"
                  :color-suave="DORADO_SUAVE"
                  :destacados="horasPico"
                  mostrar-valores
                  :etiqueta="etiquetaHora"
                  :unidad="unidad.plural"
                  :mensaje-vacio="diaSinAtencion ? 'La biblioteca no atiende este día.' : undefined"
                />
              </div>
            </SeccionReporte>
          </div>

          <SeccionReporte v-if="tab === 'logias'" titulo="Salas más usadas" subtitulo="Solo reservas con asistencia confirmada; las pendientes, futuras y no concretadas no cuentan como uso">
            <BarrasRanking :datos="resumen.porSala" :total="resumen.total" :color="DORADO" :color-primero="DORADO_DESTACADO" :color-fondo="DORADO_SUAVE" :limite="10" numerado />
          </SeccionReporte>
          <SeccionReporte
            v-if="tab === 'logias'"
            titulo="Detalle por sala"
            subtitulo="Las reservas programadas se separan de los usos confirmados. Las reservas futuras o pendientes no cuentan como uso ni como inasistencia"
          >
            <div v-if="resumen.porSalaDetalle.length" class="-mx-5 overflow-x-auto px-5">
              <table class="w-full min-w-[640px] text-sm">
                <thead>
                  <tr class="border-b border-gray-200 text-left text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                    <th class="py-2 pr-3">Sala</th>
                    <th class="py-2 px-3 text-right">Programadas</th>
                    <th class="py-2 px-3 text-right">Usos confirmados</th>
                    <th class="py-2 px-3 text-right">Sin confirmar</th>
                    <th class="py-2 px-3 text-right">No llegaron</th>
                    <th class="py-2 px-3 text-right">Horas de uso</th>
                    <th class="py-2 pl-3 text-right">Liberadas antes</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-for="s in resumen.porSalaDetalle" :key="s.codigo">
                    <td class="py-2 pr-3">
                      <span class="mr-2 inline-block min-w-[2.75rem] rounded-md bg-amber-50 px-1.5 py-0.5 text-center font-mono text-xs font-bold text-amber-800">{{ s.codigo }}</span>
                      <span class="text-gray-900">{{ s.nombre }}</span>
                    </td>
                    <td class="py-2 px-3 text-right tabular-nums text-gray-900">{{ s.reservas }}</td>
                    <td class="py-2 px-3 text-right tabular-nums text-gray-700">
                      {{ s.presentes }} <span v-if="s.presentes + s.no_llegaron" class="text-xs text-gray-400">({{ asistencia(s) }}%)</span>
                    </td>
                    <td class="py-2 px-3 text-right tabular-nums text-gray-700">{{ s.pendientes ?? 0 }}</td>
                    <td class="py-2 px-3 text-right tabular-nums" :class="s.no_llegaron ? 'text-red-700' : 'text-gray-400'">{{ s.no_llegaron }}</td>
                    <td class="py-2 px-3 text-right tabular-nums text-gray-700">{{ horasDeUso(s.minutos_uso) }}</td>
                    <td class="py-2 pl-3 text-right tabular-nums" :class="s.liberadas ? 'text-emerald-700' : 'text-gray-400'">{{ s.liberadas }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="py-6 text-center text-sm text-gray-400">Sin reservas en este período.</p>
          </SeccionReporte>
          <SeccionReporte v-if="tab === 'logias'" titulo="Horas de uso por sala" subtitulo="Horarios de las reservas con asistencia confirmada; una de 16:30 a 18:30 cuenta a las 16, 17 y 18">
            <Heatmap :data="resumen.porHoraPorSala" />
          </SeccionReporte>
          <template v-if="tab === 'libros'">
            <SeccionReporte titulo="Material y recursos más prestados" subtitulo="Colección y recursos de apoyo: ranking por cantidad de préstamos durante el período">
              <BarrasRanking :datos="rankingMaterial" :total="resumen.total" :color="INDIGO" :color-primero="INDIGO_DESTACADO" :limite="10" numerado />
            </SeccionReporte>
            <SeccionReporte titulo="Por tipo de material" subtitulo="Cuántos préstamos fueron de cada tipo de material">
              <BarrasRanking :datos="resumen.porTipoMaterial" :total="resumen.total" :color="DORADO" :color-primero="DORADO_DESTACADO" :color-fondo="DORADO_SUAVE" />
            </SeccionReporte>
          </template>
        </div>

        <div v-else class="mb-5 grid grid-cols-1 overflow-hidden rounded-2xl border border-t-2 border-gray-200 border-t-indigo-600 bg-white shadow-sm md:grid-cols-[13rem_minmax(0,1fr)]">
          <nav class="space-y-0.5 border-b border-gray-200 bg-indigo-50/40 p-3 md:border-b-0 md:border-r" aria-label="Agrupar por">
            <p class="flex items-center gap-1.5 px-2 pb-2 pt-1 text-[11px] font-bold uppercase tracking-wider text-indigo-700">
              <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" /></svg>
              Agrupar por
            </p>
            <button
              v-for="a in agrupaciones"
              :key="a.id"
              type="button"
              class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-left text-sm transition-colors"
              :class="agrupacion.id === a.id ? 'bg-white font-semibold text-indigo-700 shadow-sm ring-1 ring-gray-200' : 'text-gray-700 hover:bg-white/70'"
              :aria-pressed="agrupacion.id === a.id"
              @click="agrupacionId = a.id"
            >
              <span class="h-2 w-2 shrink-0 rounded-full" :style="{ backgroundColor: a.color }"></span>
              <span class="flex-1 truncate">{{ a.label }}</span>
              <span
                class="min-w-[1.75rem] rounded-full px-1.5 py-0.5 text-center text-[11px] font-semibold tabular-nums"
                :class="agrupacion.id === a.id ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600'"
              >{{ a.datos.length }}</span>
            </button>
          </nav>
          <TablaReporte
            :titulo="tituloTabla"
            :periodo="etiquetaPeriodo"
            :subtitulo="subtituloTabla"
            :columna="agrupacion.columna"
            :unidad="unidadDe(agrupacion)"
            :datos="agrupacion.datos"
            :total="totalDe(agrupacion)"
            :color="agrupacion.color"
            :orden-propio="agrupacion.ordenPropio"
            @exportar="confirmandoTabla = true"
          />
        </div>
      </div>
    </div>

    <DialogoConfirmacion
      :abierto="formatoExportar !== null"
      titulo="Confirmar exportación"
      confirmar="Confirmar y exportar"
      tono="exito"
      :cargando="exportando"
      @confirmar="confirmarExportar"
      @cancelar="formatoExportar = null"
    >
      <p>
        Se va a exportar en formato {{ formatoExportar === 'excel' ? 'Excel (.xlsx)' : 'CSV' }} el reporte de
        <strong>{{ TABS.find((t) => t.id === tab)?.label }}</strong> de <strong>{{ etiquetaPeriodo }}</strong>, {{ descripcionFiltros }}:
        resumen, todas las agrupaciones y, en salas, las horas por sala.
      </p>
    </DialogoConfirmacion>

    <DialogoConfirmacion
      :abierto="confirmandoTabla"
      titulo="¿Exportar esta tabla?"
      confirmar="Confirmar y exportar"
      tono="exito"
      :cargando="exportandoTabla"
      @confirmar="exportarTabla"
      @cancelar="confirmandoTabla = false"
    >
      <p>
        Se descargará en Excel (.xlsx) la tabla <strong>{{ tituloTabla }}</strong> de <strong>{{ etiquetaPeriodo }}</strong>
        ({{ agrupacion.datos.length }} {{ agrupacion.datos.length === 1 ? 'fila' : 'filas' }}, {{ descripcionFiltros }}).
      </p>
    </DialogoConfirmacion>
  </StaffLayout>
</template>
