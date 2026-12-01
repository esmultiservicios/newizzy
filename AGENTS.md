# IZZY

## Interfaz y formularios

- Reutiliza la paleta institucional, Bootstrap, los componentes de IZZY y su biblioteca de iconos. Cada acción lleva un icono semántico. Los botones de solo icono necesitan un nombre accesible y un tooltip. Evita botones blancos y estados que oculten iconos o texto. Conserva el foco visible.
- En los modales, usa un encabezado con icono, título, subtítulo y X, un cuerpo con desplazamiento interno y un pie estable con las acciones alineadas a la derecha. Elige dimensiones estables y adaptables al contenido y al dispositivo. Comprueba estados de carga, validación, error y cambio de sección.
- Impide cerrar al pulsar fuera. Permite Escape, X, Cancelar y Cerrar en los diálogos que admiten cancelación. Confirma el descarte de cambios no guardados. Al abrir un formulario, enfoca el primer campo visible, editable y habilitado en escritorio. Evita forzar el teclado en pantallas táctiles.
- Conserva los valores en errores, consultas y actualizaciones parciales. Limpia datos únicamente cuando el usuario lo pida o al completar o cerrar definitivamente un formulario de seguridad. Evita reconstruir campos que conservan el foco o la entrada del usuario.
- Agrupa datos relacionados y distribuye los campos en columnas que se adapten a escritorio, tablet y móvil. Reutiliza Select2 y los estados de validación del proyecto.

## Implementación y entrega

- Sigue la arquitectura actual y conserva los identificadores, las acciones documentadas y las políticas de seguridad existentes. Centraliza comportamientos compartidos y limita los cambios a módulos relacionados.
- Toda modificación estructural se versiona en DB_Cambios.sql y, cuando aplica a clientes, se incorpora al esquema final de plantilla/plantilla_izzy.sql. Mantén las estructuras exclusivas de DB_MAIN en los bloques centrales del SQL oficial.
- Prueba la actualización de una base aislada y el alta con la plantilla. Compara tablas, columnas, motores, índices, restricciones y valores predeterminados con el diagnóstico estructural. Documenta diferencias intencionales. Aplica exclusivamente los bloques pendientes al esquema autorizado y preserva datos, permisos y configuraciones particulares.
- Verifica sintaxis y comportamiento con los estados normales y de error. Cuando sea posible, comprueba la interfaz en escritorio, tablet y móvil, incluido el teclado, el desplazamiento y el cierre. Declara las pruebas que no se pudieron ejecutar.
- Entrega un único ZIP comprimido con los cambios y proporciona título y descripción del commit con emojis.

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

- Cliente / PIN se usa en producción desde Mi cuenta → Cambiar al perfil de un cliente. El servidor requiere una sesión autorizada de DB_MAIN, la contraseña actual y los TOTP activos para el operador y la cuenta de soporte del cliente. Este acceso cambia la sesión al perfil de soporte. Para volver al administrador, cierra sesión e inicia de nuevo.
- Las altas TOTP usan IZZY como emisor. La etiqueta toma el correo o nombre de usuario y añade (Demo) en ese entorno. Una cuenta cliente incorpora su referencia empresarial para distinguir cuentas que comparten correo. Las entradas vinculadas anteriormente pueden conservar su etiqueta local. No hace falta desactivar ni volver a vincular el autenticador.

## Cambios de contraseña, sesiones y navegación

- Comprueba la contraseña vigente en el mismo POST que guarda el cambio. Usa la cuenta y empresa de la sesión, CSRF y TOTP cuando esté activo. Responde en JSON, separa los errores de sesión, permisos, Demo, credenciales y transporte. Mantén separados el guardado y el aviso por correo.
- Prepara los datos y Select2 antes de presentar Mi perfil. Al actualizar Seguridad de la cuenta desde un diálogo hijo, conserva el historial paginado, el foco y el desplazamiento. Actualiza los indicadores en el mismo modal.
- Reutiliza IzzyWebSession para iniciar, expirar y rotar las sesiones web. El tráfico periódico no sustituye la interacción del usuario. Los identificadores rotados permanecen marcados para rechazar su uso sin invalidar la cookie nueva.
- Conserva un solo controlador del menú, actualiza sus controles cuando terminen los permisos y reutiliza el mismo DOM para los dos niveles. Persiste exclusivamente la preferencia visual de escritorio y tablet. En móvil el drawer se inicia cerrado.
