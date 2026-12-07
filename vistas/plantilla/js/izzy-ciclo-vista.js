(() => {
    const ciclos = window.IzzyCiclosVista ??= new Map();
    function crear(raiz, nombre, esLectura) {
        const jq = window.jQuery;
        const ns = '.izzyVista' + nombre;
        const vida = new AbortController();
        const modales = [...raiz.querySelectorAll('.modal')];
        const colecciones = new Set();
        const consultas = new Set();
        const escrituras = new Set();
        const tiempos = new Set();
        const intervalos = new Set();
        const alMontar = [];
        const alSalir = [];
        const listo = fn => { alMontar.push(fn); };
        function temporal(fn, espera, repetir, argumentos) {
            const registro = repetir ? intervalos : tiempos;
            const id = (repetir ? window.setInterval : window.setTimeout)(() => {
                if (!repetir) registro.delete(id);
                if (!vida.signal.aborted) fn(...argumentos);
            }, espera);
            registro.add(id);
            return id;
        }
        function eventos(coleccion) {
            coleccion.each((_, nodo) => colecciones.add(nodo));
            const conAmbito = tipo => typeof tipo === 'string'
                ? tipo.trim().split(/\s+/).map(nombre => nombre + ns).join(' ')
                : tipo;
            for (const metodo of ['on','one','off']) {
                coleccion[metodo] = function (tipo, ...otros) {
                    if (typeof tipo === 'object' && tipo) {
                        tipo = Object.fromEntries(Object.entries(tipo).map(([evento, fn]) => [conAmbito(evento),fn]));
                    }
                    return jq.fn[metodo].call(this, conAmbito(tipo ?? ''), ...otros);
                };
            }
            coleccion.ready = fn => { listo(fn); return coleccion; };
            for (const evento of ['ajaxSend','ajaxComplete','ajaxError','ajaxSuccess','ajaxStart','ajaxStop']) {
                coleccion[evento] = fn => coleccion.on(evento, fn);
            }
            return coleccion;
        }
        function ajax(opciones) {
            const lectura = esLectura(opciones);
            const registro = lectura ? consultas : escrituras;
            const protegida = {...opciones};
            if (lectura) {
                for (const fase of ['success','error','complete']) {
                    const fn = protegida[fase];
                    if (typeof fn === 'function') protegida[fase] = function (...args) {
                        if (!vida.signal.aborted) fn.apply(this, args);
                    };
                }
            }
            const solicitud = jq.ajax(protegida);
            registro.add(solicitud);
            solicitud.always(() => registro.delete(solicitud));
            if (lectura) {
                for (const fase of ['done','fail','always']) {
                    const registrar = solicitud[fase];
                    solicitud[fase] = function (...funciones) {
                        return registrar.apply(this, funciones.map(fn => typeof fn !== 'function' ? fn : function (...args) {
                            if (!vida.signal.aborted) fn.apply(this,args);
                        }));
                    };
                }
            }
            return solicitud;
        }
        const $ = new Proxy(jq, {
            apply(obj, contexto, args) {
                if (typeof args[0] === 'function') { listo(args[0]); return jq(document); }
                const resultado = Reflect.apply(obj, contexto, args);
                return resultado.length && resultado.toArray().some(nodo => nodo === window || nodo === document
                    || (nodo.nodeType === 1 && nodo.isConnected && !raiz.contains(nodo))) ? eventos(resultado) : resultado;
            },
            get(obj, clave) { return clave === 'ajax' ? ajax : Reflect.get(obj, clave); }
        });
        return {
            raiz, $, listo, ajax,
            pendiente: () => escrituras.size > 0,
            timeout: (fn, ms, ...args) => temporal(fn, ms, false, args),
            intervalo: (fn, ms, ...args) => temporal(fn, ms, true, args),
            cancelarTiempo(id) { tiempos.delete(id); clearTimeout(id); },
            cancelarIntervalo(id) { intervalos.delete(id); clearInterval(id); },
            escuchar: (nodo, evento, fn, opciones) => nodo.addEventListener(evento, fn,
                {...(typeof opciones === 'boolean' ? {capture: opciones} : opciones),signal:vida.signal}),
            limpiar: fn => alSalir.push(fn),
            iniciar() { for (const fn of alMontar) fn.call(document, jq); },
            salir() {
                vida.abort();
                tiempos.forEach(clearTimeout);
                intervalos.forEach(clearInterval);
                colecciones.forEach(nodo => jq(nodo).off(ns));
                for (const fn of alSalir) fn();
                if (jq.fn.dataTable) {
                    for (const tabla of jq.fn.dataTable.tables()) {
                        if (!raiz.contains(tabla) && !modales.some(modal => modal.contains(tabla))) continue;
                        const api = jq(tabla).DataTable();
                        api.settings()[0]?.jqXHR?.abort();
                        api.destroy();
                    }
                }
                for (const consulta of consultas) consulta.abort();
                for (const modal of modales) {
                    if (raiz.contains(modal)) continue;
                    jq(modal).find('select.select2-hidden-accessible').select2('destroy');
                    jq(modal).remove();
                }
            }
        };
    }
    window.IzzyRegistrarVista = function (nombre, montar, esLectura) {
        if (ciclos.has(nombre)) return;
        let ambito;
        const ciclo = {pendiente: () => ambito?.pendiente() || ciclo.operacion?.()};
        ciclos.set(nombre, ciclo);
        function entrar() {
            const raiz = document.querySelector('[data-izzy-modulo="' + nombre + '"]');
            if (!raiz || ambito?.raiz === raiz) return;
            ambito = crear(raiz, nombre, esLectura);
            montar(ambito, ciclo);
            ambito.iniciar();
        }
        document.addEventListener('izzy:entrar-vista', entrar);
        document.addEventListener('izzy:salir-vista', () => {
            ambito?.salir();
            ambito = undefined;
            delete ciclo.operacion;
            delete ciclo.editado;
        });
        window.jQuery(entrar);
    };

    window.izzyMontarPie = function (vista) {
        const slot = document.querySelector('[data-izzy-pie-slot]');
        const pie = vista?.querySelector('template[data-izzy-pie-vista]');
        slot?.replaceChildren(...(pie ? [...pie.content.childNodes] : []));
        if (pie && vista.dataset.izzyCuerpo) document.body.id = vista.dataset.izzyCuerpo;
        else if (['view_bill','view_quote'].includes(document.body.id)) document.body.removeAttribute('id');
    };
    document.addEventListener('DOMContentLoaded', () => {
        if (document.querySelector('template[data-izzy-pie-vista]')?.content.childNodes.length) {
            window.izzyMontarPie(document.querySelector('#izzy-contenido-parcial'));
        }
    });

    document.addEventListener('click', evento => {
        if (!(evento.target instanceof Element)) return;
        const region = evento.target.closest('#izzy-contenido-parcial, #izzy-area-trabajo');
        const cupo = region?.querySelector('[data-izzy-cupo-bloqueo]');
        if (!cupo || !evento.target.closest(cupo.dataset.izzyCupoBloqueo)) return;
        evento.preventDefault();
        evento.stopImmediatePropagation();
    }, true);
    function aplicarCupo() {
        for (const cupo of document.querySelectorAll('[data-izzy-cupo-bloqueo]')) {
            const region = cupo.closest('#izzy-contenido-parcial, #izzy-area-trabajo');
            region?.querySelectorAll(cupo.dataset.izzyCupoBloqueo).forEach(boton => {
                boton.setAttribute('aria-disabled','true');
                boton.classList.add('disabled');
                if ('disabled' in boton) boton.disabled = true;
            });
        }
    }
    document.addEventListener('DOMContentLoaded', aplicarCupo);
    document.addEventListener('izzy:entrar-vista', aplicarCupo);
})();
