# NEWIZZY

## Sistema IZZY 7.3.1

La navegación operativa aplica el producto contratado y los permisos vigentes. Restaurante, Cocina y las demás rutas exclusivas se presentan en POS. El cambio de producto lleva al Dashboard correspondiente y conserva la sesión.

Para habilitar ambos productos en un cliente, DB_MAIN conserva el plan Empresarial en `server_customers.planes_id` y una asignación POS independiente en `izzy_empresa_pos` vinculada a un plan POS válido, con la modalidad y capacidades contratadas. El plan efectivo y el rol del usuario deben autorizar `dashboard` para Empresarial y `facturasRestaurante` para POS. Los módulos conservan sus permisos particulares. No se requiere una migración SQL para esta versión.

Para habilitar ambos productos al propietario, configure `IZZY_POS_OWNER_USER_ID` en el archivo privado de la instalación con la cuenta propietaria registrada en su DB_MAIN. La cuenta debe estar activa, pertenecer a una empresa central activa y conservar los permisos efectivos de Dashboard y Punto de venta. DEMO público utiliza la misma cuenta central que admite su política de inicio de sesión y conserva sus restricciones. En DEMO privado se aplica la configuración de su propia instalación.

Documentación técnica del proyecto **IZZY**, desarrollado y administrado por **ES MULTISERVICIOS**.

### Conexión a Cliente

- Aplique el bloque `conexion-segura-cliente (solo DB_MAIN)` en la base central de la instalación. Compruebe el diagnóstico de códigos duplicados y la existencia de `uq_izzy_soporte_codigo`. Si hay duplicados, resuélvalos con autorización administrativa y repita el bloque. Los códigos ambiguos quedan bloqueados en soporte hasta quedar conciliados.
- Habilite expresamente los administradores activos de la empresa central en `izzy_soporte_operador`. Configure `IZZY_CRYPTO_KEY` en el entorno privado. La plantilla cliente conserva el esquema comercial. Sus altas nuevas no necesitan una tabla de PIN de soporte.
- Desde Mi perfil, el usuario consulta y copia su código y pide un PIN de cinco minutos. Puede delegar consulta de facturas o, con permisos efectivos, añadir la edición del comentario de una factura emitida. El operador usa el mismo modal desde Sistema o Navbar Top. La nueva pestaña usa un acceso independiente de hasta 30 minutos y puede finalizarlo sin cerrar su sesión principal. El usuario puede revocar sus accesos desde Mi perfil.
- El envío opcional requiere un destino previamente verificado, autorizado y vigente en `izzy_soporte_contacto`, identificado por cliente, base, empresa y usuario. Para correo se exige coincidencia con la cuenta actual y un remitente institucional configurado. Para WhatsApp configure una conexión ZYNKO activa con `izzy_support_delivery`, `database` y `company` en sus parámetros. Use solo canales autorizados para credenciales de un solo uso. El PIN siempre se presenta localmente tras generarlo, incluso si el envío falla.
- Tras respaldar los esquemas y validar el flujo nuevo, ejecute `retirar-pin-soporte-legado (DB_MAIN y esquemas cliente)` allí donde se replicó el PIN anterior. El bloque invalida y elimina el valor histórico del PIN manteniendo las demás columnas. La restauración de un respaldo requiere reaplicar la invalidación antes de habilitar el acceso.
- La sesión delegada queda fuera de la administración de APIs y del widget privado de NIVO.

### Seguridad de APIs · Etapas A, B y C de 7.4.0

1. En una copia aislada de `DB_MAIN`, compruebe `central-api` y ejecute después `api-aislamiento-central`. Un administrador autorizado de la instalación debe registrar el par exacto `usuario_id` y `empresa_id` en `api_central_operadores`, con `activo=1`, tras confirmar la cuenta activa y su permiso. El alta no concede accesos automáticamente. Para retirar la autorización, cambie `activo` a `0`.
2. Ejecute `api-aislamiento-catalogos` en `DB_MAIN` si opera catálogos de negocio y en cada esquema cliente que los expone. La plantilla de instalación cliente ya incluye este bloque. Los datos existentes se conservan con `api_empresa_id` nulo. Antes de atribuir un cliente o proveedor histórico, compruebe su pertenencia contra registros comerciales de origen. Mantenga sin atribuir los casos compartidos o ambiguos. Solo se exponen en la API los registros con empresa acreditada.
3. Abra **Sistema → API → Integraciones** y revise el vínculo de cada credencial comercial anterior. La conciliación puede resolver automáticamente una base de empresa única con pertenencia verificada. En una base compartida, el operador debe indicar la empresa acreditada. La primera conciliación revoca los tokens anteriores y conserva el secreto vigente. Repetirla con el mismo vínculo es idempotente. Si el vínculo debe cambiar, emita una credencial nueva y revoque la anterior.
4. Para rotar una credencial vigente, use **Rotar** y entregue el nuevo secreto al backend por un canal privado. El identificador se conserva y los tokens anteriores quedan revocados. Use el vencimiento y la revocación existentes para gobernar el ciclo de vida. Los secretos se muestran únicamente al emitir o rotar.

Las credenciales de CAMI y ZYNKO conservan su contrato exclusivo de facturación de servicios y su vínculo fiscal por producto. La validación integral y la credencial de divisas quedan para las etapas D y E. Consulte Continuidad.md para conocer la evidencia de QA y los pendientes externos.

### Facturación interna de servicios · CAMI y ZYNKO

La consulta servidor a servidor usa `GET /api/v1/integrations/billing.php` y la administración existente en **Sistema → API**. Solo lee `DB_MAIN`. Emita el Bearer temporal con `POST /api/v1/integrations/token.php`, usando `Content-Type: application/json` y un cuerpo como `{"client_id":"CLIENT_ID_DEL_SERVIDOR","client_secret":"SECRETO_DEL_SERVIDOR"}`. La respuesta devuelve el token en `data.access_token` y su vigencia en `data.expires_in`. Mantenga ambas credenciales y el Bearer en el backend consumidor.

| Consulta GET | Respuesta |
| --- | --- |
| `?accion=estado` o sin parámetros | Estado de mora, producto, fecha de evaluación MySQL y completitud del listado. |
| `?accion=facturas&pagina=1&limite=25` | Estado y facturas atribuibles, de más reciente a más antigua. Incluye `hay_mas`. Tamaño máximo de 100 y página máxima de 10 000. |
| `?accion=detalle&id=100` | Factura autorizada con líneas, saldo y abonos vigentes. |
| `?accion=pdf&id=100` | Descarga `application/pdf` de una factura fiscal emitida, cuando exista una copia privada válida. |

```http
GET /api/v1/integrations/billing.php?accion=estado HTTP/1.1
Host: izzy.example.test
Authorization: Bearer TOKEN_TEMPORAL_DEL_SERVIDOR
```

```json
{"ok":true,"estado":"al_dia","data":{"producto":"cami","fecha_evaluacion":"2026-06-15","listado_completo":true}}
```

- **HTTP 200** devuelve `al_dia`, `mora_confirmada`, `cuenta_no_vinculada` o `facturacion_no_atribuible` en estado y listado. Un detalle exitoso devuelve `factura_consultada`. Solo `mora_confirmada` representa mora confirmada en el alcance consultado.
- **HTTP 401/403** distingue credencial no válida o alcance insuficiente. **HTTP 422** rechaza parámetros desconocidos o inválidos. La ruta no recibe empresa, producto, fecha de corte ni esquema desde el consumidor.
- **HTTP 404** devuelve el mismo `factura_no_encontrada` para un ID inexistente o fuera del alcance. Si la factura está autorizada pero su PDF no puede descargarse, devuelve `pdf_no_disponible`. **HTTP 503** devuelve `servicio_no_disponible`, sin datos de mora.
- Los importes se devuelven como cadenas decimales. `saldo` toma los saldos pendientes registrados en cuentas por cobrar. Devuelve `0.00` para una factura pagada o cancelada sin saldo pendiente y `null` cuando no hay un saldo verificable. Los abonos incluyen únicamente pagos vigentes del mismo emisor, identificados por la factura. Se mantienen los códigos de tipo y estado de IZZY.
- Se evalúan las cuentas por cobrar con estado pendiente. Los meses anteriores están vencidos y el mes en curso vence a partir del día 16. Un cargo fechado el último día del mes y registrado ese mismo día desde las 23:00 se atribuye al mes siguiente. Los estados y las exenciones del login web conservan su comportamiento. La API no aplica restricciones a las sesiones del consumidor.

#### Preparar las pruebas de los consumidores

1. Use un `DB_MAIN` de prueba autorizado y una URL base HTTPS de IZZY accesible desde el backend de cada consumidor, con certificado confiable. Para CAMI, el primer piloto es `devgalindo.test`. Para ZYNKO, confirme un tenant de prueba y su vínculo con IZZY antes de emitir credenciales. El piloto NIVO de `zynko.test` usa una autorización distinta.
2. Confirme para cada consumidor el `server_customers_id` activo, el `clientes_id` vinculado a esa fila en `server_customers`, el `empresa_id` del emisor y los `productos_id` de `facturas_detalles` que identifican cada servicio. Consulte esos registros en el `DB_MAIN` de prueba y reconcilie el emisor y cliente con los saldos. Mantenga fuera del mapa los conceptos cuya atribución sea ambigua.
3. Configure `IZZY_SERVICE_BILLING_ACCOUNTS` en el archivo .env privado de IZZY. La clave superior es `server_customers_id`. El siguiente ejemplo ficticio representa dos vínculos del mismo cliente y emisor. Ambos contienen el mismo mapa, y cada servicio tiene un único vínculo.

   ```dotenv
   IZZY_SERVICE_BILLING_ACCOUNTS={"101":{"clientes_id":201,"empresa_id":1,"consumidores":["cami"],"productos":{"301":"cami","302":"zynko"}},"102":{"clientes_id":201,"empresa_id":1,"consumidores":["zynko"],"productos":{"301":"cami","302":"zynko"}}}
   ```

4. Como administrador principal de IZZY, abra **Sistema → API → Empresas autorizadas**, seleccione el sistema del registro activo y habilite su acceso. Cree un **Nuevo acceso externo** por consumidor y vínculo. Seleccione un único alcance, `facturacion-cami:read` para CAMI o `facturacion-zynko:read` para ZYNKO. Solicite un vencimiento finito de prueba, por ejemplo 30 días. Si se habilitan ambos en un mismo vínculo, conserve dos credenciales independientes con un alcance cada una.
5. Guarde la URL base, el Client ID y el Client Secret de prueba en la configuración privada del backend de cada aplicación. El backend intercambia las credenciales en `POST /api/v1/integrations/token.php`, verifica el alcance devuelto y usa el Bearer durante sus 3.600 segundos de vigencia. Obtenga uno nuevo al vencer. Mantenga las credenciales de IZZY, CAMI, ZYNKO y NIVO separadas, fuera del navegador, del repositorio y de la evidencia.
6. Prepare facturas sintéticas atribuibles a cada servicio, al menos un caso de otra empresa y un documento mixto. Incluya saldo, abonos y una copia privada autorizada para comprobar las descargas y sus rechazos. Para un documento sin copia, compruebe el estado `pdf_no_disponible`.

#### Aceptación desde CAMI y ZYNKO

Cada seguimiento debe ejecutar el intercambio y las cuatro consultas de la tabla desde su backend real y comprobar que el usuario autorizado ve el resultado correcto en su aplicación. Registre entorno, vínculo, alcance, acción, código HTTP y resultado sin secretos.

- Compruebe cuenta al día, corte del día 15 al 16, saldo anterior, cierre de mes y pago regularizado. Distinga `cuenta_no_vinculada`, `facturacion_no_atribuible` y `servicio_no_disponible` de una mora confirmada. Un fallo de conexión, o un error al emitir el token o consultar el servicio, debe mostrarse como indisponibilidad.
- Compare listado, detalle, saldo, abonos y PDF con los datos de prueba. Intente consultar un ID inexistente, uno de otra empresa y uno del otro producto de la misma empresa. Espere HTTP 404 con `factura_no_encontrada` en esos tres casos. Compruebe también que una credencial general de integración recibe HTTP 403, y que revocar la credencial de prueba impide volver a emitir tokens e invalida el Bearer anterior.
- CAMI debe registrar estas pruebas bajo su integración de facturación para el piloto devgalindo. ZYNKO debe registrarlas bajo su integración entrante de datos de facturación de IZZY. [Seguimiento local de las dos integraciones](Continuidad.md#seguimiento-de-integraciones-de-facturación)

Una factura se incluye solo si todas sus líneas corresponden a un único servicio identificado. Las facturas mixtas, con líneas ambiguas o sin líneas se omiten, igual que sus abonos y PDF. Un saldo pendiente sin atribución impide afirmar el estado de mora de ese cliente y emisor. Cuando solo hay documentos históricos ambiguos, el listado indica `listado_completo: false`. No se entrega información de los documentos omitidos.

**Disponibilidad de PDF.** Opcionalmente configure `IZZY_SERVICE_BILLING_PDF_DIR` como directorio privado, fuera del repositorio y del sitio web, con acceso de lectura para PHP. Deposite copias verificadas en `<raíz>/<empresa_id>/<clientes_id>/<producto>/<facturas_id>.pdf`. La API valida el alcance antes de acceder al archivo, limita la descarga a 25 MiB y rechaza archivos que no comienzan con la cabecera PDF. El visor IIS existente conserva sus rutas y formatos. Hasta contar con una copia privada, la API informa que la descarga no está disponible.

**Base de datos.** El contrato de facturación de servicios reutiliza el bloque `central-api` de `DB_Cambios.sql`, aplicado en `DB_MAIN`. Compruebe `api_integrations`, `api_empresa_autorizacion`, `api_integration_tokens` y el registro central de clientes antes de provisionar los accesos de prueba.

Este repositorio corresponde al ambiente **NEWIZZY (Producción)**. IZZY también cuenta con el ambiente **DEVIZZY (Demo/Desarrollo)**, administrado de forma independiente. Ambos ambientes deben mantener sus credenciales completamente separadas.

> **IMPORTANTE:** Este README no debe contener contraseñas, tokens, API keys, claves privadas ni otros secretos reales.

---

## Actualización 7.1.0 · Motor comercial, fase 1

**Estado.** Fase 1 implementada y validada localmente en Escritorio, Móvil y Restaurante POS. Las pruebas desde las aplicaciones consumidoras CAMI y ZYNKO siguen pendientes en sus respectivos seguimientos.

Facturación Empresarial y POS comparten el consumo de recetas, combos y productos terminados. Un combo virtual rebaja sus componentes. Una receta de producción rebaja los insumos al armar y crea inventario del producto terminado. Desde **Recetas y producción**, la opción **Armar al emitir la venta** confirma el armado y la salida del lote resultante dentro de la misma transacción. Deje la opción desmarcada para vender el inventario previamente armado. Las promociones mantienen su efecto comercial.

Los borradores POS de solo combos conservan sus líneas, composición, precios e impuestos al emitir. Las salidas nuevas de la fase pueden conciliarse por factura, línea, producto, almacén, lote y evento en `inventario_traza_comercial`. Los registros de armado enlazan también `pos_produccion`. Los movimientos históricos conservan sus referencias.

#### Orden SQL desde 7.0.15 o posterior

**Punto de partida.** Las versiones 7.0.15 y 7.0.16 comparten la misma base SQL en Git. Verifique la estructura real y el registro de migraciones de cada instalación, incluso si ya muestra 7.1.0. En esquemas al día, los únicos bloques nuevos son los dos del motor indicados abajo. Ejecute únicamente los bloques pendientes de `DB_Cambios.sql` entre sus marcadores, en el orden indicado.

**DB_MAIN.** Una base exclusivamente central al día con 7.0.15 o 7.0.16 no tiene DDL nuevo para este salto. Si el diagnóstico encuentra dependencias centrales omitidas, complete primero las que correspondan en este orden: `central-api` → `central-seguridad` → `central-comercial` → `central-pantalla-cliente` → `central-pantalla-vinculacion`. El bloque compartido `pos-catalogo-permisos` se comprueba después de `central-comercial` y solo se aplica si falta su catálogo y las claves reservadas están disponibles. Respete el ámbito central de estos bloques. La facturación de servicios requiere `central-api` y el alta de vínculos y credenciales de prueba.

**Esquemas cliente.** Antes de aplicar los bloques nuevos, compruebe la base operativa de 7.0.15. Verifique las columnas decimales de `lotes`, `movimientos` y `facturas_detalles`, que las tablas de inventario, factura y cuenta por cobrar estén en InnoDB, y que existan las estructuras de `recetas-produccion`, `ventas-promocionales` y `ventas-combos`. Si falta alguna dependencia histórica, complete primero su estructura de base y sus sentencias de motor. Después, para las dependencias de este motor, respete este orden: `inventario-decimal (clientes)` → `recetas-produccion (clientes)` → `ventas-promocionales (clientes)` → `ventas-combos (clientes)`. Los `CALL` de los bloques históricos requieren los procedimientos auxiliares del encabezado de `DB_Cambios.sql`. Si faltan entradas del catálogo institucional POS, complete `pos-catalogo-permisos` primero en DB_MAIN y luego en los clientes afectados tras comprobar sus claves y permisos.

Con esa base operativa, aplique una vez por esquema:

1. Desde `-- IZZY BLOQUE INICIO motor-comercial-trazabilidad (clientes)` hasta `-- IZZY BLOQUE FIN motor-comercial-trazabilidad`.
2. Desde `-- IZZY BLOQUE INICIO compras-cantidad-decimal (clientes)` hasta `-- IZZY BLOQUE FIN compras-cantidad-decimal`.

Incluya DEMO si cumple el papel de cliente operativo y DB_MAIN únicamente si esa misma base también factura como empresa operativa. Las bases de las aplicaciones CAMI, ZYNKO y NIVO quedan fuera. Para altas nuevas de cliente, la plantilla `plantilla/plantilla_izzy.sql` ya incluye las dos estructuras.

**Respaldo y comprobación.**

1. Confirme el servidor y el nombre del esquema cliente. Detenga las escrituras durante el respaldo. Use una ruta privada fuera del directorio web y verifique el código de salida y el tamaño del archivo. En Laragon, con los binarios MySQL en el PATH y sustituyendo los nombres de ejemplo:

   ```powershell
   mysqldump --host=127.0.0.1 --user=OPERADOR --password --lock-all-tables --routines --triggers --events --result-file=C:\Respaldos\CLIENTE-antes-7.1.0.sql CLIENTE
   ```

2. Restaure primero una copia en un servidor aislado. Compruebe saldos y lotes representativos, y la cantidad y versión de recetas existentes. El respaldo de ejemplo omite `--databases` para seleccionar explícitamente el esquema aislado al restaurar.
3. En la copia, seleccione el esquema cliente con `USE` y compruébelo con `SELECT DATABASE()`. Ejecute los bloques pendientes en su orden. En una validación de actualización, compruebe idempotencia en la copia. Verifique `SHOW CREATE TABLE inventario_traza_comercial`, `SHOW CREATE TABLE factura_operacion_emision`, `SHOW COLUMNS FROM pos_recetas LIKE 'armar_al_vender'` y `SHOW COLUMNS FROM compras_detalles LIKE 'cantidad'`. Las recetas anteriores conservan sus versiones y quedan con armado al vender desactivado. Los movimientos previos conservan sus saldos y quedan sin trazas retroactivas. Las cantidades anteriores de Compras se conservan con el tipo `DECIMAL(18,6)`.
4. Use el mismo procedimiento por esquema en una ventana autorizada. Si aparecen diferencias de estructura o datos, detenga la actualización antes de continuar con otra base. Conserve el respaldo y reconcilie cualquier escritura posterior antes de restaurar.

La consolidación de relaciones heredadas de Producto Superior se describe en [Conciliación de Producto Superior](#conciliación-de-producto-superior).

La emisión y el consumo de inventario se comparten entre Facturación Empresarial de escritorio, Facturación Empresarial móvil y Restaurante POS. En móvil, **Guardar borrador** conserva el documento sin tomar número fiscal ni descontar existencias. Si cambia el detalle guardado, guarde sus cambios antes de registrar. Los borradores quedan en el listado institucional de Facturas.

La entrada de compatibilidad `core/facturas/procesarFactura.php` utiliza el mismo motor. Si un consumidor local sigue usándola, debe enviar `operacion` con un UUID nuevo por operación y conservarlo cuando reintente la misma solicitud. El importe `total` conserva el formato de dos decimales de esa entrada.

## Conciliación de Producto Superior

Compras, Facturación e Inventario operan sobre el producto y sus unidades o su composición registrada. Una relación heredada pendiente restringe únicamente sus fichas vinculadas. Las consultas históricas siguen disponibles.

1. Haga un respaldo verificable del esquema cliente y restaure una copia aislada con el procedimiento anterior. Reserve una ventana sin escrituras sobre el grupo para el conteo y la aplicación. Ejecute los bloques `producto-descripcion-enriquecida`, `producto-unidades`, `producto-config-comercial` y `producto-superior-conciliacion` en ese orden si faltan. Aplique la conciliación en el esquema que contiene la empresa y sus movimientos. Incluya DB_MAIN solo si también opera inventario propio. La plantilla ya contiene la estructura para nuevas instalaciones.
2. Ejecute `scripts/diagnostico_producto_superior.sql` en la copia. El diagnóstico identifica candidatos, vínculos rotos, ciclos y posibles equivalencias. Luego consulte el grupo desde la consola local con una cuenta MySQL autorizada para ese esquema. Configure `IZZY_CONCILIACION_USER` y, si aplica, `IZZY_CONCILIACION_PASSWORD` y `IZZY_CONCILIACION_PORT` de forma privada. Conserve la salida en una ubicación de acceso restringido.

   ```powershell
   php scripts/conciliar_producto_superior.php consultar CLIENTE_QA 91 910
   php scripts/conciliar_producto_superior.php aplicar CLIENTE_QA 91 910 C:/Respaldos/acta-superior.json
   ```

3. Compare movimientos, existencia física, costo configurado, unidad, almacén, lote, estado y vencimiento de cada ficha. Confirme también los almacenes donde el grupo carece de saldo y documente el recuento en el acta. Use la firma de la consulta y escoja el tratamiento adecuado.

   - `conversion` usa un solo SKU base que ya representa todo el inventario contado. Indique `canonico` y la lista `equivalencias` con `medida_id` y `factor` en unidades base por unidad alternativa. Confirme cero existencia física independiente en cada réplica. La herramienta conserva las equivalencias vigentes compatibles, desactiva las fichas replicadas y asienta bajas exactas por almacén y lote. Atienda primero cualquier composición, promoción o borrador que todavía use una ficha que va a desactivar.
   - `composicion` conserva las existencias por separado y exige que la receta, kit o combo vigente incluya los componentes aprobados. Configure la composición en el formulario institucional antes de liberar el grupo.
   - `independientes` conserva cada saldo independiente cuando el acta confirma la separación. Una referencia inexistente o que apunte a otra empresa exige esta clasificación explícita y revisión de la empresa propietaria de cada vínculo. Una referencia entrante no autoriza cambios en otra empresa.
   - Si el conteo no coincide con la ficha física elegida o los movimientos contradicen al lote, conserve el grupo pendiente. Documente la diferencia y obtenga una corrección de inventario autorizada y trazable con evidencia del conteo. Repita el diagnóstico y genere otra firma después de la corrección.

4. Incluya todos los costos por ficha y los conteos con clave `producto/almacén/lote`. Use lote `0` para existencias sin lote. Guarde decimales como cadenas. Ejemplo ficticio de acta para una conversión:

   ```json
   {
     "esquema": "CLIENTE_QA",
     "empresa": 91,
     "producto_referencia": 910,
     "firma": "<firma generada por consultar>",
     "operador": "Responsable identificado del inventario",
     "acta": "Referencia al conteo firmado y verificado en bodega",
     "tipo": "conversion",
     "canonico": 910,
     "costos": {"910": "4.00", "911": "96.00"},
     "conteos": {"910/91/0": "48.000000", "911/91/911": "0.000000"},
     "equivalencias": [{"medida_id": 891, "factor": "24.000000"}]
   }
   ```

5. Verifique el acta en `producto_superior_conciliacion`, el factor en `producto_unidades`, los saldos por almacén y lote y las nuevas trazas con evento `conciliacion_superior`. El acta idéntica devuelve el resultado previo. Ante un fallo durante la aplicación, la transacción revierte todo el grupo.
6. Si se debe revertir una conciliación ya confirmada, suspenda sus operaciones y restaure el respaldo primero en un esquema aislado para comparar con la bitácora. Si hubo operaciones posteriores, concílielas y registre movimientos compensatorios aprobados manteniendo las facturas y movimientos originales. Use la copia previa para reconstruir la situación pendiente y validar los saldos. La reversión conserva el código que prohíbe la replicación operativa.

## Actualización 7.0.16

Punto de venta usa controles móviles de 44 px con icono y texto en una línea. Promociones y Favoritos están disponibles en el catálogo. En pantallas de poca altura, Filtros reúne los tipos de producto, las estaciones y las categorías. El paginador conserva el selector de productos por página.

## Actualización 7.0.15

La comanda móvil presenta cada producto en una fila horizontal. El listado se desplaza por separado de los importes y las acciones, y Observaciones se puede plegar sin perder su contenido. El pedido de mesa conserva el acceso a Cobrar después de enviarse a cocina.

Punto de venta obtiene las dos tasas de ISV con la configuración inicial y las promociones vigentes con el catálogo. El botón de caja reserva el mismo espacio durante la consulta y comparte el resultado vigente con la administración del turno. El cierre vuelve a consultar el estado.

## Actualización 7.0.14

Punto de venta prioriza el catálogo al seleccionar mesa en celular. Las acciones secundarias se consultan desde el encabezado del catálogo y las tarjetas de mesa se usan para seleccionar la mesa. DEMO conserva su indicador superior en Login y usa el mismo badge en los navbars de Empresarial y POS. La aprobación en teléfono físico se registra por separado de la verificación local.

La plantilla reserva desde el primer renderizado el espacio del navbar, el menú lateral y el footer en Empresarial y POS. El desplazamiento queda dentro del área operativa y la navegación inferior de Punto de venta conserva su posición al girar el teléfono. El catálogo muestra el skeleton estático mientras espera su primera consulta. El formulario de productos carga sus opciones al abrirse desde Punto de venta.

## Actualización 7.0.13

El gestor de modales identifica los cambios sin guardar por control. Registro y edición de productos admiten el grupo de estación sin errores al abrir, guardar, descartar o reabrir el formulario.

## Actualización 7.0.12

El formulario compartido de productos muestra Cocina, Barra y Sin estación como tarjetas de selección al habilitar Producto para Restaurante. La categoría conserva su propio Select2. No se requiere migración SQL.

## Actualización 7.0.11

Los diálogos conservan el oscurecimiento uniforme al abrir ventanas encadenadas. Los listados muestran filtros sobre los resultados y mantienen la paginación en el pie. El formulario compartido de productos conserva la estación de preparación y alinea inventario, vencimiento e impuestos. Punto de venta ordena los filtros de Mesas, presenta el detalle de vigencia del CAI y muestra el indicador «En comanda» debajo de la fotografía. El perfil queda al extremo derecho del navbar móvil. Esta actualización no requiere migración SQL.

## Actualización 7.0.10

Almacén recupera los accesos directos a Productos, Movimientos e Inventario. Combos y Promociones se operan desde POS y conservan su administración desde Planes y Permisos. Volver a Empresarial respeta los permisos del perfil vigente.

Los diálogos de Restaurante usan el gestor institucional con foco, capas y desplazamiento interno compartidos. El formulario de productos prepara sus campos antes de abrir. Pedidos del menú digital incorpora búsqueda, filtro por estado, paginación y acceso a la recepción del pedido. Esta actualización no requiere migración SQL.

## Actualización 7.0.9

Punto de venta y Menú digital QR comparten la paleta, tamaños y radios de la interfaz. Facturas disponibles se alinea con las acciones principales. Mesas, Catálogo y Comanda ocupan el espacio disponible según el dispositivo. Pedidos del menú digital muestra un listado desplazable, y el formulario de productos presenta Cocina y Barra desde Clasificación cuando el producto está habilitado para Restaurante.

## Actualización 7.0.8

Punto de venta adapta Mesas, Catálogo y Comanda a escritorio, tablet y móvil. Las acciones de venta se habilitan después de confirmar el contexto, los permisos y el estado operativo. Ventas del día se consulta desde Acciones con datos autorizados. POS y Empresarial usan el diálogo institucional de productos, que permite elegir Cocina o Barra al habilitar Restaurante.

Menú digital QR muestra los códigos una vez que la imagen está lista y comprueba autorización para generarlos, descargarlos y desactivarlos. Las instalaciones existentes sin las dos tablas QR requieren únicamente el bloque `pos-menu-digital-qr` de `DB_Cambios.sql` en cada esquema que opere Restaurante. La misma definición está en la plantilla de instalación.

## Actualización 7.0.7

Punto de venta conserva Mesas, Catálogo y Comanda en la plantilla POS. El catálogo filtra localmente por texto o código y puede expandirse sin perder el pedido. En celular, la selección de mesa devuelve el foco operativo al catálogo y la barra de venta comparte el espacio con el footer institucional.

Para habilitar el Menú digital QR en una instalación existente, aplica únicamente el bloque `pos-menu-digital-qr` de `DB_Cambios.sql` en cada esquema de empresa que opere Restaurante, incluido DB_MAIN si opera el módulo. La plantilla de instalaciones nuevas ya incluye sus dos tablas. El bloque es idempotente y crea únicamente las estructuras.

En Configuración del módulo → Menú digital QR, elige QR general o QR por mesa y autoriza su activación. Cada código activo puede abrirse, descargarse o imprimirse. Conserva la clave privada existente de cifrado de accesos de Cocina en la configuración del servidor. Usa una dirección HTTPS de IZZY accesible desde la red de los clientes que escanearán el código.

En Punto de venta → Acciones → Pedidos del menú digital, un operador con caja abierta puede convertir el pedido recibido en una cuenta de mesa y continuar con el flujo habitual de preparación y cobro. Si la mesa cuenta con una venta abierta, atiende esa cuenta antes de convertir otro pedido de la misma mesa.

## Actualización 7.0.6

Los catálogos de planes y roles incluyen Mesas, Comandas, Producción y Configuración de POS, y Combos y Promociones en el segundo nivel. Las rutas y operaciones usan los permisos efectivos. El alta, la edición y la eliminación de usuarios comprueban sesión, permiso y CSRF. En instalaciones existentes, aplica el bloque `pos-catalogo-permisos` de `DB_Cambios.sql` en DB_MAIN y en cada esquema cliente aplicable según Continuidad.md.

## Actualización 7.0.5

Las rutas de interfaz POS se publican bajo `/pos/` y conservan los marcadores y parámetros anteriores. Los filtros compartidos alinean campos y acciones de 42 px y se distribuyen según el ancho disponible.

## Actualización 7.0.4

Los Dashboard Empresarial y POS usan las rutas y los niveles de permiso de cada acción. Administrar caja abre Cajas. Las alertas de existencias y comandas abren su vista filtrada. Reporte de ventas y Reporte de compras respetan los permisos de segundo nivel y el acceso del gráfico de productos abre el catálogo.

## Actualización 7.0.3

Facturas, Cotización, Facturas de compra y Asistencia se incorporan a la navegación parcial. El pie institucional permanece visible y los totales fiscales ocupan su propio espacio. Se unificaron las lecturas de caja y disponibilidad. El ciclo de vista descarta lecturas obsoletas y el envío de formularios y cobros conserva una sola operación activa. Las pruebas y excepciones se detallan en [Continuidad.md](Continuidad.md).

## Actualización 7.0.2

Caja e Inventario general usan la navegación parcial compartida en Empresarial y POS. El menú aplica desde el documento inicial los permisos resueltos para la sesión y agrupa el catálogo de rutas por nivel. Los accesos de cambio de entorno comparten los estilos de las opciones inactivas. Facturas conserva su documento completo por el layout fiscal y los inicializadores asociados. Las mediciones, pruebas y excepciones están en [Continuidad.md](Continuidad.md).

## Actualización 7.0.1

El footer institucional permanece visible en Empresarial y POS. El área de trabajo desplaza de forma independiente. El controlador compartido actualiza el contenido de las vistas con ciclo compatible y conserva las barras, el historial y el contexto. Los cambios de entorno y los módulos que dependen de un documento completo conservan su navegación habitual. El alcance exacto y las comprobaciones locales están en [Continuidad.md](Continuidad.md).

## Base 7.0.0

Empresarial e IZZY POS comparten la versión declarada en [core/version.php](core/version.php). Los footers la renderizan desde PHP. El endpoint de versión conserva su formato de texto. Git y el entorno no sustituyen la versión de la aplicación.

La base incorpora la evolución operativa de POS, el inicio según permisos, el Dashboard premium y la sincronización visual de los estados del menú. Los resultados y límites de las fases se mantienen en [Continuidad.md](Continuidad.md). Esta actualización local aún no se ha desplegado.

## Ambientes

- **NEWIZZY** — Producción. **Este repositorio.**
- **DEVIZZY** — Demo / Desarrollo. Ambiente independiente.

Cada ambiente debe utilizar únicamente sus propias credenciales.

---

## Estructura de credenciales en el servidor

```text
/home/esmultiservicios/
│
├── credentials/
│   ├── newizzy/
│   │   └── .env          ← Credenciales reales de PRODUCCIÓN
│   │
│   └── devizzy/
│       └── .env          ← Credenciales reales de DEV / DEMO
│
└── public_html/
    ├── newizzy/
    │   └── core/
    │       └── configAPP.php
    │           ↓
    │       /home/esmultiservicios/credentials/newizzy/.env
    │
    └── devizzy/
        └── core/
            └── configAPP.php
                ↓
            /home/esmultiservicios/credentials/devizzy/.env
```

### NEWIZZY — Producción

```text
/home/esmultiservicios/public_html/newizzy/core/configAPP.php
```

debe cargar exclusivamente:

```text
/home/esmultiservicios/credentials/newizzy/.env
```

### DEVIZZY — Demo / Desarrollo

```text
/home/esmultiservicios/public_html/devizzy/core/configAPP.php
```

debe cargar exclusivamente:

```text
/home/esmultiservicios/credentials/devizzy/.env
```

---

## Entorno local

Para desarrollo local se mantiene la misma filosofía: las credenciales permanecen fuera de la carpeta pública del proyecto.

Ejemplo para NEWIZZY:

```text
C:\
├── credentials\
│   └── newizzy\
│       └── .env
│
└── laragon\
    └── www\
        └── newizzy\
```

Credenciales:

```text
C:\credentials\newizzy\.env
```

Proyecto:

```text
C:\laragon\www\newizzy
```

Si DEVIZZY se utiliza también localmente, debe disponer de su propio `.env` independiente.

---

## configAPP.php

El archivo `core/configAPP.php` forma parte del código versionado de IZZY. No contiene credenciales reales: carga la configuración desde el archivo `.env` externo correspondiente a cada ambiente.

`core/configAPP.php` permanece en Git; los valores secretos deben mantenerse únicamente en el `.env` externo de cada ambiente, nunca dentro de este archivo.

```text
NEWIZZY
core/configAPP.php
        ↓
/home/esmultiservicios/credentials/newizzy/.env

DEVIZZY
core/configAPP.php
        ↓
/home/esmultiservicios/credentials/devizzy/.env
```

---

## Clave de accesos de Cocina

`IZZY_COCINA_TOKEN_CIPHER_KEY` es una variable sensible requerida en el `.env` externo del ambiente correspondiente. Debe contener exactamente **64 caracteres hexadecimales**. Nunca debe escribirse directamente en el código ni versionarse.

Si ya existen accesos de Cocina cifrados, debe conservarse la misma clave: cambiarla impediría descifrar los accesos existentes.

`IZZY_COCINA_TOKEN_BYTES = 32` permanece definido en el código porque indica el tamaño usado para generar tokens y no es información sensible.

---

## Seguridad

1. Los archivos `.env` **NO deben almacenarse dentro de `public_html`**.
2. Los archivos `.env` **NO deben subirse a GitHub**.
3. Este README **NO debe contener secretos reales**.
4. NEWIZZY nunca debe cargar el `.env` de DEVIZZY.
5. DEVIZZY nunca debe cargar el `.env` de NEWIZZY.
6. `core/configAPP.php` se versiona y no debe contener contraseñas ni secretos reales; obtiene esos valores del `.env` externo correspondiente.
7. Si cambia una contraseña, token u otra credencial, se actualiza únicamente el `.env` del ambiente correspondiente.
8. No copiar credenciales de producción hacia DEV/DEMO.
9. Antes de cada publicación, verificar que ningún secreto haya sido agregado accidentalmente al repositorio.
10. No incluir contraseñas, tokens, API keys o claves privadas en commits, documentación o mensajes de soporte.

---

## Git / GitHub

Los secretos deben permanecer fuera del repositorio.

En este proyecto `core/configAPP.php` se versiona junto con el código. Los secretos permanecen fuera del repositorio, en el `.env` externo propio de cada ambiente.

`.gitignore` excluye los archivos de entorno y los directorios sensibles que puedan aparecer dentro del árbol del proyecto:

```gitignore
.env
.env.*
credentials/
secrets/
```

Si se necesita documentar qué variables requiere IZZY, puede usarse un archivo de ejemplo con nombres de variables y valores vacíos. La regla `.env.*` también ignora `.env.example`; para versionar ese ejemplo habría que añadir una excepción explícita en `.gitignore`.

```text
.env.example
```

con nombres de variables y valores vacíos, por ejemplo:

```text
DB_HOST=
DB_NAME=
DB_USER=
DB_PASSWORD=
```

**Nunca colocar valores reales en `.env.example`.**

---

## VS Code y Codex

El código puede trabajarse desde VS Code y Codex utilizando la carpeta correspondiente al proyecto.

Ejemplo:

```text
C:\laragon\www\newizzy
```

Las credenciales permanecen separadas:

```text
C:\credentials\newizzy\.env
```

La regla general es:

```text
CÓDIGO       → Proyecto / repositorio
CREDENCIALES → Ubicación externa y privada
```

No es necesario incorporar las contraseñas reales al repositorio para modificar el código de IZZY.

---

## Verificación antes de publicar

Antes de publicar cambios:

- Confirmar que este repositorio NEWIZZY carga `/home/esmultiservicios/credentials/newizzy/.env`.
- Si se trabaja con la instalación DEVIZZY, confirmar por separado que carga `/home/esmultiservicios/credentials/devizzy/.env`.
- Confirmar que ningún `.env` fue agregado a Git.
- Revisar que no existan contraseñas o tokens escritos directamente en archivos versionados.
- Comprobar las conexiones en el ambiente correspondiente.
- Verificar que DEVIZZY no utilice accidentalmente credenciales o recursos exclusivos de producción.
- Confirmar que los cambios de configuración no afecten el funcionamiento existente de IZZY.

---

## API IZZY v1 — Aplicación móvil e integraciones (fases 1 a 4.1, en desarrollo)

Esta es la **única documentación de API** del repositorio. No se necesitan archivos de documentación por fase. Todas las direcciones mostradas usan la base del entorno desplegado, por ejemplo `https://demo.izzycloud.app/api/v1/` o `https://sistema.izzycloud.app/api/v1/`; las credenciales de ambos entornos son distintas.

### Dos identidades, dos tipos de `me.php`

| Uso | Ruta | Identidad | Dónde se utiliza |
| --- | --- | --- | --- |
| APK — iniciar sesión | `POST auth/login.php` | Usuario y contraseña de IZZY | Dispositivo móvil |
| APK — renovar sesión | `POST auth/refresh.php` | Refresh token individual | Dispositivo móvil |
| APK — consultar perfil | `GET auth/me.php` | Bearer **del usuario** | Dispositivo móvil |
| APK — cerrar sesión | `POST auth/logout.php` | Bearer o refresh del usuario | Dispositivo móvil |
| APK — navegación | `GET navigation/menus.php` | Bearer del usuario, permisos y plan | Dispositivo móvil |
| Integración — obtener token | `POST integrations/token.php` | Client ID y Client Secret | **Servidor externo**, nunca APK |
| Integración — comprobar acceso | `GET integrations/me.php` | Bearer **de integración** | Servidor externo |

`auth/me.php` **no se trasladó**. El segundo archivo `integrations/me.php` valida otra clase de credencial. No se debe sustituir uno por el otro.

### Activación manual por IZZY

1. El equipo de IZZY autoriza una empresa **activa** desde **Sistema → API → Empresas autorizadas**. El listado muestra solo activas por defecto; el filtro Select2 permite consultar inactivas y todos los registros.
2. El administrador de esa empresa abre **Mi cuenta → Integraciones API**. Una empresa suspendida o un usuario sin privilegio no puede generar credenciales.
3. Asigna un nombre, vencimiento y alcances. El sistema genera un Client ID y un Client Secret de un solo uso visual. Al perder el secreto, se debe revocar y emitir una nueva integración.
4. El sistema externo envía JSON a `POST /api/v1/integrations/token.php`:

```json
{
  "client_id": "SU_CLIENT_ID",
  "client_secret": "SU_CLIENT_SECRET"
}
```

5. Con el `access_token` devuelto, verifica `GET /api/v1/integrations/me.php` con `Authorization: Bearer SU_ACCESS_TOKEN`.

No debe enviarse `db`, `empresa_id` ni `server_customers_id` para decidir qué empresa consultar. La asociación se determina por la credencial almacenada en DB_MAIN y se vuelve a validar en cada recurso. Todos los clientes usan la misma URL del entorno; **el token delimita su empresa**. El secreto no debe incluirse en una APK, JavaScript público, enlaces, capturas ni correos.

**Significado de errores:** “Empresa no autorizada” significa que no cumple con la aprobación y las comprobaciones de acceso. “No fue posible comprobar el permiso” significa que falló una solicitud (por ejemplo sesión vencida, CSRF, rol, DB o servidor); **no es prueba automática de denegación**. Revisar el mensaje específico, los registros de PHP y la conexión a DB_MAIN antes de dar acceso.

### Alcances disponibles y estado real

| Recurso | Alcance de credencial | Operaciones de datos |
| --- | --- | --- |
| Clientes | `clientes:read` y `clientes:write` | `GET`, `POST`, `PATCH data/clientes.php` — consulta, registro y edición |
| Productos e inventario | `productos:read` | `GET data/productos.php` — catálogo; movimientos de inventario pendientes |
| Proveedores | `proveedores:read` y `proveedores:write` | `GET`, `POST`, `PATCH data/proveedores.php` — consulta, registro y edición |
| Facturas | `facturas:read` | `GET data/facturas.php` — consulta y detalle; emisión pendiente |
| Empresa | `empresa:read` | `GET data/empresa.php` — información de la empresa autorizada |
| Secuencias | `secuencias:read` | `GET data/secuencias.php` — CAI, rangos y fechas; **no reserva correlativos** |

**Importante:** existe consulta GET para seis recursos. La fase 4.1 añade `POST` y `PATCH` **solo para clientes y proveedores**, con permisos de escritura independientes. `POST/PUT/PATCH` de productos, inventario, facturas, empresa y secuencias continúan deshabilitados. No existe todavía un CRUD completo. Las anulaciones, notas de crédito y correlativos de facturación requieren sus propios procesos conforme al SAR. No promover escrituras a producción sin pruebas reales.

### Base de datos e instalación

- Respaldar DB_MAIN y los archivos antes de actualizar.
- Las migraciones de autenticación, autorización e integraciones ahora están consolidadas en `DB_Cambios.sql`. Aplicar **solo los bloques necesarios** en DB_MAIN, previa verificación del esquema existente; no ejecutar todo el archivo histórico sin revisión.
- No ejecutar nuevamente el script a ciegas; revisar los cambios ya aplicados y la estructura real antes de migraciones posteriores.
- Probar en DEMO: login/refresh/me/logout, menú por privilegio, empresa sin permiso, empresa suspendida, tokens vencidos, secreto incorrecto, revocación y acceso cruzado entre dos clientes.
- Esta entrega no realiza migración remota ni certifica respuestas HTTP reales contra una base de datos del usuario.

### Extensiones futuras: facturación móvil y pagos

La APK podrá incluir catálogo, existencias, clientes, proveedores, secuencias y emisión de facturas cuando existan los controladores API que invoquen **las mismas reglas de negocio vigentes de IZZY**, incluyendo apertura de caja, permisos y comprobantes fiscales. Para una pasarela de pago futura se requiere conector separado, firma y verificación de webhooks, operaciones idempotentes y conciliación; las claves del proveedor de pagos no deben mezclarse con los secretos de estas integraciones.

### Dos direcciones de integración

- **Otro sistema → IZZY:** la empresa autorizada crea una credencial en **Mi cuenta → Integraciones API** o el equipo de IZZY la administra desde **Sistema → API → Accesos externos a IZZY**. `integrations/token.php` obtiene un Bearer y `integrations/me.php` confirma la identidad. La credencial nunca concede acceso a otra base de datos.
- **IZZY → servicios externos:** una pasarela de pago, SMS, WhatsApp o servicio de mensajería necesita un conector **saliente** distinto que administre credenciales y eventos del proveedor. El formulario de accesos externos **no configura ese tipo de conexión**; este conector queda pendiente de implementación.

En Mi cuenta se muestran tres pestañas de tamaño fijo: **Mis accesos**, **Módulos y operaciones**, **Cómo conectarse**. La segunda muestra las operaciones realmente disponibles: GET para seis recursos y POST/PATCH para clientes y proveedores. La tercera incluye las rutas y ejemplos con desplazamiento interno para conservar el tamaño del modal.

**Regla de uniformidad UI:** Sistema → API y Mi cuenta → Integraciones usan los mismos seis recursos de datos y los mismos ocho permisos seleccionables para accesos externos (seis `:read` y dos `:write`). Los ocho permisos deben verse explícitamente en el modal del cliente; `POST` y `PATCH` comparten el permiso `:write` por recurso. En el directorio, cada ruta de autenticación externa y cada recurso ofrece **Ver detalles** con encabezados, parámetros y ejemplos. Las rutas móviles (`auth/*`, `navigation/menus.php`) se documentan por separado: no requieren credenciales de integración y no deben exponerse como permisos externos.

Los detalles de las rutas se abren en un **modal de documentación con scroll interno**, sin aumentar la altura de cada tarjeta ni desalinear su cuadrícula. El cliente dispone del mismo patrón en la pestaña de módulos: ocho tarjetas de permisos visibles y botones «Ver detalles» con operaciones, rutas, encabezados y ejemplos. Ambos modales muestran encabezado y botón de cierre, admiten la tecla ESC y no se cierran al pulsar fuera.

Los modales de documentación muestran un resumen, la solicitud, pasos de consumo, seguridad por empresa y comprobaciones de respuesta. En «Nuevo acceso externo», una advertencia destacada explica que el secreto solo se muestra una vez y que conceder escrituras requiere marcar los permisos correspondientes al crear la credencial; las ya existentes no reciben ese permiso automáticamente.

La integración externa **no inicia sesión como usuario**: envía Client ID y Client Secret a `integrations/token.php` y usa el Bearer resultante. `integrations/me.php` verifica el vínculo. Para clientes y proveedores, los nuevos alcances `:write` autorizan POST/PATCH; las credenciales ya emitidas no ganan permisos de escritura automáticamente. En facturación, una futura emisión POST deberá respetar el SAR; nunca permitirá alterar documentos ya emitidos.

### Fase 3 — Entrega de consulta y validación de permisos

| Ruta GET | Parámetros | Autorización |
| --- | --- | --- |
| `/api/v1/data/clientes.php` | `pagina`, `limite`, `id` | `clientes:read` o menú `clientes` + `consultar` |
| `/api/v1/data/productos.php` | `pagina`, `limite`, `id` | `productos:read` o menú `productos` + `consultar` |
| `/api/v1/data/proveedores.php` | `pagina`, `limite`, `id` | `proveedores:read` o menú `proveedores` + `consultar` |
| `/api/v1/data/facturas.php` | `pagina`, `limite`, `id` | `facturas:read` o menú `facturas` + `consultar` |
| `/api/v1/data/empresa.php` | `pagina`, `limite`, `id` | `empresa:read` o menú `empresa` + `consultar` |
| `/api/v1/data/secuencias.php` | `pagina`, `limite`, `id` | `secuencias:read` o menú `secuencia` + `consultar` |

`pagina` empieza en 1, `limite` usa 25 por defecto y no excede 100, `id` consulta un registro. `facturas.php?id=123` incluye líneas del detalle. Todas las consultas exigen Bearer y HTTPS, no aceptan nombre de DB y devuelven `ok`, `mensaje` y `data`. El menú móvil ahora devuelve `acciones`, `privilegio_id`, `privilegio_nombre` y `tipo_user_id`; el perfil `auth/me.php` también incluye `acciones`. Los permisos son calculados nuevamente desde las tablas del tenant en cada petición.

**Estado:** las consultas permanecen disponibles. Las escrituras de clientes y proveedores de la fase 4.1 requieren validación HTTP contra MySQL real y prueba de aislamiento entre dos tenants antes de usarse en producción. Inventario, facturación y secuencias necesitan todavía sus transacciones, auditoría e idempotencia.

### Fase 4.1 — Escritura de clientes y proveedores (APK e integraciones)

Base DEMO: `https://demo.izzycloud.app/api/v1/`. Las rutas son exactamente las mismas para ambas identidades; la **base de datos se resuelve desde el token**. Nunca enviar `db`, `empresa_id` o `server_customers_id` en los datos de registro.

| Recurso | GET (consulta) | POST (crear) | PATCH (editar) | Alcance externo de escritura |
| --- | --- | --- | --- | --- |
| Clientes | `data/clientes.php` | `data/clientes.php` | `data/clientes.php?id=N` | `clientes:write` |
| Proveedores | `data/proveedores.php` | `data/proveedores.php` | `data/proveedores.php?id=N` | `proveedores:write` |

Todos usan `Authorization: Bearer ACCESS_TOKEN`. Para POST y PATCH enviar `Content-Type: application/json`. En la APK, el token se obtiene de `auth/login.php`; en sistemas externos autorizados, se obtiene de `integrations/token.php` con Client ID y Secret **únicamente desde el servidor**.

Ejemplo de creación (POST):

```http
POST /api/v1/data/clientes.php
Authorization: Bearer ACCESS_TOKEN
Content-Type: application/json

{"nombre":"Cliente de prueba","rtn":"","telefono":"","correo":"","departamentos_id":0,"municipios_id":0,"localidad":""}
```

Ejemplo de edición (PATCH):

```http
PATCH /api/v1/data/proveedores.php?id=25
Authorization: Bearer ACCESS_TOKEN
Content-Type: application/json

{"telefono":"99998888","correo":"proveedor@ejemplo.com"}
```

Campos admitidos: `nombre`, `rtn`, `fecha` (`YYYY-MM-DD`), `departamentos_id`, `municipios_id`, `localidad`, `telefono`, `correo`, `estado`. En creación, `nombre` es obligatorio. IZZY asigna el ID y controla RTN duplicado, validaciones, límite del plan y restricciones por pagos vencidos. No se admite eliminar registros por API en esta entrega.

**Pruebas obligatorias en DEMO:** crear y editar clientes/proveedores; comprobar los registros en el sistema web; intentar un RTN duplicado, token vencido, usuario sin permisos, integración sin `:write`, plan sin cupo, cuenta con pago vencido y acceso cruzado de dos empresas. Respuestas esperadas: `201` creado, `200` editado, `400` JSON inválido, `403` permiso insuficiente, `404` ID inexistente, `405` método no permitido y `422` campos inválidos. **No se han completado todavía pruebas autenticadas reales contra MySQL**, por lo que estas escrituras no deben publicarse en producción sin validación.

**Próximos módulos:** productos y existencias, movimientos de inventario, cotizaciones, compras, CxC/CxP, facturas, notas de crédito, secuencias fiscales, apertura/cierre de caja y reportes. No habilitar POST de productos o facturas hasta reutilizar y probar sus reglas de negocio, inventario, caja y SAR.

### Guía de pruebas para el desarrollador de la APK

Usar exclusivamente el dominio del ambiente DEMO y usuarios de prueba. Nunca compartir los tokens reales en mensajes o capturas.

1. Ejecutar `POST https://demo.izzycloud.app/api/v1/auth/login.php` con el mismo cuerpo de usuario/correo y contraseña de la API móvil. Guardar el `access_token` devuelto.
2. Ejecutar `GET https://demo.izzycloud.app/api/v1/auth/me.php` con la cabecera `Authorization: Bearer ACCESS_TOKEN`. Revisar `usuario`, `cliente`, `permisos` y `acciones`.
3. Ejecutar `GET https://demo.izzycloud.app/api/v1/navigation/menus.php` con **ese mismo Bearer de usuario**. Verificar que muestra solo menús/submenús del plan y privilegio, además de los permisos de acción.
4. Con el mismo Bearer, consultar `GET /api/v1/data/clientes.php?pagina=1&limite=10`, `productos.php`, `proveedores.php`, `facturas.php`, `empresa.php` y `secuencias.php` (siempre bajo `/api/v1/data/`). Probar un usuario con y sin permiso `consultar` y comparar las respuestas.
5. Probar `GET /api/v1/data/facturas.php?id=ID_DE_PRUEBA` para ver el encabezado y detalle de una factura existente. **No se altera ni emite ninguna factura**.
6. Confirmar que los tokens vencidos, usuarios desactivados, permisos retirados y empresas ajenas no pueden leer datos. El mismo token no debe acceder a otra empresa cambiando parámetros.

Para un integrador externo, **no usar `auth/login.php`**: obtener token en `POST /api/v1/integrations/token.php` con su Client ID/Secret y consultar únicamente las rutas permitidas por sus scopes. `integrations/me.php` comprueba la integración; `auth/me.php` comprueba usuarios de la APK.

Los resultados de estas pruebas deben registrarse antes de promover cambios a producción. La lectura de secuencias es informativa: el campo `siguiente` no constituye una reserva, garantía ni autorización para emitir ese número desde un cliente móvil o externo.

### Controles de interfaz

**Ubicación de modales:** el navbar (`vistas/plantilla/modulos/navbartop.php`) ahora contiene únicamente la navegación y el enlace a Integraciones API. Los diálogos de Integraciones API, Centro de Ayuda y Notificaciones se renderizan desde `vistas/contenido/modals/vistasModals.php`, incluido por la plantilla. No duplicar IDs ni reinstalar un modal en `navbartop.php`.

**Directorio Sistema → API → Rutas API:** muestra las 13 rutas existentes de esta entrega: cuatro de autenticación móvil, una de navegación, dos de autenticación de integraciones y seis recursos de datos. Los módulos y scopes se muestran desde `core/api/ApiModuleCatalog.php`.

**Vista de empresas:** la lista se numera del 1 en adelante según el resultado filtrado; el número visible es ordinal y no sustituye `server_customers_id`.

**Sistema → API / Empresas autorizadas:** cada empresa muestra el sistema al que pertenece y puede filtrarse por sistema, estado y nombre. El filtro inicial es **IZZY**; CAMI y Monitoring pueden visualizarse al seleccionar su sistema, pero esta versión de la API solo permite emitir integraciones de IZZY (`sistema_id=1`). No se habilita acceso cruzado a otras plataformas.

**Mi cuenta → Integraciones API:** la pestaña de módulos y ambos formularios de alcances se construyen desde `core/api/ApiModuleCatalog.php`. Para agregar un recurso futuro, además de implementar su endpoint y permisos, debe registrarse en este catálogo; aparecerá en los formularios y la guía de módulos sin repetir tarjetas HTML manualmente. Un elemento en el catálogo no implica que su API de escritura ya esté disponible.

**Diseño del formulario de acceso externo:** tarjetas de alcance con indicador circular a la derecha, foco visible, modales responsivos y acciones fijas en el footer; no se incorporan dependencias de `Swal.fire`.

1. Confirmación explícita antes de autorizar una empresa.
2. Confirmación explícita antes de suspenderla.
3. Nombre y código de empresa incluidos en la confirmación.
4. Confirmación con el `swal(...)` tradicional utilizado por IZZY y respaldo local si el script no está disponible.
5. Botón de acción bloqueado mientras se envía la solicitud.
6. Estados vacíos claros en Mi cuenta sin credenciales.
7. Modales divididos en header, body desplazable y footer fijo.
8. Guía por módulo con métodos previstos y estado real de publicación.
9. Diferenciación entre autenticación de usuario móvil y credencial de servidor.
10. Diseño responsivo sin botones blancos ni hover que borre las etiquetas.

### Claridad para el administrador

**Autorizar una empresa** habilita exclusivamente la **emisión de credenciales de integración**. Después se escogen los alcances reservados por credencial (clientes, productos, proveedores y facturas). **Todavía no activa los endpoints de lectura o escritura**: requieren implementación y pruebas por separado. Una empresa inactiva no aparece en el selector de emisión.

Si no existe ninguna empresa activa y autorizada, el formulario de acceso externo explica el motivo, deshabilita “Crear credenciales” y ofrece abrir la pestaña de autorización. No es un error silencioso del Select2.

El formulario **Otro sistema → IZZY** permite conceder acceso a datos de una empresa IZZY desde un servidor ajeno. Las APIs de pagos, SMS o mensajería que **IZZY → proveedor externo** consuma necesitarán otro módulo de configuración para conectores salientes; no se registran aquí.

### Explicación para desarrolladores: renovación y cierre móvil

La ruta `POST auth/refresh.php` recibe el **refresh token actual** en JSON, devuelve un par nuevo y deja inutilizable el anterior. Si se presenta de nuevo un refresh token ya reemplazado, el servidor trata la reutilización como posible robo y revoca la familia de esa sesión; el usuario tendrá que iniciar sesión de nuevo. La APK debe guardar de forma segura **el par más reciente** después de cada renovación.

La ruta `POST auth/logout.php` puede recibir `Authorization: Bearer TOKEN_DE_ACCESO` si el access token sigue vigente. Si ya venció, admite JSON `{"refresh_token":"TOKEN_REFRESH_ACTUAL"}`. Después del cierre, la APK debe eliminar ambos tokens almacenados. Los valores escritos en este README son ilustrativos, nunca credenciales reales.

## Soporte

Este proyecto corresponde a **IZZY de ES MULTISERVICIOS**.

Para consultas, soporte técnico o incidencias relacionadas con el proyecto, contactar a **ES MULTISERVICIOS mediante mensaje de WhatsApp**:

**WhatsApp:** +504 8913-6844

> Por seguridad, no enviar contraseñas, tokens, API keys, claves privadas ni otras credenciales sensibles por WhatsApp.

---

### ES MULTISERVICIOS

**Más que servicio, construimos soluciones.**


---

# API IZZY y conexiones externas ZYNKO · v005

# IZZY — Documentación consolidada v005 — SQL consolidado y ajustes de administración ZYNKO

## Regla permanente de scripts SQL
- **`DB_Cambios.sql`**: consolidar aquí todas las nuevas migraciones y correcciones de esquema de esta integración.
- **`DB_CAMBIOS_API_20261108.sql`**: su contenido se incorporó a `DB_Cambios.sql`; retirar el archivo duplicado del repositorio después de verificar el cambio.
- No conservar `DB_CAMBIOS_API_EXTERNAS_20261122.sql` ni `INSTALACION_API_EXTERNAS_20261122.md`: sus contenidos están integrados en `DB_Cambios.sql` y en este README.
- Esta entrega reemplaza completamente las v003 y v004 (el usuario indicó que aún no instaló la anterior). NO instalar v003 y v004 juntas.

## Instalación segura en DEVIZZY
1. Crear respaldos íntegros y verificables de código y DB_MAIN y comprobar en qué base está conectado DEVIZZY.
2. Revisar el historial de ejecución existente de `DB_Cambios.sql`: es un script histórico con numerosas migraciones ajenas a esta entrega. **NO ejecutar el archivo entero a ciegas** sin revisión de su estado real y backups. Para una base que ya aplica el resto de cambios históricos, ejecutar únicamente el bloque final etiquetado `2026-11-22 | IZZY — API EXTERNAS Y NOTIFICACIONES`, mediante el proceso SQL utilizado por su equipo.
3. Verificar la existencia de las tablas API v1 en DB_MAIN. Si ya existen, no repetir alteraciones innecesariamente; revisar de manera individual el bloque 2026-11-08 incluido ahora en `DB_Cambios.sql`.
4. Configurar en el entorno de PHP de DEVIZZY la variable privada `IZZY_EXTERNAL_API_ENCRYPTION_KEY` (64 caracteres hexadecimales, generar con `php -r 'echo bin2hex(random_bytes(32)),PHP_EOL;'`). No guardar el valor en el repositorio ni en JS. Usar clave diferente en NEWIZZY.
5. Copiar los archivos del ZIP a la raíz del proyecto conservando su ruta exacta. Reiniciar o recargar PHP opcache si corresponde.
6. Administrador principal: abrir administración de API → Servicios externos → registrar conexión ZYNKO → activar → Probar conexión. La prueba solo consulta `GET ?r=v1/channels`; **no envía WhatsApp**.
7. Validar roles sin permiso, acceso directo al endpoint, CSRF, edición sin sustituir token, cifrado, archivado e historial.
8. No aplicar en NEWIZZY hasta completar pruebas con base y credenciales exclusivas DEVIZZY.

## Estado real y asuntos pendientes
- **Disponible:** formulario administración externa ZYNKO, almacenamiento cifrado, activación/desactivación, archivado, comprobación HTTP/JSON de canales y registro técnico; esquema de base de notificaciones sin uso activo.
- **No disponible:** centro de notificaciones operativo, selección de canal verificada con ZYNKO, adjuntos PDF/URL seguros, envíos manuales y automáticos, cola worker, reintentos, enganche a facturación individual/recurrente, estados reales/webhook, consentimiento por empresa y plantillas aprobadas.
- Para completar lo anterior hay que inspeccionar en repositorio ZYNKO la implementación y contratos reales de `v1/channels`, `v1/whatsapp/send` y `v1/whatsapp/status`, así como los permisos `whatsapp:send`, `whatsapp:bulk`, `whatsapp:status`. No se ha verificado la implementación ZYNKO con esta entrega. **Un 2xx de envío no significa mensaje entregado**.
- No se deben activar automatizaciones ni tratar las tablas base como un sistema de envíos funcional.
- Nada del proceso de facturación, CAI, SAR, correlativos ni cierre contable se modifica en esta entrega.

## Título del commit
🚀 IZZY v004 | Consolidación SQL de integraciones API y ZYNKO

## Detalle del commit
🔧 Consolidar migración API externa en DB_Cambios.sql y retirar el tercer script SQL de la entrega.
🔒 Conservar credenciales cifradas y administración independiente sin alterar APIs entrantes.
💬 Corregir los textos de la interfaz y de la documentación para reflejar el alcance real.
🛡️ Mantener las notificaciones automáticas desactivadas y los procesos fiscales intactos.
📋 Documentar validaciones pendientes de ZYNKO, pruebas en DEVIZZY y límites de entrega.


## Listados administrativos v005
- Se reutiliza una **barra de resultados** común: acciones, búsqueda con icono, detalle/miniaturas y tamaño de página con `Todos (n)`.
- Paginación inferior sin tablas HTML para integraciones, proveedores externos, empresas autorizadas y sesiones móviles.
- **Excel**: exportación CSV compatible con Excel de los resultados filtrados; no genera archivo XLSX nativo.
- **PDF**: visualización mediante `pdfMake.createPdf(...).open()` que ya carga el proyecto; el navegador decide cómo abrir la vista previa.
- El formulario ZYNKO se abre en modal y no ocupa espacio en la lista. Modales con alto estable y sin efecto de crecimiento.
- Los listados actuales son filtrados/paginados en cliente sobre lo retornado por los endpoints; sesiones móviles conservan el límite original de 100 definido en backend.
- No se activan envíos ni automatizaciones WhatsApp.

## Archivos históricos que se deben eliminar del repositorio
Estos archivos no se incluyen en el ZIP porque un ZIP no puede borrar archivos existentes al extraerse. Tras respaldarlos y verificar la consolidación, ejecutar en Git:

```bash
git rm -- DB_CAMBIOS_API_20261108.sql INSTALACION_API_EXTERNAS_20261122.md
```
Si existe `DB_CAMBIOS_API_EXTERNAS_20261122.sql` de una entrega no instalada, también eliminarlo. **No ejecutar ningún SQL completo a ciegas sobre producción**.


## v010: categorías, parámetros y pruebas en DEVIZZY

- No se crea ningún archivo SQL nuevo. En `DB_Cambios.sql` se agregó la sección `2026-11-22 | Catálogo único administrable`. Ejecutar únicamente ese bloque en DB_MAIN de DEVIZZY, después de respaldo (requiere también las tablas de API externas de v004).
- Se crea `api_external_categories` con categorías administrables. Al guardar una conexión, si la categoría no existe se incorpora al catálogo. Las categorías anteriores se migran con INSERT IGNORE.
- `configuracion_json` almacena parámetros no secretos del proveedor. No coloque tokens, passwords o claves ahí: use siempre el campo Credencial secreta. El conector ZYNKO sigue siendo de conectividad básica (consultar canales); no se habilitan envíos automáticos.
- Para ZYNKO configure nombre, proveedor `ZYNKO`, categoría `WhatsApp`, URL `https://zynkocloud.app/api.php`, autenticación Bearer Token y la credencial del entorno DEVIZZY. Obtenga el ID de canal mediante la consulta `v1/channels` y registre su identificador verificado. La IP de salida de WEB01 que debe autorizar en ZYNKO es `13.140.230.254` si coincide con la IP real del servidor.
- Asegure que las credenciales DEVIZZY y NEWIZZY estén separadas; nunca envíe Bearer Token al navegador.
- PRUEBAS PENDIENTES: confirmar esquema JSON real de canales/historial/estados y envíos de ZYNKO, comprobar guardado en MariaDB, observar Select2 en navegador y probar mensajes con destino autorizado. Los envíos automáticos permanecen apagados.


## v011 — Administrador de operaciones externas (primera etapa)

- Ejecutar **solo el bloque SQL v011** agregado al final de `DB_Cambios.sql` en DB_MAIN de DEVIZZY, tras realizar respaldo. No volver a ejecutar todo el histórico.
- La autenticación muestra búsqueda Select2. Las categorías siguen siendo administrables desde la conexión y el catálogo ya instalado en v010.
- Cada conexión permite abrir «Operaciones API», crear/editar declaraciones HTTP y cargar las 4 operaciones conocidas de ZYNKO (sin activar ni ejecutar). La importación OpenAPI 3 JSON proporciona vista previa; YAML, selección/guardado por lote y ejecución segura siguen pendientes.
- Se mantiene como regla que la clave ZYNKO determina el canal: no se exige ingresarlo manualmente. La consulta del canal y su compatibilidad deben validarse contra el contrato vivo antes del uso comercial.
- La ejecución de operaciones arbitrarias y los envíos automáticos **no están implementados ni habilitados**: no se permite ejecutar peticiones configuradas hasta contar con motor SSRF-safe y políticas de autorización de operaciones.
- Modal «Mi Cuenta > Integraciones API» administra credenciales entrantes a IZZY. **No se ha convertido todavía en configurador saliente por empresa.** La segunda fase requerirá tablas por empresa y autorización propia, sin reutilizar el 403 existente.
- Pruebas: PHP lint, JS parser y ZIP. Pendientes: BD DEVIZZY, Select2 en navegador, OpenAPI interactivo y conexión real a ZYNKO.


## IZZY v012 — Recuperación de guardado y prueba de conexión ZYNKO

**No se añade un script SQL nuevo.** La v011 sí incorporó **un bloque nuevo al final de `DB_Cambios.sql`**: `CREATE TABLE IF NOT EXISTS api_external_operations`. Son cosas diferentes: un archivo SQL nuevo versus un bloque nuevo dentro del archivo existente. Ejecutarlo **solo una vez** en la DB_MAIN de **DEVIZZY**, previa copia de seguridad; nunca seleccionar la DB `zynko` en phpMyAdmin. Los bloques anteriores v010 son necesarios si todavía no fueron aplicados.

**Antes de guardar:** desde Servicios API externos, botón **Diagnóstico**, compruebe `api_external_connections`, `api_external_checks`, `api_external_categories` y `api_external_operations`, además de `cifrado_configurado` y `curl_disponible`. Este diagnóstico no muestra nombres de bases, contraseñas ni claves.

**Clave de cifrado:** `IZZY_EXTERNAL_API_ENCRYPTION_KEY` debe contener 64 dígitos hexadecimales y estar cargada en el entorno PHP mediante el `.env` PROTEGIDO que ya lee `core/configAPP.php`. Defina claves distintas en `C:\credentials\newizzy\.env` y `C:\credentials\devizzy\.env` o en sus rutas correspondientes bajo `/home/esmultiservicios/credentials/`. Generate una vez con `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. **No regenere esta clave tras cifrar tokens**, porque perdería la capacidad de descifrarlos. Asegúrese de que PHP-FPM recibe la configuración y que `configAPP.php` se carga en el flujo.

**Conexión:** guarde ZYNKO como Bearer Token, `https://zynkocloud.app/api.php`, JSON `{}`, ID de canal vacío. Active la conexión y seleccione **Probar conexión**. La consulta real servidor-a-servidor es `GET ?r=v1/channels` y el servidor evalúa `ok:true` y `data.channels`; guarda ID automáticamente si existe exactamente un canal WhatsApp autorizado. Si no hay ninguno o hay múltiples, no escoge arbitrariamente. Se registra solo estado HTTP y resultado saneado.

**Lectura:** `Consultar historial ZYNKO` usa `GET ?r=v1/whatsapp/history&page=1&per_page=20` sin devolver contenido personal al navegador; únicamente confirma resultado de transporte, autenticación y contrato. La consulta de estado está restringida al backend hasta confirmar el parámetro identificador correcto.

**Envíos:** permanecen NO implementados/NO habilitados en v012. Existe discrepancia entre el contrato citado por usuario (`v1/whatsapp/send`) y la documentación pública actual (`v1/messages/send` con `channel_id`, `to`, `message` y `Idempotency-Key`). No se debe inventar un endpoint ni hacer una prueba de envío sin comprobar el contrato instalado y autorización explícita del destinatario. Cola fiscal, estado de entrega y procesamiento automático continúan pendientes.

**HTTP 500:** si falla Guardar, el backend ahora diferencia clave de cifrado ausente, tabla faltante y fallo general. No enviar capturas con el token. Revisar `error_log` del PHP y el JSON del POST (sin credenciales) si el fallo persiste. Un fallo al crear el catálogo de operaciones ya no invalida un guardado exitoso (se notifica `pendiente_migracion_v011`).

**Pruebas estáticas realizadas:** PHP lint / JS check / integridad ZIP. **Pendientes:** conexión HTTP real autenticada, integración de la clave en entorno local, DB real, envío real, historial de mensajes y estados, colas, PDFs, facturación y pruebas de regresión visual. Nunca afirmar que una prueba autenticada ha sido realizada sin registrar su resultado.


---

## v013 — Corrección visual y configuración del cifrado de APIs externas

### El botón Guardar muestra EXTERNAL_KEY_MISSING

Esta validación es deliberada. IZZY no debe almacenar el Bearer Token en texto plano ni inventar una clave; **sin una clave de cifrado configurada no podrá guardarse una conexión con credencial secreta**.

1. Confirme qué archivo `.env` está cargando la instalación `newizzy.test`. El `core/configAPP.php` de la aplicación elige la ruta según el entorno; en la distribución original el entorno local NEWIZZY usa `C:\credentials\newizzy\.env`, salvo que se haya definido `IZZY_ENV_FILE`. Si ese archivo fue personalizado, respete su ubicación actual.
2. Genere **una sola vez** 32 bytes aleatorios seguros. En PowerShell puede ejecutar:

   ```powershell
   $bytes = [byte[]]::new(32)
   [System.Security.Cryptography.RandomNumberGenerator]::Fill($bytes)
   [Convert]::ToHexString($bytes).ToLowerInvariant()
   ```

   En servidores Linux también puede utilizar `openssl rand -hex 32`.
3. Agregue al `.env` protegido **del entorno correcto**, fuera del directorio público, la línea `IZZY_EXTERNAL_API_ENCRYPTION_KEY=<64_hex_generados>`, reemplazando el marcador por el resultado. No la coloque en Git, capturas de pantalla, logs ni en el formulario JSON. No es la API Key de ZYNKO.
4. Reinicie/recargue PHP si el entorno mantiene cachés de configuración, use el botón **Diagnóstico** y compruebe `cifrado_configurado: true`. Después guarde la conexión.
5. Utilice claves distintas para DEVIZZY y NEWIZZY. **Nunca cambie ni regenere** una clave en un entorno con credenciales ya cifradas: necesitaría un procedimiento explícito de rotación con descifrado y recifrado.

### Desplazamiento horizontal con Select2

La v013 ajusta únicamente `vistas/plantilla/css/administrarApi.css`: limita el tamaño del modal, el formulario y el menú Select2 al viewport. El contenido de un modal alto mantiene scroll **vertical interno**. Las opciones de Select2, su búsqueda, el cierre con Esc/X/Cancelar y la prohibición de cerrar por clic fuera permanecen sin modificaciones.

### Archivos y pruebas

Solo se entregan los archivos CSS y README completos. **No hay migraciones SQL nuevas ni modificaciones de base de datos**. La clave `.env` debe configurarla quien administra el entorno: no se incluye en el ZIP. Se recomienda verificar en DEVIZZY el guardado, prueba de canales, vista móvil y ausencia de barra de desplazamiento horizontal. La comprobación sintáctica CSS/estructura ZIP no sustituye una prueba de navegador real.


## v014 — Guardado y Select2 externo (Laragon)

- Se corrige la posición del desplegable de **Categoría** y **Autenticación**: Select2 lo monta fuera del área con scroll, evitando alterar el ancho del modal. Se cierra el menú al desplazar el formulario. El modal no se cierra al hacer clic fuera.
- El error `EXTERNAL_KEY_MISSING` / HTTP 503 **no se resuelve con CSS**. Es una dependencia de seguridad: la conexión no puede almacenarse sin cifrar su token.
- Si usa Laragon y **todavía no existe** la variable, ejecutar desde PowerShell en la raíz del proyecto: `powershell -ExecutionPolicy Bypass -File .\scripts\configurar_clave_api_externa.ps1`. El script solo modifica `C:\credentials\newizzy\.env`, crea una clave aleatoria fuerte y no muestra el secreto. Para otra ruta, agregar `-EnvPath "RUTA\.env"`. Compruebe antes que ese sea el archivo configurado mediante `IZZY_ENV_FILE` o `core/configAPP.php`.
- Si la clave ya existe, la utilidad la conserva; si es inválida, se detiene para evitar perder credenciales existentes. **Nunca regenerar la clave que cifró conexiones anteriores.** La clave nunca debe entrar en el repositorio. Cada entorno usa su propia clave.
- Reiniciar servicios de Laragon, recargar, entrar a **Diagnóstico** y comprobar `cifrado_configurado=true`, luego volver a guardar la conexión. La API Key de ZYNKO se escribe exclusivamente en el campo secreto del modal.
- El 403 de `ajax/miCuentaApi.php` corresponde a la autorización de una empresa y es independiente; no se suprimió su control. No se cambió SQL ni se activaron envíos.
- Se comprobó sintaxis estática e integridad ZIP; **la interacción visual y el guardado efectivo requieren prueba en DEVIZZY**.

## IZZY v015 — Select2 y aprovisionamiento del cifrado externo

- `ajax/js/administrarApi.php`: menús Select2 en el backdrop del propio modal, sin cierre causado por el evento de desplazamiento interno. Tanto Autenticación como Categoría permiten búsqueda; Categoría admite entradas nuevas.
- `vistas/plantilla/css/administrarApi.css`: reglas limitadas al modal externo, sin alterar los selectores globales.
- `ajax/miCuentaApi.php`: la consulta `status` devuelve `habilitada=false` para una sesión que no representa una empresa cliente activa (por ejemplo, el administrador general). Toda acción protegida distinta de `status` conserva el rechazo 403; no se otorgan nuevos permisos.
- `core/api/ExternalProviderService.php`: si la variable `IZZY_EXTERNAL_API_ENCRYPTION_KEY` existe, se utiliza **sin cambiarla**. Si no existe, PHP crea automáticamente una clave aleatoria AES-256 en `.izzy_external_api_aes.key` dentro de la carpeta privada correspondiente al `.env` de ese entorno, fuera del directorio web. El fichero debe conservarse y respaldarse junto con el `.env` y las bases de datos, ya que perderlo impediría descifrar tokens guardados. No se imprime ni se incluye en Git. Si ya hay tokens cifrados y no se encuentra la clave, el sistema **no** crea otra para no perder acceso. Se necesitan permisos de escritura del usuario PHP sobre el directorio privado para la primera creación.
- No es necesario ejecutar `configurar_clave_api_externa.ps1` si PHP puede escribir en el directorio protegido. La utilidad v014 puede conservarse localmente, pero no forma parte de esta entrega.
- No hay SQL nuevo en v015. Mantenga la migración v011 (`api_external_operations`) dentro del único `DB_Cambios.sql` si todavía no fue aplicada.
- Reemplazar solamente los archivos completos de este ZIP sobre v014 en DEVIZZY. Recargar la pantalla sin caché y comprobar el menú de Categoría, el menú de Autenticación, `Diagnóstico` y el guardado de una conexión **de prueba**. No se han ejecutado pruebas de navegador ni peticiones autenticadas en este entorno de trabajo.
- Conexión ZYNKO: Nombre `ZYNKO WhatsApp`, Proveedor `ZYNKO`, Categoría `WhatsApp`, URL `https://zynkocloud.app/api.php`, Autenticación `Bearer Token`, Recurso en blanco, JSON `{}` y credencial secreta exclusivamente en el formulario. Los envíos automáticos continúan desactivados.

---

## Auditoría de configuración de IZZY

La incidencia reportada fue compatible con una validación global que exigía variables administrativas durante el inicio de sesión. En la revisión local de la base 96dc9ef, los tres nombres originales ya no eran usados por el código de aplicación. El defecto persistía para cPanel y WHM porque sus tokens, usuarios y hosts seguían siendo obligatorios en configAPP.php.

- El inicio ahora valida juntas las variables de conexión y cifrado base. Los clientes cPanel y WHM validan sus propias dependencias antes de emitir solicitudes HTTPS. El registro devuelve HTTP 503 controlado si el servicio de alta carece de configuración.
- PHP CLI usa DB_MAIN sin abrir sesiones web. La selección de archivo conserva producción, demo y Laragon. La ruta explícita se toma del entorno del proceso. Se rechazan archivos bajo la raíz pública o del repositorio, incluyendo rutas resueltas mediante enlaces.
- Los servicios cPanel y WHM verifican el certificado TLS. Si el proveedor usa un nombre alternativo, configure el nombre que aparece en el certificado y la CA correspondiente en PHP.
- ZYNKO usa su token cifrado de DB_MAIN. La llave de protección continúa fuera de la base. Se conserva el archivo protegido o la misma llave de 64 caracteres hexadecimales en IZZY_EXTERNAL_API_ENCRYPTION_KEY.
- Se versiona exclusivamente la plantilla .env.example. Las reglas de Git ignoran archivos de entorno reales, credenciales y llaves de API. La revisión de nombres rastreados no encontró archivos .env o .key en la copia examinada.

### Matriz de variables

#### Base y entorno

- **SERVER** · Base obligatoria · configAPP.php, mainModel.php y DatabaseSetup.php · host de la conexión de aplicación e importación.
- **USER** · Base obligatoria y sensible · mismos consumidores · usuario MySQL de la aplicación y del importador. También se asigna como CPANEL_DB_USERNAME interno.
- **PASS** · Base obligatoria y sensible · mismos consumidores · contraseña MySQL. También se asigna como CPANEL_DB_PASSWORD interno.
- **DB_MAIN** · Base obligatoria · configAPP.php, mainModel.php, registro, APIs, cron · base principal del ambiente. Debe corresponder al archivo privado seleccionado.
- **SERVER_MAIN** · Opcional · configAPP.php y mainModel.php · host de consultas a la base principal. Hereda SERVER.
- **DB_PRUEBA** · Opcional por entorno · configAPP.php y getValidUserSesion.php · comparación del indicador is_test en el endpoint de sesión. Su ausencia deja ese indicador en falso.
- **IZZY_ENV_FILE** · Opcional por entorno · izzyEnvironment.php y herramienta CLI · ruta privada explícita del proceso. Tiene prioridad sobre las rutas predeterminadas.
- **APP_URL** · Configuración de cron · process_jobs.php y procesarFacturasRecurrentes.php · identifica el host y ambiente del proceso. Indíquelo explícitamente en cada cron de demo y producción.

#### Administración y MySQL

- **CPANEL_HOST**, **CPANEL_USERNAME** y **CPANEL_TOKEN** · Obligatorios para cPanel · configAPP.php, clientesControlador.php y cPanelAPI.php · servidor UAPI, cuenta y token sensible. Si faltan, el alta de clientes y las operaciones UAPI quedan indisponibles.
- **CPANEL_PORT** · Opcional · cPanelAPI.php · HTTPS 2083 por defecto.
- **CPANEL_DOMINIO** · Obligatorio al operar subdominios · cPanelAPI.php · dominio raíz de esos subdominios.
- **API_TIMEOUT** · Opcional · configAPP.php y cPanelAPI.php · espera para UAPI. Predeterminado 60 segundos.
- **WHM_HOST**, **WHM_USERNAME** y **WHM_TOKEN** · Obligatorios para WHM · configAPP.php y cPanelAPI.php · servidor, operador y token sensible. Solo afectan las operaciones WHM.
- **WHM_PORT** y **WHM_TIMEOUT** · Opcionales · configAPP.php y cPanelAPI.php · puerto HTTPS 2087 y espera de 30 segundos.
- **DB_PREFIX** · Opcional · configAPP.php y vistas de soporte · prefijo mostrado para bases existentes. Hereda CPANEL_USERNAME cuando está presente.
- **DB_MAX_LENGTH** · Opcional · configAPP.php y mainModel.php · longitud del nombre corto para crear bases. Predeterminado 10.
- **MYSQL_USER**, **MYSQL_PASS**, **CPANEL_PASSWORD** · Obsoletas en esta versión · sin consumo en los flujos auditados. cPanel UAPI y WHM autentican por token. USER y PASS siguen siendo necesarios.
- **SSL_VERIFICATION** · Heredada · la clase de administración usa verificación HTTPS obligatoria.
- **SISTEMA_PRUEBA** · Heredada como variable de archivo · la aplicación calcula su constante con el host.

#### Integraciones y cifrado

- **METHOD** · Opcional · configAPP.php y mainModel.php · cifrado heredado. Predeterminado AES-256-CBC. Conserve el método vigente para descifrar registros anteriores.
- **SECRET_KEY** y **SECRET_IV** · Base obligatoria y sensible · configAPP.php y mainModel.php · cifrado heredado usado en inicio de sesión y otros módulos. Conserve ambos valores existentes.
- **IZZY_COCINA_TOKEN_CIPHER_KEY** · Obligatoria y sensible para tokens de cocina · cocinaTokenConfig.php y cocinaTokenService.php · llave hexadecimal de 64 caracteres.
- **IZZY_EXTERNAL_API_ENCRYPTION_KEY** · Opcional y sensible · ExternalProviderService.php · llave AES-GCM. Alternativa al archivo protegido que ya usa IZZY. Si existe una conexión cifrada, conserve la llave original.
- **IZZY_ZYNKO_TEST_NUMBERS** · Obsoleta en la integración ajustada · los destinatarios de prueba se ingresan en el formulario y se valida su consentimiento.
- **IZZY_DOCUMENT_AUTO_EMAIL** · Opcional · configAPP.php, ajax/js/main.php y sendFactura.php · activa el inicio del correo desde la pantalla, predeterminado verdadero.
- **WEB_SCRAPING_DOLARES** · Opcional · configAPP.php y consulta del cambio · URL del Banco Promerica por defecto.

Las configuraciones de proveedor, las autorizaciones de APIs y las credenciales de correo almacenadas en tablas se administran en IZZY. El diagnóstico de variables no prueba su disponibilidad.

### Actualización por ambiente

1. Respalde los archivos de la publicación anterior y la base donde aplicará el ajuste. Mantenga los secretos en la ruta privada que ya usa cada entorno.
2. Rutas predeterminadas. Producción usa `/home/esmultiservicios/credentials/newizzy/.env`, demo usa `/home/esmultiservicios/credentials/devizzy/.env` y Laragon usa `C:\credentials\newizzy\.env`. Compare por separado los nombres de las bases en su servidor.
3. Copie el ZIP a un entorno de prueba. Ejecute `php scripts/validar_configuracion.php --entorno=local` en Laragon o use `--entorno=demo` o `--entorno=produccion` en el servidor correspondiente. Agregue `--exigir=cpanel`, `--exigir=whm`, `--exigir=cocina`, `--exigir=api-externa` o `--exigir=cron` para que la dependencia elegida determine el código de salida.
4. En bases existentes aplique el bloque **Cola de altas IZZY** de DB_Cambios.sql. La plantilla actualizada se usa para las altas nuevas.
5. Use el mismo binario PHP del cron y el mismo APP_URL para ejecutar `scripts/process_jobs.php --check`. Luego haga el alta controlada y confirme el registro central, la importación y los correos.
6. Valide en demo y local inicio de sesión, dashboard, facturación, inventario, clientes, menús y privilegios. Desde el servidor, confirme MySQL, cPanel, WHM y el cron. Compruebe APIs internas, servicios externos y ZYNKO con un canal y un destinatario autorizado antes de promover producción.
7. Tras publicar y validar, retire las variables obsoletas del archivo privado. Conserve respaldo de la versión anterior por si necesita reversión.

### Pruebas y alcance

- Doce escenarios con configuración ficticia para los hosts de producción, demo y local, con ambos módulos presentes, con cPanel ausente, con WHM ausente y con ambos ausentes. Se verificaron la inicialización de las variables, la validación por módulo y los códigos de salida del diagnóstico.
- cPanel y WHM se probaron con transporte simulado. Se comprobó el encabezado de token, la verificación TLS y el formato de respuesta.
- También se verificaron rutas predeterminadas, errores base agrupados y que el diagnóstico no imprima los secretos ficticios.
- Del cambio acumulado anterior se conservan las pruebas de PDF con 80 filas por reporte, compatibilidad de ciphertext con la llave original, importación de plantilla e índice de cola en MySQL 8.0.
- La comprobación operativa con datos reales de inicio de sesión, dashboard, facturación, inventarios, clientes, privilegios y menús, conexiones MySQL, alta, cPanel, WHM, APIs, ZYNKO y cron sigue pendiente. Los escenarios con datos ficticios verifican el arranque de configuración, no esas pantallas ni los proveedores reales.

### Reversión

Restaure juntos los archivos PHP y JavaScript de la publicación anterior. Si esa versión exigía MYSQL_USER, MYSQL_PASS o CPANEL_PASSWORD y ya los retiró, restaure el archivo privado respaldado para ese mismo ambiente. La llave de cifrado y las credenciales existentes deben conservarse. El índice es compatible con el cron anterior. Restaure la plantilla anterior solo si vuelve también al worker anterior. La base creada para un cliente merece revisarse antes de reintentar o cambiar su estado.

### Commit sugerido

🔐 Aísla credenciales administrativas y valida la configuración de IZZY

- 🧩 Valida cPanel, WHM y módulos opcionales al utilizarlos.
- 🩺 Agrega diagnóstico CLI y una plantilla de entorno sin secretos.
- 📄 Integra los cambios del cron, la plantilla y el visor de PDF contable.

### Archivos del paquete

- .env.example
- .gitignore
- DB_Cambios.sql
- ajax/js/gastosContabilidad.php
- ajax/js/ingresosContabilidad.php
- ajax/js/main.js
- ajax/js/reportesContablesPdf.worker.js
- controladores/clientesControlador.php
- core/api/ExternalProviderService.php
- core/configAPP.php
- core/izzyEnvironment.php
- core/registro/DatabaseSetup.php
- core/registro/cPanelAPI.php
- README.md
- plantilla/plantilla_izzy.sql
- scripts/process_jobs.php
- scripts/validar_configuracion.php
- vistas/plantilla/modulos/DynamicNavbar.php
- vistas/plantilla/plantilla.php

## Correo y credenciales iniciales · v023

- Aplica DB_Cambios.sql en DB_MAIN antes de subir los archivos PHP. La plantilla de instalaciones nuevas incluye la misma tabla de enlaces. Conserva las filas de correo por empresa, tipo y transporte. Si una versión anterior sustituyó sus valores, recupéralos de una copia válida o de la configuración aprobada de cada cuenta.
- Para Clientes → Generar, el correo de acceso se emite después de importar la base y contiene un enlace individual de 48 horas. El usuario establece su propia contraseña antes del primer acceso. La recuperación emite un enlace de 30 minutos. Ambos se consumen una sola vez. El alta desde login conserva la contraseña elegida durante el registro.
- Valida registro e importación en jobs_queue y distingue aceptación del proveedor de entrega en bandeja. Verifica cada remitente configurado, Graph y SMTP con destinatarios de prueba autorizados. Los dos transportes insertan el PNG oficial mediante Content-ID.
- En producción usa la configuración existente. En Demo privado usa Directory Privacy y IZZY_PUBLIC_DEMO=0, IZZY_DEMO_2FA_TEST=1 e IZZY_DEMO_2FA_OPERATOR con el nombre exacto del operador HTTP autenticado por el servidor. El acceso Cliente / PIN se gestiona en producción dentro de la sesión, desde Mi cuenta → Cambiar al perfil de un cliente, con contraseña vigente y los TOTP activos del operador y de la cuenta de soporte.
- Solo con la orden **ACTIVAR MODO DEMO PÚBLICO**, desactiva antes el 2FA de la cuenta compartida desde el Demo privado, sal y confirma un acceso normal. Con Directory Privacy aún activa, pon IZZY_PUBLIC_DEMO=1, pon IZZY_DEMO_2FA_TEST=0 y retira IZZY_DEMO_2FA_OPERATOR. Comprueba el login, Mi perfil, la ocultación de registros y modalidades y los bloqueos del servidor. Después desactiva Password protect this directory en cPanel para el document root de Demo, elimina el operador HTTP temporal y verifica el acceso en una ventana privada.

## Seguridad y navegación · v024

- El modal Cambiar contraseña usa un único POST con CSRF, cuenta de la sesión y validación de contraseña vigente. Para cuentas con autenticador solicita un código TOTP válido. El cambio y la recuperación revocan los access y refresh tokens móviles del usuario en su empresa. El cambio personal conserva la sesión web actual con otro identificador.
- La sesión web rota cada 15 minutos cuando se registra navegación o interacción. Expira tras 30 minutos de inactividad o 12 horas totales. El perfil de soporte dura 30 minutos como máximo. La cookie SD es HTTPS, HttpOnly, SameSite=Lax, de sesión y limitada al host. La API móvil conserva su contrato JSON: access de hasta 15 minutos y familia de refresh de hasta 30 días desde el primer registro, sin reiniciar ese plazo en cada renovación.
- El acceso de soporte desde Mi cuenta requiere una cuenta de operador autorizada, su contraseña, PIN vigente del cliente y TOTP tanto del operador como del administrador del cliente. Si falta un factor, el cambio de perfil queda bloqueado hasta que se configure. Rota las credenciales históricas de las cuentas de soporte de forma individual. El login habitual sigue usando sus credenciales vigentes.
- Aplica el ZIP sobre la v023. Esta entrega reutiliza las tablas de seguridad de v023 y anteriores. No necesita una migración SQL nueva ni nuevas variables de entorno. En Demo privado conserva la configuración ya documentada. La política especial de Demo público se activa únicamente por instrucción expresa.
- Para revertir la entrega, restaura los archivos de v023 mediante el procedimiento de versiones. Las contraseñas actualizadas, las sesiones expiradas y los tokens revocados conservan sus efectos. Las sesiones móviles afectadas pueden autenticarse de nuevo.
- El registro y cierre remoto de sesiones web en otros dispositivos, las políticas obligatorias de 2FA, los códigos de recuperación, Argon2id y la auditoría unificada de eventos quedan pendientes de una implementación y validación integral. Las credenciales actuales conservan su formato compatible durante esta entrega.

## Activar el Demo público · v025

Instala el ZIP sobre v024 conservando las rutas. Mantén Directory Privacy activo durante la instalación y las comprobaciones. Esta entrega no agrega migraciones SQL ni modifica los archivos históricos de base de datos.

1. En el Demo aún protegido, mantén temporalmente IZZY_PUBLIC_DEMO=0 e IZZY_DEMO_2FA_TEST=1 y conserva IZZY_DEMO_2FA_OPERATOR con el nombre exacto del operador HTTP. Inicia sesión en la cuenta pública de DB_MAIN, usuario ID 1. Abre Mi perfil → Verificación en dos pasos y desactiva el autenticador con la contraseña vigente y un código válido. Comprueba que el estado sea Desactivada. Confirma el usuario y la base antes de efectuar el cambio.
2. Cierra la sesión de IZZY. En el archivo .env privado del Demo, normalmente /home/esmultiservicios/credentials/devizzy/.env salvo IZZY_ENV_FILE, configura:

   ```env
   IZZY_PUBLIC_DEMO=1
   IZZY_DEMO_2FA_TEST=0
   ```

   Elimina la línea IZZY_DEMO_2FA_OPERATOR. Conserva Directory Privacy y su usuario HTTP para esta comprobación.
3. Abre una ventana privada, autentícate en Directory Privacy y entra en IZZY con la cuenta pública. Verifica el acceso sin TOTP, los campos de solo lectura y la ausencia de registro, Cliente, PIN y Probar Demo. El sitio oficial y Mi perfil deben estar disponibles. Las acciones de contraseña, seguridad y 2FA deben mostrar el aviso institucional. La opción Generar sistema debe estar oculta en Clientes. Si aparece un reto TOTP, restaura los valores privados del paso 1 y vuelve a comprobar la cuenta antes de continuar.
4. En cPanel, abre Domains y verifica el document root de demo.izzycloud.app. En Files → Directory Privacy, edita ese directorio, desmarca **Password protect this directory** y pulsa **Save**. Si persiste un reto HTTP, comprueba si el directorio hereda protección de su padre antes de cambiar otra configuración. [Documentación oficial de cPanel](https://docs.cpanel.net/cpanel/files/directory-privacy/).
5. En **Authorized Users** del mismo directorio, elimina el usuario HTTP temporal **izzy_qa** con **Delete User** si ya no se utiliza. Esta identidad HTTP es distinta del usuario de IZZY.
6. Cierra la ventana privada y abre otra. Visita demo.izzycloud.app y verifica que puedes entrar sin reto HTTP ni TOTP y que siguen vigentes las restricciones.

En producción y Laragon deben estar ausentes IZZY_PUBLIC_DEMO, IZZY_DEMO_2FA_TEST e IZZY_DEMO_2FA_OPERATOR. Conserva los demás valores del .env de cada entorno. La aplicación aplica estas opciones exclusivamente cuando el nombre de servidor es demo.izzycloud.app.

Para revertir a un Demo privado, restablece primero Directory Privacy y crea o conserva su operador HTTP. Confirma que el acceso anónimo recibe el reto HTTP. Configura IZZY_PUBLIC_DEMO=0, IZZY_DEMO_2FA_TEST=1 e IZZY_DEMO_2FA_OPERATOR con el operador autorizado. Si necesitas TOTP para la cuenta pública durante otra prueba privada, vuelve a vincularlo desde su perfil. Para revertir solo el código, repón los archivos de v024 manteniendo la política del entorno que corresponda.


### v026 · Requisitos de verificación en dos pasos en producción

En `sistema.izzycloud.app`, la verificación usa la conexión estándar de IZZY y las variables existentes `SERVER`, `USER`, `PASS`, `DB_MAIN`, `SECRET_KEY` y `SECRET_IV`. Conserva los valores de cifrado del entorno. El secreto TOTP se cifra con AES-256-GCM usando una clave derivada de `SECRET_KEY` y se asocia a la base y al ID del usuario. Cambiar esa clave impide leer los autenticadores ya vinculados.

- PHP debe tener OpenSSL con AES-256-GCM y MySQLi con mysqlnd. El QR se genera localmente en PHP como SVG y la validación TOTP usa el reloj del servidor.
- La base principal contiene `user_two_factor` con `mobile_required` y `user_two_factor_audit`. El panel de seguridad usa también `api_auth_tokens` y `api_auth_refresh_tokens`. El directorio y el login usan las tablas existentes de usuarios y registro de empresas. Las migraciones incluidas en `DB_Cambios.sql` cubren estos requisitos. La v026 no cambia el SQL ni requiere volver a ejecutarlo en una instalación migrada.
- En producción y Laragon funcionan los usuarios internos y los clientes con su configuración habitual. Las tres variables de Demo, Directory Privacy y el operador HTTP temporal `izzy_qa` pertenecen al procedimiento manual de Demo documentado arriba.


### v029 · Transición de contraseñas y cifrado de autenticadores

La entrega incorpora lectura compatible de contraseñas heredadas y Argon2id, cifrado versionado de TOTP y un verificador de migración para los autenticadores de DB_MAIN y de clientes. Las políticas de 2FA siguen siendo voluntarias. El historial de «Todas las notificaciones» representa los avisos de facturación disponibles en la sesión. Marcar como leído cambia la presentación de ese aviso. No existe un historial persistente general de notificaciones.

#### Dependencias de las claves

- **SECRET_KEY, SECRET_IV y METHOD.** Protegen datos heredados con el cifrado reversible de mainModel y las credenciales de correo. Los lectores de Graph y SMTP admiten valores antiguos en claro y cifrados. TOTP v1 depende de SECRET_KEY mediante HKDF, sin SECRET_IV. Cambiar la pareja actual impediría leer contraseñas todavía reversibles, autenticadores pendientes y valores cifrados de correo. La certeza de que ningún valor del correo depende de esta pareja requiere examinar cada base y verificar el envío con el proveedor correspondiente.
- **Enlaces de contraseña.** El sistema deriva el validador y el selector inicial mediante SECRET_KEY. La base conserva el hash del validador y una revisión de la contraseña. El cambio de representación a Argon2id conserva la revisión de enlaces vigentes cuando el contenido de la contraseña es el mismo. Cambiar SECRET_KEY sigue afectando la emisión reproducible y los reintentos de alta. Los enlaces nuevos de alta y las colas pendientes deben revisarse antes de retirar la clave heredada.
- **Soporte y cierre de sesión.** El paso intermedio de TOTP de soporte usa un HMAC con SECRET_KEY. Algunos enlaces del navegador presentan el token de cierre de sesión usando el cifrado heredado. Las sesiones web PHP se verifican por su registro local y los tokens móviles usan valores aleatorios con hashes en DB_MAIN.
- **Integraciones y Cocina.** El proveedor externo usa IZZY_EXTERNAL_API_ENCRYPTION_KEY o el archivo privado que gestiona ese servicio para sus conexiones y operaciones cifradas. Cocina usa IZZY_COCINA_TOKEN_CIPHER_KEY para sus sobres. Las claves de estos servicios se conservan por separado.
- **Alcance de migración.** La utilidad de esta versión procesa exclusivamente user_two_factor. La migración controlada de valores de correo, la retirada de la SECRET_KEY heredada y el registro central de sesiones requieren trabajo adicional. El archivo DB_Cambios.sql de esta entrega conserva todos los registros y columnas de correo.

#### Configuración e instalación por entorno

1. Identifica el archivo privado que usa PHP mediante IZZY_ACTIVE_ENV_FILE en un diagnóstico privado. Respalda el árbol de código y las bases principal y de clientes con un método coherente para el conjunto. Conserva fuera del directorio público una copia protegida de las claves necesarias para leer los respaldos.
2. Aplica el ZIP manteniendo rutas. Verifica la presencia de user_two_factor, izzy_password_links y api_auth_rate_limits en DB_MAIN y capacidad para 255 caracteres en users.password de DB_MAIN y clientes. Las tablas pertenecen a migraciones existentes de DB_Cambios.sql. El sobre TOTP v2 cabe en la columna secret existente. No hay una migración SQL nueva para esta entrega.
3. Comprueba la misma versión de PHP en CLI y servidor web, con OpenSSL y su cifra AES-256-GCM, MySQLi con mysqlnd y Argon2id antes de activar la escritura de hashes:

   ~~~sh
   php -r "echo implode(',', password_algos()), PHP_EOL; echo extension_loaded('openssl') ? 'OpenSSL OK' : 'Falta OpenSSL';"
   ~~~

   Los parámetros iniciales de Argon2id usan 19 MiB, dos iteraciones y un hilo. Mide el tiempo y la concurrencia con la capacidad real de WEB01 antes de pasar de prueba a producción.
4. Conserva SECRET_KEY, SECRET_IV y METHOD existentes. En cada entorno agrega una IZZY_CRYPTO_KEY independiente de 64 dígitos hexadecimales en el archivo privado. Para una primera transición deja IZZY_CRYPTO_PREVIOUS_KEY ausente. Prueba el login, TOTP, cambio de contraseña web y recuperación y el acceso móvil. Establece IZZY_ARGON2ID=1 solo después de validar las pruebas del entorno; con la opción desactivada se conservan las lecturas de ambos formatos.
5. En Laragon, usa una copia aislada y su archivo privado propio. Para Demo, usa el archivo privado de Demo y conserva IZZY_PUBLIC_DEMO=1 e IZZY_DEMO_2FA_TEST=0 si opera como Demo público. Prueba la migración de autenticadores en una copia aislada antes del Demo público. En producción usa únicamente el archivo privado de producción y revisa con el operador el respaldo, la disponibilidad de PHP, la carga y la ventana de aplicación. Directory Privacy y los operadores HTTP no son requisitos de producción.

#### Migrar y verificar los autenticadores

Ejecuta desde la raíz de IZZY, pasando la ruta de archivo privado del entorno. El modo check verifica y clasifica sin escribir. El modo apply comprueba que el valor descifrado se conserve y actualiza solo si la fila no cambió entre lectura y escritura. Los conteos no contienen secretos ni identificadores de cuenta.

~~~sh
php scripts/migrarCriptografia.php --check /ruta/privada/.env
php scripts/migrarCriptografia.php --apply /ruta/privada/.env --confirmar-base=DB_MAIN
php scripts/migrarCriptografia.php --check /ruta/privada/.env
~~~

Verifica que pendientes, errores y cambios_concurrentes queden en cero. Repite el proceso tras una interrupción o cambio concurrente. En Laragon sustituye el argumento por la ruta absoluta de Windows entre comillas. Comprueba acceso con TOTP para una cuenta interna y una de cliente sin volver a vincular sus autenticadores.

Para rotar una clave v2, mueve la activa a IZZY_CRYPTO_PREVIOUS_KEY, coloca la nueva en IZZY_CRYPTO_KEY y ejecuta la comprobación, aplicación y verificación. Mantén la clave anterior solo durante esta ventana y consérvala de forma protegida mientras existan respaldos que la necesiten. Retírala de la configuración en uso una vez que la comprobación devuelva cero pendientes y las pruebas de acceso pasen. Si necesitas revertir esa rotación, invierte cuál es la activa y anterior, repite la migración y verifica antes de retirar la clave de la rotación fallida.

#### Reversión y límites

- Para detener nuevas migraciones a Argon2id conserva esta versión y pon IZZY_ARGON2ID=0. Argon2id es un hash de una sola vía. Volver al código v028 tras escribir hashes requiere restaurar los respaldos de las credenciales o restablecer las cuentas que ya migraron. Detén escrituras y evalúa los cambios posteriores al respaldo antes de restaurar.
- El código v028 no lee sobres v2. Para volver a v028 después de migrar TOTP, restaura los respaldos correspondientes y conserva la pareja de claves heredadas. Reconciliar altas, desactivaciones y cambios posteriores exige una restauración controlada.
- Si la clave anterior estuvo comprometida, vuelve a vincular los autenticadores afectados, rota credenciales de servicio y revoca enlaces, sesiones y autorizaciones según los datos afectados. Recifrar una copia existente no invalida un secreto previamente expuesto.
- Esta versión conserva los plazos web de 15 minutos de rotación, 30 minutos de inactividad y 12 horas absolutas, y los plazos móviles de 15 minutos y 30 días. La expiración y el rechazo de identificadores reemplazados reducen el uso de copias antiguas. La aplicación aún no ofrece un registro central de sesiones web con revocación remota, códigos de recuperación, políticas obligatorias por empresa ni una auditoría unificada. No hay un mecanismo que por sí solo impida el uso de una cookie activa robada.

Referencias: [OWASP Password Storage](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html) y [PHP password_hash](https://www.php.net/manual/en/function.password-hash.php).


## IZZY v030 · Seguridad de cuenta y navegación

Esta entrega se aplica sobre v029. Instala primero la estructura acumulada de
v029 y procesa los cambios SQL de v030 antes de sustituir los archivos PHP.
Usa el mismo PHP para la comprobación CLI y el sitio siempre que sea posible.

### Entornos y respaldo

- Laragon utiliza `C:\credentials\newizzy\.env`. Trabaja primero sobre una copia
  aislada de DB_MAIN y de al menos una base de cliente con datos sintéticos.
- Demo utiliza `/home/esmultiservicios/credentials/devizzy/.env`. Conserva el valor
  vigente de `IZZY_PUBLIC_DEMO` y deja desactivado el modo especial de prueba HTTP
  si ya estaba desactivado.
- Producción utiliza `/home/esmultiservicios/credentials/newizzy/.env`.
  Valida la versión de PHP y el motor SQL de WEB01 antes de programar la ventana.
  Los tres ambientes requieren claves IZZY diferentes y sus propios respaldos.
- Conserva un respaldo de los archivos desplegados, del archivo privado de cada
  entorno y de todas las bases involucradas. Protege los respaldos de credenciales
  con permisos restrictivos. Detén el aprovisionamiento y las escrituras durante
  la toma de un respaldo consistente y durante el cambio de motor de `correo`.
  En WEB01 puede utilizarse la opción de respaldo de cPanel o `mysqldump` con la
  cuenta de mantenimiento configurada fuera de la línea de comandos. Si hay tablas
  MyISAM, coordina bloqueo o ausencia de escrituras también en esas tablas.
  Restaura primero el respaldo en un entorno aislado y comprueba que se puede leer.

### Orden de instalación

1. Con el respaldo comprobado, revisa `php -v` y ejecuta
   `php -r "echo implode(',', password_algos()), PHP_EOL;"` en WEB01. Revisa
   `mysqli`, `openssl` y `mbstring` con `php -m`. La implementación usa Argon2id
   con 19 MiB, dos iteraciones y un hilo. Mide el consumo y la latencia con una
   carga representativa del número de accesos simultáneos permitido en WEB01.
   [OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html)
   [Manual de PHP](https://www.php.net/manual/en/function.password-hash.php)
2. Ejecuta `DB_Cambios.sql` en DB_MAIN. Aplica la conversión de `correo` a
   InnoDB del bloque v030 en cada base de cliente con tabla propia. Para clientes
   existentes verifica los requisitos acumulados de v029. En particular, `users`
   debe usar InnoDB y admitir hashes de 255 caracteres en `password`. La plantilla
   actualizada se usa solo para nuevas altas. Verifica con
   `SHOW TABLE STATUS WHERE Name IN ('correo','users');`.
3. Descomprime el ZIP conservando sus rutas sobre v029. Recarga OPcache según
   el procedimiento de WEB01. En el archivo privado conserva `SERVER`, `USER`,
   `PASS`, `DB_MAIN`, `SECRET_KEY`, `SECRET_IV` y `METHOD`, con sus valores
   existentes. Si falta `IZZY_CRYPTO_KEY`, crea un valor aleatorio independiente de
   32 bytes codificado en 64 caracteres hexadecimales con un gestor de secretos.
   Para una primera instalación deja `IZZY_CRYPTO_PREVIOUS_KEY` ausente. Si ya
   hay una clave activa de v029, consérvala. Inicia con
   `IZZY_LEGACY_CRYPTO_RETIRED=0`. Activa `IZZY_ARGON2ID=1` después de comprobar
   el entorno. Mantén la política 2FA opcional al instalar.
4. Después de comprobar que se accede desde dos navegadores, usa
   `IZZY_WEB_REGISTRY=1` para activar la revocación web central. Comunica que las
   sesiones iniciadas antes de activar el registro tendrán que iniciar sesión
   de nuevo. Las sesiones web usan 15 min para rotación, 30 min de inactividad
   y 12 h de duración absoluta. El perfil de soporte conserva su límite de 30 min.
   El código JavaScript renueva actividad web solo tras entrada real del usuario.
5. Ejecuta `php scripts/validar_configuracion.php --entorno=local` en Laragon,
   `--entorno=demo` en Demo y `--entorno=produccion` en WEB01. Comprueba que la ruta
   indicada corresponde a la base y al host esperados.

Las tablas nuevas en DB_MAIN son `izzy_web_sessions` (hash único por sesión y
búsqueda por empresa y usuario), `izzy_mobile_sessions` (metadatos por familia
móvil), `izzy_two_factor_policies` (una política por base y empresa),
`izzy_recovery_codes` (digest único por usuario y base), `izzy_security_events`
(eventos por usuario e índice de retención) e `izzy_security_alert_state` (último
aviso leído por cuenta). Las tablas existentes de enlaces, TOTP y tokens se
reutilizan. Los metadatos de sesiones antiguas pueden estar vacíos.

### Migración y revisión criptográfica

El inventario y los comandos operan contra el entorno del archivo privado indicado.
Lista las bases importadas con `SELECT DISTINCT db FROM server_customers WHERE
db_imported=1 AND sistema_id=1 AND db<>'';` en DB_MAIN, e incluye DB_MAIN. Revisa
también las bases importadas que estén inactivas. Cualquier base retirada del
inventario requiere decisión separada de retención o archivo antes de retirar claves.

En los comandos sustituye la ruta por la del ambiente de la sección anterior
y `BASE` por su nombre real. Los comandos muestran únicamente cantidades.

```text
php scripts/migrarCriptografia.php --check "/ruta/privada/.env"
php scripts/migrarCriptografia.php --check "/ruta/privada/.env" --correo BASE
php scripts/migrarCriptografia.php --check "/ruta/privada/.env" --usuarios BASE

php scripts/migrarCriptografia.php --apply "/ruta/privada/.env" --confirmar-base=DB_MAIN
php scripts/migrarCriptografia.php --apply "/ruta/privada/.env" --correo BASE --confirmar-base=DB_MAIN
php scripts/migrarCriptografia.php --apply "/ruta/privada/.env" --usuarios BASE --confirmar-base=DB_MAIN
```

- Sin alcance adicional el comando migra TOTP en DB_MAIN. Correo y usuarios se
  procesan por base. Migra primero usuarios de las bases cliente para conservar sus
  espejos y los enlaces vigentes. Deja DB_MAIN para el final. Una comprobación
  exitosa inmediatamente después de la escritura debe mostrar cero pendientes, cero
  errores y cero colisiones; repite en caso de escritura concurrente. Cualquier
  error impide retirar la clave y requiere verificar privadamente el registro.
- Los nuevos secretos de correo y TOTP usan sobres AES-GCM versionados y ligados
  a su propósito y cuenta. Lee también el formato previo durante la transición.
  La actualización de correo conserva remitente, método, configuración, filas,
  valores vacíos y campos sin cambios. El cifrado histórico no contenía una
  etiqueta de autenticación. La comprobación de ida y vuelta evita introducir
  cambios por conversión y la prueba con el proveedor verifica el acceso real.
- Los accesos con contraseña migran progresivamente. Para cuentas inactivas, el
  comando de usuarios recupera una credencial reversible solamente en memoria,
  comprueba que reproduce su verificador y la pasa a Argon2id manteniendo enlaces
  vigentes. Ejecuta esa conversión en un host administrativo con acceso restringido.
  Las alternativas son esperar al inicio de sesión, que retrasa retirar la clave,
  o un restablecimiento individual, que afecta la disponibilidad de esa cuenta.
  Los registros ilegibles se investigan antes de decidir un restablecimiento
  autorizado. Conserva los demás hashes que PHP reconoce.
- Los enlaces nuevos y los retos de soporte usan derivaciones independientes
  de la clave activa. Los enlaces ya emitidos se verifican con hash en DB_MAIN.
  La API de integraciones mantiene hashes de secretos y tokens. Los secretos de
  cPanel y WHM se leen de variables privadas independientes. Valida también
  trabajadores personalizados, cron y copias antiguas que puedan ejecutar una
  versión previa en el mismo ambiente.

### Verificación externa

- **Graph y SMTP.** Desde cada base que tiene remitente propio, abre Configuración
  de correo y prueba cada tipo de remitente activo hacia un buzón controlado.
  Verifica la entrega, el remitente y la ausencia de duplicados. Repite desde una
  empresa que use configuración central. Abre Jobs Queue y confirma el estado
  de registro y acceso después de un alta autorizada de prueba en un ambiente
  aislado.
- **Integraciones.** Usa un cliente API de pruebas ya autorizado para solicitar
  token y consultar un recurso del alcance permitido. Prueba que una empresa
  distinta o un recurso fuera de alcance siga siendo rechazado. Revisa cron,
  cPanel y WHM con credenciales vigentes en su propio ambiente.
- **2FA y política.** En una empresa de prueba verifica dos administradores
  enrolados y guarda sus códigos en custodia independiente antes de hacer
  obligatoria la política. En Seguridad de la cuenta selecciona el alcance y
  reautentícate. Comprueba que un usuario sin alta ve QR tras validar su contraseña,
  que no abre módulos protegidos hasta confirmar un código y que un administrador
  autorizado recupera la cuenta de un usuario. Valida un autenticador vinculado
  antes de la actualización con un código vigente. Ejecuta esta prueba en
  producción únicamente si ya fue autorizada para una empresa de prueba.
- **Soporte con PIN.** En el entorno autorizado entra con el operador de DB_MAIN.
  Desde Mi cuenta abre Cambiar al perfil de un cliente. Usa el código y PIN
  temporal de un cliente de prueba, la contraseña actual y el TOTP del operador.
  Introduce el TOTP de la cuenta de soporte del cliente cuando se solicite.
  Confirma que el menú y la base corresponden exclusivamente a ese cliente.
  Cierra sesión para volver a DB_MAIN. Comprueba que un operador sin autorización
  o un código vencido no puede completar el cambio. Verifica que el menú de
  Demo público no ofrezca esa entrada.
- **Sesiones.** En dos navegadores o dispositivos inicia sesión con la misma cuenta.
  Desde el Centro de Seguridad limpia una sesión, otras sesiones y todas las
  sesiones web en pruebas separadas. Confirma que una nueva solicitud del navegador
  revocado requiere iniciar sesión. Verifica que el catálogo de sesiones solo
  muestra metadatos observados por el servidor.
- **App instalada.** Prueba inicio con y sin contraseña correcta, TOTP, cierre y
  renovación. La API responde `two_factor_enrollment_required` si el alta tiene
  que completarse en web. Admite `otp` y opcionalmente `recovery_code`. La aplicación
  instalada tiene que ofrecer el campo correspondiente para que el usuario pueda
  ingresarlo. Conserva las políticas opcionales hasta verificar que funciona esa
  versión de la app. Comprueba en una segunda app que revocar la familia invalida
  acceso y renovación. La API mantiene tokens de acceso de 15 min y familias de
  renovación de hasta 30 días.

### Retiro, retención y reversión

1. Comprueba cada alcance en todas sus bases, valida correo real e integraciones,
   y deja transcurrir 48 horas como ventana de los enlaces iniciales anteriores.
   Revisa trabajos en cola antes de retirar la compatibilidad. Prueba primero el retiro
   en un entorno aislado y repite autenticación, envío y aprovisionamiento.
2. Retira las claves antiguas del proceso por ambiente únicamente después de
   aceptar las verificaciones. Usa `IZZY_LEGACY_CRYPTO_RETIRED=1`, con Argon2id y
   `IZZY_CRYPTO_KEY` activos. Retira `SECRET_KEY` y `SECRET_IV` del archivo
   activo y conserva el respaldo protegido durante la ventana de reversión.
   Los cambios de época se hacen con la clave anterior en
   `IZZY_CRYPTO_PREVIOUS_KEY` hasta reenvolver y comprobar correo y TOTP.
3. Si falla el retiro, vuelve a `IZZY_LEGACY_CRYPTO_RETIRED=0` y restaura los
   valores históricos exactos en el archivo privado. Si una clave nueva falló,
   conserva ambas claves, restaura como activa la última clave estable y
   reenvuelve con esa clave antes de retirar la otra. Una reversión completa a
   v029 requiere restaurar conjuntamente código, registros y secretos del mismo
   punto de respaldo. v029 no lee el formato nuevo de correo. Congela las
   escrituras y acuerda cómo conservar las altas y cambios posteriores antes de
   restaurar una base. Argon2id es unidireccional.
4. Retención operativa propuesta: eventos y alertas durante 90 días y metadatos
   de sesiones caducadas o revocadas durante 90 días. Conserva el rastro de una
   familia móvil durante toda su vigencia para detectar reutilización. En
   mantenimiento usa una cuenta restringida y revisa un `SELECT COUNT(*)` por
   fecha antes de purgar en lotes. Las claves e identificadores de sesión, y
   los códigos de recuperación, no forman parte del registro de eventos.


## IZZY v031 · Navegación y comprobación de seguridad

Aplica este paquete sobre v030. Para una instalación anterior, completa primero la
estructura y los requisitos de v029 y v030 descritos en sus secciones. La v031 no
requiere SQL, nuevas variables ni rotación de claves.

1. Respalda los archivos que sustituirá el ZIP. Conserva el respaldo de base y el
   archivo privado del ambiente según el procedimiento de v030.
2. Copia los archivos conservando las rutas. Si el servidor mantiene PHP en
   OPcache o almacena HTML en caché, renueva esa caché. Abre una sesión privada
   para contrastar la versión servida.
3. En una cuenta con ambos permisos, abre Compras en escritorio y en celular.
   Confirma que aparecen Proveedores y Compras y que esta última abre
   /facturaCompras/. En una cuenta con permisos limitados, confirma que una
   opción retirada también queda fuera de la búsqueda. Comprueba el nivel 2 y
   el menú de usuario mediante teclado y mouse.
4. En Laragon valida primero contra una base aislada. En Demo conserva
   IZZY_PUBLIC_DEMO de ese ambiente. En WEB01 aplica las comprobaciones de
   correo, API, PIN, autenticadores, sesiones y migración de la v030 antes de
   retirar claves. Conserva SECRET_KEY, SECRET_IV y METHOD durante esa revisión.
5. Para revertir únicamente v031, restaura los archivos respaldados y renueva la
   caché PHP y HTML. Conserva el estado de base y las claves de v030. Si el
   entorno necesita revertir v030, sigue su procedimiento de restauración
   coordinada de código, datos y claves.

La ruta de un módulo registrado comprueba el permiso y el plan de dicha ruta y
de sus ramas superiores. Las credenciales de integraciones API ya almacenan
secretos y tokens como hashes. Un token solo conserva los alcances autorizados
tanto al emitirlo como al utilizarlo.

## IZZY v033 · Preparación de seguridad en Demo y producción

### Administración del esquema

DB_Cambios.sql es el SQL oficial para instalaciones existentes. La plantilla
plantilla/plantilla_izzy.sql contiene el esquema final de cada cliente nuevo.
Toda modificación estructural de cliente actualiza ambos archivos. La prueba
de entrega importa la plantilla en una base nueva, actualiza una instalación
anterior aislada y compara las dos. Conserva registros y configuración
particular. Evita ejecutar el histórico completo como paso rutinario.

| Bloque autorizado | Dónde | Contenido |
| --- | --- | --- |
| credenciales | DB_MAIN y clientes IZZY existentes | users y correo, InnoDB, tamaño de hash, configuración SMTP y Graph |
| central-api | DB_MAIN | Tokens web de API móvil y renovación, límites de intentos, integraciones, autorización de empresas, proveedores, notificaciones de documentos y despacho |
| central-seguridad | DB_MAIN | user_two_factor, user_two_factor_audit, izzy_password_links, izzy_web_sessions, izzy_mobile_sessions, izzy_two_factor_policies, izzy_recovery_codes, izzy_security_events, izzy_security_alert_state |

Para inicializar un DB_MAIN vacío, importa la plantilla base en la base recién
creada y aplica ambos bloques centrales de DB_Cambios.sql. La plantilla ya
incorpora las columnas de credenciales. Una base de cliente se crea con el
aprovisionador y la plantilla. Aplica los bloques centrales solo a DB_MAIN.
Si una base de cliente antigua tiene copias de tablas centrales, consérvalas
hasta revisar sus datos. La actualización no las borra.

### Diagnóstico y bloques pendientes

Diagnostica primero. Un resultado de inventario vacío o un error de visibilidad
requiere comprobar el DB_MAIN declarado, el usuario de la conexión y el archivo
SQL realmente utilizado. Las seis tablas de v030 estaban al final del SQL local;
una copia antigua, un error anterior de importación o una selección de base
equivocada son hipótesis hasta contrastar el registro de WEB01.

**Laragon.** Ejecuta contra una copia aislada con un archivo de entorno privado e
IZZY_ENV_FILE apuntando a esa copia. El diagnóstico incluye clientes IZZY ya
importados aunque estén inactivos y excluye otros sistemas.

```powershell
Set-Location C:\laragon\www\newizzy
php scripts/validar_configuracion.php --entorno=local --medir-argon2
php scripts/diagnostico_esquema.php --entorno=local
php scripts/diagnostico_esquema.php --entorno=local --base=CLIENTE_ACTUALIZADO --comparar=CLIENTE_NUEVO
```

**Demo.** Trabaja con la política del Demo público existente.

```bash
cd /home/esmultiservicios/public_html/demo.izzycloud.app
/opt/cpanel/ea-php82/root/usr/bin/php scripts/validar_configuracion.php --entorno=demo --medir-argon2
/opt/cpanel/ea-php82/root/usr/bin/php scripts/diagnostico_esquema.php --entorno=demo
```

Usa el DB_MAIN que devuelva ese entorno para sustituir BASE_DEMO y aplica
solamente el bloque que corresponda al hallazgo. Ejemplo para las seis tablas
de seguridad faltantes.

```bash
/opt/cpanel/ea-php82/root/usr/bin/php scripts/diagnostico_esquema.php --entorno=demo --base=BASE_DEMO --aplicar=central-seguridad --confirmar-base=BASE_DEMO
```

**Producción.** Tras validar Demo y aprobar la ventana de producción:

```bash
cd /home/esmultiservicios/public_html/sistema.izzycloud.app
df -h /home
/opt/cpanel/ea-php82/root/usr/bin/php scripts/validar_configuracion.php --entorno=produccion --medir-argon2
/opt/cpanel/ea-php82/root/usr/bin/php scripts/diagnostico_esquema.php --entorno=produccion
```

Ejemplos para bloques pendientes. Sustituye todos los nombres por los resultados
del diagnóstico. El segundo comando aplica a la base IZZY registrada que lo
necesita, incluida DB_MAIN si aparece con desajustes de credenciales.

```bash
/opt/cpanel/ea-php82/root/usr/bin/php scripts/diagnostico_esquema.php --entorno=produccion --base=BASE_MAIN --aplicar=central-seguridad --confirmar-base=BASE_MAIN --confirmar-principal=BASE_MAIN
/opt/cpanel/ea-php82/root/usr/bin/php scripts/diagnostico_esquema.php --entorno=produccion --base=BASE_IZZY --aplicar=credenciales --confirmar-base=BASE_IZZY --confirmar-principal=BASE_MAIN
```

Si falta la API central, usa central-api en el primer comando. Cada invocación
reporta también lo que sigue pendiente en la base seleccionada. Un código 1
indica diferencias o pendientes y un código 2 indica un error de ejecución o de
confirmación. Usa de nuevo el diagnóstico tras cualquier DDL interrumpido.

### Activación por etapas

1. Respalda código, DB_MAIN, bases de clientes afectadas y archivos privados de
   claves, incluida la llave externa si vive en archivo separado. Comprueba
   capacidad con df, mantén una copia verificable fuera de WEB01 y ensaya su
   restauración. Coordina pausa de cron de altas, escrituras y transacciones
   con el operador. MariaDB confirma implícitamente gran parte del DDL. Registra
   cada bloque aplicado e identifica escrituras posteriores al respaldo para
   reconciliarlas si hay que restaurar.
   [Confirmación implícita de MariaDB](https://mariadb.com/docs/server/reference/sql-statements/transactions/sql-statements-that-cause-an-implicit-commit)
2. Conserva SECRET_KEY, SECRET_IV y METHOD. Configura una IZZY_CRYPTO_KEY de 64
   caracteres hexadecimales generada de forma independiente por ambiente con
   openssl rand -hex 32. Guarda el resultado fuera de capturas y registros.
   En la primera transición deja IZZY_CRYPTO_PREVIOUS_KEY ausente. Mantén
   IZZY_LEGACY_CRYPTO_RETIRED=0, IZZY_ARGON2ID=0 e IZZY_WEB_REGISTRY=0 para la
   primera comprobación.
3. Con el operador de WEB01 identifica el usuario del pool PHP-FPM y del cron.
   Comprueba propietario, grupo y recorrido de directorios con stat y namei -l
   sobre cada archivo privado. Si ambos procesos autorizados pueden leer como
   el propietario, aplica chmod 600 al archivo concreto y repite el diagnóstico
   CLI y un acceso web. Verifica también cron y los ficheros privados de Cocina
   y API externa. El benchmark CLI informa una mediana y máximo de cinco
   muestras. Para medir FPM usa accesos de prueba autorizados en Demo con la
   concurrencia esperada y registra latencia, errores y memoria de los workers
   antes de activar la producción.
   [Configuración de pools PHP-FPM](https://www.php.net/manual/en/install.fpm.configuration.php)
4. Habilita IZZY_ARGON2ID=1 tras el diagnóstico estructural y las pruebas de
   recursos. Prueba inicio interno, cliente y móvil, cambio y recuperación de
   contraseña. Habilita IZZY_WEB_REGISTRY=1 en una ventana separada. Los usuarios
   con sesiones previas deben entrar otra vez. Prueba con dos navegadores y
   confirma revocación central. Conserva 2FA voluntaria y la política pública
   de Demo.
5. Usa primero --check en scripts/migrarCriptografia.php para TOTP, --correo
   BASE y --usuarios BASE según lo documentado en v030. Para --apply añade como
   último argumento --confirmar-base=BASE_MAIN con el DB_MAIN real del entorno,
   incluso al migrar un cliente. Aplica usuarios de clientes antes de DB_MAIN.
   Repite --check hasta obtener cero pendientes, errores y concurrencias.
   Conserva las claves independientes de Cocina e integraciones externas.
6. Verifica Graph y SMTP con buzón controlado, autenticadores existentes, API,
   aplicación instalada, PIN y cron en el entorno autorizado. Revisa trabajos
   pendientes, enlaces emitidos y la ventana de 48 horas. Solo con autorización
   expresa y respaldo verificable cambia IZZY_LEGACY_CRYPTO_RETIRED=1 y retira
   SECRET_KEY y SECRET_IV del entorno activo. Conserva sus valores en un respaldo
   protegido mientras alguna restauración dependa de ellos.
7. Para revertir solo el retiro, restaura los valores históricos y pon el
   indicador de retiro en 0. Para restaurar una versión que no lee Argon2id o
   sobres nuevos, restaura coordinadamente datos, código y claves del mismo
   punto tras reconciliar lo escrito después. Argon2id no es reversible.
