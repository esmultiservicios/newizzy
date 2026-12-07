(() => {
    'use strict';
    if (window.__izzyPantallaCiclo) return;
    window.__izzyPantallaCiclo = true;
    let activo;
    function montar() {
    const modal = document.getElementById('izzy-pantalla-cliente');
    if (!modal || activo?.modal === modal) return;
    const vida = new AbortController();
    const contenido = modal.querySelector('.modal-content');
    const base = contenido.dataset.base;
    const estado = modal.querySelector('[data-pantalla-estado]');
    const formulario = document.getElementById('izzy-pantalla-vincular');
    const nombre = document.getElementById('izzy-pantalla-nombre');
    const codigo = document.getElementById('izzy-pantalla-codigo');
    const vincular = modal.querySelector('[data-pantalla-vincular]');
    const monitor = modal.querySelector('[data-pantalla-monitor]');
    const panelLista = modal.querySelector('[data-pantalla-lista]');
    const lista = modal.querySelector('[data-pantalla-dispositivos]');
    const botones = [...modal.querySelectorAll('[data-pantalla-monitor],[data-pantalla-vincular]')];
    const alcance = 'izzy.pantalla.emisor.' + contenido.dataset.ambito;
    const emisor = crypto.randomUUID();
    let vista = window.IzzyVistaClientePendiente;
    let dispositivos = [];
    let dispositivosMostrados = '';
    let temporizador;
    let enviando = false;
    let pendiente = false;
    let ocupado = false;
    let renombrando = 0;
    let versionEstado = 0;
    let cajaDisponible = false;

    function reclamarEmision() {
        if (!document.hidden) {
            try { localStorage.setItem(alcance, emisor); } catch {}
        }
    }

    function puedeEmitir() {
        try { return (localStorage.getItem(alcance) || emisor) === emisor; } catch { return true; }
    }

    async function solicitar(accion, datos = {}) {
        const respuesta = await fetch(base + 'core/pantallaClienteAjax.php', {
            method:'POST',
            headers:{'Content-Type':'application/json','X-Izzy-CSRF':contenido.dataset.csrf},
            signal:accion === 'estado' ? AbortSignal.any([vida.signal, AbortSignal.timeout(6000)]) : AbortSignal.timeout(6000),
            body:JSON.stringify({accion,...datos})
        });
        const resultado = await respuesta.json();
        if (!respuesta.ok || !resultado.ok) {
            throw Object.assign(new Error(resultado.message || 'La pantalla no está disponible.'), {status:respuesta.status});
        }
        return resultado;
    }

    function actualizarDispositivos(nuevos) {
        dispositivos = nuevos;
        const conectado = nuevos.filter(item => Number(item.conectado) === 1).length;
        estado.textContent = conectado
            ? conectado === 1 ? 'Una pantalla conectada.' : conectado + ' pantallas conectadas.'
            : nuevos.length ? 'Esperando conexión con el visor.' : 'Sin pantalla vinculada. Elige cómo conectar el visor.';
        const actual = JSON.stringify(nuevos);
        if (actual === dispositivosMostrados || lista.querySelector('.dropdown.show')) return;
        dispositivosMostrados = actual;
        panelLista.hidden = !nuevos.length;
        lista.replaceChildren(...nuevos.map(item => {
            const fila = document.createElement('li');
            const descripcion = document.createElement('span');
            const tipo = {monitor:'Segundo monitor',remoto:'Dispositivo remoto',anterior:'Pantalla vinculada anteriormente'}[item.tipo];
            const detalle = document.createElement('small');
            detalle.textContent = !item.vinculado ? 'Código pendiente' : Number(item.conectado) ? 'En línea' : 'Sin conexión';
            descripcion.append(item.nombre || (Number(item.id) ? tipo + ' #' + item.id : tipo), detalle);
            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'btn btn-secondary btn-sm';
            quitar.dataset.dispositivo = item.id;
            quitar.innerHTML = '<i class="fas fa-unlink" aria-hidden="true"></i> Desconectar';
            const acciones = document.createElement('div');
            acciones.className = 'dropdown';
            const control = document.createElement('button');
            control.type = 'button';
            control.className = 'btn btn-secondary btn-sm dropdown-toggle';
            control.dataset.toggle = 'dropdown';
            control.setAttribute('aria-haspopup','true');
            control.setAttribute('aria-expanded','false');
            control.innerHTML = '<i class="fas fa-cog" aria-hidden="true"></i> Acciones';
            const menu = document.createElement('div');
            menu.className = 'dropdown-menu dropdown-menu-right acciones-menu';
            quitar.className = 'dropdown-item';
            if (Number(item.id)) {
                const editar = document.createElement('button');
                editar.type = 'button';
                editar.className = 'dropdown-item';
                editar.dataset.renombrar = item.id;
                editar.innerHTML = '<i class="fas fa-edit text-primary" aria-hidden="true"></i> Renombrar';
                menu.append(editar);
            }
            menu.append(quitar);
            acciones.append(control,menu);
            fila.append(descripcion, acciones);
            return fila;
        }));
    }

    async function consultarEstado() {
        const consulta = ++versionEstado;
        const cajaPos = document.querySelector('.izzy-pos-workspace #btn-apertura-caja');
        if (cajaPos && cajaPos.dataset.abierta !== '1') {
            cajaDisponible = false;
            botones.forEach(boton => { boton.disabled = true; });
            if (dispositivos.length) actualizarDispositivos([]);
            estado.textContent = cajaPos.getAttribute('aria-busy') === 'true' ? 'Consultando el estado de caja.'
                : cajaPos.dataset.abierta === '0' ? 'Abre la caja para vincular la pantalla.'
                : 'No se pudo confirmar el estado de caja.';
            return;
        }
        try {
            const resultado = await solicitar('estado');
            if (consulta !== versionEstado) return;
            actualizarDispositivos(resultado.dispositivos);
            cajaDisponible = true;
            botones.forEach(boton => { boton.disabled = ocupado; });
            if (dispositivos.some(item => item.vinculado)) programar(0);
        } catch (error) {
            if (consulta !== versionEstado) return;
            estado.textContent = error.message;
            if ([401,403,409].includes(error.status)) {
                cajaDisponible = false;
                dispositivos = [];
                botones.forEach(boton => { boton.disabled = true; });
            }
        }
    }

    function programar(demora) {
        if (vida.signal.aborted) return;
        clearTimeout(temporizador);
        if (vista && puedeEmitir() && dispositivos.some(item => item.vinculado)) temporizador = setTimeout(publicar, demora);
    }

    async function publicar() {
        if (!puedeEmitir()) return;
        if (enviando) {
            pendiente = true;
            return;
        }
        enviando = true;
        pendiente = false;
        try {
            await solicitar('publicarCaja', {vista});
        } catch (error) {
            if ([401,403,409].includes(error.status)) dispositivos = [];
            if (modal.classList.contains('show')) estado.textContent = error.message;
        } finally {
            enviando = false;
            programar(pendiente ? 120 : 12000);
        }
    }

    window.IzzyPantallaCliente = {
        actualizar(datos) {
            vista = datos;
            reclamarEmision();
            programar(120);
        }
    };

    function modoEdicion(item = null) {
        renombrando = Number(item?.id || 0);
        if (item) nombre.value = item.nombre || '';
        codigo.disabled = Boolean(item);
        modal.querySelector('[data-pantalla-campo-codigo]').style.visibility = item ? 'hidden' : '';
        modal.querySelector('[data-pantalla-titulo]').textContent = item ? 'Renombrar pantalla' : 'Vincular dispositivo';
        modal.querySelector('[data-pantalla-instrucciones]').style.visibility = item ? 'hidden' : '';
        vincular.querySelector('span').textContent = item ? 'Guardar nombre' : 'Vincular';
    }

    formulario.addEventListener('submit', async evento => {
        evento.preventDefault();
        if (ocupado) return;
        ocupado = true;
        vincular.disabled = true;
        try {
            reclamarEmision();
            await solicitar(renombrando ? 'renombrar' : 'aceptar', {id:renombrando,nombre:nombre.value,codigo:codigo.value});
            window.showNotify?.('success','Pantalla de cliente',renombrando ? 'Nombre actualizado.' : 'Pantalla vinculada.');
            formulario.reset();
            modoEdicion();
            await consultarEstado();
        } catch (error) {
            estado.textContent = error.message;
            window.showNotify?.('error','Pantalla de cliente',error.message);
        } finally {
            ocupado = false;
            botones.forEach(boton => { boton.disabled = !cajaDisponible; });
        }
    });

    monitor.addEventListener('click', async () => {
        if (ocupado) return;
        const ventana = window.open('about:blank', '_blank');
        if (!ventana) {
            estado.textContent = 'Permite las ventanas emergentes y vuelve a intentar.';
            return;
        }
        ventana.opener = null;
        ocupado = true;
        monitor.disabled = true;
        try {
            reclamarEmision();
            const resultado = await solicitar('monitor');
            ventana.location.replace(base + 'pantalla-cliente/#' + resultado.token);
            await consultarEstado();
        } catch (error) {
            ventana.close();
            estado.textContent = error.message;
        } finally {
            ocupado = false;
            botones.forEach(boton => { boton.disabled = !cajaDisponible; });
        }
    });

    lista.addEventListener('click', async event => {
        const editar = event.target.closest('[data-renombrar]');
        if (editar) {
            const item = dispositivos.find(pantalla => Number(pantalla.id) === Number(editar.dataset.renombrar));
            if (item) {
                modoEdicion(item);
                nombre.focus();
            }
            return;
        }
        const boton = event.target.closest('[data-dispositivo]');
        if (!boton || boton.disabled) return;
        boton.disabled = true;
        try {
            const confirmado = await swal({title:'¿Desconectar el dispositivo?', text:'El visor dejará de recibir la venta.',icon:'warning',buttons:['Cancelar','Desconectar']});
            if (confirmado) {
                await solicitar('quitar',{id:Number(boton.dataset.dispositivo)});
                await consultarEstado();
                window.showNotify?.('success','Pantalla de cliente','Pantalla desconectada.');
                botones[0].focus();
            }
        } catch (error) {
            estado.textContent = error.message;
        } finally {
            boton.disabled = false;
        }
    });

    document.addEventListener('izzy:estado-caja-pos', consultarEstado, {signal:vida.signal});
    window.addEventListener('focus', () => { reclamarEmision(); consultarEstado(); }, {signal:vida.signal});
    document.addEventListener('visibilitychange',() => {
        if (!document.hidden) { reclamarEmision(); consultarEstado(); }
    }, {signal:vida.signal});
    const control = window.jQuery;
    if (control) control(modal).on('shown.bs.modal',consultarEstado).on('hidden.bs.modal',() => {
        modoEdicion();
        formulario.reset();
    });
    const intervalo = setInterval(() => {
        if (modal.classList.contains('show') || dispositivos.length) consultarEstado();
    },6000);
    activo = {
        modal,
        pendiente: () => ocupado,
        limpiar() {
            vida.abort();
            clearInterval(intervalo);
            clearTimeout(temporizador);
            delete window.IzzyPantallaCliente;
            delete window.IzzyVistaClientePendiente;
        }
    };
    reclamarEmision();
    consultarEstado();
    }
    const ciclos = window.IzzyCiclosVista ??= new Map();
    ciclos.set('pantallaCliente', {pendiente: () => activo?.pendiente()});
    document.addEventListener('izzy:salir-vista', () => {
        if (!activo) return;
        if (activo.modal.closest('#izzy-contenido-parcial')) {
            activo.limpiar();
            activo = undefined;
        } else {
            window.IzzyPantallaCliente?.actualizar(null);
        }
    });
    document.addEventListener('izzy:entrar-vista', montar);
    montar();
})();
