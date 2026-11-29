# IZZY

## Interfaz y formularios

- Reutiliza la paleta institucional, Bootstrap, los componentes de IZZY y su biblioteca de iconos. Cada acción lleva un icono semántico. Los botones de solo icono necesitan un nombre accesible y un tooltip. Evita botones blancos y estados que oculten iconos o texto. Conserva el foco visible.
- En los modales, usa un encabezado con icono, título, subtítulo y X, un cuerpo con desplazamiento interno y un pie estable con las acciones alineadas a la derecha. Elige dimensiones estables y adaptables al contenido y al dispositivo. Comprueba estados de carga, validación, error y cambio de sección.
- Impide cerrar al pulsar fuera. Permite Escape, X, Cancelar y Cerrar en los diálogos que admiten cancelación. Confirma el descarte de cambios no guardados. Al abrir un formulario, enfoca el primer campo visible, editable y habilitado en escritorio. Evita forzar el teclado en pantallas táctiles.
- Conserva los valores en errores, consultas y actualizaciones parciales. Limpia datos únicamente cuando el usuario lo pida o al completar o cerrar definitivamente un formulario de seguridad. Evita reconstruir campos que conservan el foco o la entrada del usuario.
- Agrupa datos relacionados y distribuye los campos en columnas que se adapten a escritorio, tablet y móvil. Reutiliza Select2 y los estados de validación del proyecto.

## Implementación y entrega

- Sigue la arquitectura actual y conserva los identificadores, las acciones documentadas y las políticas de seguridad existentes. Centraliza comportamientos compartidos y limita los cambios a módulos relacionados.
- Versiona los cambios SQL de instalaciones existentes en DB_Cambios.sql y mantén plantilla/plantilla_izzy.sql actualizada para instalaciones nuevas.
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
- Para probar 2FA en Demo utiliza una cuenta privada con su contraseña y base correspondiente. La cuenta compartida queda excluida de la administración 2FA aun en modo de pruebas.
