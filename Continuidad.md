# IZZY POS v034

## Punto de partida

El árbol local partió del commit `1d4222b` con avances sin publicar en POS, recetas, producción, inventario y pagos mixtos. Se conservó ese trabajo. No había un `Continuidad.md` en la raíz. Las vistas y acciones de Planes y Asignar Planes quedaron fuera de esta intervención. DB_MAIN conserva la experiencia Empresarial.

## Implementación

- La ruta autorizada `/facturasRestaurante/` abre el espacio operativo con menú independiente, mesas, catálogo, comanda y asistente móvil. Desde Empresarial incluye el acceso de regreso al Dashboard. Para clientes POS se carga desde su plantilla independiente. La familia comercial y los permisos siguen resolviéndose en el servidor.
- Editor de recetas desde Productos y Producción. Las versiones retiradas se conservan para ventas, subrecetas y lotes históricos.
- Preparaciones con ingredientes base, extras, sustituciones y retiros. Inventario fraccionario y desglose de subrecetas.
- Producción con lotes, cantidades obtenidas, merma, rendimiento y costo. El historial está disponible desde el producto.
- Composición versionada de combos con opciones, límites por categoría, ajustes por componente, precio especial y despacho por estación. Los descuentos vigentes se aplican al importe correspondiente con un único cálculo fiscal.
- Cocina y Barra comparten la vinculación institucional por código temporal. El dispositivo vinculado elige una estación autorizada. Se puede completar una línea de preparación individualmente.
- Caja activa y arqueo desde POS. El cobro utiliza el modal institucional de Facturas. Link de pago registra una operación ya confirmada por el proveedor y exige una referencia única por empresa. Se habilita desde Tipos de pago con el nombre `Link de pago` y una cuenta contable activa.
- Pantalla de cliente de solo lectura para POS y Facturas Desktop. El vínculo se limita a una apertura y vence al cerrar caja o a las doce horas. La publicación funciona en segundo plano y comparte solo datos de la venta visibles para el cliente.
- Menú POS con dos paneles laterales en escritorio y tablet. En móvil, el submenú usa el panel derecho y devuelve el foco al regresar. La preferencia de tamaño solo persiste en escritorio y tablet.
- Las promociones guardan su propia imagen optimizada en la base de la empresa. Se puede reemplazar o retirar. El catálogo utiliza la imagen promocional durante la vigencia y recupera la imagen del producto al retirarla.
- Facturas fiscales en carta, media carta y ticket, reportes e impresión mediante el servicio IIS institucional. El POS usa la misma vista previa y el mismo envío de parámetros que Facturas Desktop.

## Base de datos

- Esquemas operativos. Aplicar los bloques pendientes de inventario decimal, recetas y producción, promociones y comanda, ventas de combos, referencias de Link de pago, arqueo e imagen y vigencia de promociones de `DB_Cambios.sql`. Los bloques que invocan helpers se ejecutan con los helpers temporales oficiales del mismo archivo. `pos-promociones-imagen`, `pos-promociones-vigencia` y `pos-inventario-indices` pueden reejecutarse desde el diagnóstico en una base de cliente identificada.
- En Laragon se aplicó la estructura oficial pendiente de Pantalla de cliente y Cocina en DB_MAIN. En la base operativa local se aplicaron los bloques de estructura de Restaurante, inventario decimal, recetas, producción, promociones, combos y arqueo. Los scripts oficiales no incorporan datos sintéticos.
- DB_MAIN. Aplicar separadamente `central-cocina` y `central-pantalla-cliente`, más los bloques centrales preexistentes que falten. La vinculación y el historial de Cocina se consultan en DB_MAIN.
- La plantilla deja de crear las cinco copias históricas de Cocina en el esquema de cliente. Las instalaciones existentes las conservan para preservar sus datos. Son la diferencia intencional detectada por el diagnóstico entre el alta y la actualización.
- La plantilla y el SQL oficial conservan los catálogos iniciales operativos. Los datos de prueba se mantuvieron en esquemas aislados.

## Pruebas comprobadas

- MariaDB 10.11.11 y PHP 8.2.30. Importación de la plantilla en vacío y reejecución sobre una copia de v033. El diagnóstico comparó tablas, columnas, motores, índices, restricciones, relaciones y valores predeterminados.
- Inicio de sesión de la empresa POS aislada. Apertura, consulta y cierre con arqueo desde la interfaz. MariaDB confirmó el estado de cierre y el efectivo contado. Se recuperó, cobró y liberó una cuenta de mesa. La modalidad de mostrador ocultó las mesas en la vista real.
- Pantallas de 1500, 1024 y 360 px sin desborde horizontal del documento. Asistente móvil visible en el paso Productos.
- Edición de receta, selección de ingredientes y producción desde la vista real. Se persistieron cantidades fraccionarias, lotes, costo, rendimiento y merma.
- Venta con retiro de un ingrediente. El correlativo fiscal avanzó y el pago en efectivo quedó firme. El inventario conservó el ingrediente retirado y consumió los ingredientes seleccionados.
- Combo con un componente opcional, retiro de un ingrediente y venta de producto terminado con promoción. Cobro mixto persistido en dos medios, incluido Link de pago registrado con referencia. La salida del producto terminado se contabiliza en inventario del lote.
- Pantalla de cliente vinculada al POS y sincronizada con productos, descuento, ISV 15 %, ISV 18 % y total. Facturas Desktop publicó un producto escaneado y sus importes en la misma pantalla de solo lectura.
- Cocina y Barra. Se consumió un código temporal de vinculación, se confirmó la pantalla activa y se despachó un componente desde cada estación. La comanda de mesa conservó las instrucciones de personalización.
- Inicio de sesión y carga del POS por HTTPS en el Apache de Laragon. El vhost aislado abre en `https://newizzy.test:44334/facturasRestaurante/`. Usa configuración privada fuera del proyecto y un esquema de prueba independiente.
- Imagen propia guardada desde Promociones, recuperada como imagen optimizada y mostrada en el catálogo. El retiro eliminó su disponibilidad y una solicitud de mutación sin CSRF recibió 403.
- Horario de promoción en Honduras. Una prueba con sesión SQL en UTC comprobó vigencia antes y después de medianoche y expiración al terminar el horario. La definición de la vista coincide en plantilla y migración.
- La lectura de existencias dentro de una transacción usa el saldo vigente bajo bloqueo. Una segunda transacción con una instantánea anterior rechazó un consumo excedente y mantuvo el saldo y los movimientos correctos. Se comprobó también el rechazo del acceso al inventario de otra empresa.
- Cobro fraccionario desde el modal institucional con un producto terminado y una preparación. MariaDB conservó ambas cantidades en la factura pagada.
- Facturas Desktop cargó en la empresa POS. El Reporte de ventas consultó sus comprobantes y generó un PDF desde el botón del reporte.
- Pantalla completa activada y desactivada desde Chrome. La cabecera institucional conserva el control de pantalla completa. La prueba visual de los modales confirmó fondos sólidos y cierre sin backdrop residual.

- En el Apache de Laragon, una empresa aislada validó la entrada de POS y la entrada de Restaurante desde el Dashboard Empresarial. Chrome comprobó el regreso a Empresarial, los estados expandido, compacto y oculto, y los dos submenús hacia la derecha. A 360 px el asistente abrió Productos y permitió elegir Servicio y Mesas. Se comprobó la caja abierta, el modal de cierre con arqueo y el retiro del backdrop.
- El vínculo de Pantalla de cliente sincronizó un producto con su total en una segunda pestaña de solo lectura. Al revocarlo desde la interfaz, el visor perdió acceso y la caja permaneció abierta. La ruta HTTPS principal rechazó una publicación anónima con 401 y un vínculo inexistente con 410. El perfil de pruebas se restauró al terminar.
- Se reejecutaron `pos-promociones-imagen` y `pos-inventario-indices` en MariaDB 10.11 aislado. En el visor institucional de Laragon se comprobó el destino IIS original y el envío de `id`, `type`, `db` y `demo_sistema`.

## Refinamiento de navegación, Dashboard y caja

- Dashboard es la primera opción del menú POS y utiliza `/dashboard/`. La vista Empresarial conserva su ruta. El resumen consulta comprobantes fiscales vigentes, el saldo fiscal real, la apertura del usuario, cuentas abiertas, mesas y pedidos habilitados, los productos más vendidos y existencias en su mínimo. Los usuarios sin acceso a reportes de ventas ven sus propios comprobantes. Los indicadores de operación respetan modalidad, permisos y configuración.
- El menú lateral usa los formularios operativos existentes para clientes, catálogo, recetas y producción, combos, inventario y promociones. Sistema agrupa Facturas emitidas, Nota de crédito y Configuración del módulo. El control superior abre el menú en celular. En escritorio y tablet se conserva la contracción lateral.
- El estado de caja en la cabecera abre el mismo diálogo en los tres tamaños. Administrar caja usa el cuadre existente para mostrar efectivo esperado, cobros por medio, retiros e inversiones. Cerrar caja mantiene las comprobaciones de cuentas abiertas y el arqueo. El CAI muestra el número de facturas disponibles y el detalle de vigencia.
- En Laragon con MariaDB aislado se compararon las ventas y la cantidad de comprobantes del Dashboard con SQL. Se abrieron las doce acciones trasladadas al menú con sus permisos, incluida la validación administrativa. Se comprobó el modo mostrador con la preparación desactivada y se restauraron los valores de prueba. Chrome verificó el menú y el contador fiscal a 1510, 1024 y 360 px, la caja en escritorio y celular y las dimensiones estables al abrir sus movimientos. Esta intervención no requiere migración.

## Verificación pendiente

- El IIS local configurado en `http://localhost:58197/esmultiservicios.aspx` no aceptó conexiones durante esta intervención. La validación del PDF generado por IIS y de la impresión asociada requiere que el servicio original esté disponible.
- La verificación de salida en impresora física y la entrega externa por correo requieren una impresora y un remitente de pruebas. La emisión y confirmación automática de Link de pago dependen de la pasarela. El POS registra y valida la referencia de una confirmación externa.

## Correcciones visuales y operativas

- Dashboard POS permite consultar 7, 14 o 30 días, abrir los comprobantes del período y saltar a caja, cuentas, mesas y cocina según los permisos disponibles. Los productos e inventario mantienen sus detalles desplegables.
- Volver a Empresarial exige acceso al Dashboard empresarial. Las rutas del POS se autorizan en el servidor según su familia, los menús contratados y el perfil. ES MULTISERVICIOS conserva la familia Empresarial.
- Los controles de pantalla completa usan el mismo estado de Fullscreen API. El navegador puede finalizar ese modo al cambiar de página. Para el modo nativo, usa F11 o el menú del navegador. Alternar en la misma página conserva el formulario.
- Productos comerciales muestra nombres de planes, instalaciones activas, plantillas y los módulos y capacidades configurados. Asignar plan conserva el sistema en solo lectura y serializa Validar y Estado desde sus interruptores. El editor de configuraciones conserva el diálogo secundario.
- Pantalla de cliente admite un segundo monitor y dispositivos remotos con códigos de un solo uso válidos durante cinco minutos. La caja puede consultar y desconectar cada dispositivo. Los permisos y la apertura se verifican antes de publicar la venta. El bloque idempotente `central-pantalla-cliente` agrega `pos_pantalla_cliente_dispositivo` exclusivamente en DB_MAIN y se aplicó en el Laragon local y el esquema aislado.
- En Laragon se comprobó el filtro de 14 días, la apertura de comprobantes, el rechazo de rutas administrativas por un usuario POS y la activación y salida de Fullscreen API. El POS publicó el producto y total en el visor remoto. Se comprobó el rechazo del canje repetido y la pérdida de acceso al desconectar el visor.
- En Facturas Desktop se abrió una ventana secundaria, se escaneó un producto y se verificó el importe en el visor. La desconexión también se comprobó desde Facturas Desktop. A 360 px se verificaron el Dashboard de 30 días, su desplazamiento interno y el diálogo opaco de Pantalla de cliente.
- Con un administrador temporal del esquema aislado se probaron ambas familias comerciales, el editor secundario de configuraciones, el fondo de Acciones, la búsqueda Select2 y los valores enviados por Validar y Estado. También se comprobó el regreso al Dashboard Empresarial. Se retiraron el usuario y sus permisos de prueba.
- MariaDB confirmó la equivalencia del bloque central de Pantalla de cliente entre un alta vacía y el esquema actualizado, incluida su reejecución. Se cotejaron los registros existentes de recetas, producción, inventario, combos, promociones, mesas, comandas, estaciones, caja y pagos de la regresión v034. El modo F11 y Escape se verificaron con eventos simulados del controlador. Fullscreen API se ejercitó con un clic real en Chrome.

## Independencia operativa de POS y Restaurante

- Pantalla de cliente inicia la vinculación en el visor. El código de seis dígitos dura cinco minutos y el canje lo consume una sola vez. La caja autoriza el vínculo con un nombre y puede renombrar o retirar cada visor. El segundo monitor conserva su ventana independiente y Facturas Desktop utiliza el mismo emisor institucional.
- `central-pantalla-vinculacion` actualiza exclusivamente DB_MAIN. Agrega la tabla de solicitudes temporales y el nombre de cada pantalla. Se aplicó en Laragon y se reejecutó en la instancia aislada. MariaDB 10.11.11 confirmó la equivalencia de las tres tablas de Pantalla de cliente entre un alta central vacía y el esquema actualizado. Estas tablas corresponden al esquema central.
- Caja agrupa aperturas, movimientos e historial de comprobantes. El Dashboard, las pantallas administrativas y el menú de Restaurante preservan el contexto operativo. La salida a Empresarial exige permiso para el Dashboard empresarial. Compras, Proveedores y Reportes conservan los componentes y los servicios originales, incluido IIS.
- Recetas y producción incorpora una vista propia con materias primas, lotes, rendimientos, costos y productos terminados. El registro de la transformación usa un diálogo de operación. Inventario reutiliza existencias, entradas, transferencias y lotes. Clientes reutiliza el formulario de Restaurante y el controlador de bajas protege el cliente predeterminado y los clientes con facturas.
- En Chrome sobre Laragon y MariaDB aislada se probaron el vínculo inverso, canje repetido, renombre, sincronización de un producto, revocación y apertura del segundo monitor. El diálogo de Pantalla de cliente conservó su altura durante el cambio a Renombrar y se revisó a 1440, 1024 y 360 px. Se verificó el retiro del backdrop al cerrar.
- Se recorrieron las rutas POS de Dashboard, producción, inventario, clientes, caja, proveedores, compras y reportes de ventas y compras. Se comprobó el listado de materias primas, el costo estimado de producción, el diálogo de registro, las existencias, el alta, edición y baja de un cliente y el rechazo de Planes por URL desde POS. Las transacciones de venta, producción, cocina y promociones de la regresión anterior permanecen documentadas en sus secciones.
- Desde Empresarial, la prueba aislada confirmó que el menú de Restaurante conserva su plantilla al navegar a Dashboard, producción, inventario, clientes, caja, proveedores, compras y reporte de ventas. El enlace autorizado regresó al Dashboard Empresarial. Se restauró la configuración comercial del entorno aislado.
- Facturas Desktop vinculó un visor mediante el flujo inverso y el código de barras del formulario publicó un producto en esa pantalla. La revocación del vínculo y la pérdida de acceso del visor se confirmaron desde POS. El vhost habitual de Laragon redirigió correctamente al inicio de sesión. IIS siguió sin aceptar conexiones durante esta ejecución.

## Rediseño de las vistas administrativas de IZZY POS

- El Dashboard ocupa el ancho disponible y toma el origen POS de `factura_restaurante_cuentas`, incluyendo para el entorno Restaurante que se abre desde Empresarial. Los métodos de pago provienen de `pagos_detalles` y el canal del registro de servicio. El resumen muestra el período, el usuario cuando tiene permiso, el ticket promedio, la actividad fiscal, el comparativo y las miniaturas del catálogo. El CAI y el estado de caja conservan sus consultas institucionales.
- El filtro del Dashboard POS y los enlaces entre Dashboard, Combos y Promociones actualizan el contenido por HTTPS, conservan el navbar y sincronizan Atrás y Adelante. El servidor resuelve sesión, familia, permisos y contexto antes de devolver HTML parcial. Las vistas ligadas al ciclo completo de los scripts siguen navegando por página.
- Catálogo abre directamente el formulario compartido de productos. Categorías y Clientes reutilizan las vistas completas de Empresarial dentro del entorno operativo. Combos, Promociones y Configuración tienen rutas propias. Promociones guarda los datos y ambas asignaciones en una transacción. Los listados comerciales consultan ventas registradas, muestran paginación y exportan CSV.
- Recetas y producción incorpora un directorio que busca por nombre, código o categoría, una ficha con fotografía y costo estimado, y duplicación hacia un producto sin receta. Existencias y lotes muestra el costo, precio, saldo, mínimo y alertas de los lotes, con Detalle, Miniatura, paginación, filtros y CSV. Los movimientos y el inventario general conservan las vistas institucionales.
- Se reutiliza el visor de imágenes de la aplicación en Catálogo, Punto de venta y las nuevas vistas. Los controles de zoom conservan la proporción y el diálogo restaura el foco. El editor de productos conserva sus identificadores, carga de imagen y controles fiscales.
- En Laragon con MariaDB aislada se recorrieron las rutas de los módulos. En Chrome y Edge se midió el Dashboard a 320, 390, 768, 1024, 1366, 1440 y 1920 px. Se verificó la conservación del navbar, el historial entre módulos y la restauración del período. Se abrió el modal de producto desde Catálogo, se guardó y retiró una promoción con su asignación persistida y se creó, reabrió y eliminó un combo. También se probó el rechazo 403 de Configuración sin autorización y su guardado tras autorizar, además de Detalle, Miniatura, lotes y el cierre con restauración del foco del visor. El esquema oficial carece de cambios en esta intervención.
- Queda pendiente completar y verificar la navegación parcial entre los módulos heredados de Empresarial y POS, la paridad visual de las diez referencias, el filtro por sucursal, las vigencias y la importación de combos, las reglas adicionales de promociones y la importación de lotes. La regresión completa de todos los recorridos transaccionales y la comparación de cada pantalla en todos los tamaños también quedan pendientes. El estado de IIS se documenta en Verificación pendiente.

## 2026-12-05 · IZZY POS v034 · Continuación abierta

Se conserva el contrato de los reportes IIS. No se desplegó, confirmó ni empaquetó esta revisión.

### Implementación

- Sistema y Caja resuelven el nivel de permiso de Restaurante. Se ocultan ramas vacías. La navegación parcial comparte el contenido autorizado y el ciclo de entrada y salida entre Dashboard POS, Productos, Clientes, producción, existencias, configuración, promociones, combos y las dos vistas de salón. Los módulos heredados fuera de esa lista todavía pueden recargar la página.
- Dashboard admite fecha de corte y rango personalizado de hasta 366 días. Los datos operativos de caja, mesas y CAI siguen siendo actuales. El período comercial controla las ventas y su comparación. Se ajustaron filtros, tarjetas, porcentajes y posición de productos.
- posComandas y posMesas tienen directorios independientes. Continuar y Atender abren la venta por acción explícita. Se reforzó la cancelación y la asignación por empresa. Las cuentas abiertas conservan su mesa al cambiar el día. Los salones se derivan de las ubicaciones de mesas. Salones permite trasladar grupos o cambiar el nombre al asignar todas sus mesas. No existe un plano gráfico ni un registro independiente de salones vacíos.
- Clientes incorpora una ficha de contacto y agregados por empresa sujetos a permisos de Facturas y Cuentas por cobrar. Existencias incorpora valoración, filtros e importación transaccional de entradas. Combos incorpora selección de componentes, composición JSON, fechas y horarios nocturnos. Se corrigió la limpieza diferida de Select2 al editar.
- Para actualizar instalaciones de cliente se añadieron los bloques pos-combos-vigencia y pos-mesas-salon de DB_Cambios.sql. Revisar el diagnóstico antes de aplicarlos. No se aplicaron a producción.

### Verificaciones de esta revisión

- Laragon aislado en https://newizzy.test:44334/ con MariaDB de pruebas en 33134. Se verificaron Sistema, navegación entre módulos con navbar persistente, detalles de comanda, edición de mesas, reservas, cambios de estado y protección del historial. Dos solicitudes de reserva simultáneas para una mesa en una sesión produjeron una aceptación y un rechazo. Se comprobó el rechazo de redistribución con origen obsoleto. Se repitió la prueba con dos sesiones autenticadas independientes después de incorporar CSRF. Solo una reserva se confirmó. Se canceló y se retiraron exclusivamente la reserva y la mesa de esa prueba.
- Una importación con error en la segunda fila revirtió el lote. Una entrada fraccionaria válida generó el movimiento. Un combo con vigencia futura persistió al reabrir y quedó fuera de venta. Cinco verificaciones del límite nocturno pasaron. Se retiraron los registros creados para estas pruebas.
- Chrome y Edge recorrieron once rutas en 320, 390, 768, 1024, 1366, 1440 y 1920 px sin desbordamiento horizontal del documento en esa pasada. Posteriormente se ajustaron Salones, Clientes, navegación y Dashboard. En Chrome se comprobó la ficha y devolución de foco, el rango de tres días sin reemplazar navbar, el rechazo de fechas invertidas y los siete anchos del Dashboard. Revalidar los últimos cambios en ambos navegadores.
- La plantilla se importó en una base temporal nueva de 119 tablas, ya retirada. Se ejecutaron dos veces los dos bloques nuevos en la base aislada actualizada. Al comparar tablas, motores, tipos, nulabilidad, valores predeterminados, extras, índices y nombres y tipos de restricciones, las diferencias se concentraron en cinco tablas históricas adicionales del bloque central-cocina de DB_MAIN presentes en el entorno actualizado. No se copiaron a la plantilla ni se borraron de la instalación existente. Falta verificar ambos recorridos funcionales completos y las definiciones de claves externas.
- Se revisó sintaxis PHP y JavaScript y se ejecutó git diff --check. Estas comprobaciones no certifican ausencia de regresiones.

### Punto de continuidad

Mantener abierta la aceptación de los 21 apartados. Completar la comparación individual de las diez referencias, los recorridos heredados de ambas plantillas, alcance por sucursal, reglas de promociones en cobro, conciliación y movimientos, detalles de producción, clientes y configuración. Verificar acceso directo por rol, F11 real, regresión transaccional completa y los cambios posteriores a la medición de anchos. No sustituir los reportes IIS ni introducir datos ilustrativos.

### Promociones y comprobaciones posteriores

El listado incluye descuentos, vigencias, asignaciones, ventas, acciones, filtros y exportación filtrada. El total de facturas se calcula con ROLLUP para contar una sola vez cada factura dentro del período autorizado. El importe medio considera solo líneas promocionales. El asistente pagina las opciones y muestra la selección y una estimación por unidad. La copia puede reutilizar la imagen de la empresa. La estimación no sustituye la cotización fiscal.

En Chrome se verificaron el filtro monetario, Limpiar, la edición, el cambio de selección con recálculo, la apertura del borrador duplicado y el descarte. No se comprobó el guardado de una copia con imagen. Se volvió a recorrer la navegación parcial desde Dashboard hasta Configuración pasando por Productos, Clientes, Inventario, Comandas, Mesas y Producción. Se conservó el nodo del navbar y cambiaron los títulos. Se comprobó la carga conjunta de registros y métricas en Promociones y Combos. Los demás criterios abiertos se mantienen.

### Alertas de inventario

Existencias incluye búsqueda por lote, alertas seleccionables, vencimiento, almacén y cantidad por lote en Detalle y en la exportación de la selección. Conserva el saldo de movimientos por producto sin sumarlo nuevamente por lote. El resumen y el detalle usan el día de Honduras. En Chrome se comprobó el filtro sin coincidencias, Limpiar y la separación de un lote vencido y otro justo en el límite de siete días. Ambos registros temporales se retiraron y se comprobó su ausencia en la base aislada.

### Acceso y protección de operaciones

En https://newizzy.test/ y /login/ se obtuvo el formulario sin error fatal. Sin sesión, facturasRestaurante, posMesas y posComandas condujeron al Login. Las escrituras de salón y la cancelación de cuenta requieren el token de sesión compartido por las vistas de venta y administración. En ambas rutas aisladas se verificó el rechazo sin token y el alta y eliminación con token válido. Recargar las pestañas ya abiertas antes de utilizar estas operaciones.

## Fase 1A · Pantalla inicial de IZZY POS

- La entrada desde Empresarial y el destino inicial de usuarios POS comparten la selección de inicio. El servidor abre Dashboard cuando existe ese permiso. En caso contrario usa el primer enlace navegable autorizado en el orden del menú. Con el menú vacío muestra el aviso institucional Autorización Requerida con HTTP 403.
- En el Apache aislado de Laragon (44334, MariaDB 33134), se verificaron ambos puntos de entrada mediante sesiones efímeras. Los seis recorridos devolvieron Dashboard, Clientes o el aviso 403 según el rol. También se comprobó el rechazo de Dashboard directo sin permiso y que Punto de venta directo sigue disponible con autorización. Se retiraron las sesiones y sus registros de prueba.
- Fase sin cambios de esquema, permisos ni diseño. La prueba HTTP partió de sesiones registradas en el entorno aislado.

## Fase 1B · Dashboard POS premium

- Se reprodujo la jerarquía de la referencia con cinco KPI, banda de alertas, barras de ventas, anillos de cobros y órdenes por canal, productos, actividad, caja, CAI y accesos rápidos. El bloque inferior conserva facturas, cuentas y comparativos. Las métricas del período respetan empresa y alcance de ventas, y los estados operativos indican el valor actual. La alerta de cocina usa la marca de urgencia existente. El modelo no define un umbral de retraso.
- En Edge y el Apache aislado de Laragon se comparó la vista con la referencia a 1600, 1024 y 390 px. Se comprobaron filas alineadas, desplazamiento hasta el último bloque y footer, gráficos con datos, hover, movimiento reducido, filtro personalizado sin recarga, estado vacío, y apertura de Productos desde un acceso autorizado. Reporte de ventas se omitió para el rol que no tiene ese permiso. Los datos existentes del período devolvieron L 1,643.39, 5 órdenes y 1 cliente registrado. La caja cerrada se comprobó en el navegador.
- En el esquema aislado, la apertura de L 125 con un retiro de efectivo de L 15 produjo L 110 esperados. Se retiraron las dos filas efímeras y las sesiones de navegador. Sin migraciones ni cambios de navegación o permisos.

## Finalización visual del Dashboard POS

- Se integraron el encabezado, la fecha única o rango, el alcance y los filtros; se uniformaron KPI, comparativos, accesos y estados vacíos. Caja y CAI mantienen sus acciones visibles. Se añadió participación de productos y un historial de comprobantes, órdenes, comandas y aperturas propias cuando aplican.
- El hover general de botones imponía texto blanco, incluso en controles claros. Se retiró esa declaración global y se aplicaron fondos sólidos y contraste estable a Expandir, Buscar y Notificaciones en el componente compartido. No se cambiaron destinos, permisos ni lógica fiscal.
- En Edge con Laragon aislado se verificaron 1600, 1024 y 390 px, igualdad de filas, footer, estados con y sin movimientos, gráficos, fecha única, filtro parcial, apertura de Catálogo, ocultación de acceso de reportes, movimiento reducido y estilos computados de Caja, CAI, comparativo, accesos y navbar. Se comprobaron Caja abierta y cerrada y CAI Vigente, Próximo a vencer, Vencido, Agotado y Por iniciar. Se restauró la secuencia y se retiraron la apertura y las sesiones efímeras.
- Pasaron la sintaxis PHP y la revisión de diferencias. La verificación de hover se concentró en los componentes intervenidos.
- Se confirmó también la variación de −100 % al pasar de un día con ventas a otro sin ventas, y la alternancia del menú entre compacto y expandido.

## Ajuste final de distribución POS

- Se retiró el margen superior heredado exclusivamente cuando se muestra el Dashboard POS. La separación del encabezado respecto al navbar pasó de 41 a 8 px en escritorio, tomando como referencia Punto de venta. El encabezado pasó de 155 a 137 px. Se conservaron los componentes y no se modificó Punto de venta.
- Edge en Laragon recuperó 8 px de separación a 1600, 1024 y 390 px. Las tarjetas de la misma fila conservaron su altura y no hubo desborde horizontal.
- Se comprobaron estilos computados de hover en 50 elementos visibles de POS y 32 de Empresarial. En el Dashboard Empresarial aislado se reprodujo una excepción JavaScript Unexpected token <, fuera del ajuste CSS de distribución.

## Corrección puntual de JavaScript en Empresarial

- Edge identificó que getPrivilegioUsuarioTipo.php y getTipoUsuarioAccesos.php emitían avisos PHP en HTML al faltar el tipo de usuario o su parámetro. El cliente procesaba la primera respuesta con eval. Se normalizaron las respuestas JSON y se eliminó la evaluación de texto en este recorrido, conservando la consulta de permisos válida.
- En Laragon aislado, Empresarial cargó sin errores de JavaScript y se comprobaron cuatro respuestas JSON, incluida la secuencia fiscal y la consulta de permisos con y sin parámetro. POS conservó sus cinco KPI y sus ventas. Se retiraron las sesiones y los perfiles temporales.

## Fase 1C.1 · Estados activos de navegación

- La selección inicial comparaba solo el pathname y marcaba varios enlaces. La navegación parcial existente tenía una segunda selección independiente. Se unificó el estado visual del menú superior y lateral con ruta, entorno y ancla, excluyendo los controles de rama, acciones y cambios de entorno. Restaurante y Volver a Empresarial conservan su destino y usan el estilo secundario.
- En Edge con Laragon aislado, se verificó el selector con las 45 rutas laterales autorizadas del perfil Empresarial y las 35 del perfil POS. La prueba interactiva cambió de entorno en ambos sentidos y recorrió Dashboard y Clientes, recarga, Atrás, Adelante, modo compacto y drawer móvil. Se retiraron las sesiones y perfiles temporales.

## IZZY 7.0.0 · Base del sistema

- Se establece 7.0.0 como versión base de Empresarial e IZZY POS. Incorpora la evolución operativa de POS, el inicio según permisos, el Dashboard premium y los estados de navegación compartidos. Las secciones anteriores conservan el historial y los resultados de cada fase.
- El footer compartido, la configuración y el endpoint de consulta obtienen la versión de core/version.php. Se retira la resolución anterior mediante Git y la variable IZZY_APP_VERSION. Las versiones independientes y los registros históricos se conservan.
- Cambios aplicados al proyecto local, pendientes de despliegue.
- En Edge sobre Laragon aislado se comprobó que Empresarial y POS publican 7.0.0 en el HTML de su footer. El endpoint compatible devolvió la misma etiqueta. Se retiraron las sesiones y el perfil efímero.

## IZZY 7.0.1 · Navegación compartida y footer

- El layout institucional reserva el espacio de las barras y desplaza el contenido de forma independiente. Punto de venta conserva el desplazamiento de sus paneles operativos y el pie fiscal comparte el espacio del layout con el footer institucional.
- Conservan navegación parcial Dashboard, Productos y Clientes en Empresarial y POS. POS incluye Comandas, Mesas, Producción e Inventario operativo. El servidor decide después de resolver el contexto y los permisos. El controlador cancela las lecturas reemplazadas, restaura el scroll al usar el historial y espera al CSS antes de montar el fragmento. El Dashboard Empresarial desmonta sus peticiones, intervalos y gráficos.
- En Edge con el Laragon aislado se comprobaron las 44 rutas de Empresarial y las 34 de POS accesibles desde el menú del perfil de prueba mediante el contrato de fragmentos. Se probó de forma interactiva Dashboard y Clientes en ambos entornos, Atrás y Adelante, el estado activo, el bloqueo de salida con el modal de Clientes abierto y la entrada y salida de pantalla completa mediante el control del navbar. Ambos footers mostraron 7.0.1. A 1440, 1024 y 390 px se midieron la visibilidad del footer, la separación del contenido y el desplazamiento inicial, intermedio y final de los Dashboard. También se midió en Productos, Inventario, Facturas, Reporte de ventas, Comandas, Mesas, Producción e Inventario operativo. Punto de venta se comprobó a 1440 y 390 px. Se verificó el footer en Cajas y el desplazamiento hasta el fin de un contenedor en Facturas, Compras y Cotizaciones sin guardar operaciones.
- Requieren documento completo el cambio Empresarial/POS y las vistas con barras o restricciones propias del entorno. Punto de venta usa un espacio operativo con arranque y diálogos propios. Cocina y Barra se sirve desde `cocina/index.php` con la vinculación de dispositivos. Los enlaces públicos, descargas y reportes externos conservan su documento de destino.
- En el menú Empresarial continúan con carga completa Facturas, Factura móvil, Cajas, Cotización, Proveedores, Facturas de compra, Inventario, Transferencias, Contabilidad y sus submenús, Colaboradores, Contrato, Nómina, Asistencia, Historial de accesos, Bitácora, Reporte de ventas, Cuentas por cobrar, Reporte de cotizaciones, Reporte de compras, Cuentas por pagar, Puestos, Usuarios, Secuencia, Empresa, Almacenes, Ubicaciones, Medidas, Privilegios, Tipos de usuario, Categorías, Correo, Impresoras y Programa de puntos. Sus páginas dependen de los scripts, modales y otros elementos que la plantilla carga al abrir la ruta completa. En POS siguen con carga completa Punto de venta, Cajas, Categorías, Inventario general, Transferencias, Proveedores, Facturas de compra, Cocina, Historial de accesos, Bitácora, Reporte de ventas, Cuentas por cobrar, Reporte de cotizaciones, Reporte de compras, Cuentas por pagar, Puestos, Usuarios, Secuencia, Empresa, Almacenes, Ubicaciones, Medidas, Privilegios, Tipos de usuario, Correo, Impresoras y Programa de puntos.
- La versión se lee desde `core/version.php`. La actualización es local y no requiere migraciones.

## IZZY 7.0.2 · Menús y navegación

- Los accesos de cambio de entorno comparten los estilos normales y hover del menú. La ruta efectiva, sus grupos padre y su acceso equivalente en la barra superior usan el estado compartido. Se limpian las clases activas heredadas.
- El catálogo de navegación se consulta en hasta tres lecturas agrupadas, una por nivel. El documento incluye los permisos de navegación y acciones del usuario desde una sola conexión de la empresa. La sesión, empresa, usuario, rol, tipo, plan y contexto comercial delimitan la reutilización. Los fragmentos verifican que el usuario siga activo y que su rol y tipo coincidan. El servidor conserva la autorización de destino y la actualización periódica del menú. Un cambio de contexto descarta el fragmento anterior.
- En Edge, con tres cargas directas por ruta en el Laragon aislado, la mediana del fin de la solicitud que habilitaba el menú en Dashboard fue 4480 ms en Empresarial y 2704 ms en POS. El marcador del menú resuelto pasó a 188 ms y 694 ms, respectivamente. Las nueve combinaciones de ruta y entorno medidas pasaron de 3–7 solicitudes iniciales de permisos a 0. La duración de la carga completa varió entre rutas. Esta medición del menú no equivale a la carga de todo el documento.
- Caja e Inventario general comparten el ciclo parcial. Se verificaron entradas consecutivas en ambos entornos, los mismos elementos del navbar, menú y footer, un script por módulo y un listado por entrada. Se comprobaron los modales de Movimientos y Ajuste, la protección de Atrás con el modal abierto, el rechazo de un rol desactualizado y de un destino fuera de POS, el clic duplicado con un solo GET y la geometría del footer a 1440, 1024 y 390 px. El enlace Volver a Empresarial usó el hover normal en el entorno Restaurante. El perfil Empresarial de la base aislada no muestra el enlace de menú Restaurante.
- Facturas sigue en documento completo por el pie de totales fiscal separado del contenido, los inicializadores de cupo y nota de crédito embebidos y los eventos ligados al documento del editor. Los cambios de entorno, Punto de venta, Cocina y las demás excepciones de 7.0.1 siguen en documento completo, salvo Caja e Inventario general. Las rutas conocidas de carga completa ya se abren directamente, sin una consulta preliminar de fragmento.
- Cambios locales. La actualización no requiere cambios SQL.

## IZZY 7.0.3 · Navegación fiscal y rendimiento

- Facturas, Cotización y Facturas de compra comparten el montaje de editores, modales, cupos y pies de totales. Facturas mantiene Nota de crédito y Pantalla de cliente. Asistencia monta su lista al entrar, cancela lecturas al cambiar de vista y limita su reloj al diálogo visible.
- Se unificaron las lecturas de caja y disponibilidad fiscal, se reutilizan los porcentajes de ISV cargados y se suprimió la consulta de Asistencia fuera de su vista. El controlador cancela lecturas de la vista saliente y conserva barras, ruta, historial y borradores. Los formularios y cobros mantienen un bloqueo de salida durante la confirmación y el envío, con los controles del servidor vigentes.
- En tres cargas directas por entorno en Edge con Laragon, la mediana hasta DOMContentLoaded de Facturas pasó de 2754 a 1463 ms en Empresarial y de 1828 a 1622 ms en POS. Desde un Dashboard ya abierto, tres entradas parciales tuvieron medianas de montaje de 1156 ms y 704 ms respectivamente. Cada entrada hizo una sola lectura de caja y una de disponibilidad fiscal. Antes había tres de caja y entre tres y cinco de disponibilidad por carga directa.
- Se comprobó que Facturas, Cotización y Compras conservan las barras y dejan visibles los totales y el footer a 1440, 1024 y 390 px en los entornos donde están autorizadas. Se probó navegación sucesiva, Atrás, cambios sin guardar, exoneración, Asistencia y una respuesta deliberadamente retrasada que no sustituyó Clientes. El borrador incompleto fue rechazado por el endpoint real y el doble envío produjo un POST. Los recorridos comprobados no presentaron excepciones JavaScript.
- En un clon descartable del MariaDB aislado se guardó un borrador real con base L 20, ISV L 3, total L 23 y numeración fiscal sin consumir. El mismo borrador se emitió en el clon con total L 23 y correlativo asignado. El endpoint real de efectivo registró un solo pago de L 23 y rechazó el reenvío. Se descartó el clon. La consulta de Nota de crédito devolvió un documento con dos líneas y la apertura del modal quedó bloqueada porque el tipo de documento estaba inactivo en la base de prueba. La emisión de Nota de crédito y la impresión IIS quedaron fuera de lo comprobado.
- Los cambios de entorno conservan su documento completo para reconstruir el contexto autorizado. Punto de venta conserva su espacio operativo y Cocina su entrada y vinculación de dispositivos. Factura móvil mantiene su arranque propio. Las demás pantallas de documento completo de 7.0.2 que no se migraron conservan sus inicializadores, modales específicos o barras de ruta sin ciclo parcial certificado. Se conservan las salidas de descarga y los documentos externos.
- Cambios locales, sin actualización SQL.

## 2026-12-06 · Acciones del Dashboard · validación de 7.0.4 pendiente

- Administrar caja y el acceso rápido Caja comparten la ruta autorizada Cajas. Stock bajo abre Existencias con el filtro activo. Las alertas de cocina abren Comandas con el filtro de preparación o urgencia, incluso cuando una comanda tiene partidas en distintos estados. El acceso rápido Cocina conserva la pantalla de vinculación.
- Los enlaces del Dashboard Empresarial consultan los permisos de cada destino y usan la navegación compartida. El acceso del gráfico de productos lleva al catálogo con una etiqueta explícita. Se eliminaron las transferencias como destino de ese gráfico.
- En Laragon aislado se ejecutaron los accesos POS visibles para el operador, incluidos Caja, Productos, Clientes, Inventario, Punto de venta, Comandas, Mesas y Cocina. Se comprobaron ambos filtros de Comandas, Stock bajo, el período de siete días con navbar y footer conservados y la ocultación de Reporte de ventas al operador. Se comprobó sintaxis PHP y JavaScript y git diff --check.
- Sigue pendiente la ejecución de las acciones del Dashboard Empresarial con una sesión autorizada, la consulta de reportes con rol habilitado y la matriz de permisos de Cajas. La versión central se mantiene en 7.0.3 hasta superar la aceptación solicitada.

## 2026-12-06 · Cierre de IZZY 7.0.4

- Dashboard Empresarial en Laragon aislado. Se verificaron Clientes, Proveedores, Reporte de ventas, Reporte de compras, Catálogo y Secuencias. Se comprobaron los cambios de período y el plegado de gráficos y secciones. Se probaron búsqueda, limpieza, actualización y las vistas Detalle y Miniatura de documentos fiscales. Se verificó la generación de tres PNG y un XLSX interceptando la descarga, y se abrió el visor del PDF fiscal. La selección fiscal tenía una sola página.
- El Dashboard consultaba el primer nivel de submenú para los reportes. Se corrigió el permiso de segundo nivel en ambos Dashboard y en el resumen de ventas de POS. Se abrió Reporte de ventas con el rol habilitado y se aplicó la consulta desde el formulario. Se mantuvo el contrato IIS.
- Con el permiso de Cajas desactivado solo para el operador sintético se ocultaron los enlaces a Cajas y el acceso directo mostró Autorización Requerida. Se restauraron la modalidad y el permiso de la prueba aislada.
- Versión central y documentación sincronizadas a 7.0.4.

## 2026-12-06 · Rutas POS y filtros · aceptación de 7.0.5 abierta

- IZZY POS resuelve las URL de interfaz desde un catálogo central bajo /pos/. Las entradas anteriores admitidas redirigen conservando los parámetros funcionales. Navbar, lateral, accesos y contenido parcial consumen el mismo catálogo. Pantalla de Cocina conserva su documento independiente y su enlace público de dispositivo.
- En Laragon aislado se recorrieron las rutas de menú visibles para el operador POS, incluidas Reporte de ventas, Cajas, Comandas, Mesas, Productos e Inventario. Se comprobó la redirección de Dashboard con entorno y período anteriores, la conservación de navbar al abrir Clientes, Atrás y Adelante, la negación de Planes y la conservación del footer en vistas operativas.
- Dashboard POS y Reporte de ventas midieron 42 px en sus controles verificados a 1440, 768 y 390 px. Se comprobó el borde inferior común cuando comparten fila y la distribución sin desbordamiento en móvil. Reporte de ventas utiliza la vista compartida en ambos entornos.
- Falta ejecutar la matriz independiente con un perfil Empresarial que tenga acceso a Restaurante y verificar el cambio de entorno de ida y vuelta. Falta la aceptación visual global de los formularios equivalentes. Se mantiene 7.0.4 hasta superar esas pruebas.

## Cierre de IZZY 7.0.5

- En Laragon aislado, el perfil Empresarial autorizado abrió Restaurante desde el lateral, entró en /pos/dashboard/ y regresó por Volver a Empresarial. Se comprobó el enlace activo, el contexto de cada plantilla y el footer durante las tres etapas. La modalidad de la empresa sintética se restauró.
- Se extendió la regla compartida de 42 px a las filas de formularios de filtros que aún utilizaban la estructura institucional anterior. Se comprobó en el navegador a 1440, 768 y 390 px en Dashboard POS, Clientes, Productos, Cajas, Inventario, Reporte de ventas, Cuentas por cobrar y pagar, Movimientos, Comandas y Promociones. Se inspeccionó visualmente la alineación en Clientes de Empresarial y Dashboard POS. Las vistas medidas conservaron el ancho del dispositivo.
- Versión central y documentación sincronizadas a 7.0.5. Pasaron la comprobación de sintaxis de la versión y git diff --check.

## IZZY 7.0.6 · Integración de permisos POS en validación

- El bloque pos-catalogo-permisos registra Mesas, Comandas, Producción y Configuración a primer nivel, y Combos y Promociones a segundo nivel. Usa el catálogo existente en DB_MAIN y en cada cliente, con los mismos identificadores reservados. Conserva las asignaciones previas mediante la herencia inicial del padre y no reescribe revocaciones en reejecuciones. Verificar que los identificadores reservados estén libres antes de aplicar el bloque.
- Las vistas y operaciones administrativas usan el permiso del módulo, junto con las restricciones existentes. La consulta de configuración operativa y el selector de mesa de la venta conservan su contrato compartido. La lectura del plan de una empresa consulta su asignación central por petición. La firma de navegación incluye permisos, niveles y acciones. Las pestañas POS consultan nuevamente al recuperar visibilidad.
- Se aplicó dos veces la migración a DB_MAIN y al cliente POS aislados y se importó la plantilla en una base temporal nueva, luego retirada. Se comprobaron cuatro entradas de primer nivel y dos de segundo nivel. En Laragon abrieron los seis módulos autorizados. Revocar Comandas en el plan y Promociones en el rol devolvió HTTP 403 en ambas rutas y consultas AJAX, mientras Mesas siguió accesible. Se restauraron los permisos después de la prueba.
- La aceptación sigue abierta. Falta probar el ciclo completo de alta, edición y asignación de planes desde los formularios, y permisos de usuario desde los formularios. En una sesión abierta se revocó un permiso del rol sintético y el fragmento siguiente devolvió una firma distinta, la señal que utiliza el controlador para renovar la navegación. El permiso se restauró. Falta completar la revisión de acciones equivalentes. La versión central permanece en 7.0.5.

### Verificación de cierre de 7.0.6

La asignación de menú y de submenús de primer y segundo nivel ahora comparte la validación de sesión central, permiso de Planes y CSRF con el formulario comercial. Las tres solicitudes desde una sesión POS de Laragon aislado devolvieron HTTP 403.

La consulta de solo lectura a DB_MAIN local encontró cero de los cuatro módulos nuevos de primer nivel y cero de los dos de segundo nivel. Aplicar el bloque pos-catalogo-permisos de DB_Cambios.sql en DB_MAIN y en cada esquema cliente aplicable. La comprobación no ejecutó la migración en la instalación local.

El esquema central aislado tiene el catálogo, pero carece de asignaciones habilitadas para los formularios de Planes y Asignar planes en el perfil disponible. Queda pendiente preparar un perfil central sintético autorizado y ejecutar el ciclo de formularios de planes, roles y usuarios. La versión permanece en 7.0.5.

### Actualización local del catálogo POS

1. Haz una copia de seguridad de DB_MAIN y de los esquemas cliente a actualizar. Identifica los nombres reales en la configuración privada de Laragon y en el registro central. Verifica que los IDs 70401 a 70404 de submenu y 70401 a 70402 de submenu1 estén libres o pertenezcan exactamente al mismo módulo descrito en el bloque.
2. Abre el editor SQL de MySQL con DB_MAIN seleccionado mediante USE y ejecuta exclusivamente la sección delimitada por `-- IZZY BLOQUE INICIO pos-catalogo-permisos` y `-- IZZY BLOQUE FIN pos-catalogo-permisos` de DB_Cambios.sql. Usa una conexión UTF-8.
3. Repite el mismo bloque en cada esquema cliente aplicable. El catálogo y los permisos pertenecen a cada esquema y la sincronización usa los IDs reservados. Las instalaciones nuevas ya incluyen el bloque en plantilla/plantilla_izzy.sql.
4. Comprueba en cada esquema cuatro filas de primer nivel (posMesas, posComandas, posProduccion y posConfiguracion) y dos de segundo nivel (posCombos y posPromociones). Detén la aplicación si algún ID identifica otro módulo. Confirma que no se reactiven asignaciones revocadas al reejecutar.

### Validación con perfil central sintético

En Laragon aislado se creó el perfil central con los registros reales de usuarios y permisos y se inició sesión por el formulario. Se corrigió el reinicio de Select2 que dejaba sin periodicidad el alta del plan. Se comprobaron alta y edición de un plan POS, cambios de asignación de menú y de los dos niveles de submenú desde sus botones y creación de un rol. Se retiraron los planes copiados, el rol y el usuario de prueba, así como su bitácora y eventos identificados. Se restauró el permiso de Sistema del entorno aislado y se verificó que no quedan los planes, rol ni usuario sintéticos.

En una entrada posterior la sesión central permaneció en Login. Aún queda por completar la asignación del plan a una empresa, el ciclo del usuario y la asignación y revocación de los permisos del rol desde los formularios. Las verificaciones previas de revocación por plan y rol y de la firma de sesión se conservan. Se mantiene 7.0.5.

## Cierre funcional de IZZY 7.0.6

- La entrada central se realizó con una identidad sintética nueva, desde el formulario de Login y con una sesión de navegador limpia. La permanencia anterior en Login no se reprodujo con el perfil nuevo. El formulario de usuarios sí presentó un bloqueo reproducible por cupo. El plan sintético permitía un usuario y el cupo estaba ocupado. La ampliación temporal se aplicó en la base aislada y se restauró después.
- Asignar planes guardó el cupo adicional, comprobado en MariaDB, y luego cambió el plan de la empresa sintética de 6 a 70672. Al recargar la lista se leyó el nuevo plan. Se restauraron el plan 6 y el cupo original. La aplicación confirmó el guardado y reportó que no podía confirmar las notificaciones.
- En Privilegios se asignó y revocó Restaurante, Comandas y Promociones desde sus botones. Los formularios mostraron el cambio a 1 y el regreso a 0. Para la prueba se habilitó temporalmente en el plan central aislado el menú Restaurante y el submenú Comandas.
- En Usuarios se creó una cuenta inactiva, se localizó con el filtro, se cambió su correo y se eliminó desde la interfaz. Se corrigieron la generación del username obligatorio, el alta con colaborador nuevo, el filtro de inactivos y el contrato JSON de eliminación. La cuenta nunca se activó. El CRUD pasó con la autorización de sesión, módulo, acción, alcance y CSRF. La eliminación sin CSRF devolvió 403.
- La prueba anterior de fragmentos confirmó el cambio de firma de permisos tras revocar un acceso. Se conservan las verificaciones de la migración repetible, plantilla nueva y rechazos HTTP 403 por plan y rol. Se retiraron los usuarios, colaboradores, rol, plan y registros de auditoría identificados de esta ejecución. La cuenta 901 del entorno aislado quedó de nuevo en el plan 6.
- Versión central y documentación sincronizadas a 7.0.6. La instalación local todavía requiere el bloque pos-catalogo-permisos, según Actualización local del catálogo POS.

## 2026-12-06 · Migración local del catálogo POS

Se ejecutó exclusivamente el bloque pos-catalogo-permisos de DB_Cambios.sql en Laragon local, primero en esmultiservicios_izzy y después en los clientes activos existentes Maxlab, Flores504, Casaflores, Skincenter, Solinteg, Logistica, Villacom y Canaan. ValentinaSB está registrada como cliente activo, pero no tiene esquema local. Los esquemas inactivos y CAMI quedaron fuera.

Antes del cambio se verificaron los padres del catálogo, las claves reservadas y el autoincremento. Se respaldaron submenu, submenu1, submenu_plan, submenu1_plan, acceso_submenu y acceso_submenu1 en cada una de las nueve bases. Los nueve respaldos SQL completos de esas tablas se guardaron fuera del directorio público en C:/credentials/newizzy/backup-catalogo-pos-20261206-154617. El intento inicial de respaldo de esquemas completos se detuvo por una vista de Skincenter con definidor ausente. Los archivos de ese intento no constituyen el conjunto de respaldo de la migración.

Se verificaron cuatro entradas visibles bajo Restaurante y dos bajo Productos por esquema, sin duplicados en sus asignaciones ni referencias huérfanas a planes o roles. Se comprobó el catálogo que consumen Planes y Permisos por SQL. Falta comprobar su visualización con una sesión administrativa de la instalación local. No se ajustaron manualmente permisos existentes ni se cambió la versión 7.0.6.

## 2026-12-06 · Punto de venta y menú digital QR 7.0.7

- En Laragon aislado se comprobó el Punto de venta en escritorio, tablet horizontal y vertical y celular. El footer quedó fuera del área de totales y acciones móviles. Se comprobó la navegación al reporte de ventas con ambas fechas en el día actual y el acceso QR desde Configuración del módulo. Se corrigió la visibilidad de Punto de venta cuando el catálogo de permisos devuelve varias filas para la misma ruta.
- Con datos temporales se comprobó la búsqueda de mesa y de producto, los paginadores y el ingreso de un código con el flujo de escáner. Se expandió y restauró el catálogo con el mismo importe en la comanda. A 1680 × 941 quedaron visibles cinco líneas simultáneas y el total con ISV coincidió con los importes de prueba.
- El menú público QR resolvió el catálogo de la empresa, limitó el código individual a su mesa, rechazó mesa inválida y un precio alterado y conservó un único pedido al repetir la solicitud. Se comprobó la conversión de ambos pedidos en cuentas de sus mesas. La administración rechazó la sesión anónima y el cambio sin autorización administrativa. Al desactivar el código desde el modal con autorización, el enlace devolvió HTTP 410.
- Se pagó una cuenta QR en efectivo con la caja aislada y se comprobó factura, pago, impuesto y movimientos de insumos. El primer cobro detectó un aviso de liberación causado por una conexión sin inicializar. Tras corregirlo, la misma liberación dio éxito en dos intentos y rechazó la factura de otra mesa y la solicitud sin CSRF. El correo del comprobante no pudo enviarse desde la configuración aislada. La prueba no incluyó una impresora física.
- Se ejecutó dos veces el bloque `pos-menu-digital-qr` en MariaDB aislado y se importó la plantilla completa en un esquema desechable. Las dos tablas se crearon como InnoDB y el catálogo de códigos comenzó vacío. Se retiraron las cuentas, el pago, los movimientos, los códigos, los pedidos y los datos temporales identificados. Se restauraron los permisos temporales del perfil aislado. El correlativo fiscal de la prueba conservó su valor inicial.
- La versión central pasa a 7.0.7. Las instalaciones existentes deben aplicar el bloque `pos-menu-digital-qr` en sus esquemas aplicables. Esta ejecución se limitó a Laragon aislado.

## 2026-12-06 · Corrección visual y funcional de POS 7.0.8

- Se compararon las cuatro referencias aprobadas con capturas de Laragon usando mesas, pedidos y productos del esquema aislado. Se verificaron escritorio a 1672 × 941, tablet horizontal a 1180 × 864, tablet vertical a 820 × 1180 y mesero móvil a 390 × 844 y 360 × 800. El catálogo mostró ocho productos en escritorio y seis en tablet horizontal. Se comprobaron cinco líneas de comanda, el pie institucional, el portal de acciones, las tarjetas de mesa, el catálogo del cliente QR y el comportamiento sin desbordamiento horizontal.
- Guardar cuenta se renderizaba disponible antes de conocer el estado operativo. POS y Facturación comparten el control de la visibilidad y disponibilidad inicial. Se comprobó recarga directa, carga lenta, navegación parcial, caja cerrada y caja abierta. En Facturación Empresarial, Guardar y Emitir permanecieron deshabilitados mientras la consulta de caja estaba pendiente.
- Faltaban las tablas `pos_menu_qr` y `pos_menu_qr_pedidos` en Laragon local. Se comprobó su ausencia previa y se ejecutó exclusivamente el bloque `pos-menu-digital-qr` en `esmultiservicios_izzy` (DB_MAIN), `esmultiservicios_maxlab_izzy`, `esmultiservicios_villacom_izzy` y `esmultiservicios_canaan_izzy`. Los respaldos SQL de las tablas operativas relacionadas y sus sumas SHA-256 están en `C:/credentials/newizzy/backup-menu-digital-qr-20261206-170157`. Se verificó InnoDB y ausencia de registros iniciales en ambos objetos de cada esquema.
- El bloque existente es idéntico en `DB_Cambios.sql` y `plantilla/plantilla_izzy.sql`. Pasó dos ejecuciones en MariaDB aislado y la importación de la plantilla completa en un esquema nuevo. El esquema temporal de instalación fue retirado.
- En Laragon aislado ambos códigos se generaron, cargaron y aceptaron pedidos en sus respectivos ámbitos. Se comprobó la descarga SVG autorizada, el rechazo anónimo y la apertura de la impresión del navegador. La desactivación de ambos códigos dio HTTP 410 para sus enlaces previos. El pedido repetido conservó un solo registro, el precio alterado fue rechazado y un cobro en efectivo de L 11.50 persistió el pago y liberó la mesa.
- Ventas del día mostró carga, vacío, error y el total real de la factura de prueba. El acceso directo del perfil sin permiso devolvió HTTP 403. El formulario institucional de producto abrió desde POS y Empresarial. Se verificaron alta, edición, estación y entrada inicial de inventario en MySQL aislado. Se comprobó que el modal quede por encima de la paginación y enfoque el código de barras en escritorio. Escape cerró el formulario intacto y pidió confirmar el descarte cuando había cambios, conservando el valor ingresado.
- Se retiraron la caja, las facturas y pagos, el movimiento, las mesas, productos, códigos y pedidos de prueba, y se restauraron las asignaciones y el correlativo fiscal del esquema aislado. Se comprobaron la sintaxis de PHP y JavaScript y el diff del trabajo. El pie de Laragon muestra la versión central 7.0.8. La prueba de impresión llegó al diálogo del navegador. La captura usa las imágenes y nombres del catálogo aislado.

## 2026-12-07 · Fidelidad visual de Punto de venta 7.0.9

- Se comprobó la vista de Laragon a 1920 × 1080, 1440 × 900, 1024 × 768 y 390 × 844 con 12 mesas, 28 productos de Restaurante y una comanda de cinco productos. Escritorio mostró seis mesas, ocho productos y cinco líneas de comanda. Tablet mostró seis mesas, seis productos y cuatro líneas simultáneas. El pie alcanzó el borde inferior en las cuatro resoluciones y el documento conservó su ancho.
- Los controles del encabezado midieron 42 px en escritorio y tablet y 44 px en móvil. Facturas disponibles compartió coordenada vertical con los demás controles. En la sesión de Empresarial, Volver a Empresarial usó fondo sólido #102B40 y mantuvo texto visible en hover. Se midió el contraste del glifo del menú Acciones. Las tarjetas de mesa conservaron capacidad y estado sin superposición.
- Se comprobó incremento y reducción de cantidad sin invadir otras celdas y expansión y restauración del catálogo conservando la comanda. Seleccionar una mesa en móvil abrió Catálogo. El cliente QR por mesa presentó seis tarjetas completas a 390 × 844 y conservó su panel de pedido. Se usaron fotos y nombres del catálogo aislado en las capturas.
- Pedidos del menú digital quedó en 950 px efectivos por 720 px a 1440 × 900. Se comprobó el cuerpo con desplazamiento independiente en las tres escalas, la carga, el estado vacío y un error simulado de transporte. El producto quedó en 1140 px efectivos de ancho, con foco inicial en código de barras y Select2 de estación de 42 px dentro del mismo modal. Validación administrativa recuperó el fondo #102B40. Se verificó la sintaxis y el diff de los archivos modificados.
- En edición se confirmó que el formulario compartido conservó valor y etiqueta de Barra y enfocó el nombre del producto. Se retiraron los 24 productos agregados, las nueve mesas adicionales, la cuenta sin emitir, la reserva, los pedidos y códigos de prueba. Se restauraron las asignaciones temporales de la instancia aislada. El cambio es visual y no requiere actualización de esquema. Las pruebas no emitieron operaciones fiscales ni modificaron producción.

## 2026-12-07 · Modales premium y navegación por entorno 7.0.10

- En Laragon aislado, Almacén de Empresarial mostró Productos, Movimientos e Inventario como accesos directos. Combos y Promociones permanecieron en POS y conservaron sus entradas de administración. El acceso directo a la ruta operativa antigua desde Empresarial devolvió HTTP 403.
- Se comprobó la opción Volver a Empresarial en 33 rutas POS, incluida Cocina autorizada. Desde Punto de venta abrió el Dashboard Empresarial y, con ese permiso retirado temporalmente en el perfil aislado, resolvió Clientes como destino autorizado. Se comprobó el retorno a POS y el estado inactivo del enlace de cambio de entorno.
- Se abrieron los 16 diálogos de Restaurante en escritorio, tablet y celular. Se comprobó apertura sin transición, foco inicial, cierre con Escape, permanencia al pulsar el fondo, desplazamiento interno y restauración del foco al cerrar un modal secundario. Registro de productos conservó dimensiones estables en red lenta y no solicitó descartar un formulario intacto. El video mencionado no estaba disponible entre los adjuntos. La reproducción se realizó en Laragon.
- Con diez pedidos de prueba se comprobaron búsqueda, filtro Select2, acciones, importes y paginación. Se simuló un error de transporte y se comprobó el reintento. El pedido 71001 se recibió desde Acciones y persistió vinculado a una cuenta con correlativo fiscal cero. Tras limpiar los registros de prueba se verificó el listado vacío.
- Se retiraron los datos de esta fase y se restauraron las asignaciones aisladas. La versión central se sincronizó con la documentación. No se requiere migración SQL.

## 2026-12-07 · Cierre de IZZY POS 7.0.11

- Se verificó en Laragon aislado que el acceso a Empresarial queda en el lateral y que Almacén conserva Productos, Movimientos e Inventario. Los filtros de Mesas quedaron en una fila en escritorio y se adaptaron a tablet y celular. El borde interior de las tarjetas conservó sus cuatro lados al pasar el puntero y al seleccionar.
- Durante ocho fotogramas de apertura de Menú digital QR, el fondo conservó opacidad de 0,5 y el navbar mantuvo su nivel. Las capturas de apertura, modal encadenado, regreso y cierre confirmaron oscurecimiento uniforme y restauración del fondo.
- Se comprobó que los 16 diálogos heredados de Restaurante preparan su estructura antes de abrir. Pedidos digitales mostró carga bajo los filtros con red lenta, estado vacío tras la respuesta y datos con un pedido de prueba. Se comprobó la paginación del footer en el ciclo anterior con 21 pedidos.
- En Registro/Editar producto se comprobó alineación de inventario y vencimiento, y de los dos ISV. En escritorio, tablet y móvil se reabrieron productos con Cocina, Barra y Sin estación y un producto ajeno a Restaurante. Se verificaron valores existentes de estación y los dos estados de ISV. Se comprobó Select2 con búsqueda y placeholder según el componente institucional incluido en el proyecto.
- Se comprobó la cantidad fiscal, el indicador En comanda y la posición del perfil en el borde derecho en los tres tamaños. Las pruebas se realizaron en esquemas aislados. Sin cambios de esquema ni migración requerida.

## 2026-12-07 · Selector de estación 7.0.12

- Registro/Editar producto muestra un grupo de radios con tarjetas para Cocina, Barra y Sin estación cuando está habilitado Producto para Restaurante. Envía los valores de estación que ya guarda el sistema y conserva la categoría como Select2 independiente.
- En Laragon aislado se dieron de alta cuatro productos desde Empresarial, uno por estación y uno ajeno a Restaurante. Se editaron las tres estaciones, se verificaron los nuevos valores en MySQL y se reabrieron desde POS a 1440, 1024 y 390 px. El producto ajeno a Restaurante mantuvo el selector oculto y no envió estación. Se retiraron los productos y sus entradas de historial de prueba.
- No se cambió el enrutamiento de comandas ni el esquema SQL.

## 2026-12-07 · Corrección de cambios sin guardar 7.0.13

- Se reprodujo en Laragon el TypeError del selector de estación. El gestor consultaba por nombre después de serializar y recibía un RadioNodeList para los tres radios. Ahora filtra controles individuales antes de serializar sus valores.
- En sesiones aisladas de Empresarial y POS se comprobó alta y edición de productos, cambio de estación, cancelación, descarte, guardado y reapertura. Se confirmó en MySQL la estación persistida y que al descartar se conserva el valor anterior. El formulario mantuvo el foco inicial y el Select2 de categoría.
- Se comprobó el mismo gestor con radios, casillas de igual nombre, selección múltiple y controles de igual nombre con visibilidad distinta. En los recorridos corregidos no se registraron excepciones, promesas rechazadas ni errores de consola atribuibles a la prueba. No se requieren cambios SQL.

## Complemento de catálogo para v7.0.14

- Se verificaron 12 productos de prueba con nombres de distinta longitud, tres proporciones de imagen y un producto agregado a la comanda en Laragon aislado. Se conservaron ocho tarjetas completas a 1920 × 1080. A 1440 × 900 y 1024 × 768 los nombres largos mantienen sus líneas completas y la segunda fila requiere desplazamiento cuando el panel está estrecho. En catálogo expandido se observaron ocho y seis tarjetas completas respectivamente. A 390 × 844 se comprobaron dos columnas y una primera fila completa.
- La primera consulta muestra un esqueleto estático. Se verificó que el filtro local conserva las tarjetas coincidentes y que una actualización conserva los nodos existentes, impide operar sobre tarjetas pendientes y descarta una respuesta que llega después de la más reciente.
- Se retiraron los productos temporales y se restauró la configuración aislada. El complemento no cambia la versión central ni requiere SQL de actualización.

## 2026-12-07 · Cierre responsive y DEMO local 7.0.14

- El commit 06cedef contiene los cuatro archivos del complemento de catálogo en el único worktree de C:/laragon/www/newizzy. El árbol estaba limpio al iniciar el cierre.
- En DEMO local con hostname resuelto a loopback y datos aislados, Login mostró DEMO IZZY arriba sin franja inferior. Empresarial y POS presentaron el mismo badge en el navbar mediante el componente compartido. No se modificaron las políticas del entorno.
- Se probaron vistas útiles de 320 × 570, 360 × 620, 390 × 660, 412 × 700 y 430 × 740, además de 1024 × 768 y 1440 × 900. Se confirmó una primera fila completa en celular y se conservó el acceso a filtros y acciones secundarias desde Catálogo. Las tarjetas de mesa ocultaron sus acciones administrativas en móvil y las conservaron en escritorio.
- En 320 × 570 se verificó Mesa → Catálogo → Agregar → catálogo expandido → Ver pedido, retorno, paginación, búsqueda, fallo de consulta y reintento. El pedido se conservó y la consola no registró excepciones en ese recorrido. Se retiraron los datos temporales. El cierre no agrega cambios SQL.
- Aprobación pendiente en teléfono físico, con las barras reales del navegador. Las capturas locales acreditan los tamaños útiles probados en navegador, antes de esa aprobación.

## 2026-12-07 · Estabilidad del layout institucional 7.0.14

- En el video DEMO, el Dashboard inicia sin footer y el POS muestra primero el catálogo en carga. El footer aparece después, sobre los controles inferiores, hasta que el área de trabajo se reajusta. La plantilla cargaba el CSS del layout al final del documento y permitía mostrar las barras en bloques distintos. El CSS ahora se aplica en el encabezado y la interfaz se muestra desde que el marcado reservado de las barras y el área de trabajo está disponible. Dashboard y Punto de venta reutilizan ese mismo layout.
- En Laragon aislado, el footer de POS quedó entre 853 y 900 px desde el primer render visible hasta completar la consulta bajo red lenta a 1440 × 900. A 1024 × 768 quedó entre 721 y 768 px. Se comprobó la navegación parcial Dashboard → Clientes en ambos entornos conservando el mismo nodo, el desplazamiento interno de contenido extenso y los estados de carga, datos, error, vacío y reintento del catálogo. Los estados de error y vacío se simularon para la lectura del catálogo en el navegador.
- Se recorrieron las entradas de navegación habilitadas del perfil aislado a 1440 × 900, 1024 × 768 y 390 × 740. Se comprobaron 32 rutas con plantilla POS y 44 con plantilla Empresarial. Las dos entradas de Cocina abren su terminal independiente de vinculación. Bancos y Tipos de pago recuperaron el ancho de sus barras en tablet con una regla compartida. En el teléfono emulado se giró de 390 × 740 a 740 × 390, se desplazó el área operativa, se seleccionó una mesa y se agregó un producto. Al volver a vertical se conservaron el pedido, el total y el acceso Ver pedido.
- En la muestra de apertura de POS se quitaron diez lecturas iniciales. Las opciones del formulario compartido se obtienen al abrirlo y su apertura pasó la validación administrativa con el perfil sintético. Caja y CAI se consultan en paralelo. Las capturas y trazas de Laragon registran la geometría, la consola y las solicitudes de los recorridos probados.
- La versión central sigue en 7.0.14. La prueba física y la comprobación del cambio en el DEMO remoto quedan pendientes. La corrección de layout se verificó en Laragon y no requiere SQL de actualización.

## 2026-12-07 · Comanda móvil y arranque de POS 7.0.15

- La grabación de teléfono en DEMO mostró una sola línea visible de dos productos y el control de cantidad debajo de la foto. La comanda móvil usa ahora una fila por producto con un control de cantidad que conserva el foco, un listado con desplazamiento propio y Observaciones plegable. Los totales y las acciones quedan fuera del listado.
- En Laragon aislado se verificaron 1, 2, 5 y 10 líneas, nombres largos, foto y marcador de producto sin imagen, incremento, reducción, eliminación y Observaciones. Se midieron 320 × 540, 360 × 570, 390 × 650, 412 × 650 y 430 × 720 sin desbordamiento horizontal. Diez productos sumaron L 550.00, ISV de L 37.50 y L 54.00 y total de L 641.50.
- Se validaron apertura, administración y cierre de caja. A 320 px el control conservó 66.7 × 44 px durante la consulta y con caja cerrada o abierta. Administración de caja reutilizó la lectura reciente. Se enviaron dos líneas a Cocina y Barra, se recuperaron las observaciones, se guardó una cuenta para llevar y se pagaron en efectivo una cuenta para llevar y una cuenta de mesa, ambas por L 35.10. La mesa quedó disponible después del pago.
- La carga inicial esperaba el evento general de documento listo y leía las tasas en dos solicitudes separadas. POS inicia sus lecturas con el documento analizado, obtiene ambas tasas con la configuración y consulta las promociones con el catálogo. Pantalla de cliente utiliza el estado confirmado de caja y evita su consulta con el turno cerrado. En tres aperturas por variante con 125 ms de latencia, la mediana del muestreo de disponibilidad de catálogo y caja pasó de 3.77 s a 3.68 s y el arranque pasó de 19 a 15 solicitudes. La muestra individual más lenta de la versión final fue 5.08 s. La última serie no registró errores de consola ni respuestas HTTP fallidas.
- Un primer intento de pago encontró referencias huérfanas de facturas de pruebas anteriores en la base aislada. Los recorridos de cobro se repitieron con identificadores nuevos y se verificaron en MySQL. El cambio no requiere migraciones. La aprobación en teléfono físico de la versión nueva queda pendiente.

## 2026-12-07 · Ajustes móviles POS 7.0.16

- El usuario confirmó la aprobación visual de 7.0.15 en teléfono físico. Los ajustes de 7.0.16 se validaron en el navegador de Laragon con datos aislados.
- Se unificaron los controles táctiles de Punto de venta con icono y texto en una línea. Caja conservó 88 × 44 px a 320 px durante la consulta y con caja cerrada o abierta. Se verificaron los diálogos para Abrir y Cerrar caja, Facturas, Cliente y Acciones con un perfil autorizado.
- Se probaron 320 × 540, 360 × 570, 390 × 650, 412 × 700 y 430 × 720. La primera fila quedó íntegra a 320 × 540 con Filtros plegado. Se comprobaron una promoción activa, el marcado y filtrado de Favoritos, los otros tipos de producto, las estaciones, la categoría Bebidas, la paginación y la vista expandida.
- El recorrido a la comanda conservó seis productos. Con Observaciones plegada quedaron visibles 2, 3, 4, 5 y 5 líneas completas en los cinco tamaños, con desplazamiento interno y el footer en el borde inferior. Se comprobó la presentación de Punto de venta a 1024 × 768 y 1440 × 900. Las pruebas no registraron excepciones de JavaScript ni respuestas HTTP fallidas.
- Se retiraron los productos y el turno temporales y se restauraron los permisos y el acceso del perfil aislado. La versión se sincronizó en el código y la documentación. No requiere migración SQL. La aprobación física de 7.0.16 queda pendiente.


## Piloto local de Ayuda NIVO en Facturación Empresarial

La vista de Facturas abre el widget existente en una capa de IZZY cuando la empresa activa tiene una configuración de piloto. La ruta ajax/nivo-billing-help.php verifica sesión, empresa, usuario, rol y permiso de Facturas en cada solicitud. El historial reside en la sesión de IZZY y se descarta al detectar un cambio de contexto. La integración transmite preguntas, nunca datos de facturas ni identificadores de empresa recibidos del navegador.

Activación en Laragon. Configurar IZZY_NIVO_LARAGON_ORIGIN con el origen HTTPS local de ZYNKO y IZZY_NIVO_BILLING_KEYS en el archivo privado efectivo de IZZY. Asociar cada par base de datos e ID de empresa a una clave API vigente de su tenant, limitada a izzy:billing-help:read. Restringir la clave a la dirección del servidor IZZY. No reutilizar claves entre empresas. En ZYNKO, registrar las fuentes bajo la solución activa IZZY y el módulo activo Facturación, en el tenant correspondiente. La ayuda consulta únicamente fuentes aprobadas y listas de ese módulo. No crea conversaciones de Bandeja ni ejecuta operaciones fiscales.

### Borradores pendientes de aprobación

- **Cómo crear una factura en IZZY Empresarial** (borrador para aprobación). En IZZY Empresarial, abra **Facturas** para ver el formulario. **Guardar** conserva el documento como borrador. **Registrar Factura** emite el documento fiscal y requiere que los controles de la operación estén habilitados. Si **Cliente** está deshabilitado, revise con el responsable de caja si el turno está abierto y si su rol permite facturar.
  Siguiente paso: pulse **Cliente** y seleccione el cliente autorizado. Revise los datos del encabezado y luego use **Código del Producto** o **Búsqueda de Productos** para añadir el primer renglón. Revise cantidad, precio y total antes de guardar.
- Buscar una factura anterior. Abra Facturas desde la parte inferior del formulario y acote el historial por fecha o cliente. Confirmar filtros y nombres con una cuenta con permisos.
- Consultar el estado. Consulte el historial de Facturas y use el filtro de estado. Revise Pendientes para localizar un borrador. Confirmar en pantalla las opciones disponibles según los permisos.
- Descargar o imprimir. Abra el historial, localice la factura y elija Ver factura. Verificar los botones del visor con una factura existente antes de documentar la descarga y la impresión.

Se comprobaron HTTP 401 sin sesión en IZZY y HTTP 401 sin clave en ZYNKO. Una base aislada comprobó selección de guía, siguiente paso, cambio de tema, exclusión de fuentes pendientes y separación entre empresas y módulos. Se retiró al terminar. Pendientes la activación con clave del tenant, las guías aprobadas y la prueba desde Facturación con una sesión autorizada.

## CAMI fase 1 · API interna de facturación de servicios · paquete v035

- Sistema → API conserva la emisión y revocación de credenciales. CAMI y ZYNKO tienen alcances exclusivos de solo lectura. La API determina el cliente, el emisor y el producto con el Bearer y la configuración privada del servidor. Se omitieron los documentos mixtos y los que carecen de atribución verificable.
- MySQL 8.0.30 de Laragon aislado, con la plantilla oficial y los bloques centrales existentes de autorización e integraciones. Se verificaron los días 15 y 16, deuda de un mes anterior, el último día del mes a las 22:59:59 y a las 23:00, un pago regularizado y un saldo sin documento válido.
- Por HTTP en loopback se verificaron el intercambio de credenciales, el método de solo lectura, la validación de parámetros, la paginación, saldos, abonos, descarga de copias PDF de prueba, separación entre dos clientes y dos productos, rechazo de accesos cruzados, revocación y HTTP 503 ante fallo de consulta.
- No se añadieron migraciones. La versión de ruta es v1 y el paquete incremental es v035. Login y la facturación operativa de IZZY conservan su código. La prueba de PHP se ejecutó con configuración privada de ensayo y la descarga con archivos sintéticos.
- Pendiente confirmar IDs y conceptos de devgalindo en la instalación autorizada, emitir su credencial y abastecer el directorio PDF con copias comprobadas del flujo fiscal. ZYNKO queda configurable, sin conexión. No se activaron bloqueos de acceso.

## NIVO operativo en Facturación local

Restablecida la autorización de newizzy.test para ES MULTISERVICIOS en la base local zynko. El sitio queda atribuido al propietario y se conserva localhost. Los registros sin autor se consideraban instalaciones automáticas heredadas y el mantenimiento del sitio principal los retiraba.

Las consultas operativas se ejecutan en IZZY. El chat comprueba sesión, módulo, empresa y autorización nativa antes de consultar. El enlace de factura vuelve a comprobar esos límites. La consulta «esta factura» usa la última factura identificada en el chat y pide el folio si carece de referencia. Para existencias se exige bodega explícita y acceso a Inventario. Las guías aprobadas se siguen consultando en ZYNKO.

En el catálogo local se verificaron el folio 165, su pago activo y saldo cero, la búsqueda por código de cliente y producto, y el rechazo de la misma factura con otro ámbito de empresa. La ruta operativa solo está habilitada para sesiones de empleados. Al recargar Facturación, el navegador devolvió al inicio de sesión. Quedan pendientes las cuatro pruebas desde el widget, las capturas y la comprobación después de reiniciar Laragon.


## 8 de diciembre de 2026 · NIVO en Facturación y consulta de facturas emitidas

El piloto interpreta primero el folio explícito, guarda el ID interno en la sesión autenticada y consulta otra vez el documento antes de abrir la vista previa corporativa de Factura. La fuente del nombre mostrado es el cliente asociado que usa Facturación. El esquema revisado no tiene una copia separada del nombre o RTN de emisión en la factura.

### Borrador de procedimientos para validación operativa

Acceso común: en Facturación de Escritorio, pulsar **Facturas**, buscar el folio en **Facturas emitidas** y abrir **Acciones** en la fila del documento.

- **Comentario.** Elegir **Editar comentario**. Validar con un administrador, revisar el comentario actual, escribir el texto nuevo y el motivo, y elegir **Guardar cambio**. El formulario exige un comentario distinto, de hasta 2.000 caracteres, y un motivo de hasta 500. El cambio se registra en auditoría.
- **Nombre y RTN del receptor.** Elegir **Cambiar cliente**. Validar con un administrador, buscar el registro correcto por nombre o RTN, seleccionarlo, escribir el motivo y elegir **Guardar cambio**. Esta acción asocia otro cliente registrado con su nombre y RTN, ajusta la relación de cuentas por cobrar cuando existe y registra el cambio. Los campos del modal no permiten reescribir los datos de un cliente en la factura. Si los datos del registro necesitan corregirse, validar con el responsable el procedimiento del catálogo antes de seguir.
- **Monto de un documento emitido.** Elevar el caso al responsable de Facturación para aplicar el procedimiento autorizado. Si corresponde **Nota de Crédito**, usar esa acción sobre una factura electrónica emitida, no anulada y con importe positivo. IZZY verifica la secuencia fiscal habilitada, el CAI, el rango y la vigencia antes de abrir el formulario. Revisar los conceptos, importe y motivo antes de confirmar. Si el procedimiento del caso permite **Anular**, elegir esa acción, validar con un administrador y registrar el motivo. Desde Facturación, tras una anulación exitosa, IZZY puede ofrecer cargar una copia editable para revisar antes de una eventual nueva emisión. Editar comentario y Cambiar cliente no modifican importes.

El borrador se verificó contra el código de la aplicación. La comprobación visual de los diálogos y la aprobación operativa de estas instrucciones quedan pendientes. No se publicaron en NIVO ni se realizaron cambios fiscales.

## 2026-12-08 · Motor comercial fase 1 · 7.1.0

La emisión de borradores reconoce recetas, promociones y combos desde sus tablas de venta. Mantiene el detalle fiscal y toma la composición guardada. Facturación Empresarial y POS reutilizan inventario, recetas y combos. El armado bajo demanda se activa por versión de receta de producción. Los movimientos de salida y entrada conservan sus referencias existentes y vinculan el evento, la línea fiscal o la producción, el SKU, el almacén, el lote y el costo.

**Producto Superior.** Se conserva en el formulario y el esquema. Compras usa la relación para entradas convertidas y Facturación para las salidas heredadas de peso. Productos la carga y conserva durante la edición. Los listados de transferencia y los catálogos de facturación y cotización exponen la referencia. Crear composiciones nuevas desde Combos o Recetas no requiere esta relación. Retirar el campo exige migrar esas conversiones y validar Compras, Facturación y los consumidores de la referencia.

**Evidencia en Laragon aislado.** MySQL 8.0.30 y PHP 8.2.30. Las cantidades del control se indican en orden carcasa, chip, navaja e insignia. Las cantidades de hamburguesa se indican en orden pan, carne en kg, queso y cebolla.

- Dos controles virtuales y reintento. Componentes de 20, 20, 20, 20 a 18, 18, 18, 18. Control virtual de 0 a 0. La factura conservó L 200.00 y los valores fiscales presentes en el borrador.
- Venta mixta de dos controles y una carcasa individual. Componentes de 18, 18, 18, 18 a 15, 16, 16, 16. Una promoción del 10 % sobre un componente pasó de 9.998 a 8.998 y dejó L 90.00 en la factura con una sola salida.
- Dos hamburguesas, envío repetido y emisión. Ingredientes de 20, 3, 20, 20 a 18, 2.75, 18, 18. Una edición después de enviar a Cocina conservó el ID del detalle y la emisión de la parte pendiente descontó solo 0.125 kg adicionales.
- Armado independiente de dos controles y reintento. Componentes de 15, 16, 16, 16 a 13, 14, 14, 14. Producto terminado de 0 a 2. La venta de un control previamente armado dejó los componentes iguales y el terminado pasó de 2 a 1.
- Armado y venta simultáneos. Componentes de 13, 14, 14, 14 a 12, 13, 13, 13. El lote terminado registró una entrada y una salida de una unidad, con existencia final cero. Costo total de los cuatro componentes de un control L 40.00. El intento de armar 50 unidades se rechazó y conservó los saldos y la existencia del terminado.
- Dos solicitudes HTTP concurrentes de emisión devolvieron la misma factura con cuatro salidas de armado. En el cobro institucional y su reenvío se registró un pago y permaneció igual el número de trazas. Se verificó la conversión heredada de Superior al vender 0.001 ton, con salida relacionada de 2.204623 lbs. Chrome ejecutó la respuesta de emisión real por HTTP sin errores de consola o de red en ese recorrido. Se comprobó la sintaxis de los JavaScript modificados. La prueba de navegador se centró en la respuesta fiscal y no recorrió todas las pantallas ni los servicios externos.
- La migración se ejecutó dos veces sobre el esquema anterior. Su estructura, índices y motores coincidieron con la instalación nueva. Un movimiento anterior conservó el saldo 2.125000 y una receta histórica conservó su versión con armado al vender desactivado. No se generó traza retrospectiva.

La consulta de conciliación enlaza los registros de esta fase sin inferir vínculos a partir del texto del documento.

```sql
SELECT t.factura_id, t.detalle_id, t.produccion_id, t.evento,
       t.producto_id, t.almacen_id, t.lote_id,
       m.cantidad_entrada, m.cantidad_salida, t.costo_unitario
FROM inventario_traza_comercial AS t
JOIN movimientos AS m
  ON m.movimientos_id = t.movimiento_id AND m.empresa_id = t.empresa_id
WHERE t.empresa_id = @empresa AND t.factura_id = @factura
ORDER BY t.movimiento_id;
```

El bloque se verificó en esquemas aislados. NIVO, ZYNKO y CAMI mantienen sus contratos. Anulaciones, devoluciones, configuradores avanzados y reglas adicionales de promociones quedan fuera de esta fase.

## 2026-12-09 · Validación de cierre · 7.1.0

Se mantiene 7.1.0. Las pruebas utilizaron PHP 8.2.30, MySQL 8.0.30 exclusivamente en `127.0.0.1:33164` y datos sintéticos. La Fase 2 queda pendiente.

### Emisión, POS, Compras, Productos e Inventario

- La emisión de dos combos conservó el total de L 200.00. Sus cuatro componentes bajaron de 20 a 18 cada uno y el SKU virtual quedó en 0. Se repitieron venta mixta, preparación de hamburguesas, armado previo, salida del terminado y armado con venta atómica. La venta concurrente compartió una factura y cuatro salidas de armado. Un intento sin stock no generó emisión y un cobro reenviado conservó un solo pago. La venta heredada de 0.001 ton conservó la salida de 2.204623 lbs.
- En el recorrido de emisión con sesión vencida, el JavaScript recibido interpretaba una asignación de URL como función. Facturación usa ahora la redirección de la notificación compartida. Se comprobó por HTTP que el aviso y la redirección a Login generan JavaScript válido.
- La compra de contado `CIERRE-QA-71` persistió L 1.15, con base de L 1.00 e ISV de L 0.15. La consulta de edición recuperó el Superior 801 del producto 802 con HTTP 200. Sin CSRF devolvió 403. El listado de ajustes de Inventario respondió HTTP 200 con un estado vacío válido. Se conciliaron saldos y lotes en SQL. El perfil sin permisos POS recibió 403 en la ruta directa.
- En Chrome se recorrieron las cinco vistas a 1440 × 900, 1024 × 768 y 390 × 740. Se probaron añadir renglón en Facturas, la validación de usuario de Compras, el filtro del catálogo POS y las búsquedas en Productos e Inventario. En móvil se abrió el catálogo POS desde la navegación inferior. La última ejecución no registró excepciones JavaScript en esos recorridos. Se verificó la presencia del footer y se guardaron capturas individuales.
- El registro de red conserva incidencias ajenas al motor comercial. `core/getPlanes.php` devuelve 500 en el esquema QA sin catálogo comercial central porque el alias local `$db` sustituye el nombre de la base que usa `getPlanesConsulta()`. El mismo código está en HEAD. El entorno QA devuelve también 503 en consultas auxiliares de seguridad y Pantalla de cliente. Quedan pendientes la comprobación de esas consultas con su configuración correspondiente y la prueba completa de pantallas sin errores HTTP.

### Integraciones

- CAMI y el consumidor ZYNKO configurable pasaron contra la API interna de IZZY con credenciales sintéticas independientes. Se comprobaron día 15, día 16, cierre de mes, deuda previa, pago regularizado, error de consulta, revocación, listados, detalle, saldo, abonos, PDF e aislamiento entre empresas y productos.
- El endpoint local de NIVO devolvió 401 sin sesión, 403 sin permiso y 503 para el perfil autorizado cuya empresa sintética carece de piloto NIVO configurado. Quedan pendientes la consulta de guías y el historial de NIVO desde una instalación ZYNKO autorizada, así como la verificación desde aplicaciones consumidoras CAMI y ZYNKO. La prueba de la API de IZZY no acredita esos recorridos externos.

### Actualización y respaldo

Se extrajo el bloque exacto `-- IZZY BLOQUE INICIO motor-comercial-trazabilidad (clientes)` a `-- IZZY BLOQUE FIN motor-comercial-trazabilidad` de `DB_Cambios.sql`. La plantilla nueva en `izzy_qa_motor_fresco` y la doble actualización en `izzy_qa_motor_upgrade` coincidieron en columnas, tipos, orden, valores predeterminados, motores, intercalación, índices y restricciones. En `izzy_qa_motor_restore` se ensayó un respaldo bloqueado y su restauración. El saldo histórico quedó en 2.125000, la receta siguió en versión 1 con armado al vender desactivado y se mantuvieron cero trazas retroactivas. El destino operativo del bloque son los esquemas cliente de IZZY, incluido DEMO si cumple ese papel. La base exclusivamente central y las bases de otros productos quedan fuera. El procedimiento de respaldo está en README.

### Producto Superior, requisitos antes de sustituirlo

- Productos persiste `productos.id_producto_superior` en `controladores/productosControlador.php` y `modelos/productosModelo.php`. `core/editarProductos.php` lo devuelve en la posición 20. El formulario compartido de `vistasModals.php` y los JavaScript de Productos y del formulario conservan ese valor.
- Compras genera entradas propias y del producto relacionado en las ramas de contado y crédito de `controladores/comprasControlador.php`. En Facturación las funciones `procesarRelacionProductos`, `procesarHijos`, `procesarPadre` y `convertirMedida` conservan el comportamiento de peso. Los catálogos de facturación y cotización, el detalle de Productos y el listado de transferencia de Inventario también consumen o exponen la relación.
- La prueba de Compra observó la pérdida de fracciones preexistente. `modelos/comprasModelo.php::registrar_entrada_lote_modelo` envía cantidades y saldos con tipos enteros. Para 0.001 ton, registró 0.000000 en la entrada propia y 2.000000 en la relacionada, frente a 2.204623 lbs antes del truncamiento. Debe conciliarse esa diferencia antes de sustituir la relación. El comportamiento heredado de Compras se conservó durante esta fase.
- Para la Fase 2, inventariar las relaciones por empresa y SKU en una copia. Clasificar conversiones de unidad y composiciones reales, validando dirección, factor, precisión, almacén, lote y costo por cada caso. Probar en paralelo las entradas de contado y crédito, las salidas por emisión y las lecturas del formulario y catálogos. Conciliar los saldos exactos y aprobar por empresa cualquier diferencia histórica. Conservar las claves y las filas antiguas, y habilitar la sustitución por grupos con una vía probada de vuelta a la relación heredada. Retirar Superior del formulario solo después de verificar que ningún alta, edición, consulta o movimiento del grupo lo necesita.

### Cobertura obligatoria de las tres modalidades de facturación

Escritorio Empresarial, Empresarial móvil y Restaurante POS comparten la emisión fiscal, la composición, los impuestos, el inventario, los costos y la trazabilidad. La entrada móvil adapta el JSON al mismo controlador de emisión y conserva su respuesta y acciones de interfaz. Se eliminó el descuento móvil independiente que convertía el saldo y la cantidad a enteros. Los borradores de Facturación conservan la composición básica del combo. Restaurante sigue guardando las selecciones de su comanda mediante el mismo servicio de composición. La salida definitiva mantiene el lote y el costo que usó el motor.

- **Escritorio Empresarial.** Borrador compuesto solo por un combo, sin número ni movimientos hasta la emisión. Dos solicitudes concurrentes conservaron la misma factura y cuatro salidas. También se emitió una venta mixta de un componente individual y un producto armado al vender. La entrada de compatibilidad respondió con el mismo ID en dos solicitudes y conservó el importe de dos decimales y una sola salida.
- **Empresarial móvil.** Venta de 0.500000 unidades de un componente, con L 50.00 de base, L 7.50 de ISV y una sola salida tras solicitudes concurrentes. Dos combos emitidos desde un mismo borrador conservaron el total L 200.00 y descontaron 2 unidades de cada uno de los cuatro componentes. Armado y venta de un terminado consumieron una unidad de cada componente y registraron entrada y salida de una unidad del mismo lote terminado, a L 40.00. La hamburguesa de preparación descontó 1 pan, 0.125 kg de carne, 1 queso y 1 cebolla. El rechazo por stock insuficiente conservó los movimientos y se obtuvieron HTTP 401 y 403 en accesos sin sesión y sin permiso. La proforma de L 100.00 con ISV y rebaja desactivados conservó estado, número y saldo de inventario tras el reintento, sin cuenta por cobrar. Chrome guardó y emitió un borrador de combo a 390 × 740, sin excepciones JavaScript en ese recorrido. Las respuestas auxiliares 500 y 503 ya registradas siguen pendientes.
- **Restaurante POS.** Se guardó por AJAX un borrador con combo, componente individual y compuesto, sin movimientos previos. La emisión y su reintento conservaron L 300.00. La conciliación agrupada por evento y SKU confirmó los consumos esperados. Cuando una salida de 1 unidad se repartió entre lotes, 0.999000 y 0.001000 sumaron 1.000000.

La cobertura de escritorio, móvil y POS es obligatoria también para recetas, personalización, extras, promociones, descuentos, anulaciones y devoluciones. Cada fase deberá comprobar individualmente los recorridos, los permisos, las existencias, los impuestos y los reintentos de las tres modalidades.

## 2026-12-09 · Correcciones finales de Fase 1 · 7.1.0

### Precisión decimal

Compras guardaba el detalle en una columna entera y escribía las cantidades y saldos de lotes y movimientos con parámetros enteros. En la rama de varios productos hijos también volvía a convertir la cantidad ya convertida. Contado y crédito comparten ahora una entrada transaccional por línea a través de `IzzyInventario`. La conversión usa la cantidad original y aritmética entera a escala de seis decimales. Conserva la relación Superior y limita la acumulación por vencimiento a la empresa, almacén y producto.

En Laragon aislado, dos compras de 0.001000 ton, una de contado y otra de crédito, dejaron 0.002000 ton en el lote propio y 4.409246 lb en cada uno de dos lotes relacionados. La entrada inversa de 2.204623 lb agregó 0.001000 ton al Superior sin lote. La compra de control conservó 0.001000 en el detalle, el precio unitario L 1,000.00, ISV de L 0.15 y total L 1.15. Una cantidad con siete decimales se rechazó antes de crear la compra. Cada emisión de 0.000200 ton en Escritorio, Móvil y Restaurante descontó 0.440925 lb de cada hijo. El reintento de POS conservó las salidas registradas.

El bloque `compras-cantidad-decimal (clientes)` de `DB_Cambios.sql` y la plantilla nueva dieron la misma definición `DECIMAL(18,6) NOT NULL`. Al ejecutar el bloque por segunda vez se conservaron los valores de control 43.000000 y 0.001743. Las cantidades históricas truncadas se mantienen. El respaldo previo y el ámbito de aplicación están en README.

### Respuestas HTTP y navegador

Se corrigió `getPlanes.php`. Una variable llamada `$db` reemplazaba el nombre del esquema que usa la conexión compartida. El catálogo cliente respondió 200 y rechazó consultas sin sesión. Los 503 de 2FA y Pantalla de cliente se reprodujeron en el esquema central incompleto de QA. Al provisionar las tablas con sus bloques oficiales, respondieron 200 el estado y las alertas de 2FA, el estado de Pantalla de cliente, la vinculación de monitor y la publicación y lectura de una cantidad fraccionaria. Se mantuvieron los rechazos por sesión, CSRF y permiso.

Facturación móvil carga ahora su script con el mecanismo diferido compartido, después de las notificaciones institucionales. Se repitieron Facturas, Facturación móvil, Restaurante POS y Compras en Chrome a 1440 × 900 y 390 × 740. El registro final de esos recorridos quedó sin excepciones JavaScript ni respuestas HTTP fallidas.

### Integraciones y estado de cierre

El piloto NIVO autorizado respondió desde `zynko.test`. Se verificaron la autorización, la carga del widget, una guía fiscal, el historial, el reenvío sin duplicar mensajes y el rechazo cuando falta el contexto. Se usó un esquema aislado con datos sintéticos.

`devgalindo.test` responde por HTTPS. Las pruebas desde CAMI y desde ZYNKO como consumidores de facturación siguen pendientes. El IZZY local carece de los vínculos de facturación de servicio para esas aplicaciones. Las pruebas anteriores de la API con credenciales sintéticas y la guía NIVO de esta fecha cubren contratos diferentes. Se mantiene 7.1.0 y Producto Superior, con la sustitución prevista para la Fase 2.

## 2026-12-09 · Cierre local del motor comercial · 7.1.0

**Fase 1 implementada y validada localmente.** Se consolidan los resultados ya registrados para Escritorio, Móvil y Restaurante POS, incluidas la emisión, las conversiones de Compras, la precisión decimal y la trazabilidad. La versión central sigue en 7.1.0. Producto Superior permanece disponible y la Fase 2 queda pendiente.

Se contrastaron los puntos de partida 7.0.15 (`97a065b`) y 7.0.16 (`6da47b3`). Los dos archivos SQL eran iguales en ambas versiones. Para una base operativa con ese esquema al día, el orden hasta 7.1.0 es `motor-comercial-trazabilidad (clientes)` y después `compras-cantidad-decimal (clientes)`. Un DB_MAIN exclusivamente central y al día tiene cero bloques nuevos para este salto. [Orden SQL, requisitos históricos y respaldo](README.md#orden-sql-desde-7015-o-posterior)

### Seguimiento de integraciones de facturación

La API de IZZY ya se verificó con credenciales sintéticas independientes, y el piloto NIVO ya se comprobó contra ZYNKO local. Las siguientes aceptaciones se registran como pendientes de cada integración consumidora, fuera del cierre local del motor.

#### CAMI · piloto devgalindo

**Pendiente desde la aplicación CAMI.** Confirmar en el DB_MAIN de prueba el `server_customers_id` activo de devgalindo, su `clientes_id`, el emisor `empresa_id` y los `productos_id` verificables de servicio. Habilitar el vínculo y emitir una credencial temporal exclusiva `facturacion-cami:read`. Probar desde el backend de CAMI el intercambio HTTPS y, con usuarios de prueba, estado de mora, listado, detalle, abonos y PDF. Registrar aislamiento, vencimiento y revocación de token, y el estado visible ante indisponibilidad. [Configuración, endpoints y criterios de aceptación](README.md#preparar-las-pruebas-de-los-consumidores)

#### ZYNKO · consumo de facturación de IZZY

**Pendiente desde la aplicación ZYNKO.** Identificar el tenant de prueba y su `server_customers_id` activo, verificar cliente, emisor y conceptos facturados, y habilitar una credencial temporal exclusiva `facturacion-zynko:read`. Probar desde el backend de ZYNKO el intercambio HTTPS y las consultas de estado, listado, detalle, abonos y PDF. Comprobar aislamiento entre productos de la misma cuenta y entre empresas. Registrar vencimiento, revocación e indisponibilidad. El widget y las credenciales NIVO conservan su propio seguimiento. [Configuración, endpoints y criterios de aceptación](README.md#preparar-las-pruebas-de-los-consumidores)

## 2026-12-09 · Cierre local de Fase 2A · 7.2.0

Se retiró la replicación de entradas y salidas por Superior en Compras, Facturación y Transferencias. Una relación pendiente bloquea las operaciones de su grupo en el servidor. El resto del catálogo conserva su operación habitual. Las nuevas fichas se registran sin relación Superior.

El bloque `producto-superior-conciliacion (clientes)` añade la bitácora y el índice de las referencias pendientes. El procedimiento CLI limita cada acta a una empresa y un grupo. Registra relaciones originales, evidencia por ficha, almacén y lote, factores aprobados y movimientos nuevos cuando corresponde. Las conciliaciones de fichas independientes y composiciones conservan los saldos. Las bajas de réplicas se registran como movimientos nuevos. [Procedimiento, requisitos, respaldo y reversión](README.md#conciliación-de-producto-superior)

### Validación aislada

- MySQL 8 cargó la plantilla limpia y ejecutó dos veces el bloque sobre el esquema actualizado. Coincidieron la estructura de la bitácora y el índice. Los registros preexistentes se conservaron tras ambas ejecuciones.
- Una solicitud que intentó contar 96 unidades sobre el saldo verificado de 48 fue rechazada. El rechazo preservó fichas, lotes y movimientos. La conciliación aprobada conservó las 48 unidades del SKU base y redujo el lote replicado de 2 cajas a 0. Archivó la ficha replicada, preservó los dos movimientos originales y agregó una sola baja con costo y traza. Reenviar el acta no duplicó el movimiento.
- El mecanismo rechazó una firma obsoleta y una composición ausente. Liberó un grupo clasificado como fichas independientes y otro tras verificar la receta de producción vigente con un componente de 0.250000 unidades. Ninguno generó movimientos de inventario.
- Compras, Transferencias y las cuatro entradas de Facturación rechazaron los SKU pendientes. Tras liberar el grupo, la compra de 0.25 cajas con factor 24 aumentó el SKU base de 48 a 54. Escritorio, Móvil, POS general y Restaurante descontaron una unidad por emisión hasta llegar a 50. El reintento de Escritorio conservó el saldo. La réplica permaneció en cero.

- Chrome verificó que Transferencias muestra «Conciliación pendiente» en la ficha base y la réplica y deja sin aviso el producto ajeno al grupo. La consulta devolvió HTTP 200. La consola y el registro de red no registraron errores en ese recorrido.

### Conciliación de datos reales

La operación por empresa requiere un conteo físico firmado, autorización del responsable de inventario y respaldo recuperable. Las fichas con diferencias de conteo, costos, almacenes, lotes o destino dudoso quedan pendientes hasta su revisión. La validación usó bases sintéticas. Las bases operativas no participaron.

## 2026-12-09 · Conexión a Cliente y navbar compartido · 7.3.0

Conexión a Cliente comparte el modal desde Sistema y Navbar Top. El PIN individual se verifica en DB_MAIN y se consume una sola vez. La pestaña delegada usa una cookie propia, revalida usuario, operador y permisos, y permite finalizar o revocar el soporte independientemente. La escritura inicial disponible es el comentario de una factura emitida, con permiso explícito y auditoría en la misma transacción. Las demás acciones comerciales se mantienen en su entorno original.

En Laragon aislado se verificaron dos empresas con identificadores de empresa y usuario coincidentes, un segundo usuario, PIN inválido, vencido, revocado y reutilizado, consumo por dos procesos PHP, 2FA en los dos lados, revocación del operador, consulta, edición autorizada y cierre separado. Se comprobó que el bloque SQL detecta códigos duplicados, que se puede ejecutar de nuevo y que la limpieza del PIN antiguo es idempotente. Chrome abrió ambos accesos, Mi perfil y la pestaña delegada con datos sintéticos. El envío real por correo y WhatsApp queda pendiente de canales autorizados. La generación local se verificó sin proveedor de envío.

En Edge se reprodujo el selector vacío en el Dashboard autenticado de Laragon. El navbar anterior enviaba HTML vacío en el selector y textos genéricos en el menú hasta que una consulta AJAX aportara un nombre. Ahora renderiza en el servidor nombre, empresa y rol del usuario activo. Se verificaron recarga y navegación al Dashboard. En Edge funcionaron dos clics, Escape y el botón de la página después de F11. La sesión nativa queda bajo control del navegador.

Chrome, con datos aislados, conservó el nombre tras abrir Dashboard, recargar, entrar en Facturas y volver. El menú de cuenta funcionó a 390 px. La ejecución sin interfaz rechazó la entrada a pantalla completa y el botón conservó el estado inactivo cuando se simuló ausencia de soporte. La consola no reportó excepciones. Facturas devolvió HTTP 409 en la consulta de Pantalla de cliente del entorno sintético. NIVO no montó el widget en ese entorno. Firefox y Safari no se probaron.

La Fase SAR y los hallazgos generales de APIs siguen reservados para su siguiente intervención. [Requisitos de instalación y habilitación](README.md#conexión-a-cliente)
