'use strict';
const $ = id => document.getElementById(id);
const base = document.body.dataset.base;
const codigo = location.hash.slice(1);
const carrito = new Map();
const favoritos = new Set();
const moneda = valor => 'L ' + Number(valor).toLocaleString('es-HN', {minimumFractionDigits:2, maximumFractionDigits:2});
let datos, solicitud, enviando = false;

async function consultar(entrada) {
    const respuesta = await fetch('api.php', {
        method:'POST', credentials:'omit',
        headers:{'Content-Type':'application/json','X-Izzy-Menu':'1'},
        body:JSON.stringify({codigo,...entrada})
    });
    const resultado = await respuesta.json();
    if (!respuesta.ok || !resultado.ok) throw new Error(resultado.mensaje || 'No se pudo acceder al menú.');
    return resultado;
}

function nodo(tipo,texto,clase) {
    const elemento = document.createElement(tipo);
    if (texto) elemento.textContent = texto;
    if (clase) elemento.className = clase;
    return elemento;
}

function foto(producto) {
    const alternativa = nodo('span','','sin-foto');
    alternativa.append(nodo('i','','fas fa-utensils'));
    alternativa.setAttribute('aria-hidden','true');
    if (!producto.file_name || /^(image_preview|sin[_-]imagen|no[_-]image)\./i.test(producto.file_name)) return alternativa;
    const imagen = nodo('img');
    imagen.alt = '';
    imagen.loading = 'lazy';
    imagen.addEventListener('error',()=>imagen.replaceWith(alternativa),{once:true});
    imagen.src = base + 'vistas/plantilla/img/products/' + encodeURIComponent(producto.file_name);
    return imagen;
}

function redondear(valor) { return Math.round((valor + Number.EPSILON) * 100) / 100; }

function importe({producto,cantidad}) {
    const principal = producto.precio_venta * cantidad;
    if (Number(producto.isv_venta) !== 1) return principal;
    const tipo = Number(producto.isv2) === 1 ? 2 : 1;
    return principal + redondear(principal * (datos.isv.find(t=>t.id===tipo)?.valor || 0) / 100);
}

function resumen() {
    const items = Array.from(carrito.values());
    const unidades = items.reduce((s,i)=>s+i.cantidad,0);
    const total = items.reduce((s,i)=>s+importe(i),0);
    $('cantidad').textContent = unidades + (unidades === 1 ? ' producto' : ' productos');
    $('total').textContent = 'Total: ' + moneda(total);
    $('pedido-total').textContent = 'Total: ' + moneda(total);
    $('enviar').disabled = enviando || !unidades;
}

function renderizar() {
    const termino = $('buscar').value.trim().toLocaleLowerCase();
    const categoria = $('categoria').value;
    const visibles = datos.productos.filter(p=>
        (!categoria || Number(categoria) === p.categoria_id)
        && (p.nombre+' '+(p.descripcion || '')).toLocaleLowerCase().includes(termino));
    $('categorias').querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.value === categoria)));
    $('productos').replaceChildren(...visibles.map(p=>{
        const tarjeta = nodo('article','','producto');
        const acciones = nodo('div','','compra');
        const agregar = nodo('button','Agregar');
        agregar.type = 'button';
        agregar.setAttribute('aria-label','Agregar '+p.nombre);
        agregar.prepend(nodo('i','','fas fa-cart-plus mr-1'), ' ');
        agregar.addEventListener('click',()=>{
            if (enviando) return;
            const anterior = carrito.get(p.productos_id)?.cantidad || 0;
            if ((!anterior && carrito.size >= 25) || anterior >= 50) {
                $('estado').textContent = 'Puedes agregar hasta 25 productos distintos y 50 unidades de cada uno.';
                return;
            }
            carrito.set(p.productos_id,{producto:p,cantidad:anterior+1});
            solicitud = null;
            resumen();
        });
        acciones.append(nodo('strong',moneda(p.precio_venta)),agregar);
        const imagen=nodo('div','','producto-visual');
        const marcar=nodo('button','','favorito');
        marcar.type='button';
        const estadoFavorito=()=>{
            const activo=favoritos.has(p.productos_id);
            marcar.setAttribute('aria-pressed',String(activo));
            marcar.setAttribute('aria-label',(activo?'Quitar de favoritos: ':'Agregar a favoritos: ')+p.nombre);
            marcar.title=marcar.getAttribute('aria-label');
            marcar.replaceChildren(nodo('i','',activo?'fas fa-heart':'far fa-heart'));
        };
        marcar.addEventListener('click',()=>{
            if (favoritos.has(p.productos_id)) favoritos.delete(p.productos_id);
            else favoritos.add(p.productos_id);
            estadoFavorito();
        });
        estadoFavorito();
        imagen.append(foto(p),marcar);
        tarjeta.append(imagen,nodo('h2',p.nombre),nodo('p',p.descripcion),acciones);
        return tarjeta;
    }));
    $('sin-resultados').hidden = visibles.length > 0;
}

function lineas() {
    $('lineas').replaceChildren(...Array.from(carrito.values(),({producto,cantidad})=>{
        const linea = nodo('div','','linea');
        const entrada = nodo('input');
        entrada.type='number'; entrada.min='1'; entrada.max='50'; entrada.value=cantidad;
        entrada.setAttribute('aria-label','Cantidad de '+producto.nombre);
        entrada.addEventListener('change',()=>{
            const item=carrito.get(producto.productos_id);
            item.cantidad=Math.max(1,Math.min(50,Math.trunc(Number(entrada.value)||1)));
            entrada.value=item.cantidad;
            solicitud=null;
            resumen();
        });
        const quitar=nodo('button'); quitar.type='button'; quitar.title='Quitar '+producto.nombre;
        quitar.setAttribute('aria-label',quitar.title);
        quitar.append(nodo('i','','fas fa-trash'));
        quitar.addEventListener('click',()=>{carrito.delete(producto.productos_id); solicitud=null; lineas(); resumen();});
        linea.append(nodo('strong',producto.nombre),entrada,quitar);
        return linea;
    }));
}

$('ver-pedido').addEventListener('click',()=>{
    lineas();
    $('pedido-estado').textContent='';
    $('pedido').showModal();
});
$('pedido').querySelector('[data-cerrar]').addEventListener('click',()=>{if(!enviando)$('pedido').close();});
$('pedido').addEventListener('cancel',e=>{if(enviando)e.preventDefault();});
$('mesa').addEventListener('change',()=>{solicitud=null;});
$('notas').addEventListener('input',()=>{solicitud=null;});
$('form-pedido').addEventListener('submit',async e=>{
    e.preventDefault();
    if (enviando || !carrito.size) return;
    if (!$('mesa').value) {
        $('pedido-estado').textContent='Selecciona la mesa antes de enviar.';
        return;
    }
    enviando=true;
    solicitud ||= crypto.randomUUID();
    const campos=$('form-pedido').querySelectorAll('input,textarea,button');
    campos.forEach(c=>c.disabled=true);
    $('pedido-estado').textContent='Enviando pedido…';
    try {
        await consultar({accion:'enviar',solicitud,mesa:Number($('mesa').value),observaciones:$('notas').value,
            items:Array.from(carrito.values(),({producto,cantidad})=>({productos_id:producto.productos_id,precio:producto.precio_venta,cantidad}))});
        carrito.clear();
        solicitud=null;
        $('notas').value='';
        $('pedido').close();
        $('estado').textContent='Pedido recibido. El restaurante lo atenderá.';
    } catch (error) {
        $('pedido-estado').textContent=error.message;
    } finally {
        enviando=false;
        campos.forEach(c=>c.disabled=false);
        resumen();
    }
});

consultar({accion:'catalogo'}).then(menu=>{
    datos=menu;
    $('empresa').textContent=menu.empresa;
    $('empresa-pie').textContent=menu.empresa;
    $('mesa').add(new Option('Seleccionar mesa',''));
    menu.mesas.forEach(m=>$('mesa').add(new Option(m.numero,m.mesa_id)));
    if (menu.individual && menu.mesas.length) {
        $('mesa').value=menu.mesas[0].mesa_id;
        $('mesa-individual').textContent='Mesa '+menu.mesas[0].numero;
        document.querySelector('[data-mesa-individual]').hidden=false;
    } else {
        $('selector-mesa').hidden=false;
    }
    const categorias=new Map([['','Todas las categorías']]);
    menu.productos.forEach(p=>categorias.set(String(p.categoria_id),p.categoria_nombre || 'Sin categoría'));
    categorias.forEach((nombre,id)=>{
        $('categoria').add(new Option(nombre,id));
        const boton=nodo('button',id?nombre:'Todos'); boton.type='button'; boton.value=id;
        boton.prepend(nodo('i','',id?(/bebida|refresco|café/i.test(nombre)?'fas fa-glass-water':'fas fa-utensils'):'fas fa-th-large'));
        boton.addEventListener('click',()=>{$('categoria').value=id;renderizar();});
        $('categorias').append(boton);
    });
    $('buscar').addEventListener('input',renderizar);
    $('categoria').addEventListener('change',renderizar);
    $('estado').textContent='';
    $('catalogo').hidden=false; $('barra').hidden=false;
    renderizar(); resumen();
}).catch(error=>{$('estado').textContent=error.message;});
