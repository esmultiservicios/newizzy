# IZZY

## Ejecución por fases y criterios de aceptación

- Trabaja únicamente en el objetivo activo del prompt: Goal (objetivo), Context (archivos relevantes), Constraints (restricciones) y Done when (pruebas de finalización). Consulta Continuidad.md para conocer el estado, no para ejecutar automáticamente todos sus pendientes.
- Identifica los archivos y dependencias estrictamente necesarios; preserva cambios previos y el punto de recuperación. No hagas auditorías generales ni refactorizaciones fuera del alcance.
- Completa cada requisito del alcance activo, corrige fallos solucionables y detente cuando pasen las pruebas específicas. Si existe un bloqueo real, indica evidencia, impacto y prueba faltante; no declares éxito completo sin verificarlo.
- Cuando corresponda CRUD, valida creación, lectura, edición y eliminación o desactivación, reglas de negocio, persistencia, permisos y errores. Reutiliza componentes existentes.
- Revisa el diff y ejecuta pruebas de regresión relevantes al cambio. Actualiza Continuidad.md con el resultado de la fase, pruebas ejecutadas y pendientes, sin borrar el historial ni reabrir tareas cerradas.
- Los diseños aprobados son especificaciones visuales obligatorias: respeta estructura, proporciones, paleta, tipografía, iconos, espaciados y componentes. No los reinterpretes. Compara en navegador a tamaño real e itera sobre diferencias dentro del alcance; valida estados vacíos, con datos, interacción y responsive cuando apliquen. No inventes datos para imitar la referencia.

## Interfaz y formularios

- Reutiliza la paleta institucional, Bootstrap, los componentes de IZZY y su biblioteca de iconos. Cada acción lleva un icono semántico. Los botones de solo icono necesitan un nombre accesible y un tooltip. No uses botones blancos, degradados ni hover blanco; evita estados que oculten iconos o texto. Conserva el foco visible.
- En los modales, usa un encabezado con icono, título, subtítulo y X, un cuerpo con desplazamiento interno y un pie estable con las acciones alineadas a la derecha. Elige dimensiones estables y adaptables al contenido y al dispositivo. Comprueba estados de carga, validación, error y cambio de sección.
- Impide cerrar al pulsar fuera. Permite Escape, X, Cancelar y Cerrar en los diálogos que admiten cancelación. Confirma el descarte de cambios no guardados. Al abrir un formulario, enfoca el primer campo visible, editable y habilitado en escritorio. Evita forzar el teclado en pantallas táctiles.
- Conserva los valores en errores, consultas y actualizaciones parciales. Limpia datos únicamente cuando el usuario lo pida o al completar o cerrar definitivamente un formulario de seguridad. Evita reconstruir campos que conservan el foco o la entrada del usuario.
- Agrupa datos relacionados y distribuye los campos en columnas que se adapten a escritorio, tablet y móvil. Reutiliza Select2 y los estados de validación del proyecto.

## Implementación y entrega

- Sigue la arquitectura actual y conserva los identificadores, las acciones documentadas y las políticas de seguridad existentes. Centraliza comportamientos compartidos y limita los cambios a módulos relacionados.
- Cuando el cambio afecte al esquema, prueba la actualización de una base aislada y el alta con la plantilla. Compara tablas, columnas, motores, índices, restricciones y valores predeterminados con el diagnóstico estructural. Documenta diferencias intencionales. Aplica exclusivamente los bloques pendientes al esquema autorizado y preserva datos, permisos y configuraciones particulares.
- Mantén la estructura completa de nuevas instalaciones en `plantilla/plantilla_izzy.sql` y las modificaciones de actualización en `DB_Cambios.sql`. Asegura que las migraciones puedan volver a ejecutarse sin pérdida de datos. Sincroniza el esquema de cliente y mantén las estructuras centrales exclusivamente en DB_MAIN. Verifica la equivalencia estructural y el funcionamiento de un alta nueva y de una instalación actualizada.
- Usa datos sintéticos exclusivamente en entornos aislados de prueba. Conserva en el código y SQL oficial solo los catálogos y registros iniciales indispensables. Excluye productos, recetas, promociones, combos, mesas, clientes, usuarios y transacciones sintéticos de los scripts de instalación y las migraciones. Excluye también las credenciales y los archivos temporales. Preserva los datos reales durante todas las pruebas.
- Verifica sintaxis y comportamiento con los estados normales y de error. Cuando sea posible, comprueba la interfaz en escritorio, tablet y móvil, incluido el teclado, el desplazamiento y el cierre. Declara las pruebas que no se pudieron ejecutar.
- Trabaja y entrega directamente en Laragon. Evita ZIP, archivos descargables, paquetes incrementales, manifiestos y copias innecesarias. Evita el commit, push y despliegue automáticos.
- Conserva el servicio IIS para los reportes que lo utilizan. Mantén sus rutas, formatos y parámetros de envío.

- Comprueba el color original de los iconos en reposo, foco, selección y hover. Permite que los títulos ocupen varias líneas. Mide los diálogos antes y después de cambiar su contenido, desde 360 px hasta escritorio. Verifica el marcado y los estilos que carga la vista real.

## Referencia de componentes de cuenta

- En vistas/contenido/modals/vistasModals.php, reutiliza la estructura de Mi perfil, Modificar contraseña y Crear cuenta. Usa las secciones, el avatar de iniciales, los grupos segmentados y el directorio definidos en vistas/plantilla/css/my_style.css.
- Marca los requisitos con label.required y vincula la etiqueta al control. Usa el inicializador izzy-select2 de ajax/js/main.php, con búsqueda y dropdownParent del modal.
- Usa swal para confirmar acciones y showNotify para notificar resultados. Conserva la selección, el foco y las entradas del formulario ante errores.
- Comparte datos y filtros entre Detalle y Miniatura. Guarda únicamente la preferencia visual por usuario, empresa y módulo. Comprueba el color del glifo, incluido su pseudo-elemento, con el menú abierto.

## Modales superpuestos y Demo público

- Abre un modal secundario con Bootstrap y pasa el control que lo abre a .modal('show', control). El gestor compartido de ajax/js/main.php mantiene la pila, conserva el formulario inferior y restaura su foco.
- Actualiza la referencia de cambios con izzy:form-baseline al terminar una carga inicial asíncrona o un guardado confirmado. Búsquedas, filtros y vistas utilizan controles fuera de la serialización del formulario.
- Reutiliza account-section-heading, account-context y account-directory-items. Las tarjetas de Miniatura usan hasta tres columnas según el ancho y completan proporcionalmente su última fila.
- **ACTIVAR MODO DEMO PÚBLICO**. Solo tras solicitud expresa, configura IZZY_PUBLIC_DEMO=1 en el entorno PHP del sitio demo.izzycloud.app. Retira la variable o usa 0 para volver al modo de pruebas. En los demás hosts la política queda deshabilitada.
### Política de Demo y pruebas de 2FA

| Entorno | IZZY_PUBLIC_DEMO | IZZY_DEMO_2FA_TEST | IZZY_DEMO_2FA_OPERATOR |
| --- | --- | --- | --- |
| Demo habitual | 0 o ausente | 0 o ausente | Ausente |
| Demo privado de pruebas | 0 o ausente | 1 | Nombre exacto del operador HTTP |
| Demo público, tras autorización expresa | 1 | 0 o ausente | Ausente |
| Producción y Laragon | Ausente | Ausente | Ausente |

Los dos indicadores valen 0 por defecto y el operador queda vacío. Se cargan desde el entorno privado de IZZY. La política especial se aplica únicamente al nombre de servidor demo.izzycloud.app y es independiente de la configuración normal del autenticador en producción.

1. En cPanel, abre Domains y localiza el document root de demo.izzycloud.app. En Files → Directory Privacy, abre ese directorio, activa Password protect this directory y guarda. En Create User crea un operador HTTP con contraseña distinta de IZZY. Conserva las directivas generadas por cPanel en .htaccess cuando subas una versión. Referencia de cPanel: https://docs.cpanel.net/cpanel/files/directory-privacy/
2. Antes de activar el modo de pruebas, abre una ventana privada e intenta cargar el login y un endpoint del Demo. Apache debe solicitar autenticación. Ingresa con el operador HTTP. Esta identidad es independiente de tu administrador IZZY.
3. En el .env privado de Demo (normalmente /home/esmultiservicios/credentials/devizzy/.env, salvo IZZY_ENV_FILE), establece los valores de la fila Demo privado. Recarga desde la ventana privada. Si el login aparece después del reto HTTP, PHP recibió la identidad autorizada. La aplicación solo consulta REMOTE_USER o REDIRECT_REMOTE_USER entregados por el servidor.
4. Si aparece la pantalla institucional con HTTP 503, comprueba el directorio protegido y el registro PHP del sitio. El log distingue la ausencia del operador configurado de la ausencia de identidad HTTP en PHP. Si Apache aceptó el acceso y PHP sigue sin recibirla, pide al administrador de hosting que revise la propagación de REMOTE_USER en el vhost y el manejador PHP. Un HTTP 403 de IZZY indica una identidad HTTP distinta de la configurada. Si Apache responde 401, revisa las credenciales HTTP en Directory Privacy.
5. Para recuperar el acceso durante una instalación incompleta, desactiva IZZY_DEMO_2FA_TEST desde el archivo privado. Conserva Directory Privacy mientras revisas el acceso. Si ya configuraste TOTP en ID 1, reinstaura el modo privado y desactiva el autenticador con tu contraseña y un código vigente antes de reabrir Demo a visitantes.
6. Entra con el administrador IZZY de DB_MAIN, ID 1. Abre Verificación en dos pasos, valida tu contraseña, escanea el QR en el autenticador y confirma el código. Sal, entra con un código nuevo y luego desactiva el autenticador. Verifica un acceso normal antes de retirar el modo de pruebas y la protección HTTP.
7. Aplica la entrada v019 de DB_Cambios.sql en DB_MAIN si aún falta la tabla de auditoría. El restablecimiento revoca los tokens móviles, registra el evento y solicita el correo cuando corresponde.

## Cuenta y seguridad

Usa account-card, account-context, account-section-heading, account-avatar y account-data-list para mantener la misma jerarquía de paneles, mensajes y metadatos en los seis diálogos. Los cuerpos tienen altura intrínseca hasta el límite del viewport y comparten el gestor de modales anidados. La confirmación institucional identifica el alcance real de la operación. El centro de seguridad muestra el historial disponible, la sesión web actual y las familias móviles vigentes. La fecha de cambio de contraseña y la administración de otras sesiones web requieren registros que la aplicación aún no ofrece.

## Modalidades de acceso y etiquetas del autenticador

- Conexión a Cliente se abre desde Sistema y Navbar Top con el mismo modal. Autoriza únicamente operadores centrales activos registrados en DB_MAIN y exige reautenticación y el segundo factor aplicable. Mi perfil emite PIN de cinco minutos por empresa y usuario, con consumo atómico, revocación y verificador protegido. Conserva la bitácora sin PIN ni secretos.
- Mantén el entorno de soporte en una sesión delegada independiente, de hasta 30 minutos. Revalida operador, empresa, usuario y permisos en cada solicitud. La consulta es el alcance inicial y cada escritura requiere delegación explícita y permiso efectivo. No reutilices el login público ni la sesión institucional para asumir una identidad de cliente.
- Renderiza el nombre autenticado y su empresa como datos separados del navbar. La pantalla completa se rige por la API del documento y sus eventos. F11 pertenece al navegador.
- Las altas TOTP usan IZZY como emisor. La etiqueta toma el correo o nombre de usuario y añade (Demo) en ese entorno. Una cuenta cliente incorpora su referencia empresarial para distinguir cuentas que comparten correo. Las entradas vinculadas anteriormente pueden conservar su etiqueta local. No hace falta desactivar ni volver a vincular el autenticador.

## Cambios de contraseña, sesiones y navegación

- Comprueba la contraseña vigente en el mismo POST que guarda el cambio. Usa la cuenta y empresa de la sesión, CSRF y TOTP cuando esté activo. Responde en JSON, separa los errores de sesión, permisos, Demo, credenciales y transporte. Mantén separados el guardado y el aviso por correo.
- Prepara los datos y Select2 antes de presentar Mi perfil. Al actualizar Seguridad de la cuenta desde un diálogo hijo, conserva el historial paginado, el foco y el desplazamiento. Actualiza los indicadores en el mismo modal.
- Reutiliza IzzyWebSession para iniciar, expirar y rotar las sesiones web. El tráfico periódico no sustituye la interacción del usuario. Los identificadores rotados permanecen marcados para rechazar su uso sin invalidar la cookie nueva.
- Conserva un solo controlador del menú, actualiza sus controles cuando terminen los permisos y reutiliza el mismo DOM para los dos niveles. Persiste exclusivamente la preferencia visual de escritorio y tablet. En móvil el drawer se inicia cerrado.
- Mantén el contexto operativo y los permisos de POS en enlaces y vistas reutilizadas. La navegación parcial debe conservar URL e historial, cancelar solicitudes obsoletas y declarar qué vistas pueden actualizarse sin reinicializar los componentes compartidos. Conserva la navegación tradicional de las vistas que dependen del ciclo de vida de la página completa.
- Aplica los diseños aprobados según los criterios de aceptación visual de este archivo. Los indicadores, fotografías, estados y comparativos se obtienen de registros autorizados. Si el modelo no registra un dato, presenta el estado vacío correspondiente.

## Navegación y verificación de IZZY POS

- Carga el CSS del layout institucional en el encabezado y renderiza sus barras antes del contenido de la vista. Mantén el navbar, el menú lateral y el footer en la plantilla compartida de Empresarial y POS. El footer conserva su posición inferior desde el primer renderizado, durante consultas y entre módulos. Cada vista desplaza su contenido dentro del espacio reservado por la plantilla y mantiene su último elemento accesible. Integra la navegación inferior móvil y las barras operativas dentro de ese espacio.
- Mide los bordes del navbar, el área de trabajo y el footer durante la carga, la navegación parcial y la rotación. Verifica el primer renderizado y los fotogramas intermedios en escritorio, tablet y móvil, con contenido corto y largo, red lenta y errores. Conserva la geometría al mostrar el skeleton y muéstralo solo mientras haya una consulta activa. Comprueba la consola y el registro de red para detectar errores y lecturas redundantes.
- Usa el controlador compartido de navegación y el mismo ciclo de montaje y desmontaje para todas las vistas compatibles. Mantén el navbar, el menú y el footer fuera del fragmento y protege los formularios y las operaciones en curso. Documenta la dependencia concreta de cada ruta que requiera un documento completo.

- Verifica la ruta y el nivel del permiso en el servidor. Una rama visual puede agrupar acciones de un menú. Oculta grupos vacíos después de resolver los permisos de sus hijos.
- En las vistas con navegación parcial, monta y desmonta los manejadores por vista, cancela lecturas obsoletas, protege escrituras y cambios pendientes y conserva el contexto autorizado al usar Atrás y Adelante. Comparte el mismo contenido entre acceso directo y parcial.
- Para Select2 comprueba el valor enviado y la etiqueta visible al editar, duplicar y reabrir. Evita que un reinicio diferido borre valores cargados.
- Compara cada referencia con la pantalla real de Laragon. Registra por separado las pruebas de operaciones, permisos, concurrencia, adaptación y aceptación visual. Medir el ancho del documento por sí solo no acredita la aceptación visual.

## Rendimiento y ciclo de navegación

- Mide tiempos y solicitudes antes y después de optimizar. Reutiliza las lecturas idempotentes del mismo contexto y carga los módulos que el usuario abre. Usa lectura asíncrona y evita iniciar consultas o temporizadores de vistas ausentes.
- Acota al ciclo de cada vista los eventos, las tablas, los modales, los observadores y temporizadores. Cancela únicamente lecturas obsoletas y comprueba que una respuesta pertenezca a la vista vigente antes de aplicarla. Mantén visibles y utilizables las barras durante la carga y limita el indicador al contenido.
- Protege borradores, confirmaciones, cobros y escrituras con una sola operación activa. Mantén el bloqueo de salida hasta conocer el resultado y conserva la autorización y validación del servidor. Prueba navegación consecutiva, respuestas fuera de orden y operaciones fiscales en bases aisladas.
- Documenta la dependencia que justifica cada carga completa. Usa el controlador y el pie institucional compartidos y conserva filtros, historial, permisos e identidad del entorno.

## Interacción visual compartida

- En IZZY POS y Empresarial, mantener texto, iconos y acciones visibles y con contraste durante hover, foco, estado activo y deshabilitado. Conservar la opacidad y geometría del contenido. Evitar fondos blancos en controles, bordes oscuros añadidos y cambios que desplacen elementos vecinos.
- Centralizar los estados en el componente compartido. Usar transiciones de 150–220 ms, sombra discreta y, cuando corresponda, elevación por transform. Desactivar la animación y el desplazamiento con prefers-reduced-motion y evitar hover persistente en pantallas táctiles. Verificar con estilos computados y con el navegador real.
- Usa el componente de accesos rápidos del navbar superior en Empresarial y POS, incluido el panel de desbordamiento. Conserva el fondo transparente en reposo, el azul suave en hover y foco, y los colores semánticos de los iconos. Excluye fondos azul oscuro y estilos del menú lateral.
- Renderiza los tonos semánticos del menú lateral en el HTML inicial de Empresarial y POS. Carga sus estilos en el encabezado y conserva los tonos al aplicar permisos, abrir paneles y cambiar de vista. Usa las mismas dimensiones, fondo y hover en todos los submenús, incluido Conexión a Cliente.

## Versionamiento y correcciones integrales

- La versión vigente de IZZY es 7.3.1. Mantén la versión del sistema en core/version.php y reutilízala en Empresarial, POS y sus footers. Sincroniza README.md y Continuidad.md al cambiarla. Preserva las versiones independientes de las API, las dependencias y el historial.
- Incrementa PATCH para correcciones y mejoras menores aceptadas. Incrementa MINOR para funcionalidades nuevas y compatibles. Incrementa MAJOR únicamente con autorización expresa.
- Resuelve todos los casos equivalentes dentro del alcance autorizado. Centraliza las correcciones y reutiliza los componentes compartidos de KPI, tarjetas, gráficos, botones, modales, iconos y estilos. Evita duplicaciones y refactorizaciones masivas innecesarias.

## Motor comercial y relaciones de inventario heredadas

- Facturación Empresarial de escritorio, Facturación Empresarial móvil y Facturación Restaurante POS deben usar los mismos servicios de composición, emisión, inventario, costos, impuestos y trazabilidad. Conserva el contrato y la interfaz de cada modalidad. Verifica las tres por separado con individuales, combos, compuestos, borradores, emisión y reintentos sin movimientos duplicados.
- Mantén la misma cobertura en las fases de recetas, personalización, extras, promociones, descuentos, anulaciones y devoluciones. Una prueba de escritorio no acredita el recorrido móvil o POS.
- Producto Superior queda retirado como mecanismo operativo. Está prohibido reincorporarlo en formularios, altas, compras, ventas, preparación, transferencias o movimientos. Usa conversiones de unidad para un mismo inventario y kits, recetas o combos para composiciones. Conserva la venta individual de componentes.
- Conserva la referencia heredada únicamente para bloquear operaciones del grupo pendiente y para conciliarla con un acta administrativa. Verifica conteo físico, unidad, costo, almacén y lote por ficha. Archiva evidencia y relaciones en la misma transacción. Las bajas de réplicas crean movimientos nuevos trazables. Está prohibido sumar saldos entre fichas o reactivar la replicación al revertir.
- Al validar un bloque de trazabilidad, prueba respaldo y restauración, dos ejecuciones de la actualización y un alta limpia. Verifica motores, columnas, índices y restricciones. Limita el bloque `motor-comercial-trazabilidad` a los esquemas cliente de IZZY.
- Mantén las cantidades de compra, lotes y movimientos como decimales de seis posiciones. Usa las equivalencias registradas del SKU base y convierte desde la cantidad original. Comprueba contado, crédito, entradas con y sin lote y las tres modalidades de facturación. Conserva costo, impuesto, importe y saldos históricos.
- Prepara un esquema central aislado con las dependencias oficiales antes de validar 2FA y Pantalla de cliente. Comprueba respuestas autorizadas y rechazos de sesión, CSRF y permisos con las políticas activas.
- La Fase 1 de v7.1.0 está implementada y validada localmente. Sigue el [orden SQL por esquema](README.md#orden-sql-desde-7015-o-posterior).
- Registra la aceptación de CAMI y ZYNKO en el [seguimiento de cada integración](Continuidad.md#seguimiento-de-integraciones-de-facturación). Comprueba cada consumidor desde su backend con un vínculo de prueba y credenciales de alcance exclusivo. La prueba sintética de la API de IZZY y la aceptación del piloto NIVO se registran con su propio alcance.

## Rutas POS y alineación de filtros

- Filtra las rutas exclusivas de POS al construir la navegación operativa de Empresarial. Conserva esas entradas en el catálogo administrativo de planes y permisos. Resuelve Volver a Empresarial con permisos efectivos y rutas autorizadas de Empresarial. Excluye el acceso de cambio de entorno del resaltado de la vista activa.
- Registra las rutas de interfaz POS en `core/IzzyRutasPos.php`. Genera enlaces con el ayudante de ruta operativa y mantén las URL canónicas bajo `/pos/`. Conserva los parámetros funcionales y las entradas anteriores. Usa las rutas institucionales al salir de POS.
- Determina el contexto y verifica el permiso de la vista en el servidor antes de renderizar. La ruta canónica nunca concede acceso por sí misma. Mantén las API, los reportes IIS y las entradas públicas de dispositivos en sus contratos vigentes.
- Usa `izzy-filtros-alineados` para filas nuevas y `izzy-form-filtros` para formularios con filas Bootstrap. Comparte en `izzy-shell.css` la altura de inputs, Select2, fechas y botones. Alinea los bordes inferiores, conserva los Input Groups y deja que los controles se distribuyan en varias filas cuando falte espacio.

## Punto de venta y menú digital QR

- Resuelve la composición y el consumo de Empresarial y POS con IzzyInventario, IzzyCombosVenta e IzzyRecetas. Conserva la composición cotizada y el ID de línea de las cuentas preparadas. El armado al vender es explícito por versión de receta. Persiste el armado, su lote terminado, la salida fiscal y la traza en la misma transacción.
- Vincula consumos nuevos a su movimiento, empresa, línea fiscal o producción, almacén, lote y evento. Conserva los movimientos históricos. Comprueba reintentos, saldo vendible, conversiones y costos.

- Comparte la sesión operativa de Mesas, Catálogo y Comanda al expandir el catálogo y restaurarlo. Usa un solo campo para buscar y escanear. Conserva la categoría, la página y el pedido mientras la persona cambia de vista. Mantén acciones y totales móviles dentro del espacio útil del shell, encima del footer.
- En la comanda móvil, mantén foto, nombre, precio unitario, cantidad, subtotal y eliminar en una fila. Conserva el mismo control al actualizar la cantidad y verifica que el foco y el desplazamiento permanezcan estables. Deja los totales fuera del listado desplazable y pliega Observaciones conservando su valor. Comprueba las acciones de cocina, guardado y cobro según el estado de la cuenta y los permisos.
- Reutiliza `rs-mobile-controls` en los grupos táctiles de Punto de venta. Mantén icono y texto en una línea y un alto táctil de 44 px. Cuando falte espacio, agrupa opciones bajo un control con etiqueta visible. Conserva Promociones, Favoritos, los demás tipos de producto, las estaciones, las categorías y el selector de tamaño de página.
- Mide los controles y la primera fila del catálogo a 320, 360, 390, 412 y 430 px con altura útil de navegador. Comprueba los estados de caja y filtros, el pedido, el footer y la consola del navegador.
- Reserva la geometría del control de caja antes de consultar. Comparte una lectura en curso y reutiliza su resultado solo durante su vigencia. Vuelve a consultar tras apertura o cierre, mantén bloqueadas las operaciones pendientes de confirmación y conserva las validaciones de servidor. Mide desde la navegación hasta la disponibilidad de los datos con las mismas condiciones de red en ambas muestras.
- Vincula los accesos de menú digital con la empresa y el ámbito del código. Mantén generación y revocación bajo autorización administrativa. Protege el punto público con revalidación de mesa, disponibilidad y precios y una clave idempotente por solicitud. Registra la recepción en el borrador operativo dentro de la misma transacción que marca el pedido recibido. Conserva la numeración fiscal y el cobro dentro del flujo autorizado.

## Validación visual y primera carga de acciones

- Durante las pruebas funcionales en navegador, registra los errores de consola, las excepciones JavaScript y las promesas rechazadas desde la carga hasta el cierre o la reapertura. Corrige los errores atribuibles al recorrido y repite la prueba. Las comprobaciones de sintaxis complementan la ejecución real en navegador.

- Prepara la estructura del modal antes de abrirlo. Mantén el navbar y el footer debajo del mismo backdrop durante todo el ciclo, incluidos los diálogos encadenados. En listados, coloca filtros arriba, resultados o estados debajo, y contador, paginación y acciones en el footer. Publica el estado vacío únicamente al confirmar una respuesta válida.

- Abre y cierra los diálogos a través del gestor institucional con geometría estable desde el primer fotograma. Evita `.fade`, animaciones de entrada y salida y reglas de tamaño heredadas que compitan con el contenedor compartido. Prepara Select2 en el modal propietario y espera los datos de formularios editables antes de mostrarlos. En diálogos de consulta, usa estados internos de carga, vacío y error.
- Inicializa en el HTML cada acción dependiente de permisos o de datos aún pendientes como oculta o deshabilitada según su papel. Conserva medidas, icono, texto y continuidad del foco. Actualiza el estado desde los permisos efectivos y las respuestas válidas de caja, CAI, mesa o documento. Reutiliza izzyEstadoAccion en Facturación y Punto de venta. Evita retrasos artificiales, estados ficticios o reconstruir botones ante cada consulta.
- Comprueba el primer fotograma y la estabilización en recarga directa, navegación parcial y red lenta. Comprueba también fallos de consulta, una operación autorizada y el regreso al estado inicial. Compara escritorio, tablet y celular con capturas de Laragon tomadas a escala equivalente con contenido suficiente.
- Usa el diálogo institucional de productos y la misma acción de guardado desde ambos espacios. Conserva Select2 en el modal propietario y monta los menús de acciones que necesiten salir del área desplazable con el portal compartido. Comprueba que el backdrop cubra campos, paginadores, dropdowns e iconos del contenido anterior.
- Distingue en el menú QR consulta, código inactivo y vista previa cargada. Presenta abrir, descargar e imprimir después de confirmar que el código se puede mostrar. Nunca presentes una imagen vacía como un código válido.

## Especificaciones visuales de Punto de venta

- Reutiliza las variables de `vistas/plantilla/css/izzy-pos-visual.css` en POS, sus diálogos compartidos y Menú digital. Usa 42 px en los controles principales, 32–36 px en los compactos, 44 px como mínimo para objetivos táctiles, radio de 8 px en botones y 12 px en tarjetas, separación de 8 px entre botones y 12 px entre tarjetas, e iconos semánticos de 16–20 px.
- Aplica sólidos con primario #0078E7, institucional #102B40, éxito #078447, morado #7542C8, advertencia #E99A12, peligro #DC3545, fondo #F2F6FC y bordes #DCE5EF. Alinea el contador fiscal con las demás acciones y usa azul institucional sólido en Volver a Empresarial. Mantén el icono y texto visibles con reposo, hover y foco.
- Conserva búsqueda y escáner en el mismo Input Group. En Comanda coloca el grupo de cantidad dentro de la celda y verifica cinco renglones visibles en escritorio. Mantén una acción independiente para cada tarjeta de mesa y comprueba que seleccionar mesa lleve al catálogo en móvil.
- Mide con `getBoundingClientRect()` y `getComputedStyle()` los controles renderizados. Compara capturas individuales de 1920 × 1080, 1440 × 900, 1024 × 768 y 390 × 844, y del cliente QR. Verifica Pedidos del menú digital a aproximadamente 1000 px y 80vh, y el formulario compartido de producto a aproximadamente 1200 px, con Select2 de estación y desplazamiento dentro del modal.
