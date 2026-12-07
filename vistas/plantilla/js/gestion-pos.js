(() => {
  let gestionarSalida;
  function iniciarGestion() {
    const raiz = document.querySelector('[data-pos-gestion]');
    if (!raiz) return;
    const ciclo = new AbortController();
    const modulo = raiz.dataset.posGestion;
    const combos = modulo === 'combos';
    const api = raiz.dataset.base + 'core/facturasRestaurante/facturasRestauranteAjax.php';
    const encontrar = selector => raiz.querySelector(selector);
    const form = encontrar('[data-gestion-form]');
    const estado = encontrar('[data-gestion-estado]');
    const submit = form.querySelector('[type=submit]');
    const dinero = valor => 'L ' + Number(valor || 0).toLocaleString('es-HN',{minimumFractionDigits:2,maximumFractionDigits:2});
    const crear = (etiqueta,texto,clase) => {
        const elemento = document.createElement(etiqueta);
        elemento.textContent = texto || '';
        if (clase) elemento.className = clase;
        return elemento;
    };
    const campo = nombre => form.elements.namedItem(nombre);
    const aviso = (mensaje,tipo = '') => {
        estado.textContent = mensaje;
        estado.classList.toggle('text-danger',tipo === 'error');
        if (tipo) window.showNotify?.(tipo,'IZZY POS',mensaje);
    };
    async function solicitar(action,data = {},imagen) {
        const datos = {...data,csrf:raiz.dataset.csrf};
        const opciones = {method:'POST',signal:AbortSignal.any([ciclo.signal,AbortSignal.timeout(15000)])};
        if (imagen) {
            opciones.body = new FormData();
            opciones.body.set('action',action);
            for (const [clave,valor] of Object.entries(datos)) opciones.body.set(clave,valor && typeof valor === 'object' ? JSON.stringify(valor) : (valor ?? ''));
            opciones.body.set('imagen_promocion',imagen);
        } else {
            opciones.headers = {'Content-Type':'application/json'};
            opciones.body = JSON.stringify({action,data:datos});
        }
        const xhr = await fetch(api,opciones);
        const json = await xhr.json();
        if (!xhr.ok || json.status !== true) throw new Error(json.message || 'No se pudo completar la operación.');
        return json;
    }
    function llenar(valores) {
        for (const control of form.elements) {
            if (!control.name || control.type === 'file' || control.type === 'button') continue;
            if (control.type === 'checkbox') {
                control.checked = control.name === 'dias_semana' ? String(valores.dias_semana || '').split(',').includes(control.value) : Number(valores[control.name]) === 1;
            } else if (valores[control.name] != null) {
                const valor = valores[control.name];
                control.value = control.type === 'date' ? String(valor).slice(0,10) : control.type === 'time' ? String(valor).slice(0,5) : valor;
            }
        }
    }
    const valoresForm = () => Object.fromEntries([...form.elements].filter(control => control.name && !['button','file'].includes(control.type) && control.name !== 'dias_semana').map(control => [control.name,control.type === 'checkbox' ? +control.checked : control.value]));
    function confirmar(titulo,accion = 'Confirmar') {
        return swal({title:titulo,icon:'warning',buttons:['Cancelar',accion]});
    }
    async function autorizar(accion,obligatoria = false) {
        const datos = await solicitar('loadConfiguracionModuloPos');
        if (!obligatoria && !Number(datos.config.solicitar_clave_gestion)) return true;
        if (typeof window.validarAdminSistema !== 'function') throw Error('La autorización administrativa no está disponible.');
        return new Promise(resolve => window.validarAdminSistema(acepta => {
            const dialogo = $('#modalAutenticacionAdminSistema');
            if (acepta && dialogo.data('bs.modal')?._isTransitioning) dialogo.one('hidden.bs.modal',() => resolve(true));
            else resolve(Boolean(acepta));
        },{modulo:'POS',accion}));
    }
    let trabajando = false;
    let mutando = false;
    let configuracionCargada = false;
    let catalogosCargados = false;
    const nuevo = encontrar('[data-gestion-nuevo]');
    async function ejecutar(accion, escritura = false) {
        if (trabajando) return;
        trabajando = true;
        raiz.querySelectorAll('.promo-acciones button').forEach(b=>b.disabled=true);
        mutando = escritura;
        raiz.setAttribute('aria-busy','true');
        if (nuevo) nuevo.disabled = true;
        submit.disabled = true;
        try { await accion(); }
        catch (error) { if (!ciclo.signal.aborted) aviso(error.message,'error'); }
        finally {
            trabajando = false; mutando = false; submit.disabled = modulo === 'configuracion' && !configuracionCargada;
            if (nuevo) nuevo.disabled = !catalogosCargados;
            raiz.removeAttribute('aria-busy');
            raiz.querySelectorAll('[data-gestion-lista] .pos-gestion-seleccion').forEach(btn => {btn.disabled = false;});
            raiz.querySelectorAll('.promo-acciones button').forEach(b=>b.disabled=false);
        }
    }
    if (modulo === 'configuracion') {
        ejecutar(async () => { const datos = await solicitar('loadConfiguracionModuloPos'); llenar(datos.config); configuracionCargada = true; aviso('Configuración cargada.'); });
        form.addEventListener('submit',event => {
            event.preventDefault();
            ejecutar(async () => {
                if (!await autorizar('Configurar módulo',true)) return;
                const datos = await solicitar('saveConfiguracionOperacion',valoresForm());
                llenar(datos.config); $(form).trigger('izzy:form-baseline'); aviso('Configuración guardada.','success');
            });
        });
        return;
    }
    let registros = [];
    let rendimiento = new Map(), ordenesPeriodo = 0;
    let disponibilidad;
    let pagina = 0;
    let productos = [];
    let categorias = [];
    let seleccionado = null, origenCopia = null;
    let sucio = false;
    let imagenLocal = '';
    const asignados = {productos:new Set(),categorias:new Set()};
    const buscar = encontrar('[data-gestion-buscar]');
    const filtro = encontrar('#pos-gestion-filtro');
    const lista = encontrar('[data-gestion-lista]');
    const cantidad = encontrar('#pos-gestion-cantidad');
    const vista = encontrar('[data-gestion-vista]');
    const filasCombo = encontrar('[data-combo-items]');
    const reglasCombo = encontrar('[data-combo-reglas]');
    const nombre = fila => combos ? fila.combo_nombre : fila.nombre;
    const id = fila => Number(combos ? fila.combo_id : fila.promo_id);
    const idRendimiento = fila => combos ? Number(fila.productos_id) : id(fila);
    const activo = fila => Number(combos ? fila.activo : fila.estado) === 1;
    function estadoRegistro(fila) {
        if (!activo(fila)) return ['Inactivo','secondary'];
        if (combos && fila.en_horario===false) return ['Fuera de horario','warning'];
        if (!combos) {
            const hoy = new Date().toLocaleDateString('sv-SE',{timeZone:'America/Tegucigalpa'});
            if (String(fila.fecha_inicio).slice(0,10) > hoy) return ['Programada','info'];
            if (String(fila.fecha_fin).slice(0,10) < hoy) return ['Vencida','warning'];
        }
        return [combos?'Activo':'Activa','success'];
    }
    const producto = idProducto => productos.find(p => Number(p.productos_id) === Number(idProducto));
    const fotoProducto = p => p?.file_name ? raiz.dataset.base + 'vistas/plantilla/img/products/' + encodeURIComponent(p.file_name) : '';
    const fotoPromo = p => p?.tiene_imagen ? api + '?imagen_promocion=' + Number(p.promo_id) : '';
    function foto(url,titulo) {
        if (!url) return crear('span','','pos-gestion-sin-foto fas fa-box');
        const boton = crear('button','','btn iv-trigger pos-gestion-foto');
        boton.type = 'button'; boton.dataset.ivSrc = url; boton.dataset.ivTitle = titulo;
        boton.setAttribute('aria-label','Ampliar imagen de ' + titulo); boton.title = 'Ampliar imagen';
        const img = crear('img'); img.alt = ''; img.loading = 'lazy'; img.src = url;
        boton.append(img); return boton;
    }
    function filtrados() {
        const texto = buscar.value.trim().toLocaleLowerCase();
        const tipo=encontrar('[data-tipo]')?.value, inicio=encontrar('[data-inicio]')?.value, fin=encontrar('[data-fin]')?.value;
        return registros.filter(r => [nombre(r),...(r.asignaciones || [])].join(' ').toLocaleLowerCase().includes(texto)
            && (filtro.value === '' || +filtro.value === +activo(r))
            && (!tipo || tipo===r.tipo_descuento) && (!inicio || r.fecha_fin>=inicio) && (!fin || String(r.fecha_inicio).slice(0,10)<=fin));
    }
    function renderLista() {
        const visibles=filtrados();
        const limite = +cantidad.value || Math.max(1,visibles.length);
        pagina = Math.max(0,Math.min(pagina,Math.max(0,Math.ceil(visibles.length/limite)-1)));
        const inicio = pagina * limite;
        const fin = Math.min(visibles.length,inicio+limite);
        cantidad.querySelector('option[value="0"]').textContent = 'Todos ('+visibles.length+')';
        encontrar('[data-gestion-contador]').textContent = visibles.length ? (inicio+1)+'–'+fin+' de '+visibles.length : '0 registros';
        encontrar('[data-gestion-anterior]').disabled = pagina === 0;
        encontrar('[data-gestion-siguiente]').disabled = fin >= visibles.length;
        lista.replaceChildren();
        if (!combos && visibles.length) {
            const cabecera=crear('div','','promo-columnas promo-cabecera');
            for (const label of ['Promoción','Descuento','Vigencia','Estado','Productos y categorías','Desempeño','Acciones']) cabecera.append(crear('strong',label));
            lista.append(cabecera);
        }
        if (!visibles.length) lista.append(crear('p','Sin resultados para estos filtros.'));
        for (const fila of visibles.slice(inicio,fin)) {
            const row = crear('article','','pos-gestion-registro');
            const imagen = combos ? fotoProducto(producto(fila.productos_id)) : fotoPromo(fila);
            const resultados = rendimiento.get(idRendimiento(fila));
            const [etiquetaEstado,claseEstado] = estadoRegistro(fila);
            const editarFila=()=>ejecutar(async()=>{if(await descartar())await editar(fila);});
            if (combos) {
                const abrir=crear('button',nombre(fila),'btn pos-gestion-seleccion');
                abrir.type='button';
                abrir.append(crear('small',dinero(fila.combo_precio)+' · '+fila.items_count+' componentes'));
                if (resultados) abrir.append(crear('small',resultados.ordenes+' facturas · '+dinero(resultados.importe)));
                abrir.setAttribute('aria-pressed',String(Boolean(seleccionado && id(seleccionado)===id(fila))));
                abrir.disabled=trabajando;
                abrir.onclick=editarFila;
                row.append(foto(imagen,nombre(fila)),abrir,crear('span',etiquetaEstado,'badge badge-'+claseEstado));
            } else {
                row.className='promo-columnas promo-fila';
                const identidad=crear('div','','promo-identidad'), texto=crear('div');
                texto.append(crear('strong',nombre(fila)),crear('small',fila.descripcion));
                identidad.append(foto(imagen,nombre(fila)),texto);
                const vigencia=crear('span',String(fila.fecha_inicio).slice(0,10));
                vigencia.append(crear('small','al '+String(fila.fecha_fin).slice(0,10)));
                const ventas=crear('span',(resultados?.ordenes || 0)+' facturas');
                ventas.append(crear('strong',dinero(resultados?.importe || 0)));
                const acciones=crear('div','','promo-acciones');
                const boton=(icon,label,fn)=>{
                    const b=crear('button','','btn btn-sm btn-info');b.type='button';b.title=label;
                    b.setAttribute('aria-label',label+' '+nombre(fila));b.append(crear('i','','fas fa-'+icon));
                    b.disabled=trabajando;b.onclick=fn;acciones.append(b);
                };
                boton('eye','Ver asignaciones',()=>swal({title:nombre(fila),text:[fila.descripcion,...fila.asignaciones].filter(Boolean).join('\n') || 'Sin asignaciones',button:'Cerrar'}));
                boton('pen','Editar',editarFila);
                boton('copy','Duplicar',()=>ejecutar(async()=>{if(await descartar()){await editar(fila);encontrar('[data-gestion-duplicar]').click();}}));
                boton('power-off',activo(fila)?'Desactivar':'Activar',()=>ejecutar(async()=>{
                    const verbo=activo(fila)?'Desactivar':'Activar';
                    if (!await autorizar(verbo+' promoción') || !await confirmar('¿'+verbo+' '+nombre(fila)+'?',verbo)) return;
                    await solicitar('updatePromocion',{promo_id:id(fila),estado:activo(fila)?0:1});
                    await cargar();aviso('Estado actualizado.','success');
                },true));
                const asignacion=crear('span',fila.asignaciones.slice(0,3).join(', ') || 'Sin asignaciones');
                if (fila.asignaciones.length>3) asignacion.append(crear('small','y '+(fila.asignaciones.length-3)+' más'));
                row.append(identidad,crear('span',fila.tipo_descuento==='PORC'?fila.valor+' %':dinero(fila.valor),'badge badge-info'),vigencia,
                    crear('span',etiquetaEstado,'badge badge-'+claseEstado),asignacion,ventas,acciones);
            }
            lista.append(row);
        }
        const indicadores = encontrar('[data-gestion-indicadores]');
        const totales = [...rendimiento.values()].reduce((s,r)=>({importe:s.importe+Number(r.importe),costo:s.costo+Number(r.costo)}),{importe:0,costo:0});
        const indicadoresVisibles = [['Registros',registros.length,'layer-group'],['Vigentes',registros.filter(r=>estadoRegistro(r)[1]==='success').length,'check-circle'],['Inactivos',registros.filter(r => !activo(r)).length,'pause-circle'],['Ventas en el período',dinero(totales.importe),'chart-line']];
        if (!combos) indicadoresVisibles.splice(2,1,['Facturas con promoción',ordenesPeriodo,'shopping-cart'],['Importe promocional por factura',dinero(ordenesPeriodo?totales.importe/ordenesPeriodo:0),'receipt']);
        const lider=registros.filter(r=>rendimiento.has(idRendimiento(r))).sort((a,b)=>rendimiento.get(idRendimiento(b)).ordenes-rendimiento.get(idRendimiento(a)).ordenes)[0];
        if (combos && lider) indicadoresVisibles.push(['Más facturas',nombre(lider),'trophy']);
        if (combos && totales.importe > 0) indicadoresVisibles.push(['Margen sobre ventas',((totales.importe-totales.costo)/totales.importe*100).toFixed(1)+' %','coins']);
        indicadores.replaceChildren(...indicadoresVisibles.map(([label,total,icono]) => {
            const card = crear('div','','pos-gestion-tarjeta');
            card.append(crear('i','','fas fa-'+icono+' text-primary'),crear('span',label),crear('strong',String(total)));
            return card;
        }));
    }
    async function cargar() {
        const [datos,resultados]=await Promise.all([
            solicitar(combos ? 'loadCombos' : 'loadPromociones'),
            solicitar('loadDesempenoComercialPos',{modulo,dias:Number(encontrar('#pos-gestion-periodo').value)})
        ]);
        registros = combos ? datos.combos : datos.promociones;
        ordenesPeriodo=Number(resultados.ordenes);
        rendimiento = new Map(resultados.rendimiento.map(r=>[Number(r.id),r]));
        renderLista();
    }
    function opciones(select,datos,clave,valor) {
        select.replaceChildren(new Option('Seleccionar',''),...datos.map(p => new Option(p.nombre,p[clave])));
        select.value = valor ?? '';
        $(select).trigger('change.select2');
    }
    function filaCombo(contenedor,dato) {
        const esRegla = contenedor === reglasCombo;
        const fila = crear('div','','pos-gestion-componente');
        function control(titulo,clave,tipo,valor,min,step) {
            const label = crear('label',titulo);
            const input = crear(tipo === 'select' ? 'select' : 'input');
            input.dataset.clave = clave; input.className = 'form-control';
            if (tipo === 'select') {
                input.classList.add('izzy-select2');
                opciones(input,esRegla ? categorias : productos,clave,valor); input.required = true;
            } else {
                input.type = tipo; input.value = valor ?? '';
                if (tipo === 'checkbox') { input.className = ''; input.checked = Number(valor) === 1; }
                else if (tipo === 'number') { input.min = min; input.step = step; input.required = true; }
            }
            label.append(input); fila.append(label);
        }
        if (esRegla) {
            control('Categoría','categoria_id','select',dato.categoria_id);
            control('Máximo','max_seleccion','number',dato.max_seleccion ?? 1,1,1);
        } else {
            control('Producto','productos_id','select',dato.productos_id);
            control('Cantidad','cantidad_por_porcion','number',dato.cantidad_por_porcion ?? 1,.000001,.000001);
            control('Unidad','unidad','text',dato.unidad ?? '');
            control('Merma (%)','merma_pct','number',dato.merma_pct ?? 0,0,.01);
            control('Precio extra','precio_extra','number',dato.precio_extra ?? 0,0,.01);
            control('Obligatorio','obligatorio','checkbox',dato.obligatorio ?? 1);
        }
        const borrar = crear('button','','btn btn-danger'); borrar.type = 'button'; borrar.title = 'Quitar fila'; borrar.setAttribute('aria-label','Quitar fila'); borrar.append(crear('i','','fas fa-trash'));
        borrar.addEventListener('click',() => {$(fila).find("select.select2-hidden-accessible").select2("destroy"); fila.remove(); marcar(); catalogoCombo();}); fila.append(borrar); contenedor.append(fila);
        window.izzyInitSelect2?.(fila.querySelector('select'));
    }
    const leerFilas = contenedor => Array.from(contenedor.children,(fila,orden) => ({orden:orden+1,...Object.fromEntries(Array.from(fila.querySelectorAll('[data-clave]'),c => [c.dataset.clave,c.type === 'checkbox' ? Number(c.checked) : c.type === 'text' ? c.value : Number(c.value)]))}));
    function mostrarPaso(paso) {
        const pasos = [...raiz.querySelectorAll('[data-promo-paso]')];
        const indice = pasos.findIndex(btn => btn.dataset.promoPaso === paso);
        form.dataset.paso=paso;
        raiz.querySelectorAll('[data-promo-panel]').forEach(panel => {
            const clave=panel.dataset.promoPanel;
            panel.hidden=clave!==paso && !(paso==='general' && clave==='productos') && !(clave==='general' && ['productos','categorias'].includes(paso));
        });
        pasos.forEach(btn => btn.setAttribute('aria-pressed',String(btn.dataset.promoPaso === paso)));
        encontrar('[data-promo-previo]').disabled = indice <= 0;
        encontrar('[data-promo-siguiente]').hidden = indice >= pasos.length - 1;
        submit.hidden = indice < pasos.length - 1;
    }
    const paginasSeleccion={productos:0,categorias:0};
    function accionSeleccion(icono,titulo,accion) {
        const b=crear('button','','btn btn-sm btn-info');
        b.type='button';b.title=titulo;b.setAttribute('aria-label',titulo);
        b.append(crear('i','','fas fa-'+icono));b.onclick=accion;
        return b;
    }
    function renderEleccion(tipo) {
        const contenedor = encontrar('[data-promo-eleccion='+tipo+']');
        const termino = encontrar('[data-promo-buscar='+tipo+']').value.trim().toLocaleLowerCase();
        const esProducto = tipo === 'productos';
        const datos = esProducto ? productos : categorias;
        contenedor.replaceChildren();
        const disponibles=datos.filter(d=>[d.nombre,d.barCode,d.categoria_nombre].some(v=>String(v || '').toLocaleLowerCase().includes(termino)));
        const paginas=Math.max(1,Math.ceil(disponibles.length/9));
        const pagina=paginasSeleccion[tipo]=Math.min(paginas-1,Math.max(0,paginasSeleccion[tipo]));
        if (!disponibles.length) contenedor.append(crear('p','Sin coincidencias.'));
        for (const dato of disponibles.slice(pagina*9,pagina*9+9)) {
            const etiqueta = crear('label',dato.nombre,'pos-gestion-eleccion-item');
            const idDato = Number(dato[esProducto ? 'productos_id' : 'categoria_id']);
            const check = crear('input'); check.type='checkbox'; check.checked=asignados[tipo].has(idDato);
            check.addEventListener('change',() => {if (check.checked) asignados[tipo].add(idDato); else asignados[tipo].delete(idDato); marcar();});
            etiqueta.prepend(check);
            if (esProducto && dato.precio_venta!=null) etiqueta.append(crear('strong',dinero(dato.precio_venta)));
            const tarjeta = crear('div','','pos-gestion-eleccion-fila');
            if (esProducto && fotoProducto(dato)) tarjeta.append(foto(fotoProducto(dato),dato.nombre));
            tarjeta.append(etiqueta); contenedor.append(tarjeta);
        }
        const nav=crear('div','','promo-paginas');
        const mover=n=>{paginasSeleccion[tipo]+=n;renderEleccion(tipo);};
        const atras=accionSeleccion('chevron-left','Página anterior',()=>mover(-1));
        const siguiente=accionSeleccion('chevron-right','Página siguiente',()=>mover(1));
        atras.disabled=pagina===0;siguiente.disabled=pagina===paginas-1;
        nav.append(atras,crear('span',(pagina+1)+' / '+paginas+' · '+disponibles.length+' resultados'),siguiente);
        contenedor.append(nav);
    }
    function resumenSeleccion(datos) {
        const panel=crear('section','','promo-seleccion');
        panel.append(crear('h3','Selección actual'));
        let regular=0,rebaja=0,calculados=0;
        for (const tipo of ['productos','categorias']) {
            const productosActivos=tipo==='productos';
            const catalogo=productosActivos?productos:categorias;
            const clave=productosActivos?'productos_id':'categoria_id';
            for (const item of catalogo.filter(p=>asignados[tipo].has(Number(p[clave])))) {
                const fila=crear('div','','promo-identidad');
                if (productosActivos) {
                    fila.append(foto(fotoProducto(item),item.nombre));
                    const precio=Number(item.precio_venta);
                    if (Number.isFinite(precio) && item.precio_venta!=null) {
                        regular+=precio;calculados++;
                        const descuento=datos.tipo_descuento==='PORC'?precio*Number(datos.valor)/100:Number(datos.valor);
                        rebaja+=Math.round(Math.min(precio,Math.max(0,descuento || 0))*100)/100;
                    }
                }
                fila.append(crear('span',item.nombre),accionSeleccion('times','Quitar '+item.nombre,()=>{
                    asignados[tipo].delete(Number(item[clave]));renderEleccion(tipo);marcar();
                    encontrar('[data-promo-paso][aria-pressed=true]')?.focus();
                }));
                panel.append(fila);
            }
        }
        if (calculados) panel.append(crear('h3','Precio estimado'),crear('small','Una unidad por producto seleccionado con precio, antes de impuestos adicionales y otras reglas.'),
            crear('p','Precio regular '+dinero(regular)),crear('p','Descuento '+dinero(rebaja)),crear('strong',dinero(regular-rebaja),'text-success'));
        return panel;
    }
    function previsualizar() {
        const datos = valoresForm();
        const maestro = combos ? producto(datos.productos_id) : null;
        const etiqueta = combos ? maestro?.nombre : datos.nombre;
        if (imagenLocal) URL.revokeObjectURL(imagenLocal);
        const archivo = campo('imagen_promocion')?.files[0];
        imagenLocal = archivo ? URL.createObjectURL(archivo) : '';
        const imagen = combos ? fotoProducto(maestro) : imagenLocal || (datos.retirar_imagen ? '' : fotoPromo(seleccionado || origenCopia));
        vista.replaceChildren(foto(imagen,etiqueta || 'Imagen de catálogo'),crear('strong',etiqueta || 'Selecciona un registro'));
        if (combos) {
            if (maestro?.descripcion) vista.append(crear('p',maestro.descripcion));
            const componentes = leerFilas(filasCombo);
            const costo = componentes.reduce((s,r) => s + Number(producto(r.productos_id)?.precio_compra || 0) * r.cantidad_por_porcion * (1 + r.merma_pct / 100),0);
            const venta = Number(datos.precio_venta || maestro?.precio_venta || 0);
            vista.append(crear('p',dinero(venta),'text-success'),crear('p',componentes.length+' componentes'),crear('p','Costo estimado '+dinero(costo)),crear('p','Margen estimado '+dinero(venta-costo)+(venta>0?' · '+((venta-costo)*100/venta).toFixed(1)+' %':'')),crear('p',[datos.vigente_desde,datos.vigente_hasta].filter(Boolean).join(' — ')),crear('p',[datos.hora_desde,datos.hora_hasta].filter(Boolean).join(' — ')));
            if (disponibilidad && !sucio && seleccionado) vista.append(crear('p',disponibilidad.inventario_sin_limite ? 'Inventario sin límite configurado' : 'Porciones disponibles: '+disponibilidad.disponibles));
        } else vista.append(crear('p',datos.descripcion),crear('p',datos.tipo_descuento === 'PORC' ? (datos.valor || 0)+' % de descuento' : dinero(datos.valor)+' de descuento'),createsAsignacion(),resumenSeleccion(datos));
    }
    function createsAsignacion() {return crear('small',asignados.productos.size+' productos · '+asignados.categorias.size+' categorías');}
    function catalogoCombo() {
        const term=encontrar('[data-combo-buscar]').value.trim().toLowerCase();
        const incluidos=new Set(leerFilas(filasCombo).map(r=>r.productos_id));
        const contenedor=encontrar('[data-combo-catalogo]');
        contenedor.replaceChildren();
        for (const p of productos.filter(p=>Number(p.productos_id)!==Number(campo('productos_id').value) &&
            [p.nombre,p.barCode,p.categoria_nombre].join(' ').toLowerCase().includes(term)).slice(0,24)) {
            const tile=crear('article','','pos-gestion-eleccion-fila');
            const add=crear('button',p.nombre,'btn pos-gestion-seleccion');
            add.type='button';
            add.disabled=incluidos.has(Number(p.productos_id));
            add.append(crear('small',(add.disabled?'Incluido':'Agregar')+' · '+dinero(p.precio_venta)));
            add.onclick=()=>{filaCombo(filasCombo,{productos_id:p.productos_id});marcar();catalogoCombo();};
            tile.append(foto(fotoProducto(p),p.nombre),add);
            contenedor.append(tile);
        }
    }
    if (combos) {
        encontrar('[data-combo-buscar]').oninput=e=>{e.stopPropagation();catalogoCombo();};
        $(form).on('change','select',()=>{catalogoCombo();marcar();});
        encontrar('[data-combo-exportar]').onclick=()=>{
            const datos={formato:'izzy-combo-1',...valoresForm(),items:leerFilas(filasCombo),reglas:leerFilas(reglasCombo)};
            const url=URL.createObjectURL(new Blob([JSON.stringify(datos,null,2)],{type:'application/json'}));
            const enlace=document.createElement('a');enlace.href=url;enlace.download='composicion-combo.json';enlace.click();
            URL.revokeObjectURL(url);
        };
        const archivo=encontrar('[data-combo-archivo]');
        encontrar('[data-combo-importar]').onclick=()=>archivo.click();
        archivo.onchange=()=>ejecutar(async()=>{
            const file=archivo.files[0];archivo.value='';
            if (!file) return;
            if (file.size>262144) throw Error('El archivo supera 256 KB.');
            let datos;
            try {datos=JSON.parse(await file.text());} catch {throw Error('Seleccione una composición JSON válida.');}
            if (datos?.formato!=='izzy-combo-1' || !Array.isArray(datos.items) || !Array.isArray(datos.reglas)
                || !datos.items.length || datos.items.length+datos.reglas.length>500
                || datos.items.some(r=>!producto(r?.productos_id)) || datos.reglas.some(r=>!categorias.some(c=>Number(c.categoria_id)===Number(r?.categoria_id))))
                throw Error('Revise los componentes y categorías de esta empresa.');
            if (!await descartar()) return;
            await editar();
            llenar({...datos,productos_id:'',activo:0});
            for (const r of datos.items) filaCombo(filasCombo,r);
            for (const r of datos.reglas) filaCombo(reglasCombo,r);
            marcar();catalogoCombo();
            aviso('Seleccione el producto maestro de esta empresa y revise los componentes antes de guardar.');
        });
    }
    function marcar() { if (!form.hidden) {sucio = true; previsualizar();} }
    async function descartar() { return !sucio || await confirmar('¿Descartar los cambios?', 'Descartar'); }
    async function editar(fila = null,paso = 'general') {
        let componentes = [], reglas = [];
        disponibilidad = null;
        if (combos && fila) {
            const [detalle,categoriasCombo] = await Promise.all([solicitar('loadComboDetalle',{combo_id:id(fila)}),solicitar('loadComboCategoriaReglas',{combo_id:id(fila)})]);
            componentes = detalle.combo_detalle || [];
            reglas = categoriasCombo.reglas;
            if (activo(fila)) disponibilidad = await solicitar('calcComboDisponibilidad',{combo_id:id(fila)}).catch(()=>null);
        }
        if (!combos) {
            const reply = fila ? await Promise.all(['loadPromoProductos','loadPromoCategorias'].map(action=>solicitar(action,{promo_id:id(fila)}))) : [{items:[]},{items:[]}];
            asignados.productos = new Set(reply[0].items.map(p=>Number(p.productos_id || p.producto_id)));
            asignados.categorias = new Set(reply[1].items.map(p=>Number(p.categoria_id)));
        }
        form.reset(); origenCopia=null; seleccionado = fila; sucio = false;
        if (combos) {
            opciones(campo('productos_id'),productos,'productos_id',fila?.productos_id);
            campo('productos_id').disabled = Boolean(fila);
            filasCombo.replaceChildren(); reglasCombo.replaceChildren();
            for (const r of componentes) filaCombo(filasCombo,r);
            for (const r of reglas) filaCombo(reglasCombo,r);
        } else { paginasSeleccion.productos=paginasSeleccion.categorias=0; mostrarPaso(paso); renderEleccion('productos'); renderEleccion('categorias'); }
        if (fila) llenar(fila);
        $(form).find('select').trigger('change.select2');
        if (combos) catalogoCombo();
        form.hidden = false; encontrar('[data-gestion-instruccion]').hidden = true;
        encontrar('[data-gestion-retirar]').hidden = !fila;
        encontrar('[data-gestion-duplicar]').hidden = !fila;
        previsualizar(); renderLista(); $(form).trigger('izzy:form-baseline');
    }
    async function guardar() {
        const datos = valoresForm();
        if (!await autorizar(combos ? 'Guardar combo' : 'Guardar promoción')) return;
        if (combos) {
            datos.productos_id = Number(datos.productos_id); datos.precio_venta = datos.precio_venta === '' ? null : Number(datos.precio_venta);
            datos.items = leerFilas(filasCombo); datos.reglas = leerFilas(reglasCombo);
            if (!datos.items.length) throw Error('Agrega al menos un componente.');
            if (seleccionado) datos.combo_id = id(seleccionado);
            await solicitar(seleccionado ? 'updateCombo' : 'saveCombo',datos);
        } else {
            if (datos.fecha_fin < datos.fecha_inicio) throw Error('La fecha final debe ser igual o posterior al inicio.');
            if (datos.tipo_descuento === 'PORC' && Number(datos.valor) > 100) throw Error('El descuento porcentual no puede superar 100 %.');
            const alcance = {PRODUCTO:'productos',CATEGORIA:'categorias'}[datos.aplica_a];
            if (alcance && !asignados[alcance].size) throw Error('Selecciona los '+alcance+' de esta promoción.');
            datos.dias_semana = Array.from(form.querySelectorAll('[name=dias_semana]:checked'),c=>c.value).join(',');
            if (seleccionado) datos.promo_id = id(seleccionado);
            else if (origenCopia?.tiene_imagen && !datos.retirar_imagen) datos.copiar_imagen_de=id(origenCopia);
            datos.asignaciones = {productos:Array.from(asignados.productos),categorias:Array.from(asignados.categorias)};
            await solicitar(seleccionado ? 'updatePromocion' : 'savePromocion',datos,campo('imagen_promocion').files[0]);
        }
        sucio = false; $(form).trigger('izzy:form-baseline'); form.hidden = true;
        encontrar('[data-gestion-instruccion]').hidden = false;
        await cargar(); aviso('Cambios guardados.','success');
    }
    form.noValidate = true;
    form.addEventListener('submit',event => {
        event.preventDefault();
        const invalido = form.querySelector(':invalid:not(form):not(fieldset)');
        if (invalido) {
            const paso = invalido.closest('[data-promo-panel]')?.dataset.promoPanel;
            if (paso) mostrarPaso(paso);
            invalido.focus(); aviso('Revisa los campos obligatorios.','error'); return;
        }
        ejecutar(guardar,true);
    });
    form.addEventListener('input',marcar);
    $(form).on('change',e=>{if (!e.target.matches('[data-promo-buscar]')) marcar();});
    buscar.addEventListener('input',() => {pagina = 0; renderLista();});
    if (!combos) {
        buscar.placeholder='Nombre, producto o categoría';
        $(raiz).on('change','[data-tipo],[data-inicio],[data-fin]',()=>{pagina=0;renderLista();});
        encontrar('[data-limpiar]').onclick=()=>{
            buscar.value=encontrar('[data-inicio]').value=encontrar('[data-fin]').value='';
            $(filtro).add(encontrar('[data-tipo]')).val('').trigger('change.select2');
            pagina=0;renderLista();
        };
    }
    $(filtro).on('change',() => {pagina = 0; renderLista();});
    $(cantidad).on('change',() => {pagina = 0; renderLista();});
    encontrar('[data-gestion-anterior]').addEventListener('click',()=>{--pagina;renderLista();});
    encontrar('[data-gestion-siguiente]').addEventListener('click',()=>{++pagina;renderLista();});
    $(encontrar('#pos-gestion-periodo')).on('change',() => ejecutar(cargar));
    encontrar('[data-gestion-exportar]').addEventListener('click',() => {
        const filas = [['Nombre','Estado','Facturas','Importe'],...filtrados().map(r=>[nombre(r),estadoRegistro(r)[0],rendimiento.get(idRendimiento(r))?.ordenes || 0,rendimiento.get(idRendimiento(r))?.importe || 0])];
        window.izzyExportarCsv?.(modulo+'.csv',filas);
    });
    nuevo.addEventListener('click',() => ejecutar(async () => {if (await descartar()) await editar();}));
    encontrar('[data-gestion-cancelar]').addEventListener('click',async () => {if (await descartar()) {form.hidden = true; sucio = false; encontrar('[data-gestion-instruccion]').hidden = false;}});
    encontrar('[data-gestion-duplicar]').addEventListener('click',() => {
        if (!seleccionado) return;
        if (combos) {campo('productos_id').disabled=false; campo('productos_id').value=''; $(campo('productos_id')).trigger('change.select2');}
        else {
            origenCopia=seleccionado;
            campo('nombre').value=campo('nombre').value.slice(0,112)+' (copia)';
        }
        seleccionado = null; encontrar('[data-gestion-duplicar]').hidden = true; encontrar('[data-gestion-retirar]').hidden = true; marcar(); renderLista();
    });
    encontrar('[data-gestion-retirar]').addEventListener('click',() => ejecutar(async () => {
        if (!seleccionado || !await autorizar('Retirar registro') || !await confirmar('¿Retirar el registro?', 'Retirar')) return;
        await solicitar(combos ? 'deleteCombo' : 'updatePromocion',combos ? {combo_id:id(seleccionado)} : {promo_id:id(seleccionado),estado:0});
        sucio = false; form.hidden = true; seleccionado = null; await cargar(); aviso('Registro retirado.','success');
    },true));
    encontrar('[data-combo-agregar]')?.addEventListener('click',() => {filaCombo(filasCombo,{}); marcar();});
    encontrar('[data-combo-regla]')?.addEventListener('click',() => {filaCombo(reglasCombo,{}); marcar();});
    raiz.querySelectorAll('[data-promo-paso]').forEach(btn=>btn.addEventListener('click',()=>mostrarPaso(btn.dataset.promoPaso)));
    for (const [control,direccion] of [['previo',-1],['siguiente',1]]) encontrar('[data-promo-'+control+']')?.addEventListener('click',() => {
        const pasos = [...raiz.querySelectorAll('[data-promo-paso]')];
        const indice = pasos.findIndex(btn => btn.getAttribute('aria-pressed') === 'true');
        if (pasos[indice+direccion]) mostrarPaso(pasos[indice+direccion].dataset.promoPaso);
    });
    raiz.querySelectorAll('[data-promo-buscar]').forEach(input=>input.addEventListener('input',e=>{e.stopPropagation();paginasSeleccion[input.dataset.promoBuscar]=0;renderEleccion(input.dataset.promoBuscar);}));
    const abrirRuta = async () => {
        const ruta = location.hash.slice(1);
        if (!combos && ['nueva','productos','categorias'].includes(ruta) && await descartar()) {
            if (ruta === 'nueva') await editar();
            else if (seleccionado || registros[0]) await editar(seleccionado || registros[0],ruta);
            else await editar(null,ruta);
        }
    };
    ejecutar(async () => {
        const [datosProductos,datosCategorias] = await Promise.all([solicitar('loadProductos',{gestion:1}),solicitar('loadCategorias')]);
        productos = datosProductos.productos;
        categorias = datosCategorias.categorias.map(c => ({...c,categoria_id:c.categoria_id ?? c.id}));
        catalogosCargados = true;
        await cargar();
        if (combos) await editar(registros[0] || null);
        await abrirRuta();
    });
    window.addEventListener('hashchange',() => ejecutar(abrirRuta),{signal:ciclo.signal});
    window.addEventListener('beforeunload',event => { if (sucio) {event.preventDefault(); event.returnValue='';} },{signal:ciclo.signal});
    gestionarSalida = () => !mutando && descartar();
    document.addEventListener('izzy:salir-vista',() => {
        ciclo.abort();
        if (imagenLocal) URL.revokeObjectURL(imagenLocal);
        if ($.fn.select2) $(raiz).find('select.select2-hidden-accessible').select2('destroy');
        gestionarSalida = null;
    },{once:true,signal:ciclo.signal});
  }
  document.addEventListener('izzy:entrar-vista',iniciarGestion);
  window.IzzyGestionPos = {puedeSalir:() => gestionarSalida ? gestionarSalida() : true};
  iniciarGestion();
})();
