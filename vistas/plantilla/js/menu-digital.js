(() => {
    'use strict';
    const selector = '#izzy-menu-digital';
    let modal, modo, ocupado = false, pedidos = [], pagina = 1;
    let lectura, escribiendo = false;
    const control = s => modal.querySelector(s);
    const tipoCodigo = () => control('[data-menu-tipo][aria-pressed=true]')?.dataset.menuTipo;
    const notificar = (tipo,mensaje) => window.showNotify?.(tipo,'Menú digital QR',mensaje);

    async function solicitar(accion,datos={}) {
        let respuesta;
        try {
            respuesta = await fetch(modal.dataset.url,{
                method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},
                body:new URLSearchParams({accion,csrf:modal.dataset.csrf,...datos}),
                signal:lectura?.signal
            });
        } catch (error) {
            if (lectura?.signal.aborted) throw error;
            throw new Error('No se pudo conectar para consultar el menú digital. Intenta de nuevo.');
        }
        const cuerpo = await respuesta.json().catch(() => null);
        if (!respuesta.ok || !cuerpo?.ok) throw new Error(cuerpo?.mensaje || 'La operación no se pudo completar.');
        return cuerpo;
    }

    async function ejecutar(tarea, escritura = false) {
        if (ocupado) return;
        ocupado=true;
        escribiendo=escritura;
        lectura=escritura ? null : new AbortController();
        const controles = modal.querySelectorAll('select, [data-menu-tipo], [data-menu-cambiar], [data-menu-actualizar], [data-menu-recibir]');
        controles.forEach(c=>c.disabled=true);
        modal.setAttribute('aria-busy','true');
        const estado=control('[data-menu-estado]');
        mensajeEstado('cargando', 'Consultando…');
        try {
            await tarea();
        } catch (error) {
            if (!lectura?.signal.aborted) mensajeEstado('error', error.message);
        } finally {
            ocupado=false;
            escribiendo=false;
            lectura=null;
            controles.forEach(c=>c.disabled=false);
            modal.removeAttribute('aria-busy');
            if (estado.dataset.estado==='cargando') delete estado.dataset.estado;
        }
    }

    function limpiarVistaPrevia() {
        ['vista-previa','descargar','imprimir'].forEach(id=>control('[data-menu-'+id+']').hidden=true);
        control('[data-menu-imagen]').removeAttribute('src');
        control('[data-menu-enlace]').removeAttribute('href');
        control('[data-menu-descargar]').removeAttribute('href');
    }

    async function presentarCodigo(datos) {
        const tipo = tipoCodigo();
        const mesas = control('#izzy-menu-mesa');
        const previa = mesas.value;
        mesas.replaceChildren(new Option('Seleccione una mesa',''), ...datos.mesas.map(m=>new Option(m.numero,m.mesa_id)));
        window.jQuery(mesas).val(Array.from(mesas.options).some(m=>m.value===previa) ? previa : '').trigger('change.select2');
        control('[data-menu-seleccion]').hidden=tipo!=='individual';

        limpiarVistaPrevia();
        if (tipo === 'individual' && !mesas.value) {
            mensajeEstado('inactivo', 'Seleccione una mesa', 'Elige la mesa cuyo código quieres consultar.');
            return;
        }
        if (datos.activo) {
            if (!datos.qr?.startsWith('data:image/svg+xml;base64,') || !datos.url)
                throw new Error('No se pudo generar la vista previa del código QR.');
            const imagen=control('[data-menu-imagen]');
            imagen.src=datos.qr;
            await imagen.decode();
            control('[data-menu-enlace]').href=datos.url;
            const descarga = new URL(modal.dataset.url, location.href);
            descarga.search = new URLSearchParams({accion:'descargar',mesa:datos.mesa});
            control('[data-menu-descargar]').href=descarga.href;
            ['vista-previa','descargar','imprimir'].forEach(id=>control('[data-menu-'+id+']').hidden=false);
        }
        const cambiar=control('[data-menu-cambiar]');
        cambiar.hidden=tipo==='individual' && !mesas.value;
        cambiar.dataset.activo=datos.activo?'0':'1';
        cambiar.classList.toggle('btn-danger',datos.activo);
        cambiar.classList.toggle('btn-success',!datos.activo);
        cambiar.innerHTML=datos.activo
            ? '<i class="fas fa-power-off" aria-hidden="true"></i> Desactivar'
            : '<i class="fas fa-qrcode" aria-hidden="true"></i> Generar o activar';
        mensajeEstado(datos.activo?'activo':'inactivo', datos.activo?'Código activo':'Código desactivado');
    }

    function mesaSeleccionada() {
        return tipoCodigo()==='individual'?control('#izzy-menu-mesa').value:'0';
    }

    async function cargarConfiguracion() {
        limpiarVistaPrevia();
        control('[data-menu-cambiar]').hidden=true;
        const mesa=mesaSeleccionada();
        await presentarCodigo(await solicitar('configuracion',{mesa:mesa || '0'}));
    }

    function mensajeEstado(estado, mensaje, detalle) {
        const nodo = control('[data-menu-estado]');
        if (estado === 'listo') {
            nodo.hidden = true;
            return;
        }
        if (estado === 'error') window.izzyEstadoListado(nodo,estado,'Menú digital no disponible',mensaje);
        else window.izzyEstadoListado(nodo,estado,mensaje,detalle);
    }

    function celda(fila, texto, clase = '') {
        const elemento = fila.insertCell();
        const encabezado = control('[data-menu-tabla] thead th:nth-child(' + (elemento.cellIndex + 1) + ')');
        elemento.dataset.label = encabezado.textContent;
        elemento.textContent = texto;
        elemento.className = clase;
        return elemento;
    }

    function agregarAcciones(celdaAcciones, pedido) {
        if (pedido.factura_id) {
            celdaAcciones.textContent = 'Cuenta #' + pedido.factura_id;
            return;
        }
        if (!pedido.numero) return;
        const grupo = document.createElement('div');
        grupo.className = 'acciones-dropdown';
        grupo.innerHTML = '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-expanded="false" aria-haspopup="true"><i class="fas fa-cog" aria-hidden="true"></i><span>Acciones</span></button>'
            + '<div class="dropdown-menu acciones-menu"><button type="button" class="dropdown-item accion-item" data-menu-recibir><i class="fas fa-check text-success" aria-hidden="true"></i> Abrir cuenta</button></div>';
        grupo.querySelector('[data-menu-recibir]').dataset.menuRecibir = pedido.pedido_id;
        celdaAcciones.append(grupo);
    }

    function renderizarPedidos() {
        window.IZZYActionDropdown?.close();
        const normalizar = texto => String(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        const busqueda = normalizar(control('[data-menu-buscar]').value.trim()).replace(/^#/, '');
        const estado = control('[data-menu-filtro]').value;
        const filtrados = pedidos.filter(p => (estado === 'todos' || estado === (p.factura_id ? 'recibido' : 'pendiente'))
            && normalizar([p.pedido_id, p.numero, ...p.items.map(item => item.nombre)].join(' ')).includes(busqueda));
        const visibles = window.izzyPaginaListado(modal,filtrados,pagina,8,destino=>{
            if (ocupado) return;
            pagina = destino;
            renderizarPedidos();
        },'pedidos');
        const filas = document.createDocumentFragment();
        const moneda = new Intl.NumberFormat('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        for (const pedido of visibles) {
            const fila = document.createElement('tr');
            const identificador = celda(fila, '#' + pedido.pedido_id, 'font-weight-bold');
            const fecha = document.createElement('time');
            fecha.dateTime = pedido.creado.replace(' ', 'T');
            fecha.textContent = pedido.creado;
            identificador.append(fecha);
            celda(fila, pedido.numero ? 'Mesa ' + pedido.numero : 'Mesa retirada');
            const productos = celda(fila, '');
            const lista = document.createElement('ul');
            for (const item of pedido.items) {
                const linea = document.createElement('li');
                linea.textContent = item.cantidad + ' × ' + item.nombre;
                lista.append(linea);
            }
            productos.append(lista);
            if (pedido.observaciones) {
                const nota = document.createElement('small');
                nota.textContent = pedido.observaciones;
                productos.append(nota);
            }
            celda(fila, pedido.importe == null ? 'Sin importe' : 'L ' + moneda.format(pedido.importe), 'text-right text-nowrap');
            const badge = document.createElement('span');
            badge.className = pedido.factura_id ? 'badge badge-success' : 'badge badge-warning';
            badge.textContent = pedido.factura_id ? 'Recibido' : 'Pendiente';
            celda(fila, '').append(badge);
            agregarAcciones(celda(fila, ''), pedido);
            filas.append(fila);
        }
        control('[data-menu-filas]').replaceChildren(filas);
        control('[data-menu-tabla]').hidden = !filtrados.length;
        mensajeEstado(filtrados.length ? 'listo' : 'vacio', pedidos.length ? 'Sin coincidencias' : 'No hay pedidos del menú digital',
            pedidos.length ? 'Cambia la búsqueda o el estado para ver otros pedidos.' : 'Los pedidos que lleguen desde una mesa aparecerán aquí.');
    }

    async function cargarPedidos() {
        const respuesta = await solicitar('pedidos');
        pedidos = respuesta.pedidos;
        renderizarPedidos();
    }

    function autorizarCambio() {
        if (typeof window.validarAdminSistema !== 'function') throw new Error('La autorización administrativa no está disponible.');
        return new Promise(resolve => window.validarAdminSistema(acepta => {
            const dialogo = window.jQuery('#modalAutenticacionAdminSistema');
            if (acepta && dialogo.data('bs.modal')?._isTransitioning) dialogo.one('hidden.bs.modal', () => resolve(true));
            else resolve(Boolean(acepta));
        },{modulo:'POS',accion:'Configurar menú digital QR'}));
    }

    function imprimir() {
        const original=control('[data-menu-imagen]');
        if (control('[data-menu-vista-previa]').hidden) return;
        const ventana=window.open('','_blank','popup,width=420,height=450');
        if (!ventana) {notificar('warning','Permite la ventana emergente para imprimir el código.');return;}
        ventana.opener=null;
        ventana.document.title='Menú digital QR';
        const texto=ventana.document.createElement('h1');
        texto.textContent=mesaSeleccionada()==='0'?'Menú digital':'Menú digital · Mesa '+control('#izzy-menu-mesa').selectedOptions[0].textContent;
        const imagen=ventana.document.createElement('img');
        imagen.alt='Código QR'; imagen.width=250; imagen.height=250;
        imagen.addEventListener('load',()=>ventana.print(),{once:true});
        ventana.document.body.append(texto,imagen);
        imagen.src=original.src;
    }

    document.addEventListener('click',evento=>{
        const abrir=evento.target.closest('[data-izzy-menu-qr]');
        if (abrir) {
            modal=document.querySelector(selector);
            if (!modal || ocupado) return;
            modo=abrir.dataset.izzyMenuQr;
            modal.dataset.modo=modo;
            control(modo==='pedidos'?'[data-menu-estado-pedidos]':'[data-menu-estado-config]').append(control('[data-menu-estado]'));
            control('[data-menu-titulo]').textContent=modo==='pedidos'?'Pedidos del menú digital':'Menú digital QR';
            const config=control('[data-menu-config]');
            if (config) config.hidden=modo!=='configuracion';
            control('[data-menu-pedidos]').hidden=modo!=='pedidos';
            control('[data-menu-actualizar]').hidden=modo!=='pedidos';
            if (modo==='pedidos') ['cambiar','descargar','imprimir'].forEach(id=>control('[data-menu-'+id+']').hidden=true);
            if (modo==='pedidos') {
                control('[data-menu-tabla]').hidden=true;
                window.izzyPaginaListado(modal,[],1,8,()=>{},'pedidos');
                pagina=1;
            }
            control('[data-menu-subtitulo]').textContent=modo==='pedidos'
                ?'Abre una cuenta a partir del pedido de la mesa.'
                :'Configura, imprime y descarga los códigos de acceso al menú.';
            ejecutar(modo==='pedidos'?cargarPedidos:cargarConfiguracion);
            window.jQuery(modal).modal('show',abrir);
            return;
        }
        if (!modal || !evento.target.closest(selector)) return;
        const tipo=evento.target.closest('[data-menu-tipo]');
        if (tipo && !ocupado) {
            modal.querySelectorAll('[data-menu-tipo]').forEach(b=>b.setAttribute('aria-pressed',String(b===tipo)));
            ejecutar(cargarConfiguracion);
        }
        const recibir=evento.target.closest('[data-menu-recibir]');
        const cambiar=evento.target.closest('[data-menu-cambiar]');
        if (recibir) ejecutar(async ()=>{
            await solicitar('recibir',{pedido:recibir.dataset.menuRecibir});
            await cargarPedidos();
            notificar('success','Cuenta abierta. Continúa desde Cuentas abiertas.');
            document.dispatchEvent(new Event('izzy:pedido-qr-recibido'));
        },true);
        if (cambiar) ejecutar(async ()=>{
            if (!await autorizarCambio()) {
                mensajeEstado(cambiar.dataset.activo==='0'?'activo':'inactivo',
                    cambiar.dataset.activo==='0'?'Código activo':'Código desactivado');
                return;
            }
            const datos=await solicitar('cambiar',{mesa:mesaSeleccionada(),activo:cambiar.dataset.activo});
            await presentarCodigo(datos);
            notificar('success',datos.activo?'Código activo.':'Código desactivado.');
        },true);
        if (evento.target.closest('[data-menu-imprimir]')) imprimir();
        if (evento.target.closest('[data-menu-actualizar]')) ejecutar(cargarPedidos);
    });

    function actualizarFiltros(evento) {
        if (!modal || modo !== 'pedidos' || ocupado || !evento.target.closest(selector)) return;
        if (!evento.target.matches('[data-menu-buscar],[data-menu-filtro]')) return;
        pagina = 1;
        renderizarPedidos();
    }
    document.addEventListener('input', actualizarFiltros);
    window.jQuery(document).on('change', '[data-menu-filtro]', actualizarFiltros);

    window.jQuery(document).on('change', '#izzy-menu-mesa', evento=>{
        if (modal && evento.target.closest(selector)) ejecutar(cargarConfiguracion);
    });
    window.jQuery(document).on('hide.bs.modal',selector,event=>{
        if (escribiendo) event.preventDefault();
        else lectura?.abort();
    })
        .on('hidden.bs.modal',selector,event=>{
            if (modal !== event.currentTarget || !control('[data-menu-vista-previa]')) return;
            limpiarVistaPrevia();
        });
})();
