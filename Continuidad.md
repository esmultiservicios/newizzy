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
