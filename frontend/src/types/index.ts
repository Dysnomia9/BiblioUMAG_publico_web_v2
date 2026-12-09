export type Staff = {
  id: number
  email: string
  nombre: string
  rol: string
  rol_nombre: string | null
  rol_acceso_total: boolean
  permisos: string[]
  activo: boolean
  /** Fondo del modo día que eligió (utils/fondos.ts); null, el predeterminado. */
  fondo: string | null
  /** Lugar de trabajo de esta sesión (utils/sedes.ts); null hasta que lo elija. */
  sede: string | null
}

export type PermisoCatalogo = {
  clave: string
  nombre: string
  descripcion: string
  solo_acceso_total: boolean
}

export type GrupoPermisos = {
  clave: string
  nombre: string
  descripcion: string
  permisos: PermisoCatalogo[]
}

export type Rol = {
  id: number
  clave: string
  nombre: string
  descripcion: string | null
  nivel: number
  acceso_total: boolean
  permisos: string[]
  staff_count: number
}

export type CuentaPersonal = {
  id: number
  nombre: string
  email: string
  rol: string
  rol_nombre: string | null
  activo: boolean
  ultimo_acceso: string | null
  created_at: string
}

export type Usuario = {
  id: number
  /** RUT con puntos y guion o, si es extranjero, el número de pasaporte/DNI (ver tipo_documento). */
  rut: string
  tipo_documento?: 'rut' | 'pasaporte' | 'dni' | 'otro'
  pais?: string | null
  nombre: string
  apellido: string
  email: string | null
  tipo: 'estudiante' | 'docente' | 'funcionario'
  carrera: string | null
  /** Fondo del portal en modo día que eligió (utils/fondos.ts); null o ausente, Neblina. */
  fondo?: string | null
  anio_ingreso: number | null
  sexo: string | null
  /** Docentes y funcionarios: unidad o departamento y cargo (no tienen carrera). */
  unidad?: string | null
  cargo?: string | null
  /** Correos adicionales (el principal es `email`). */
  correos?: { id: number; email: string }[]
  /** Sirve hoy: no fue desactivada y su vigencia no pasó. */
  activo: boolean
  /** Último día en que la cuenta sirve (null: sin vencimiento). */
  vigente_hasta?: string | null
  /** Por qué no sirve: pasó su vigencia («vencida») o la desactivó el personal; null si sirve. */
  inactividad?: 'vencida' | 'desactivada' | null
  qr_code: string | null
  multas_pendientes?: { cantidad: number; monto_total: number }
}

/** Un recurso de apoyo físico (notebook, bicicleta…): `tipo` es la clave de su categoría. */
export type Equipo = {
  id: number
  codigo_inventario: string
  codigo_barras: string
  tipo: string
  disponible: boolean
  activo: boolean
  /** Por qué se dio de baja y desde cuándo; null mientras está activo. */
  motivo_baja: string | null
  dado_de_baja_el: string | null
}

/** Categoría de recurso de apoyo (Administración → Catálogos): audífonos, notebook, bicicleta… */
export type CategoriaRecurso = {
  id: number
  clave: string
  nombre: string
  nombre_plural: string
  icono: string
  color: string
  limite_por_persona: number | null
  /** Horas que dura el préstamo (la hora de devolución); null: sin plazo. */
  horas_maximas: number | null
  indicaciones: string | null
  activo: boolean
  recursos_total?: number
  recursos_activos?: number
  recursos_disponibles?: number
}

export type Entrada = {
  id: number
  usuario_id: number | null
  rut_externo: string | null
  tipo_documento_externo?: 'rut' | 'pasaporte' | 'dni' | 'otro' | null
  pais_externo?: string | null
  nombre_externo: string | null
  fecha_hora_entrada: string
  fecha_hora_salida: string | null
  /**
   * manual: la registró el personal; portal: la persona, con su RUT en el portal; qr: escaneó
   * el código; sala: quedó presente al confirmar la llegada a una sala reservada.
   */
  via: 'manual' | 'portal' | 'qr' | 'sala'
  codigo_barras: string | null
  es_convenio: boolean
  es_visita: boolean
  usuario?: Pick<Usuario, 'id' | 'nombre' | 'apellido' | 'rut' | 'tipo' | 'tipo_documento' | 'pais'>
}

/** GET /entrada: las entradas de un día (o de una búsqueda) y el recuadro de hoy. */
export type RespuestaEntradas = {
  modo: 'dia' | 'busqueda'
  fecha?: string
  entradas: Entrada[]
  hoy: { personas: number; entradas: number; qr: number; portal: number; manuales: number; sala: number }
  horario: HorarioBiblioteca
}

export type Prestamo = {
  id: number
  usuario_id: number
  ejemplar_id: number | null
  equipo_id: number | null
  libro_titulo: string
  /** 'libro' o la clave de una categoría de recurso de apoyo. */
  tipo_item: string
  /** Uso en sala: se lee en la biblioteca y se devuelve el mismo día. */
  en_sala?: boolean
  codigo_barras: string | null
  fecha_prestamo: string
  fecha_devolucion: string | null
  fecha_devolucion_real: string | null
  /** Si se devolvió. El atraso se calcula con fecha_devolucion (estaVencido() en utils/prestamos.ts). */
  estado: 'activo' | 'devuelto'
  prestado_por: string | null
  prestado_por_staff_id?: number | null
  devuelto_por: string | null
  devuelto_por_staff_id?: number | null
  /** Clave de la sede donde se prestó (utils/sedes.ts); null si es anterior a las sedes. */
  sede?: string | null
  usuario?: Pick<Usuario, 'id' | 'nombre' | 'apellido' | 'rut'>
  multas?: Pick<Multa, 'id' | 'prestamo_id' | 'tipo' | 'monto' | 'estado'>[]
  /** En los préstamos de una persona: si la copia es de otra biblioteca (préstamo interbibliotecario). */
  ejemplar?: Partial<Pick<Ejemplar, 'codigo_barras' | 'volumen' | 'etiqueta_copia' | 'tomo' | 'copia_tomo'>> & {
    id: number
    libro?: Pick<Libro, 'id' | 'titulo'> | null
    prestamo_interbibliotecario?: { id: number; ejemplar_id: number; biblioteca: string; fecha_limite: string; devuelto_el: string | null } | null
  } | null
  equipo?: Pick<Equipo, 'id' | 'tipo' | 'codigo_inventario' | 'codigo_barras'> & { categoria?: Pick<CategoriaRecurso, 'nombre'> | null } | null
}

export type TipoMulta = 'atraso' | 'deterioro' | 'perdida' | 'otro'
export type EstadoMulta = 'pendiente' | 'pagada' | 'anulada'

export type Multa = {
  id: number
  usuario_id: number
  prestamo_id: number | null
  tipo: TipoMulta
  monto: number
  estado: EstadoMulta
  detalle: string | null
  dias_atraso: number | null
  origen: 'sistema' | 'manual' | 'importada'
  referencia_externa: string | null
  pagada_en: string | null
  anulada_en: string | null
  motivo_anulacion: string | null
  created_at: string
  usuario?: Pick<Usuario, 'id' | 'nombre' | 'apellido' | 'rut' | 'email'>
  prestamo?: Pick<Prestamo, 'id' | 'libro_titulo' | 'tipo_item' | 'fecha_prestamo' | 'fecha_devolucion' | 'fecha_devolucion_real'> | null
  registrada_por?: { id: number; nombre: string } | null
  pagada_por?: { id: number; nombre: string } | null
  anulada_por?: { id: number; nombre: string } | null
}

export type ResumenDashboard = {
  usuariosActivos: number
  entradasHoy: number
  prestamosActivos: number
  prestamosAtrasados: number
  ultimasEntradas: Entrada[]
  ultimosPrestamos: Prestamo[]
}

export type EstadoProcesoEjemplar =
  | 'inventario'
  | 'procesos_tecnicos'
  | 'por_colocar'
  | 'en_estante'
  | 'estanteria_auxiliar'
  | 'de_baja'
  | 'coleccion_movil'
  | 'personalizado'
  /** Volvió a la biblioteca que la prestó (préstamo interbibliotecario): solo la deja el sistema. */
  | 'devuelto_propietaria'

export type Autor = { id: number; nombre: string; pivot?: { orden: number; rol: string | null } }
export type Categoria = { id: number; nombre: string }
export type Carrera = { id: number; nombre: string }
/** Al catalogar: las carreras del catálogo (con id) y las de los usuarios que aún no tiene ningún libro (sin id). */
export type CarreraSugerida = { id: number | null; nombre: string }
export type Ubicacion = { id: number; nombre: string; /** Solo con ?con_copias=1. */ copias?: number }
export type PlantillaFichaClave = 'libro' | 'trabajo_titulacion' | 'juego_educativo' | 'publicacion_seriada'

export type TipoMaterial = { id: number; nombre: string; plantilla: PlantillaFichaClave }

/** Una fila de la ficha bibliográfica (etiqueta MARC, nombre del campo y su valor). */
/** Un valor de una fila de la ficha (un autor, una materia…), con lo que sirve para filtrar por él. */
export type ItemFicha = { texto: string; autor_id?: number; categoria_id?: number; carrera_id?: number; buscar?: string; /** Una entidad (110/710): se ven sus títulos. */ entidad?: string; /** Un enlace (otros 856): se abre en otra pestaña. */ url?: string }
export type FilaFicha = { etiqueta: string; campo: string; valor: string; interno: boolean; items?: ItemFicha[] | null }

/** Título tal como lo entrega el catálogo del portal: solo datos públicos. */
export type LibroCatalogo = {
  id: number
  titulo: string
  /** 246, uno por línea: para mostrar el que coincidió con la búsqueda. */
  titulo_alternativo?: string | null
  tipo_material: string | null
  autores: { id: number; nombre: string }[]
  categorias: { id: number; nombre: string }[]
  ejemplares_total: number
  ejemplares_disponibles: number
  // Devolución más próxima entre las copias prestadas (null si ninguna lo está).
  proxima_devolucion: string | null
  /** Libro electrónico: se lee en línea con url_acceso; no se reserva. */
  digital?: boolean
  url_acceso?: string | null
  /** Obra en varios tomos: cada tomo con sus copias en estante y cuántas están libres. */
  tomos?: { tomo: string; copias: number; disponibles: number }[]
  ficha: FilaFicha[]
  /** Copias en estante: colección (la de la copia o, si no tiene, la del libro) y nota pública. */
  copias?: { numero_copia: number; etiqueta_copia?: string | null; volumen: string | null; tomo?: string | null; disponible: boolean; ubicacion: string | null; coleccion: string | null; nota_publica: string | null }[]
}

/** Qué etiquetas lleva la ficha de un tipo de material y cuáles ve el usuario. */
export type PlantillaFicha = {
  clave: PlantillaFichaClave
  nombre: string
  campos: { clave: string; etiqueta: string; nombre: string; publico: boolean }[]
}

export type EstadoLibroPersonalizado = {
  id: number
  nombre: string
  descripcion: string | null
  activo: boolean
}

/** Copia física de un `Libro`: cada una con su propio código de barras y estado. */
export type Ejemplar = {
  id: number
  libro_id: number
  numero_copia: number
  codigo_barras: string
  /** Segundo código de barras, de 8 dígitos, para la etiqueta de lomo (lo asigna el sistema). */
  codigo_lomo: string
  disponible: boolean
  estado_proceso: EstadoProcesoEjemplar
  estado_personalizado_id: number | null
  estado_personalizado?: EstadoLibroPersonalizado | null
  ubicacion_id: number | null
  ubicacion?: Ubicacion | null
  volumen: string | null
  /** Tomo y copia de ese tomo («t.1» y 3 en «t.1 c.3»). */
  tomo?: string | null
  copia_tomo?: number | null
  /** «c.2» como se rotula (el de Horizon en las copias migradas); null = sin «c.». */
  etiqueta_copia?: string | null
  precio: string | null
  forma_adquisicion: 'compra' | 'donacion' | 'canje' | null
  fecha_inventario: string | null
  /** «1997-04-08»: cuándo entró a Horizon; null si se catalogó en BiblioUMAG. */
  fecha_ingreso_horizon?: string | null
  /** Ingreso a BiblioUMAG (para lo migrado, el día de la migración). */
  created_at?: string
  /** Se ve en la ficha de la copia y en el portal. */
  nota_publica?: string | null
  /** Solo para el personal. */
  nota_interna?: string | null
  /** Colección de la copia; si no tiene, vale la del libro. */
  coleccion?: string | null
  /** Número de registro de la copia en Horizon («30727»); solo para el personal. */
  numero_registro?: string | null
  // En /libros: si tiene un préstamo activo o una reserva lista para retirar.
  prestado?: boolean
  reservado?: boolean
  prestamo_interbibliotecario?: Pick<PrestamoInterbibliotecario, 'id' | 'ficha_interbibliotecaria_id' | 'biblioteca' | 'fecha_limite' | 'devuelto_el'> | null
  libro?: Libro
}

/** Registro bibliográfico (la "obra"): puede tener una o varias copias físicas (`Ejemplar`). */
export type Libro = {
  id: number
  /** N.º de ficha: único, lo pone el sistema (las de Horizon conservan su bib#). Sirve para buscarla. */
  numero_ficha: number
  titulo: string
  isbn: string | null
  /** Los demás ISBN del título, separados por «; » (el de la colección, el de otros tomos). */
  otros_isbn?: string | null
  clasificacion: string | null
  coleccion: string | null
  editorial: string | null
  anio_publicacion: number | null
  tipo_material_id: number | null
  tipo_material?: TipoMaterial | null
  nota_interna: string | null
  nota_publica: string | null
  titulo_alternativo?: string | null
  /** 245 $c, como en la portada: «Margot C. Howe, Shara L. Schwartzberg». */
  mencion_responsabilidad?: string | null
  edicion?: string | null
  lugar_publicacion?: string | null
  descripcion_fisica?: string | null
  entidad_corporativa?: string | null
  reunion?: string | null
  entidad_secundaria?: string | null
  materias_personales?: string | null
  materias_geograficas?: string | null
  url_acceso?: string | null
  /** Los demás 856, uno por línea: «URL texto». */
  otros_enlaces?: string | null
  issn?: string | null
  designacion_volumen?: string | null
  nota_tesis?: string | null
  profesor_guia?: string | null
  resumen?: string | null
  audiencia?: string | null
  idioma?: string | null
  serie?: string | null
  nota_bibliografia?: string | null
  frecuencia?: string | null
  nota_idioma?: string | null
  nota_local?: string | null
  /** Nota de contenido (MARC 505): índice de capítulos o volúmenes. */
  contenido?: string | null
  catalogado_por?: { id: number; nombre: string } | null
  /** «1995-07-06»: cuándo entró a Horizon; null si se catalogó en BiblioUMAG. */
  fecha_ingreso_horizon?: string | null
  /** Ingreso a BiblioUMAG (para lo migrado, el día de la migración). */
  created_at?: string
  ficha?: FilaFicha[]
  autores?: Autor[]
  categorias?: Categoria[]
  carreras?: Carrera[]
  ejemplares?: Ejemplar[]
  fichas_interbibliotecarias?: Pick<FichaInterbibliotecaria, 'id' | 'libro_id' | 'biblioteca' | 'fecha_ingreso' | 'fecha_limite'>[]
  ejemplares_count?: number
  ejemplares_total?: number
  ejemplares_disponibles?: number
}

export type EjemplarEstadoHistorial = {
  id: number
  ejemplar_id: number
  estado_anterior: EstadoProcesoEjemplar
  estado_nuevo: EstadoProcesoEjemplar
  estado_personalizado_anterior_id: number | null
  estado_personalizado_nuevo_id: number | null
  staff_id: number | null
  lote_id: string | null
  // Copias que movió en total el cambio masivo, aunque los filtros muestren menos (0 si fue individual).
  lote_total?: number
  motivo: string | null
  created_at: string
  ejemplar?: Ejemplar & { libro?: Pick<Libro, 'id' | 'titulo'> }
  staff?: { id: number; nombre: string }
  estado_personalizado_anterior?: Pick<EstadoLibroPersonalizado, 'id' | 'nombre'> | null
  estado_personalizado_nuevo?: Pick<EstadoLibroPersonalizado, 'id' | 'nombre'> | null
}

export type CambioMasivoFiltro = {
  ubicacion_id?: number
  estado_proceso_actual?: string
  tipo_material_id?: number
  categoria_id?: number
  q?: string
}

export type CambioMasivoPreview = {
  total: number
  muestra: (Pick<Ejemplar, 'id' | 'libro_id' | 'codigo_barras' | 'numero_copia' | 'estado_proceso' | 'ubicacion_id' | 'ubicacion'> & {
    libro?: Pick<Libro, 'id' | 'titulo'>
  })[]
}

export type LibroHistorialEjemplar = {
  id: number
  numero_copia: number
  /** «c.2», la copia como en Horizon y el lomo (null si no tiene). */
  etiqueta_copia?: string | null
  codigo_barras: string
  total_prestamos: number
  prestamos: {
    id: number
    usuario: string | null
    fecha_prestamo: string
    fecha_devolucion: string | null
    fecha_devolucion_real: string | null
    estado: string
    en_sala?: boolean
  }[]
}

export type LibroHistorial = {
  libro: Pick<Libro, 'id' | 'titulo' | 'isbn' | 'clasificacion'>
  ejemplares: LibroHistorialEjemplar[]
  total_prestamos: number
}

export type ConfiguracionInstitucional = {
  id: number
  jefe_unidad_nombre: string
  jefe_unidad_cargo: string
}

export type EstadoPortal = {
  usuario: Usuario
  personasEnSala: number
  horario: HorarioBiblioteca
}

export type IngresosPortal = {
  este_mes: number
  entradas: { id: number; fecha: string; hora: string; origen: 'qr' | 'rut' | 'meson' }[]
}

export type ActividadPortal = {
  entrada_hoy: string | null
  prestamos: { id: number; titulo: string; tipo_item: string; en_sala?: boolean; fecha_devolucion: string | null; hora_devolucion?: string | null }[]
  reservas_libro: { id: number; titulo: string | null; estado: 'pendiente' | 'en_cola'; fecha_retiro: string | null; posicion: number | null }[]
  reservas_sala: { id: number; sala: string | null; hora_inicio: string; hora_fin: string }[]
  multas: { cantidad: number; monto_total: number }
}

export type ReservaLibro = {
  id: number
  usuario_id: number
  libro_id: number
  ejemplar_id: number | null
  /** Tomo pedido, en obras en varios tomos. */
  tomo?: string | null
  fecha_reserva: string
  fecha_retiro: string | null
  estado: 'pendiente' | 'retirado' | 'cancelado' | 'en_cola'
  // Ambos solo presentes cuando estado === 'en_cola'.
  posicion?: number | null
  // Estimación (no una promesa exacta): la fecha de devolución más próxima entre los
  // préstamos activos de copias de este libro. Puede venir null si por algún motivo
  // no hay ningún préstamo activo con fecha registrada.
  proxima_fecha_devolucion?: string | null
  libro?: Libro
  ejemplar?: Ejemplar
}

// GET /mi/reservas-libro/condiciones: lo que el portal muestra antes de confirmar una
// reserva. fecha_retiro (AAAA-MM-DD) es el plazo que tendría si reserva ahora.
export type CondicionesReservaLibro = {
  fecha_retiro: string
  dias_para_retirar: number
  /** Reservas activas a la vez, sumando las por retirar y las listas de espera. */
  maximo_por_persona: number
  /** Motivo por el que no puede reservar (multas pendientes), o null. */
  bloqueo: string | null
  /** Canceló hace poco desde el portal: el aviso y hasta cuándo espera (ISO), o null. */
  espera: string | null
  espera_hasta: string | null
}

// Tramo reservado dentro de una sala, en horario continuo (hora_inicio/hora_fin en
// formato "H:i"). Forma parte de Sala.tramos, la respuesta de
// SalaController::index()/PortalController::salas() (ver ReservaSalaService::vistaDelDia()).
/** Aviso al devolver tarde la llave de una sala (MultaService::atrasoDeSala()): el mesón decide si cursa la multa. */
export type AtrasoDevolucion = {
  reserva_id: number
  persona: string
  sala: string
  hora_fin: string
  minutos: number
  minutos_cobrables: number
  minutos_tolerancia: number
  monto_por_minuto: number
  tope_maximo: number | null
  monto: number
  monto_provisional: boolean
}

/** La llave volvió antes de tiempo: lo que quedaba del bloque, para ofrecer liberarlo. */
export type TiempoSinUsar = {
  reserva_id: number
  sala: string
  /** «10:32»: cuándo volvió la llave. */
  devuelta: string
  hora_fin: string
  minutos: number
}

export type TramoReserva = {
  reserva_id: number
  /** Las reservas que se repiten semana a semana comparten este código (SalaController::repetirReserva). */
  serie?: string | null
  hora_inicio: string
  hora_fin: string
  /** Hasta qué hora estaba reservada, si se liberó el resto al devolverla antes. */
  hora_fin_reservada?: string | null
  estado: string
  cantidad_personas: number
  rut_usuario: string | null
  /** Alternativa al RUT en salas de administración. */
  descripcion_actividad?: string | null
  nombre_actividad?: string | null
  usuario_id: number | null
  personas: { rut: string; nombre: string | null }[]
  prestado_por: string | null
  devuelto_por: string | null
  hora_prestamo_real: string | null
  hora_devolucion_real: string | null
  /** Sin vencimiento por falta de confirmación en salas de Administración. */
  plazo_confirmacion: string | null
  vencida_sin_confirmar: boolean
  /** Terminó su horario sin que nadie confirmara la llegada: no se sabe si se usó. */
  uso_desconocido?: boolean
  /** Devolvieron la llave antes y el resto del bloque se puede liberar. */
  tiempo_sin_usar?: TiempoSinUsar | null
  /** Solo en el portal: la hizo la persona o la incluyeron como integrante. */
  es_mia?: boolean
}

/** Una pestaña del mesón de salas (Piso 1, HCM, Administración…). */
export type PestanaSala = {
  id: number
  nombre: string
  orden: number
  /** Va al final de la barra, separada de las demás. */
  apartada: boolean
  /** En sus salas se puede reservar con el nombre de quien no está registrado (HCM). */
  admite_sin_registro?: boolean
}

export type Sala = {
  id: number
  nombre: string
  capacidad: number
  tipo: 'logia' | 'puesto' | 'sala'
  /** Código propio de la sala (L04, SEM…): el del mesón y los reportes. */
  codigo: string
  /** La pestaña del mesón en que va; null o ausente: «Otras». */
  pestana_id?: number | null
  /** En el mesón se puede reservar con un nombre, sin RUT: administración y pestañas como HCM. */
  admite_nombre_libre?: boolean
  /** No se solicita desde el portal: requiere salas.administracion, o salas.seminarios para SM1 y SM2. */
  solo_administracion?: boolean
  /** De la administración y además exclusiva: la reserva solo quien tiene salas.exclusivas. */
  reserva_exclusiva?: boolean
  /** Se reserva a nombre de quien la pide (la persona a cargo), sin anotar a cada asistente: los seminarios. */
  solo_responsable?: boolean
  /** False: dada de baja. Ya no se ofrece ni se reserva, y su historial se conserva. */
  activa?: boolean
  // Solo si la fecha consultada es hoy: null para otras fechas.
  libre_ahora: boolean | null
  disponible_hasta_min: number | null
  tramos: TramoReserva[]
}

export type VistaSalasDia = {
  fecha: string
  // Día en que la biblioteca no atiende (config/biblioteca.php): no se reservan salas.
  cerrado: boolean
  // Lo que abarca la línea de tiempo (lo más amplio de la semana)…
  apertura: string
  cierre: string
  // …y lo que atiende la biblioteca ese día: fuera de eso no se reserva.
  atencion: [string, string] | null
  granularidad: number
  duracion_minima: number
  duracion_maxima: number
  cuota_diaria: number
  /** Personas por reserva (config/salas.php): en el mesón el rango es más amplio que en el portal. */
  personas_minimas: number
  personas_maximas: number
  /** El mínimo de las logias (Administración › Salas), o null si está apagado y vale personas_minimas. */
  personas_minimas_logias?: number | null
  /** Tiempo para presentarse en una reserva de ese día (Administración › Salas). */
  minutos_para_presentarse: number
  salas: Sala[]
}

/** Una sala en Administración › Salas, con sus reservas de toda la historia y las que siguen activas. */
export type SalaAdministrada = Pick<Sala, 'id' | 'nombre' | 'codigo' | 'capacidad' | 'tipo' | 'pestana_id'> & {
  solo_administracion: boolean
  reserva_exclusiva: boolean
  solo_responsable: boolean
  activa: boolean
  reservas_count: number
  reservas_activas_count: number
}

/** Fechas en que el tiempo para presentarse a una sala es otro (ej. la semana de pruebas). */
export type PeriodoPlazoSala = {
  id: number
  desde: string
  hasta: string
  minutos: number
  motivo: string | null
}

export type PlazoSalas = {
  general: number
  periodos: PeriodoPlazoSala[]
  minimo: number
  maximo: number
}

export type SerieItem = {
  label: string
  value: number
  // Solo en el gráfico principal por días: fines de semana en tono claro, días sin atención rayados.
  finDeSemana?: boolean
  cerrado?: boolean
}

/** Feriado, vacaciones o cierre: de toda la biblioteca (sin ubicación) o de una ubicación. */
export type DiaSinAtencion = {
  id: number
  fecha: string
  ubicacion_id: number | null
  ubicacion?: Ubicacion | null
  motivo: string | null
}

export type TipoUsuario = 'estudiante' | 'docente' | 'funcionario'

/** Plazo, máximo a la vez y multa; null en tipo de usuario, material o ubicación = vale para todos. */
export type ReglaPrestamo = {
  id: number
  tipo_usuario: TipoUsuario | null
  tipo_material_id: number | null
  tipo_material?: Pick<TipoMaterial, 'id' | 'nombre'> | null
  ubicacion_id: number | null
  ubicacion?: Ubicacion | null
  dias_prestamo: number | null
  max_ejemplares: number | null
  multa_por_dia: number | null
  tope_multa: number | null
  prestable: boolean
}

/** Lo que el mesón sabe antes de prestar una copia a una persona (GET /prestamos/condiciones). */
export type CondicionesPrestamo = {
  regla: (Omit<ReglaPrestamo, 'tipo_material' | 'ubicacion'> & { descripcion: string }) | null
  prestable: boolean
  /** null: sin límite de libros a la vez */
  max_ejemplares: number | null
  libros_en_prestamo: number
  dias_prestamo: number | null
  fecha_devolucion: string | null
  multa_por_dia: number
  tope_multa: number | null
  motivo_rechazo: string | null
  /** Por qué no se puede prestar para uso en sala (cuenta vencida, multas, libros atrasados); la regla no se aplica. */
  motivo_rechazo_en_sala: string | null
  /** Si la copia es de otra biblioteca: se presta hasta fecha_tope, un día hábil antes de su fecha límite. */
  interbibliotecario: { id: number; biblioteca: string; fecha_limite: string; fecha_tope: string } | null
}

/** Una copia que otra biblioteca le prestó a la nuestra (Catalogación › Préstamo interbibliotecario). */
export type FichaInterbibliotecaria = {
  id: number
  libro_id: number
  libro: Libro
  biblioteca: string
  fecha_ingreso: string
  fecha_limite: string
  nota: string | null
  ingresos_count: number
  pendientes_count: number
}

export type PrestamoInterbibliotecario = {
  ficha_interbibliotecaria_id?: number | null
  id: number
  ejemplar_id: number
  /** La biblioteca propietaria. */
  biblioteca: string
  fecha_ingreso: string
  /** Cuándo tiene que estar de vuelta en su biblioteca. */
  fecha_limite: string
  /** Hasta cuándo se presta a los usuarios: un día hábil antes de la fecha límite. */
  fecha_tope: string
  /** Cuándo se le devolvió; null mientras siga en la biblioteca. */
  devuelto_el: string | null
  nota: string | null
  /** Ya pasó la fecha tope y sigue acá: hay que devolverla. */
  vencido: boolean
  total_prestamos?: number
  registrado_por?: { id: number; nombre: string } | null
  devuelto_por?: { id: number; nombre: string } | null
  ejemplar: Pick<Ejemplar, 'id' | 'libro_id' | 'numero_copia' | 'etiqueta_copia' | 'codigo_barras' | 'codigo_lomo' | 'estado_proceso' | 'disponible' | 'ubicacion_id'> & {
    ubicacion?: { id: number; nombre: string } | null
    libro: Libro
  }
  prestamo_activo: { id: number; usuario: string | null; rut: string | null; fecha_devolucion: string | null } | null
}

export type EstadoFasciculo = 'recibido' | 'esperado' | 'reclamado' | 'faltante'

/** Un número de una revista. */
export type Fasciculo = {
  id: number
  libro_id: number
  ejemplar_id: number | null
  ejemplar?: Pick<Ejemplar, 'id' | 'codigo_barras' | 'numero_copia' | 'etiqueta_copia' | 'disponible' | 'estado_proceso'> | null
  enumeracion: string | null
  cronologia: string | null
  fecha_publicacion: string | null
  fecha_esperada: string | null
  fecha_recepcion: string | null
  estado: EstadoFasciculo
  nota: string | null
  referencia_externa: string | null
}

/** Horario de atención por día ISO (1 = lunes ... 7 = domingo): [apertura, cierre] o null si no abre. */
export type HorarioBiblioteca = Record<string, [string, string] | null>

export type HoraPorSala = {
  sala: string
  horas: SerieItem[]
}

export type ReporteResumen = {
  rango: { desde: string; hasta: string }
  total: number
  /** Uso de salas: personas (todos los integrantes) en esas reservas; en las demás pestañas, igual a total. */
  personas?: number
  /** Cuántos son de Horizon, antes de BiblioUMAG: logias (Uso de salas) o puestos de estudio (Ingresos). */
  usosHorizon?: number
  /** Libros usados sin préstamo («Devolución sin RUT»), ya incluidos en el total (Préstamos y material). */
  usosSinRut?: number
  totalAnterior: number
  promedioPorPeriodo: number
  categoriaMasFrecuente: string
  // Bloque de dos horas seguidas con más registros (null si no hay ninguno).
  horarioPico: { desde: string; hasta: string; value: number } | null
  horario: HorarioBiblioteca
  serie: SerieItem[]
  porCarrera: SerieItem[]
  porSexo: SerieItem[]
  porAnioIngreso: SerieItem[]
  porTipoUsuario: SerieItem[]
  porHora: SerieItem[]
  // Solo con contenido en su pestaña: préstamos (tipo y recurso), logias (sala) y libros.
  // Tipo: bibliografico | recursos_apoyo. Recurso: el tipo de material del catálogo o la clave de una categoría de recurso de apoyo.
  porTipoPrestamo: SerieItem[]
  porRecurso: SerieItem[]
  // Préstamos del catálogo por su tipo de material (Libro, Tesis, Juego educativo…).
  porTipoMaterial: SerieItem[]
  porSala: SerieItem[]
  /** Uso de salas: el seguimiento de cada sala, por su código. */
  porSalaDetalle: SalaDetalle[]
  porLibro: SerieItem[]
  /** Recursos de apoyo prestados en BiblioUMAG, por su nombre de inventario. */
  porEquipo?: SerieItem[]
  porHoraPorSala: HoraPorSala[]
  /** Préstamos: lo que llegó de otras bibliotecas, lo que volvió a ellas y lo que se prestó de eso en el período. */
  interbibliotecario?: ReporteInterbibliotecario | null
}

export type ReporteInterbibliotecario = {
  recibidos: number
  devueltos: number
  prestamos: number
  /** Material recibido en el período, por biblioteca propietaria. */
  porBiblioteca: SerieItem[]
}

export type SalaDetalle = {
  codigo: string
  nombre: string
  reservas: number
  /** A cuántas llegó el grupo (se entregó la llave). */
  presentes: number
  /** Reservas todavía sin asistencia confirmada, incluidas las futuras. */
  pendientes?: number
  no_llegaron: number
  /** Minutos que de verdad se usó (si devolvieron antes y se liberó el resto, solo lo usado). */
  minutos_uso: number
  /** Bloques que se liberaron porque devolvieron la llave antes. */
  liberadas: number
}

export type ModoVigencia = 'fecha_fija' | 'duracion' | 'sin_vencimiento'

/** Cuánto dura la cuenta de un tipo de usuario al renovarla (Administración › Vigencia de cuentas). */
export type PoliticaVigencia = {
  tipo: 'estudiante' | 'docente' | 'funcionario'
  modo: ModoVigencia
  mes: number | null
  dia: number | null
  anios: number | null
  descripcion: string
  /** Fecha (AAAA-MM-DD) que recibiría hoy una cuenta de este tipo al renovarse; null: no vence. */
  proximo: string | null
  cuentas_vigentes: number
  por_vencer_60_dias: number
}

export type ReporteOpciones = {
  carreras: string[]
  aniosIngreso: number[]
  sexos: string[]
  tiposUsuario: string[]
  /** Nombre de cada recurso que se presta: «libro» y las claves de las categorías de recursos de apoyo. */
  recursos: Record<string, string>
  /** Tipos de material del catálogo, para filtrar los préstamos. */
  tiposMaterial: { id: number; nombre: string }[]
}

export type Periodo = 'dia' | 'semana' | 'mes' | 'semestre' | 'anio'
export type ReporteTab = 'prestamos' | 'ingresos' | 'logias' | 'libros'

export type DeudaUsuario = {
  usuario_id: number
  nombre: string
  apellido: string
  rut: string
  email: string | null
  cantidad_multas: number
  monto_total: number
  desde: string
}

export type MultasResumen = {
  total_usuarios: number
  total_multas: number
  monto_total: number
  usuarios: DeudaUsuario[]
}

export type CodigoAcceso = {
  id: number
  codigo: string
  generado_por: number | null
  created_at: string
  updated_at: string
}

export type TipoOperacionRegistro = 'prestamo_libro' | 'prestamo_equipo' | 'reserva_sala' | 'reserva_libro' | 'entrada'

export type CategoriaOperacionRegistro = 'prestamo' | 'reserva_sala' | 'reserva_libro' | 'entrada'

export type OperacionRegistro = {
  tipo: TipoOperacionRegistro
  fecha_hora: string | null
  usuario_nombre: string | null
  usuario_rut: string | null
  detalle: string | null
  estado: string | null
  atendido_por: string | null
  /** Nombre de la sede donde se registró; null si es anterior a las sedes o del portal. */
  sede: string | null
  origen_id: number
}

/** Una página del Registro absoluto (las operaciones vienen ordenadas por fecha, de la más nueva). */
export type RegistroAbsolutoResumen = {
  desde: string
  hasta: string
  total: number
  operaciones: OperacionRegistro[]
  current_page: number
  last_page: number
  per_page: number
  from: number | null
  to: number | null
}

/** Lo que hizo alguien en el sistema (Registro absoluto → Acciones del personal). */
export type AccionBitacora = {
  id: number
  fecha_hora: string
  actor: string
  actor_tipo: 'staff' | 'usuario' | 'sistema'
  modulo: string
  accion: string
  descripcion: string
  afectado: string | null
  datos: Record<string, unknown> | null
  /** Nombre de la sede de la sesión; null si es anterior a las sedes. */
  sede: string | null
}

export type BitacoraResumen = {
  desde: string
  hasta: string
  total: number
  acciones: AccionBitacora[]
  current_page: number
  last_page: number
  per_page: number
  from: number | null
  to: number | null
}

export type BitacoraOpciones = {
  modulos: { clave: string; nombre: string }[]
  /** Incluye las cuentas eliminadas: sus acciones siguen en la bitácora. */
  personal: { id: number; nombre: string; activo: boolean; eliminada?: boolean }[]
}

/** Llegada a una sala: quiénes quedaron presentes recién y quiénes ya habían entrado hoy. */
export type AsistenciaSala = { registradas: string[]; ya_presentes: string[] }

/** Respuesta al modificar los integrantes de una reserva de sala. */
export type IntegrantesReserva = {
  reserva_id: number
  cantidad_personas: number
  personas: TramoReserva['personas']
  // Solo si la llegada ya estaba confirmada y se sumó alguien: quedó presente.
  asistencia: AsistenciaSala | null
}

/** Respuesta al corregir la persona a cargo / actividad de una reserva por nombre. */
export type ActividadReserva = {
  reserva_id: number
  nombre_actividad: string
  descripcion_actividad: string | null
}

export type OpcionesUsuarios = {
  carreras: string[]
  trabajo?: Partial<Record<Usuario['tipo'], { unidades: string[]; cargos: string[] }>>
  tipos_documento: { clave: 'rut' | 'pasaporte' | 'dni' | 'otro'; nombre: string }[]
  tipos: Usuario['tipo'][]
  sexos: string[]
}

export type EstadoFilaImportacion = 'nuevo' | 'actualizar' | 'sin_cambios' | 'duplicado' | 'invalido'

export type FilaImportacion = {
  fila: number
  estado: EstadoFilaImportacion
  datos: Partial<Usuario> & { rut: string }
  /** Solo en quien ya existe: lo que cambia, como campo → [antes, después]. */
  cambios: Partial<Record<keyof Usuario, [unknown, unknown]>>
  mensajes: string[]
  existente: Pick<Usuario, 'id' | 'rut' | 'nombre' | 'apellido'> | null
}

export type ResultadoImportacion = {
  resumen: { total: number; nuevos: number; actualizados: number; sin_cambios: number; duplicados: number; invalidos: number }
  filas: FilaImportacion[]
  creados?: number
  actualizados?: number
}

/** Respuesta por páginas de la API (paginate() de Laravel): una página de filas y el total. */
export type Paginado<T> = {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

/** Inventario de recursos: una página y contadores calculados sobre todos los registros. */
export type InventarioEquipos = Paginado<Equipo> & {
  resumen: { total: number; activos: number; bajas: number }
  por_categoria: Record<string, number>
}

/** Historial de libros: una fila de la lista (el detalle de préstamos se pide aparte). */
export type LibroHistorialItem = {
  libro: Pick<Libro, 'id' | 'numero_ficha' | 'titulo' | 'isbn' | 'clasificacion'>
  copias: number
  total_prestamos: number
}

export type VistaPrestamos = 'activos' | 'vencidos' | 'devueltos' | 'todos'

/** Listado de préstamos: la página de la pestaña elegida y cuántos hay en cada pestaña. */
export type ListadoPrestamos = Paginado<Prestamo> & { conteos: Record<VistaPrestamos, number> }

export type VistaReservas = 'activas' | 'finalizadas' | 'no_show' | 'canceladas' | 'todas'

/**
 * En qué está una reserva de sala: pendiente de llegada, en uso, con la llave sin
 * devolver (ya terminó su horario) o su estado final (ReservaSalaService::situacion()).
 */
export type SituacionReserva = 'pendiente' | 'uso_desconocido' | 'en_uso' | 'sin_devolver' | 'finalizada' | 'no_show' | 'cancelada'

/** Una reserva de sala en el Listado de reservas (ReservaSalaService::paraListado()). */
export type ReservaListado = {
  id: number
  /** Las reservas que se repiten semana a semana comparten este código. */
  serie?: string | null
  sala: Pick<Sala, 'id' | 'nombre' | 'codigo' | 'tipo'> | null
  fecha: string
  hora_inicio: string
  hora_fin: string
  /** Hasta qué hora estaba reservada, si se liberó el resto al devolverla antes. */
  hora_fin_reservada: string | null
  duracion_minutos: number
  estado: 'activa' | 'finalizada' | 'no_show' | 'cancelada'
  situacion: SituacionReserva
  cantidad_personas: number
  titular: { rut: string | null; nombre: string | null }
  descripcion_actividad?: string | null
  nombre_actividad?: string | null
  personas: TramoReserva['personas']
  prestado_por: string | null
  devuelto_por: string | null
  hora_prestamo_real: string | null
  hora_devolucion_real: string | null
  /** Cómo se entregó la llave: 'codigo' (código de la sala en el mesón), 'manual' (desde la reserva) o 'BC' (código de barras, antes). */
  via: string | null
  /** Sin vencimiento por falta de confirmación en salas de Administración. */
  plazo_confirmacion: string | null
  /** Devolvieron la llave antes y el resto del bloque se puede liberar. */
  tiempo_sin_usar: TiempoSinUsar | null
  created_at: string
}

/** Listado de reservas: la página de la pestaña elegida, cuántas hay en cada pestaña y las salas para filtrar. */
export type ListadoReservas = Paginado<ReservaListado> & {
  conteos: Record<VistaReservas, number>
  salas: Pick<Sala, 'id' | 'nombre' | 'codigo' | 'tipo' | 'solo_administracion' | 'reserva_exclusiva' | 'solo_responsable' | 'activa'>[]
}

