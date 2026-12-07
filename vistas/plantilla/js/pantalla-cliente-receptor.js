(() => {
    'use strict';
    let token = location.hash.slice(1);
    const estado = document.getElementById('pantalla-estado');
    const venta = document.getElementById('pantalla-venta');
    const productos = document.getElementById('pantalla-productos');
    const formulario = document.getElementById('pantalla-vinculacion');
    const codigo = document.getElementById('pantalla-codigo');
    let espera = false;
    let consulta;
    const clave = 'izzy.pantalla.visor';
    const moneda = new Intl.NumberFormat('es-HN', {style:'currency', currency:'HNL'});
    const cantidad = new Intl.NumberFormat('es-HN', {maximumFractionDigits:6});
    let vistaAnterior = '';

    function mostrar(vista, mensaje = 'Esperando productos de la caja…') {
        estado.textContent = mensaje;
        venta.hidden = !vista?.productos?.length;
        const representacion = JSON.stringify(vista);
        if (representacion === vistaAnterior) return;
        vistaAnterior = representacion;
        const filas = (vista?.productos || []).map(producto => {
            const fila = document.createElement('tr');
            const nombre = document.createElement('th');
            nombre.scope = 'row';
            nombre.textContent = producto.nombre;
            fila.append(nombre);
            for (const texto of [cantidad.format(producto.cantidad), moneda.format(producto.descuento), moneda.format(producto.importe)]) {
                fila.insertCell().textContent = texto;
            }
            return fila;
        });
        productos.replaceChildren(...filas);
        for (const campo of ['subtotal','descuento','isv15','isv18','total']) {
            document.getElementById('pantalla-' + campo).textContent = vista ? moneda.format(vista[campo]) : '';
        }
    }

    async function consultar() {
        let demora = 1500;
        try {
            const respuesta = await fetch('../core/pantallaClienteAjax.php', {
                credentials: 'omit',
                headers: {'X-Izzy-Pantalla': token, ...(espera ? {'X-Izzy-Espera':'1'} : {})},
                signal: AbortSignal.timeout(5000)
            });
            const datos = await respuesta.json();
            if (respuesta.status === 410) {
                mostrar(null, datos.message);
                try { sessionStorage.removeItem(clave); } catch {}
                formulario.hidden = false;
                codigo.value = '';
                codigo.hidden = true;
                espera = false;
                token = '';
                return;
            }
            if (!respuesta.ok || !datos.ok) throw new Error();
            if (datos.pendiente) {
                consulta = setTimeout(consultar, 1800);
                return;
            }
            espera = false;
            formulario.hidden = true;
            try { sessionStorage.setItem(clave, token); } catch {}
            mostrar(datos.vista, datos.vista?.productos?.length ? 'Caja conectada' : undefined);
        } catch {
            mostrar(null, 'Reconectando con la caja…');
            demora = 5000;
        }
        consulta = setTimeout(consultar, demora);
    }

    function conectar(valor) {
        clearTimeout(consulta);
        token = valor;
        formulario.hidden = true;
        try { sessionStorage.setItem(clave, token); } catch {}
        if (location.hash) history.replaceState(history.state, '', location.pathname);
        consultar();
    }

    formulario.addEventListener('submit', async event => {
        event.preventDefault();
        const boton = formulario.querySelector('button');
        if (boton.disabled) return;
        boton.disabled = true;
        try {
            const respuesta = await fetch('../core/pantallaClienteAjax.php', {
                method:'POST', credentials:'omit', headers:{'X-Izzy-Solicitud':'1'},
                signal:AbortSignal.timeout(6000)
            });
            const datos = await respuesta.json();
            if (!respuesta.ok || !datos.ok) throw new Error(datos.message || 'No se pudo vincular la pantalla.');
            clearTimeout(consulta);
            codigo.value = datos.codigo;
            codigo.hidden = false;
            token = datos.token;
            espera = true;
            mostrar(null, 'Código válido durante cinco minutos. Esperando autorización de la caja…');
            consultar();
        } catch (error) {
            mostrar(null, error.message);

        } finally {
            boton.disabled = false;
        }
    });

    try { token ||= sessionStorage.getItem(clave) || ''; } catch {}
    if (/^[a-f0-9]{64}$/.test(token)) conectar(token);
    else {
        formulario.hidden = false;
        mostrar(null, 'Vincula este dispositivo con la caja.');
    }
})();
