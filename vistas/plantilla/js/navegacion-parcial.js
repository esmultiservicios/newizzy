(() => {
    const selector = '#izzy-contenido-parcial';
    const scroll = document.getElementById('izzy-area-trabajo');
    if (!scroll || !scroll.querySelector(selector)) return;
    const base = new URL(scroll.dataset.izzyBase);
    const rutasCompatibles = new Set(scroll.dataset.izzyRutas.split(' '));
    const posiciones = new Map();
    let secuencia = 0;
    let estilosActivos = [];
    const scriptsPendientes = new Map();
    const formulariosEditados = new Set();
    let edicion = 0;
    const operacionPendiente = () => window.IzzyAdminPendiente?.()
        || Array.from(window.IzzyCiclosVista?.values() ?? []).some(ciclo => ciclo.pendiente?.());
    const bloqueado = () => document.querySelector('.modal.show,dialog[open],.swal-overlay--show-modal,[data-pos-administracion] [aria-busy=true], form[aria-busy=true], #modal_pagos_unificado[aria-busy=true]')
        || operacionPendiente();
    const formularioPendiente = () => Array.from(formulariosEditados).some(form => form.isConnected)
        || Array.from(window.IzzyCiclosVista?.values() ?? []).some(ciclo => ciclo.editado?.());
    document.addEventListener('input', event => {
        if (!event.isTrusted) return;
        const form = event.target.closest('form');
        if (form?.closest('.modal,[data-izzy-guard]') && form.getAttribute('method')?.toLowerCase() !== 'get') {
            formulariosEditados.add(form);
            edicion++;
        }
    });
    jQuery(document).on('hidden.bs.modal.izzyNavegacion', '.modal', function () {
        for (const form of formulariosEditados) if (this.contains(form)) formulariosEditados.delete(form);
    });
    document.addEventListener('reset', event => formulariosEditados.delete(event.target));
    document.addEventListener('izzy:form-baseline', event => formulariosEditados.delete(event.target.closest('form')));
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    let actual = new URL(location.href);
    let solicitud;
    let urlPendiente;
    let orden = Number(history.state?.izzyOrden || 0);
    history.replaceState({...history.state,izzyOrden:orden},'');
    let restaurando = false;

    const rutasPos = JSON.parse(scroll.dataset.izzyMapaPos);
    const rutaLocal = url => url.pathname.slice(base.pathname.length).replace(/\/+$/,'');
    const rutasParcialesPos = new Set([...rutasCompatibles].map(vista => 'pos/' + rutasPos[vista]));
    function compatible(url) {
        if (url.origin !== base.origin || !url.pathname.startsWith(base.pathname)) return false;
        const ruta = rutaLocal(url);
        const pos = ruta.startsWith('pos/');
        return pos === rutaLocal(actual).startsWith('pos/')
            && (pos ? rutasParcialesPos : rutasCompatibles).has(ruta);
    }
    function cargarEstilos(vista, signal, pendientes) {
        return Promise.all(Array.from(vista.querySelectorAll('link[rel=stylesheet]'), origen => {
            const copia = origen.cloneNode(true);
            const media = copia.media;
            copia.media = 'not all';
            origen.remove();
            pendientes.push({copia,media});
            return new Promise((resolve,reject) => {
                const cancelar = () => reject(new DOMException('Solicitud cancelada','AbortError'));
                const terminar = (fn,valor) => {signal.removeEventListener('abort',cancelar);fn(valor);};
                copia.addEventListener('load',() => terminar(resolve),{once:true});
                copia.addEventListener('error',() => terminar(reject,new Error('Estilo de vista no disponible')),{once:true});
                signal.addEventListener('abort',cancelar,{once:true});
                document.head.append(copia);
            });
        }));
    }
    function cargarScript(vista) {
        const {izzyModulo, izzyScript} = vista.dataset;
        if (!izzyModulo || window.IzzyCiclosVista?.has(izzyModulo)) return;
        if (scriptsPendientes.has(izzyModulo)) return scriptsPendientes.get(izzyModulo);
        const url = new URL(izzyScript,location.href);
        if (url.origin !== location.origin || !url.pathname.endsWith('/core/izzy-vista-script.php')) {
            throw new Error('Script de vista no permitido');
        }
        const carga = new Promise((resolve,reject) => {
            const script = document.createElement('script');
            script.src = url.href;
            script.onload = () => window.IzzyCiclosVista?.has(izzyModulo) ? resolve() : reject(new Error('Vista sin ciclo registrado'));
            script.onerror = () => reject(new Error('Script de vista no disponible'));
            document.head.append(script);
        }).finally(() => scriptsPendientes.delete(izzyModulo));
        scriptsPendientes.set(izzyModulo,carga);
        return carga;
    }
    function seleccionarRuta(url) {
        window.izzyActualizarRutaActiva?.(url);
        const detalle = document.getElementById(url.hash.slice(1));
        if (detalle?.matches('.pos-dashboard details')) detalle.open = true;
    }
    async function cargar(url,{agregar = false,foco = '',destinoHistorial = orden} = {}) {
        if (agregar && urlPendiente === url.href) return;
        const intento = ++secuencia;
        const saliendo = actual.pathname !== url.pathname;
        const restaurarHistorial = () => {
            if (!agregar && destinoHistorial !== orden) {
                restaurando = true;
                history.go(orden - destinoHistorial);
            }
        };
        const descartar = async () => (!window.IzzyAdminEditado?.() && !formularioPendiente()) || await swal({
            title:'¿Descartar cambios pendientes?',icon:'warning',buttons:['Seguir editando','Descartar']
        });
        if (bloqueado() || (window.IzzyGestionPos && !await window.IzzyGestionPos.puedeSalir()) || !await descartar()) {
            restaurarHistorial();
            return;
        }
        if (intento !== secuencia) return;
        solicitud?.abort();
        const edicionAlSolicitar = edicion;
        const peticion = new AbortController();
        solicitud = peticion;
        urlPendiente = url.href;
        const contenido = document.querySelector(selector);
        const pendientes = [];
        let estilosAplicados = false;
        const puedeAplicar = () => {
            if (!bloqueado() && edicionAlSolicitar === edicion) return true;
            restaurarHistorial();
            return false;
        };
        contenido.setAttribute('aria-busy','true');
        try {
            const respuesta = await fetch(url,{headers:{'X-Izzy-Vista':'operacion-pos','X-Izzy-Entorno':scroll.dataset.izzyEntorno},signal:peticion.signal,cache:'no-store'});
            if (!respuesta.ok || respuesta.redirected || respuesta.headers.get('X-Izzy-Vista') !== 'operacion-pos'
                || respuesta.headers.get('X-Izzy-Contexto') !== window.izzyContextoPermisos) {
                if (puedeAplicar()) location.assign(respuesta.redirected ? respuesta.url : url.href);
                return;
            }
            const vista = new DOMParser().parseFromString(await respuesta.text(),'text/html').querySelector(selector);
            if (peticion.signal.aborted) return;
            if (!vista || vista.querySelector('script:not([type="application/json"])')) throw new Error('Vista sin ciclo compatible');
            await Promise.all([cargarEstilos(vista,peticion.signal,pendientes),cargarScript(vista)]);
            if (peticion.signal.aborted || solicitud !== peticion || !puedeAplicar()) return;
            posiciones.set(orden,scroll.scrollTop);
            document.dispatchEvent(new Event('izzy:salir-vista'));
            $(contenido).find('select.select2-hidden-accessible').select2('destroy');
            contenido.replaceWith(vista);
            window.izzyMontarPie(vista);
            for (const {copia} of estilosActivos) copia.remove();
            for (const {copia,media} of pendientes) copia.media = media;
            estilosActivos = pendientes;
            estilosAplicados = true;
            window.izzyInitSelect2?.($(vista).find('select'));
            if (agregar && url.href !== location.href) history.pushState({izzyOrden:++orden},'',url.href);
            else if (!agregar) orden = destinoHistorial;
            document.dispatchEvent(new Event('izzy:entrar-vista'));
            actual = new URL(location.href);
            const encabezado = (vista.querySelector('h1,h2') || vista.querySelector('.breadcrumb-item.active, .breadcrumb-item:last-child'))?.textContent.trim();
            if (encabezado) document.title = encabezado + ' | IZZY';
            seleccionarRuta(url);
            if (saliendo) {
                const titulo = vista.querySelector('h1');
                if (titulo) {titulo.tabIndex = -1;titulo.focus({preventScroll:true});}
                scroll.scrollTop = agregar ? 0 : posiciones.get(destinoHistorial) ?? 0;
            } else if (foco) vista.querySelector(foco)?.focus({preventScroll:true});
            if (!agregar) scroll.scrollTop = posiciones.get(destinoHistorial) ?? 0;
            else if (url.hash) document.getElementById(url.hash.slice(1))?.scrollIntoView({block:'nearest'});
        } catch (error) {
            if (solicitud === peticion && error.name !== 'AbortError' && puedeAplicar()) location.assign(url.href);
        } finally {
            if (!estilosAplicados) for (const {copia} of pendientes) copia.remove();
            if (solicitud === peticion) {
                solicitud = null;
                urlPendiente = null;
                contenido.removeAttribute('aria-busy');
            }
        }
    }
    jQuery(document).on('change','.pos-dashboard-periodo select[name=periodo], .pos-dashboard-periodo input[type=date]',function(){
        const {periodo,desde,hasta}=this.form.elements;
        if (this===desde) {
            jQuery(periodo).val('personalizado').trigger('change.select2');
        } else if (periodo.value!=='personalizado' && hasta.value) {
            desde.valueAsNumber=hasta.valueAsNumber-(Number(periodo.value)-1)*86400000;
        }
    });
    document.addEventListener('submit',event => {
        const form = event.target;
        if (!form.matches(selector + ' [data-navegacion-parcial]')) return;
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form));
        if (!compatible(url)) return;
        event.preventDefault();
        cargar(url,{agregar:true,foco:'[data-navegacion-parcial] [type=submit]'});
    });
    document.addEventListener('click',event => {
        const enlace = event.target.closest('#sidenavAccordion a[href], .izzy-sidebar-flyout a[href], .sb-topnav a[href]')
            || event.target.closest(selector + ' a[href]:is(.breadcrumb-link,.card-link,.dashboard-destino,.pos-dashboard-alerta,.pos-dashboard-enlace,.pos-gestion-acceso,.pos-dashboard [data-tono])');
        if (!enlace || enlace.matches('[data-sidebar-branch], [data-toggle]:not([data-toggle="tooltip"]), [href="#"]') || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || enlace.matches('[download],[target],[data-sidebar-env-switch],[data-pos-accion]')) return;
        const url = new URL(enlace.href);
        if (!compatible(url)) return;
        if (url.pathname===actual.pathname && url.search===actual.search) {
            if (url.href===actual.href && !enlace.hasAttribute('data-sidebar-branch')) event.preventDefault();
            return;
        }
        event.preventDefault();
        cargar(url,{agregar:true});
    });
    window.addEventListener('beforeunload',event => {
        if (window.IzzyAdminEditado?.() || operacionPendiente() || document.querySelector('form[aria-busy=true], #modal_pagos_unificado[aria-busy=true]') || formularioPendiente()) {
            event.preventDefault();
            event.returnValue='';
        }
    });
    window.addEventListener('popstate',event => {
        if (restaurando) {restaurando=false;return;}
        const url = new URL(location.href);
        if (url.pathname === actual.pathname && url.search === actual.search) {actual=url;seleccionarRuta(url);return;}
        if (compatible(url)) cargar(url,{destinoHistorial:Number(event.state?.izzyOrden || 0)});
        else location.reload();
    });
    window.addEventListener('hashchange',()=>seleccionarRuta(new URL(location.href)));

    seleccionarRuta(actual);
})();
