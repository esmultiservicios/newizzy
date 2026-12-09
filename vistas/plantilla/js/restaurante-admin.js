(function ($) {
'use strict';
function iniciarInventario({restPost, escapeHtml, showAlert, showConfirm, setButtonBusy, autorizar = async () => true}) {
  const raiz = document.getElementById('modal-inventario-restaurante');
  if (!raiz) return;
  const pagina = raiz.dataset.pagina === '1';
  let REST_INV_DATA = {productos:[], almacenes:[], saldos:[], almacen_principal_id:0};
  let vistaInventario = pagina ? 'detalle' : 'miniatura';
  let lotesVisibles = [];
  let consultaLotes = 0;
  let paginaStock = 0;
  if (pagina) window.IzzyAdminEditado = () => Boolean(raiz.querySelector('#inv-csv').files.length ||
    raiz.querySelector('#inv-entrada-cantidad').value || raiz.querySelector('#inv-transfer-cantidad').value);

  function rsInvEscape(v){ return escapeHtml(v===null||v===undefined?'':String(v)); }
  function rsInvQty(v){ const n=Number(v||0); return Number.isFinite(n)?n.toLocaleString('es-HN',{maximumFractionDigits:6}):'0'; }

  function rsInvSetOptions(select, rows, valueKey, labelFn, allLabel){
    if(!select) return;
    const actual=String(select.value||'');
    let html=allLabel!==undefined?`<option value="0">${rsInvEscape(allLabel)}</option>`:'<option value=""></option>';
    html+=(rows||[]).map(r=>`<option value="${rsInvEscape(r[valueKey])}">${rsInvEscape(labelFn(r))}</option>`).join('');
    select.innerHTML=html;
    if(actual && Array.from(select.options).some(o=>o.value===actual)) select.value=actual;
  }

  function poblarSelectsInventarioRestaurante(){
    const productos=(REST_INV_DATA.productos||[]).filter(p=>Number(p.combo_id||0)<=0);
    const almacenes=REST_INV_DATA.almacenes||[];
    const pLabel=p=>`${p.nombre}${p.medida?' · '+p.medida:''}`;
    const aLabel=a=>a.nombre||`Almacén #${a.almacen_id}`;
    ['inv-entrada-producto','inv-transfer-producto','inv-lotes-producto'].forEach(id=>rsInvSetOptions(document.getElementById(id),productos,'productos_id',pLabel));
    ['inv-importar-almacen','inv-entrada-almacen','inv-transfer-origen','inv-transfer-destino'].forEach(id=>rsInvSetOptions(document.getElementById(id),almacenes,'almacen_id',aLabel));
    rsInvSetOptions(document.getElementById('inv-filtro-almacen'),almacenes,'almacen_id',aLabel,'Todos los almacenes');
    rsInvSetOptions(document.getElementById('inv-lotes-almacen'),almacenes,'almacen_id',aLabel,'Todos los almacenes');

    const principal=String(Number(REST_INV_DATA.almacen_principal_id||0)||'');
    const firstProduct=productos[0] ? String(productos[0].productos_id) : '';
    ['inv-entrada-producto','inv-transfer-producto','inv-lotes-producto'].forEach(id=>{ const el=document.getElementById(id); if(el&&!el.value&&firstProduct) el.value=firstProduct; });
    ['inv-entrada-almacen','inv-transfer-origen'].forEach(id=>{ const el=document.getElementById(id); if(el&&!el.value&&principal) el.value=principal; });
    const destino=document.getElementById('inv-transfer-destino');
    const origen=document.getElementById('inv-transfer-origen');
    if(destino&&!destino.value&&almacenes.length>1){ const other=almacenes.find(a=>String(a.almacen_id)!==String(origen&&origen.value||principal)); if(other) destino.value=String(other.almacen_id); }
  }

  function inventarioFiltrado() {
    const term=String((document.getElementById('inv-buscar')||{}).value||'').trim().toLowerCase();
    const almacen=Number((document.getElementById('inv-filtro-almacen')||{}).value||0);
    const saldos=new Map();
    for (const movimiento of REST_INV_DATA.saldos || []) {
      if (almacen > 0 && Number(movimiento.almacen_id) !== almacen) continue;
      const grupo = saldos.get(movimiento.productos_id) || [];
      grupo.push(movimiento); saldos.set(movimiento.productos_id,grupo);
    }
    const lotes=new Map(), alerta=raiz.querySelector('#inv-vencimiento')?.value;
    for (const l of REST_INV_DATA.detalle_lotes || []) {
      if ((almacen>0 && Number(l.almacen_id)!==almacen) || (alerta && l.alerta!==alerta)) continue;
      const id=Number(l.productos_id);
      if (!lotes.has(id)) lotes.set(id,[]);
      lotes.get(id).push(l);
    }
    const rows=(REST_INV_DATA.productos||[]).filter(p=>{
      if (alerta && !lotes.has(p.productos_id)) return false;
      if(term && ![p.nombre,p.codigo,p.categoria,...(lotes.get(p.productos_id)||[]).map(l=>l.numero_lote)].some(v=>String(v||'').toLowerCase().includes(term))) return false;
      if (pagina) {
        const categoria=raiz.querySelector('#inv-categoria').value;
        if (categoria && categoria!==p.categoria) return false;
        const saldo=(saldos.get(p.productos_id)||[]).reduce((s,m)=>s+m.saldo,0);
        if (raiz.querySelector('#inv-bajo').checked && (p.combo_id || !(p.minimo>0 && saldo<=p.minimo))) return false;
      }
      return almacen<=0 || saldos.has(p.productos_id);
    });
    return rows.map(p=>({p,stock:saldos.get(p.productos_id)||[],lotes:lotes.get(p.productos_id)||[]}));
  }

  function renderInventarioRestaurante(){
    const box=document.getElementById('inv-resumen'); if(!box) return;
    let rows = inventarioFiltrado();
    if (pagina) {
      let costo=0,venta=0;
      const categorias=new Map();
      for (const {p,stock} of rows) {
        if (p.combo_id) continue;
        const unidades=stock.reduce((s,m)=>s+m.saldo,0),importe=unidades*p.costo;
        costo+=importe;venta+=unidades*p.precio;
        const nombre=p.categoria || 'Sin categoría';
        categorias.set(nombre,(categorias.get(nombre)||0)+importe);
      }
      const moneda=v=>v.toLocaleString('es-HN',{style:'currency',currency:'HNL'});
      raiz.querySelector('[data-valoracion]').innerHTML='<article><h2><i class="fas fa-coins"></i> Valoración de la selección</h2><strong>'+moneda(costo)+'</strong><p>Costo según precio de compra actual</p><p>Venta estimada · '+moneda(venta)+'</p><p>Margen estimado · '+moneda(venta-costo)+(venta>0?' ('+((venta-costo)*100/venta).toFixed(1)+' %)':'')+'</p></article><article><h2><i class="fas fa-chart-bar"></i> Valor por categoría</h2>'+
        [...categorias].sort((a,b)=>b[1]-a[1]).map(([nombre,valor])=>'<div>'+rsInvEscape(nombre)+' · '+moneda(valor)+'<progress max="'+Math.max(1,costo,valor)+'" value="'+Math.max(0,valor)+'"></progress></div>').join('')+'</article>';
      const limite = document.getElementById('inv-por-pagina');
      const porPagina = Number(limite.value) || Math.max(1,rows.length);
      paginaStock = Math.min(paginaStock,Math.max(0,Math.ceil(rows.length/porPagina)-1));
      const inicio = paginaStock*porPagina;
      const fin = Math.min(rows.length,inicio+porPagina);
      limite.querySelector('option[value="0"]').textContent = 'Todos ('+rows.length+')';
      document.getElementById('inv-registros').textContent=rows.length ? (inicio+1)+'–'+fin+' de '+rows.length : '0 registros';
      document.getElementById('inv-pagina-anterior').disabled = paginaStock === 0;
      document.getElementById('inv-pagina-siguiente').disabled = fin >= rows.length;
      rows=rows.slice(inicio,fin);
    }
    box.classList.toggle('inventory-summary-grid',vistaInventario === 'miniatura');
    if(!rows.length){ box.innerHTML='<div class="inventory-empty"><i class="fas fa-box-open"></i><strong>Sin existencias</strong><span>No hay productos que coincidan con los filtros.</span></div>'; return; }
    function miniatura(p) {
      const archivo = p.file_name ? raiz.closest('[data-base]')?.dataset.base + 'vistas/plantilla/img/products/' + encodeURIComponent(p.file_name) : '';
      return pagina && archivo ? `<button class="btn iv-trigger pos-gestion-foto" type="button" title="Ampliar imagen" aria-label="Ampliar imagen de ${rsInvEscape(p.nombre)}" data-iv-src="${rsInvEscape(archivo)}" data-iv-title="${rsInvEscape(p.nombre)}"><img loading="lazy" src="${rsInvEscape(archivo)}" alt=""></button>` : '';
    }
    if (vistaInventario === 'detalle') {
      const filas = rows.map(({p,stock,lotes})=>{
        const detalle=lotes.map(l=>'<div class="inv-lote-linea"><strong>'+rsInvEscape(l.numero_lote)+'</strong> · '+rsInvQty(l.cantidad)+' · '+rsInvEscape(l.almacen || '—')+
          '<br>'+rsInvEscape(l.fecha_vencimiento || 'Sin vencimiento')+' <span class="badge badge-'+({activo:'success',por_vencer:'warning',vencidos:'danger'}[l.alerta])+'">'+
          ({activo:'Activo',por_vencer:'Por vencer',vencidos:'Vencido'}[l.alerta])+'</span></div>').join('');
        const total = stock.reduce((s,f)=>s+f.saldo,0);
        const bajo = p.minimo > 0 && total <= p.minimo;
        return `<tr><th scope="row"><div class="d-flex align-items-center" style="gap:.5rem">${miniatura(p)}${rsInvEscape(p.nombre)}</div></th><td>${rsInvEscape(p.codigo)}</td><td>${rsInvEscape(p.categoria || 'Sin categoría')}</td><td>${rsInvQty(total)} ${rsInvEscape(p.medida)} ${bajo?'<span class="badge badge-warning">Stock bajo</span>':''}</td><td>${rsInvEscape(stock.map(x=>x.almacen_nombre).join(', ')||'—')}</td><td>L ${Number(p.costo).toFixed(2)}</td><td>L ${Number(p.precio).toFixed(2)}</td><td>${detalle}<button type="button" class="btn btn-info btn-sm" data-inv-detalle="${Number(p.productos_id)}"><i class="fas fa-boxes" aria-hidden="true"></i> Lotes</button></td></tr>`;
      });
      box.innerHTML = '<div class="table-responsive"><table class="table pos-admin-tabla"><thead><tr><th scope="col">Producto</th><th scope="col">Código</th><th scope="col">Categoría</th><th scope="col">Existencia</th><th scope="col">Almacén</th><th scope="col">Costo</th><th scope="col">Precio</th><th scope="col">Lotes</th></tr></thead><tbody>'+filas.join('')+'</tbody></table></div>';
      return;
    }
    box.innerHTML=rows.map(({p,stock})=>{
      const stockHtml=stock.length?stock.map(x=>`<div class="inventory-stock-row"><span><i class="fas fa-warehouse"></i> ${rsInvEscape(x.almacen_nombre||'Almacén')}</span><strong>${rsInvQty(x.saldo)} ${rsInvEscape(p.medida||'Und')}</strong></div>`).join(''):'<div class="inventory-stock-row"><span>Sin movimientos</span><strong>0</strong></div>';
      const imagen = miniatura(p);
      const ficha = pagina ? `<small>${rsInvEscape([p.codigo,p.categoria].filter(Boolean).join(' · '))}</small><small>Costo L ${Number(p.costo).toFixed(2)} · Precio L ${Number(p.precio).toFixed(2)}</small>` : '';
      return `<article class="inventory-summary-card"><div class="inventory-summary-head">${imagen}<strong>${rsInvEscape(p.nombre)}</strong>${Number(p.combo_id||0)>0?'<span class="inventory-combo-badge"><i class="fas fa-layer-group"></i> Combo</span>':''}</div>${ficha}${stockHtml}</article>`;
    }).join('');
  }

  async function cargarInventarioRestauranteUI(){
    const box=document.getElementById('inv-resumen'); if(box) box.innerHTML='<div class="inventory-empty"><i class="fas fa-spinner fa-spin"></i><span>Cargando inventario…</span></div>';
    try{
      const d=await restPost('loadInventarioRestaurante',{administracion:pagina?1:0});
      if(!d||d.status!==true) throw new Error((d&&d.message)||'No se pudo cargar el inventario.');
      REST_INV_DATA=d;
      if (pagina) {
        const categorias=[...new Set(d.productos.map(p=>p.categoria).filter(Boolean))].sort();
        const categoria=raiz.querySelector('#inv-categoria'),previa=categoria.value;
        categoria.replaceChildren(new Option('Todas las categorías',''),...categorias.map(c=>new Option(c,c)));
        if (categorias.includes(previa)) categoria.value=previa;
        $(categoria).trigger('change.select2');
        const saldos = new Map();
        for (const movimiento of d.saldos) saldos.set(movimiento.productos_id,(saldos.get(movimiento.productos_id)||0)+movimiento.saldo);
        const stock = d.productos.filter(p=>!p.combo_id);
        const valor = stock.reduce((total,p)=>total+(saldos.get(p.productos_id)||0)*p.costo,0);
        const bajos = stock.filter(p=>p.minimo>0 && (saldos.get(p.productos_id)||0)<=p.minimo).length;
        const info = d.lotes_resumen || {};
        raiz.querySelector('#inv-buscar').placeholder='Buscar producto, código, categoría o lote';
        raiz.querySelector('[data-inv-alertas]').innerHTML=[
          ['bajo','exclamation-triangle',bajos+' con stock bajo'],
          ['por_vencer','calendar-alt',info.por_vencer+(info.por_vencer===1?' lote':' lotes')+' por vencer en los próximos 7 días'],
          ['vencidos','calendar-times',info.vencidos+(info.vencidos===1?' lote vencido':' lotes vencidos')],
          ['','eraser','Limpiar filtros']
        ].map(([clave,icono,texto])=>'<button type="button" class="btn" data-alerta="'+clave+'"><i class="fas fa-'+icono+'"></i> '+texto+'</button>').join('');
        const kpis = [['Valor del inventario','L '+valor.toFixed(2),'coins'],['Productos',stock.length,'boxes'],['Stock bajo',bajos,'exclamation-triangle'],['Lotes activos',info.activos || 0,'box'],['Por vencer / vencidos',(info.por_vencer || 0)+' / '+(info.vencidos || 0),'calendar']];
        raiz.querySelector('[data-inventario-indicadores]').innerHTML = kpis.map(([nombre,valor,icono])=>`<div class="pos-gestion-tarjeta"><i class="fas fa-${icono} text-primary" aria-hidden="true"></i><span>${nombre}</span><strong>${valor}</strong></div>`).join('');
      }
      poblarSelectsInventarioRestaurante();
      renderInventarioRestaurante();
      cargarLotesInventarioRestaurante();
    }catch(error){
      if(box) box.innerHTML='<div class="inventory-empty"><i class="fas fa-triangle-exclamation"></i><span>No se pudo cargar el inventario.</span></div>';
      showAlert('error','Inventario',error.message||'No se pudo cargar el inventario.');
    }
  }

  function seleccionarTabInventarioRestaurante(tab){
    document.querySelectorAll('#modal-inventario-restaurante .inventory-tab').forEach(b=>b.classList.toggle('active',b.dataset.invTab===tab));
    document.querySelectorAll('#modal-inventario-restaurante .inventory-pane').forEach(p=>p.classList.toggle('active',p.dataset.invPane===tab));
    if(tab==='lotes') cargarLotesInventarioRestaurante();
  }

  async function cargarLotesInventarioRestaurante(){
    const box=document.getElementById('inv-lotes-list'); if(!box) return;
    const producto=Number((document.getElementById('inv-lotes-producto')||{}).value||0);
    const almacen=Number((document.getElementById('inv-lotes-almacen')||{}).value||0);
    const solicitud = ++consultaLotes;
    lotesVisibles = [];
    if(producto<=0){ box.innerHTML='<div class="inventory-empty"><span>Seleccione un producto para consultar lotes.</span></div>'; return; }
    box.innerHTML='<div class="inventory-empty"><i class="fas fa-spinner fa-spin"></i><span>Cargando lotes…</span></div>';
    try{
      const d=await restPost('loadLotesInventario',{productos_id:producto,almacen_id:almacen});
      if (solicitud !== consultaLotes) return;
      if(!d||d.status!==true) throw new Error((d&&d.message)||'No se pudieron cargar los lotes.');
      lotesVisibles=d.lotes||[];
      pintarLotesInventario();
    }catch(error){ if(solicitud === consultaLotes){box.innerHTML='<div class="inventory-empty"><span>No se pudieron cargar los lotes.</span></div>'; showAlert('error','Lotes',error.message||'No se pudieron cargar los lotes.');} }
  }
  function lotesFiltrados() {
      const filtro = document.getElementById('inv-lotes-estado')?.value;
      return lotesVisibles.filter(l => !filtro || (filtro === 'vencido' ? Boolean(l.vencido) :
        filtro === 'porvencer' ? l.dias_vencimiento != null && l.dias_vencimiento >= 0 && l.dias_vencimiento <= 7 : !l.vencido));
  }
  function pintarLotesInventario() {
      const box = document.getElementById('inv-lotes-list');
      const lotes = lotesFiltrados();
      if(!lotes.length){ box.innerHTML='<div class="inventory-empty"><span>Este producto no tiene lotes para el filtro actual.</span></div>'; return; }
      box.innerHTML=lotes.map(l=>`<article class="inventory-lot-row ${Number(l.vencido||0)===1?'is-expired':''}"><div><strong>${rsInvEscape(l.numero_lote||('Lote #'+l.lote_id))}</strong><small>${rsInvEscape(l.almacen_nombre||'Almacén')}</small></div><div><strong>${rsInvQty(l.cantidad)}</strong><small>Existencia</small></div><div><strong>${rsInvEscape(l.fecha_vencimiento||'Sin vencimiento')}</strong><small>Vencimiento</small></div><div><strong>${Number(l.vencido||0)===1?'Vencido':rsInvEscape(l.estado||'Activo')}</strong></div></article>`).join('');
  }

  $(document).off('click.restInv','#btn-gestionar-inventario').on('click.restInv','#btn-gestionar-inventario',function(){
    $('#modal-inventario-restaurante').show();
    if (new URLSearchParams(location.search).get('stock') === 'bajo') {
      raiz.querySelector('#inv-bajo').checked = true;
    }
    seleccionarTabInventarioRestaurante('existencias');
    cargarInventarioRestauranteUI();
  });
  $(document).off('click.restInvTab','#modal-inventario-restaurante .inventory-tab').on('click.restInvTab','#modal-inventario-restaurante .inventory-tab',function(){ seleccionarTabInventarioRestaurante(String($(this).data('inv-tab')||'existencias')); });
  const reiniciarPaginacion = () => {paginaStock = 0;renderInventarioRestaurante();};
  $(document).off('input.restInv','#inv-buscar').on('input.restInv','#inv-buscar',reiniciarPaginacion);
  $(document).off('change.restInv','#inv-filtro-almacen').on('change.restInv','#inv-filtro-almacen',reiniciarPaginacion);
  $(document).off('change.restInv','#inv-lotes-producto,#inv-lotes-almacen').on('change.restInv','#inv-lotes-producto,#inv-lotes-almacen',cargarLotesInventarioRestaurante);
  $(document).off('click.restInv','#btn-inv-refrescar').on('click.restInv','#btn-inv-refrescar',cargarInventarioRestauranteUI);

  $(document).off('click.restInv','#btn-inv-registrar-entrada').on('click.restInv','#btn-inv-registrar-entrada',async function(){
    const payload={
      productos_id:Number($('#inv-entrada-producto').val()||0), almacen_id:Number($('#inv-entrada-almacen').val()||0),
      cantidad:String($('#inv-entrada-cantidad').val()||''), fecha_vencimiento:String($('#inv-entrada-vencimiento').val()||''),
      numero_lote:String($('#inv-entrada-lote').val()||''),
      comentario:String($('#inv-entrada-comentario').val()||'').trim()
    };
    if(payload.productos_id<=0||payload.almacen_id<=0||payload.cantidad<=0){ showAlert('warning','Inventario','Seleccione producto, almacén y una cantidad mayor que cero.'); return; }
    if (!await autorizar('Registrar entrada')) return;
    const btn=this; setButtonBusy(btn,true,'Guardando');
    try{ const d=await restPost('registrarEntradaInventario',payload); if(!d||d.status!==true) throw new Error((d&&d.message)||'No se pudo registrar la entrada.'); $('#inv-entrada-cantidad').val(''); showAlert('success','Entrada registrada',d.message||'Entrada registrada correctamente.'); await cargarInventarioRestauranteUI(); }
    catch(error){ showAlert('error','Inventario',error.message||'No se pudo registrar la entrada.'); }
    finally{ setButtonBusy(btn,false); }
  });

  $(document).off('click.restInv','#btn-inv-transferir').on('click.restInv','#btn-inv-transferir',async function(){
    const payload={
      productos_id:Number($('#inv-transfer-producto').val()||0), almacen_origen_id:Number($('#inv-transfer-origen').val()||0),
      almacen_destino_id:Number($('#inv-transfer-destino').val()||0), cantidad:String($('#inv-transfer-cantidad').val()||''),
      usar_destino_predeterminado:$('#inv-transfer-default').prop('checked')?1:0, comentario:String($('#inv-transfer-comentario').val()||'').trim()
    };
    if(payload.productos_id<=0||payload.almacen_origen_id<=0||payload.almacen_destino_id<=0||payload.cantidad<=0){ showAlert('warning','Inventario','Complete producto, origen, destino y cantidad.'); return; }
    if(payload.almacen_origen_id===payload.almacen_destino_id){ showAlert('warning','Inventario','El almacén de origen y destino deben ser diferentes.'); return; }
    if (!await autorizar('Transferir inventario')) return;
    const btn=this;
    showConfirm('Transferir inventario',`¿Desea transferir ${rsInvQty(payload.cantidad)} unidad(es) entre almacenes?`,async function(){
      setButtonBusy(btn,true,'Transfiriendo');
      try{ const d=await restPost('transferirInventario',payload); if(!d||d.status!==true) throw new Error((d&&d.message)||'No se pudo realizar la transferencia.'); $('#inv-transfer-cantidad').val(''); showAlert('success','Transferencia registrada',d.message||'Transferencia realizada correctamente.'); await cargarInventarioRestauranteUI(); }
      catch(error){ showAlert('error','Inventario',error.message||'No se pudo realizar la transferencia.'); }
      finally{ setButtonBusy(btn,false); }
    });
  });


  if (raiz.dataset.pagina === '1') {
    raiz.addEventListener('click',event=>{
      const vista = event.target.closest('[data-inv-vista]');
      if (vista) {
        vistaInventario = vista.dataset.invVista;
        raiz.querySelectorAll('[data-inv-vista]').forEach(control=>control.setAttribute('aria-pressed',String(control===vista)));
        renderInventarioRestaurante();
      }
      const detalle = event.target.closest('[data-inv-detalle]');
      if (detalle) {
        const select = document.getElementById('inv-lotes-producto');
        select.value = detalle.dataset.invDetalle;
        $(select).trigger('change.select2');
        seleccionarTabInventarioRestaurante('lotes');
      }
    });
    $(raiz).on('change','#inv-categoria,#inv-bajo,#inv-vencimiento',reiniciarPaginacion)
      .on('click','[data-alerta]',function(){
        const clave=this.dataset.alerta;
        raiz.querySelector('#inv-buscar').value='';
        raiz.querySelector('#inv-bajo').checked=clave==='bajo';
        $('#inv-categoria').val('').trigger('change.select2');
        $('#inv-filtro-almacen').val('0').trigger('change.select2');
        $('#inv-vencimiento').val(clave==='bajo'?'':clave).trigger('change.select2');
        reiniciarPaginacion();
      });
    raiz.querySelector('#inv-importar').addEventListener('click',async function(){
      const input=raiz.querySelector('#inv-csv'),archivo=input.files[0],almacen=raiz.querySelector('#inv-importar-almacen').value;
      if (!almacen || !archivo || archivo.size>262144) return showAlert('warning','Importar lotes','Seleccione almacén y un CSV de hasta 256 KB.');
      setButtonBusy(this,true);
      try {
        if (!await autorizar('Importar lotes')) return;
        if (!await swal({title:'¿Registrar estas entradas?',text:archivo.name,icon:'warning',buttons:['Cancelar','Importar']})) return;
        const resultado=await restPost('importarLotes',{csv:await archivo.text(),almacen_id:almacen,csrf:this.dataset.csrf});
        if (!resultado.status) throw Error(resultado.message);
        input.value='';
        showAlert('success','Importación',resultado.message);
        await cargarInventarioRestauranteUI();
      } catch(error){showAlert('error','Importación',error.message);}
      finally {setButtonBusy(this,false);}
    });
    $('#inv-lotes-estado').on('change',pintarLotesInventario);
    $('#inv-por-pagina').on('change',reiniciarPaginacion);
    document.getElementById('inv-pagina-anterior').addEventListener('click',()=>{if(paginaStock>0) --paginaStock;renderInventarioRestaurante();});
    document.getElementById('inv-pagina-siguiente').addEventListener('click',()=>{++paginaStock;renderInventarioRestaurante();});
    document.getElementById('inv-exportar-existencias').addEventListener('click',()=>{
      const datos = inventarioFiltrado().map(({p,stock,lotes})=>[p.codigo,p.nombre,p.categoria,stock.reduce((s,a)=>s+a.saldo,0),p.medida,p.costo,p.precio,
        lotes.map(l=>[l.numero_lote,l.almacen,l.cantidad,l.fecha_vencimiento || 'Sin vencimiento'].join(' · ')).join(' | ')]);
      window.izzyExportarCsv?.('existencias.csv',[['Código','Producto','Categoría','Saldo','Medida','Costo unitario','Precio unitario','Lotes de la selección'],...datos]);
    });
    document.getElementById('inv-exportar-lotes').addEventListener('click',()=>{
      const datos = lotesFiltrados().map(l=>[l.numero_lote,l.cantidad,l.fecha_ingreso,l.fecha_vencimiento,l.almacen_nombre,l.vencido?'Vencido':l.estado]);
      window.izzyExportarCsv?.('lotes.csv',[['Lote','Cantidad','Ingreso','Vencimiento','Almacén','Estado'],...datos]);
    });
    if (new URLSearchParams(location.search).get('stock') === 'bajo') {
      raiz.querySelector('#inv-bajo').checked = true;
    }
    seleccionarTabInventarioRestaurante('existencias');
    cargarInventarioRestauranteUI();
  }
}

function iniciarEditorRecetas({restPost, rsFacturaMoney, cargarProductos = () => {}}) {
    const dialogo = document.getElementById('rs-recetas');
    if (!dialogo) return;
    const campo = id => document.getElementById(id);
    const boton = selector => dialogo.querySelector(selector);
    const formulario = campo('rs-receta-form');
    const estado = campo('rs-receta-estado');
    const producto = campo('rs-receta-producto');
    const modo = campo('rs-receta-modo');
    const filas = campo('rs-receta-insumos');
    const historial = campo('rs-historial-produccion');
    const puedeEditar = dialogo.dataset.editar === '1';
    const puedeProducir = dialogo.dataset.producir === '1';
    let catalogos = null;
    let receta = null;
    let versionReceta = 0;
    let lectura = 0;
    let ocupado = false;
    let editado = false;
    if (dialogo.closest('[data-pos-administracion]')) window.IzzyAdminEditado = () => editado;
    let solicitudProduccion = null;
    const pagina = dialogo.dataset.pagina === '1';
    let seccion = 'recetas';
    const listado = document.getElementById('pos-produccion-listado');
    const directorio = document.querySelector('[data-recetas-directorio]');
    const base = document.querySelector('[data-pos-administracion]')?.dataset.base;
    let paginaDirectorio = 0;

    function fotoReceta(dato) {
      const btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'btn iv-trigger pos-gestion-foto';
      btn.dataset.ivSrc = base + 'vistas/plantilla/img/products/' + encodeURIComponent(dato.file_name);
      btn.dataset.ivTitle = dato.nombre; btn.dataset.ivDetail = dato.categoria || '';
      btn.title = 'Ampliar imagen'; btn.setAttribute('aria-label','Ampliar imagen de '+dato.nombre);
      const img = document.createElement('img'); img.alt = ''; img.loading = 'lazy'; img.src = btn.dataset.ivSrc;
      btn.append(img); return btn;
    }
    function renderDirectorio() {
      if (!directorio || !catalogos) return;
      const termino = campo('pos-recetas-buscar').value.trim().toLocaleLowerCase();
      const filtro = campo('pos-recetas-filtro').value;
      const datos = catalogos.productos.filter(item =>
        (!filtro || Boolean(item.receta_modo) === (filtro === 'si')) && [item.nombre,item.barCode,item.categoria].some(v=>String(v || '').toLocaleLowerCase().includes(termino)));
      const listado = directorio.querySelector('[data-recetas-productos]'); listado.replaceChildren();
      const tamanio = 8;
      paginaDirectorio = Math.min(paginaDirectorio, Math.max(0, Math.ceil(datos.length/tamanio)-1));
      const inicio = paginaDirectorio*tamanio;
      const fin = Math.min(inicio+tamanio,datos.length);
      directorio.querySelector('[data-recetas-contador]').textContent = datos.length ? (inicio+1)+'–'+fin+' de '+datos.length : '0 productos';
      directorio.querySelector('[data-recetas-anterior]').disabled = paginaDirectorio === 0;
      directorio.querySelector('[data-recetas-siguiente]').disabled = fin >= datos.length;
      for (const item of datos.slice(inicio,fin)) {
        const fila = document.createElement('article'); fila.className='pos-gestion-registro';
        if (item.file_name) fila.append(fotoReceta(item));
        const btn = document.createElement('button'); btn.type = 'button'; btn.className='btn pos-gestion-seleccion';
        btn.textContent = item.nombre;
        const detalle = document.createElement('small'); detalle.textContent = [item.barCode,item.receta_modo ? 'Con receta' : 'Sin receta'].filter(Boolean).join(' · ');
        btn.append(detalle); btn.setAttribute('aria-pressed',String(String(item.productos_id) === producto.value));
        btn.addEventListener('click',() => {producto.value=String(item.productos_id);$(producto).trigger('change');});
        fila.append(btn); listado.append(fila);
      }
      if (!datos.length) listado.textContent = 'Sin productos que coincidan con los filtros.';
    }
    function renderFicha(ficha,estimacion) {
      const encabezado = boton('[data-recetas-ficha]');
      if (!encabezado) return;
      encabezado.replaceChildren();
      if (!ficha) return;
      if (ficha.file_name) encabezado.append(fotoReceta(ficha));
      const detalle = document.createElement('div');
      const titulo = document.createElement('h2'); titulo.textContent = ficha.nombre;
      const meta = document.createElement('p'); meta.textContent = [ficha.barCode,ficha.categoria].filter(Boolean).join(' · ');
      detalle.append(titulo,meta);
      if (estimacion && Number(receta?.rendimiento) > 0 && estimacion.costo != null) {
        const costo = Number(estimacion.costo) / Number(receta.rendimiento);
        const precio = Number(ficha.precio_venta);
        const cifras = document.createElement('strong'); cifras.textContent = 'Costo por unidad ' + rsFacturaMoney(costo) + ' · Rendimiento '+receta.rendimiento + (precio > 0 ? ' · Margen ' + ((precio-costo)/precio*100).toFixed(1)+' %' : '');
        detalle.append(cifras);
      }
      encabezado.append(detalle);
    }

    function informar(texto, error = false) {
      estado.textContent = texto;
      estado.toggleAttribute('data-error', error);
      const estadoOrden = boton('[data-produccion-estado]');
      if (estadoOrden && campo('rs-produccion-dialogo').classList.contains('show')) {
        estadoOrden.textContent = texto;
        estadoOrden.toggleAttribute('data-error', error);
      }
    }

    function mostrarAcciones() {
      const edicion = !pagina || seccion === 'recetas';
      boton('[data-receta-editar]').hidden = !edicion || !puedeEditar || !producto.value;
      boton('[data-receta-guardar]').hidden = !edicion || !puedeEditar || !producto.value;
      boton('[data-receta-retirar]').hidden = !edicion || !puedeEditar || !receta;
      boton('[data-receta-produccion]').hidden = (pagina && seccion !== 'ordenes') || !puedeProducir || receta?.modo !== 'produccion' || modo.value !== 'produccion';
      if (pagina) {
        boton('[data-receta-duplicar]').hidden = !edicion || !puedeEditar || !receta;
        if (catalogos && receta) cargarOpciones(campo('rs-receta-destino'),catalogos.productos.filter(p=>!p.receta_modo && String(p.productos_id)!==producto.value),'productos_id','Selecciona el producto de destino');
      }
    }

    async function refrescarHistorial() {
      const id = producto.value;
      const lista = historial.querySelector('ul');
      if (!historial.open || !id || !puedeProducir) return;
      function pintar(textos) {
        if (id !== producto.value) return;
        lista.replaceChildren(...textos.map(texto => {
          const fila = document.createElement('li');
          fila.className = 'list-group-item';
          fila.textContent = texto;
          return fila;
        }));
      }
      try {
        const resultado = await restPost('historialProduccionRestaurante',{productos_id:id});
        if (!resultado?.status) throw new Error(resultado?.message);
        pintar(resultado.lotes.length ? resultado.lotes.map(lote =>
          (lote.numero_lote || 'Producción #' + lote.produccion_id) + ' · ' + lote.fecha_registro + ' · ' +
          Number(lote.cantidad) + ' obtenidas · ' + rsFacturaMoney(lote.costo) + ' · ' +
          Number(lote.rendimiento).toFixed(2) + '% de rendimiento' +
          (lote.merma === null ? '' : ' · Merma ' + Number(lote.merma) + ' kg')
        ) : ['Todavía no hay lotes registrados.']);
      } catch (error) {
        pintar([error.message || 'No se pudo cargar la producción.']);
      }
    }
    historial.addEventListener('toggle',refrescarHistorial);

    function cargarOpciones(select, lista, clave, textoInicial) {
      select.replaceChildren(new Option(textoInicial, ''));
      for (const dato of lista) select.add(new Option(dato.nombre, dato[clave]));
      $(select).trigger('change.select2');
    }

    function filaIngrediente(insumo = {}) {
      const contenedor = document.createElement('div');
      contenedor.className = 'rs-receta-campos rs-receta-linea';

      function control(texto, nombre, elemento) {
        const etiqueta = document.createElement('label');
        etiqueta.append(texto, elemento);
        elemento.dataset.campo = nombre;
        if (elemento.type !== 'checkbox') elemento.classList.add('form-control');
        contenedor.append(etiqueta);
        return elemento;
      }

      function opciones(texto, nombre, lista, clave, actual) {
        const select = control(texto, nombre, document.createElement('select'));
        cargarOpciones(select, lista, clave, 'Selecciona');
        select.value = actual ?? '';
        return select;
      }

      function cantidad(texto, nombre, valor, paso) {
        const input = document.createElement('input');
        input.type = 'number';
        input.min = nombre === 'cantidad' ? paso : '0';
        input.step = paso;
        input.value = valor ?? '';
        return control(texto, nombre, input);
      }

      const candidatos = catalogos.productos.filter(p => String(p.productos_id) !== producto.value);
      const ingrediente = opciones('Ingrediente', 'productos_id', candidatos, 'productos_id', insumo.productos_id);
      ingrediente.required = true;
      const medida = opciones('Unidad', 'medida_id', catalogos.medidas, 'medida_id', insumo.medida_id);
      medida.required = true;
      const subreceta = control('Abastecimiento', 'subreceta_id', document.createElement('select'));

      function mostrarSubreceta(idHistorico) {
        const seleccion = candidatos.find(p => String(p.productos_id) === ingrediente.value);
        subreceta.replaceChildren(new Option('Usar inventario del ingrediente', ''));
        if (idHistorico && String(idHistorico) !== String(seleccion?.receta_id)) {
          subreceta.add(new Option('Preparar con la versión guardada', idHistorico));
        }
        if (seleccion?.receta_modo === 'preparacion') {
          subreceta.add(new Option('Preparar con la versión vigente', seleccion.receta_id));
        }
        subreceta.value = idHistorico || '';
        $(subreceta).trigger('change.select2');
        subreceta.closest('label').hidden = subreceta.options.length < 2;
      }

      mostrarSubreceta(insumo.subreceta_id);
      const miniatura = document.createElement('div');
      if (pagina) contenedor.prepend(miniatura);
      function actualizarMiniatura() {
        const ingredienteActual = candidatos.find(p => String(p.productos_id) === ingrediente.value);
        if (!pagina) return;
        miniatura.replaceChildren();
        if (ingredienteActual?.file_name) miniatura.append(fotoReceta(ingredienteActual));
        if (ingredienteActual) {
          const costo = document.createElement('small'); costo.textContent = 'Costo de compra ' + rsFacturaMoney(ingredienteActual.precio_compra);
          miniatura.append(costo);
        }
      }
      actualizarMiniatura();
      $(ingrediente).on('change', () => {
        const seleccion = candidatos.find(p => String(p.productos_id) === ingrediente.value);
        medida.value = seleccion?.medida_id ?? '';
        $(medida).trigger('change.select2');
        mostrarSubreceta();
        actualizarMiniatura();
        editado = true;
      });
      cantidad('Cantidad por tanda', 'cantidad', insumo.cantidad, '0.000001').required = true;
      const tipo = control('Tipo', 'tipo', document.createElement('select'));
      tipo.dataset.noEmptyOption = '1';
      tipo.add(new Option('Ingrediente base', 'base'));
      tipo.add(new Option('Extra', 'extra'));
      tipo.add(new Option('Sustitución', 'sustitucion'));
      tipo.value = insumo.tipo || 'base';
      const sustitucion = opciones('Sustituye a', 'sustituye_id', candidatos, 'productos_id', insumo.sustituye_id);
      const adicional = cantidad('Precio adicional (L)', 'adicional', insumo.adicional ?? '0.00', '0.01');
      const casilla = document.createElement('input');
      casilla.type = 'checkbox';
      casilla.checked = Number(insumo.removible) === 1;
      control('Se puede retirar', 'removible', casilla);

      function opcionesPorTipo() {
        const produccion = modo.value === 'produccion';
        tipo.disabled = produccion;
        if (produccion) tipo.value = 'base';
        $(tipo).trigger('change.select2');
        sustitucion.closest('label').hidden = tipo.value !== 'sustitucion';
        adicional.closest('label').hidden = tipo.value === 'base';
        casilla.closest('label').hidden = produccion || tipo.value !== 'base';
        sustitucion.required = tipo.value === 'sustitucion';
      }
      $(tipo).on('change', () => { opcionesPorTipo(); editado = true; });
      contenedor.addEventListener('izzy:modo-receta', opcionesPorTipo);
      opcionesPorTipo();

      const quitar = document.createElement('button');
      quitar.type = 'button';
      quitar.className = 'btn btn-danger btn-sm';
      quitar.innerHTML = '<i class="fas fa-trash" aria-hidden="true"></i> Quitar ingrediente';
      quitar.addEventListener('click', () => {
        $(contenedor).find('select.select2-hidden-accessible').select2('destroy');
        contenedor.remove();
        editado = true;
      });
      contenedor.append(quitar);
      return contenedor;
    }

    async function cargarReceta() {
      const id = producto.value;
      const solicitud = ++lectura;
      receta = null;
      versionReceta = 0;
      historial.open = false;
      historial.querySelector('ul').replaceChildren();
      filas.replaceChildren();
      renderFicha(null);
      mostrarAcciones();
      if (!id) { informar('Selecciona un producto.'); return; }
      informar('Consultando receta…');
      try {
        const ficha = catalogos.productos.find(p => String(p.productos_id) === id);
        const datos = {productos_id:id, resumen:1};
        if (ficha?.receta_modo === 'produccion' && ficha.almacen_id) datos.almacen_id = ficha.almacen_id;
        const respuesta = await restPost('loadRecetaRestaurante', datos);
        if (lectura !== solicitud) return;
        if (!respuesta?.status) throw Error(respuesta?.message || 'No se pudo consultar la receta.');
        receta = respuesta.receta;
        versionReceta = Number(receta?.version ?? respuesta.version ?? 0);
        modo.value = receta?.modo || 'preparacion';
        campo('rs-receta-armar-venta').checked = Number(receta?.armar_al_vender) === 1;
        campo('rs-receta-armado-opcion').hidden = modo.value !== 'produccion';
        $(modo).trigger('change.select2');
        campo('rs-receta-rendimiento').value = receta?.rendimiento ?? '1';
        for (const insumo of receta?.insumos || []) filas.append(filaIngrediente(insumo));
        campo('rs-produccion-almacen').value = ficha?.almacen_id ?? '';
        $(campo('rs-produccion-almacen')).trigger('change.select2');
        const estimacion = respuesta.estimacion;
        renderFicha(ficha,estimacion);
        renderDirectorio();
        let resumen = '';
        if (estimacion?.advertencia) resumen = ' · ' + estimacion.advertencia;
        else if (estimacion) resumen = ' · Costo estimado por tanda L ' + Number(estimacion.costo).toFixed(2) +
          ' · Tandas disponibles ' + Number(estimacion.tandas);
        informar(receta ? 'Versión ' + receta.version + resumen : 'Este producto aún no tiene receta.');
        editado = false;
        mostrarAcciones();
        if (pagina && seccion === 'ordenes' && receta?.modo === 'produccion') {
          historial.open = true;
          refrescarHistorial();
        }
      } catch (error) {
        if (lectura === solicitud) informar(error.message, true);
      }
    }

    function cerrar() {
      if (ocupado) return;
      if (!editado) { dialogo.close(); return; }
      swal({title:'¿Descartar los cambios?',icon:'warning',buttons:['Continuar editando','Descartar']})
        .then(acepta => { if (acepta) dialogo.close(); });
    }

    function leerInsumos() {
      return Array.from(filas.children, fila => {
        const datos = Object.fromEntries(Array.from(fila.querySelectorAll('[data-campo]'), campo =>
          [campo.dataset.campo, campo.type === 'checkbox' ? Number(campo.checked) : campo.value]));
        if (datos.tipo === 'base') datos.adicional = '0';
        return datos;
      });
    }

    async function guardar(accion, datos, mensaje) {
      if (ocupado) return null;
      ocupado = true;
      const botones = Array.from(dialogo.querySelectorAll('button:not(:disabled)'));
      const controles = Array.from(dialogo.querySelectorAll('select:not(:disabled), input:not(:disabled)'));
      for (const elemento of [...botones,...controles]) elemento.disabled = true;
      informar('Guardando…');
      try {
        const respuesta = await restPost(accion, { csrf: dialogo.dataset.csrf, datos: JSON.stringify(datos) });
        if (!respuesta?.status) throw Error(respuesta?.message || 'No se pudo completar la operación.');
        editado = false;
        informar(mensaje(respuesta));
        return respuesta;
      } catch (error) {
        informar(error.message, true);
        return null;
      } finally {
        for (const elemento of [...botones,...controles]) elemento.disabled = false;
        ocupado = false;
      }
    }

    const abiertaVista = () => pagina || dialogo.open;
    async function actualizarCatalogo() {
      if (!pagina) return;
      try {
        const datos = await restPost('loadEditorRecetas');
        if (datos.status) catalogos = datos;
      } catch (error) { informar('No se pudo actualizar el listado. Vuelve a abrir la sección.', true); }
    }
    function cambiarSeccion(nueva) {
      seccion = nueva;
      const esLista = nueva === 'insumos' || nueva === 'terminados';
      dialogo.hidden = esLista;
      if (directorio) directorio.hidden = nueva !== 'recetas';
      if (listado) listado.hidden = !esLista;
      document.querySelectorAll('[data-produccion-seccion]').forEach(boton => {
        boton.setAttribute('aria-pressed', String(boton.dataset.produccionSeccion === nueva));
      });
      if (esLista) {
        const titulo = document.createElement('h2');
        titulo.textContent = nueva === 'insumos' ? 'Materias primas' : 'Productos terminados';
        const filasStock = document.createElement('ul');
        filasStock.className = 'list-group';
        const existencias = (catalogos?.productos || []).filter(p => nueva === 'insumos'
          ? Boolean(Number(p.es_insumo)) || Number(p.restaurante) !== 1
          : p.receta_modo === 'produccion');
        for (const dato of existencias) {
          const fila = document.createElement('li');
          fila.className = 'list-group-item';
          const unidad = catalogos.medidas.find(medida => Number(medida.medida_id) === Number(dato.medida_id));
          const nombre = document.createElement('strong'); nombre.textContent = dato.nombre;
          const ficha = document.createElement('div'); ficha.append(nombre);
          const detalle = document.createElement('small'); detalle.textContent =
            [dato.barCode,dato.categoria,Number(dato.existencia).toLocaleString('es-HN') + ' ' + (unidad?.nombre || ''),
            nueva === 'insumos' ? 'Costo unitario '+rsFacturaMoney(dato.precio_compra) : 'Precio de venta '+rsFacturaMoney(dato.precio_venta)].filter(Boolean).join(' · ');
          ficha.append(detalle);
          if (dato.file_name) fila.append(fotoReceta(dato));
          fila.append(ficha);
          filasStock.append(fila);
        }
        if (!existencias.length) {
          const fila = document.createElement('li');
          fila.className = 'list-group-item';
          fila.textContent = catalogos ? 'Sin productos en esta sección.' : 'Cargando productos…';
          filasStock.append(fila);
        }
        listado.replaceChildren(titulo, filasStock);
      } else if (catalogos) {
        const anterior = producto.value;
        const opciones = catalogos.productos.filter(p => nueva === 'ordenes' || !puedeEditar
          ? p.receta_modo === 'produccion' : true);
        cargarOpciones(producto, opciones, 'productos_id', 'Selecciona un producto');
        producto.value = anterior;
        $(producto).trigger('change.select2');
        cargarReceta();
      }
      mostrarAcciones();
    }
    async function iniciar() {
      if (!pagina && dialogo.open) return;
      receta = null;
      filas.replaceChildren();
      producto.replaceChildren();
      mostrarAcciones();
      informar('Cargando productos…');
      if (!pagina) dialogo.showModal();
      const abierta = ++lectura;
      try {
        catalogos = await restPost('loadEditorRecetas');
        if (!abiertaVista() || abierta !== lectura) return;
        if (!catalogos?.status) throw Error(catalogos?.message || 'No se pudo abrir el editor.');
        cargarOpciones(producto, catalogos.productos.filter(p => puedeEditar || p.receta_modo === 'produccion'), 'productos_id', 'Selecciona un producto');
        cargarOpciones(campo('rs-produccion-almacen'), catalogos.almacenes, 'almacen_id', 'Selecciona un almacén');
        renderDirectorio();
        if (pagina && seccion !== 'recetas') cambiarSeccion(seccion);
        informar('Selecciona un producto.');
        if (matchMedia('(pointer:fine)').matches) producto.focus();
      } catch (error) {
        if (abiertaVista()) informar(error.message, true);
      }
    }
    campo('rs-abrir-recetas')?.addEventListener('click', iniciar);
    if (pagina) iniciar();
    if (pagina) {
      const reiniciar = () => {paginaDirectorio = 0;renderDirectorio();};
      campo('pos-recetas-buscar').addEventListener('input',reiniciar);
      campo('pos-recetas-filtro').addEventListener('change',reiniciar);
      directorio.querySelector('[data-recetas-anterior]').addEventListener('click',()=>{if(paginaDirectorio>0)--paginaDirectorio;renderDirectorio();});
      directorio.querySelector('[data-recetas-siguiente]').addEventListener('click',()=>{++paginaDirectorio;renderDirectorio();});
      document.querySelectorAll('[data-produccion-seccion]').forEach(control => {
        control.addEventListener('click', async () => {
          const nueva = control.dataset.produccionSeccion;
          if (ocupado || nueva === seccion) return;
          if (editado && !await swal({title:'¿Descartar los cambios?',icon:'warning',buttons:['Continuar editando','Descartar']})) return;
          editado = false;
          if (nueva === 'insumos' || nueva === 'terminados' || nueva === 'ordenes') await actualizarCatalogo();
          cambiarSeccion(nueva);
        });
      });
    }

    producto.addEventListener('focus', () => { producto.dataset.anterior = producto.value; });
    $(producto).on('change', async () => {
      if (editado) {
        const seleccionado = producto.value;
        const acepta = await swal({title:'¿Descartar los cambios de esta receta?',icon:'warning',buttons:['Continuar editando','Descartar']});
        producto.value = acepta ? seleccionado : (producto.dataset.anterior || '');
        $(producto).trigger('change.select2');
        if (!acepta) return;
      }
      producto.dataset.anterior = producto.value;
      cargarReceta();
    });
    $(modo).on('change', () => {
      campo('rs-receta-armado-opcion').hidden = modo.value !== 'produccion';
      for (const fila of filas.children) fila.dispatchEvent(new Event('izzy:modo-receta'));
      mostrarAcciones();
    });
    formulario.addEventListener('input', evento => {
      if (evento.target !== producto) editado = true;
    });
    dialogo.addEventListener('cancel', evento => { evento.preventDefault(); cerrar(); });
    dialogo.addEventListener('close', () => { ++lectura; editado = false; });
    for (const botonCerrar of dialogo.querySelectorAll('[data-receta-cerrar]')) botonCerrar.addEventListener('click', cerrar);
    boton('[data-receta-agregar]').addEventListener('click', () => { filas.append(filaIngrediente()); editado = true; });
    boton('[data-receta-copiar]')?.addEventListener('click',async () => {
      const destino = campo('rs-receta-destino').value;
      if (!destino || !receta || ocupado) return;
      if (!await swal({title:'¿Duplicar la composición en el producto seleccionado?',icon:'warning',buttons:['Cancelar','Duplicar']})) return;
      try {
        const actual = await restPost('loadRecetaRestaurante',{productos_id:destino});
        if (!actual.status || actual.receta) throw Error(actual.message || 'El producto de destino ya tiene receta.');
        const guardada = await guardar('saveRecetaRestaurante',{productos_id:destino,modo:receta.modo,version:actual.version,
          armar_al_vender:Number(receta.armar_al_vender) === 1,
          rendimiento:receta.rendimiento,insumos:receta.insumos},()=>'Receta duplicada.');
        if (guardada) {await actualizarCatalogo();renderDirectorio();mostrarAcciones();}
      } catch (error) {informar(error.message,true);}
    });
    formulario.addEventListener('submit', async evento => {
      evento.preventDefault();
      if (!puedeEditar || !producto.value || ocupado) return;
      const datos = { productos_id:producto.value, modo:modo.value, version:versionReceta,
        armar_al_vender:modo.value === 'produccion' && campo('rs-receta-armar-venta').checked,
        rendimiento:campo('rs-receta-rendimiento').value, insumos:leerInsumos() };
      const guardada = await guardar('saveRecetaRestaurante', datos, r => 'Versión ' + r.version + ' guardada.');
      if (guardada) {
        await cargarReceta();
        cargarProductos();
      }
    });
    boton('[data-receta-retirar]').addEventListener('click', async () => {
      if (!puedeEditar || !receta || ocupado) return;
      if (!await swal({title:'¿Retirar la receta?',text:'Se conserva el historial de ventas y lotes.',icon:'warning',buttons:['Cancelar','Retirar']})) return;
      const retirada = await guardar('retirarRecetaRestaurante', {productos_id:producto.value, version:versionReceta},
        () => 'Receta retirada.');
      if (retirada) {
        await cargarReceta();
        cargarProductos();
      }
    });
    boton('[data-receta-producir]').addEventListener('click', async () => {
      if (!puedeProducir || receta?.modo !== 'produccion' || ocupado) return;
      const almacen = campo('rs-produccion-almacen').value;
      const cantidad = campo('rs-produccion-cantidad').value;
      const tandas = campo('rs-produccion-tandas').value;
      if (!almacen || !(Number(cantidad) > 0) || !(Number(tandas) > 0)) {
        informar('Selecciona un almacén e indica la cantidad obtenida y las tandas.', true);
        return;
      }
      if (!solicitudProduccion) solicitudProduccion = crypto.randomUUID();
      const resultado = await guardar('confirmarProduccionRestaurante', {
        productos_id:producto.value, receta_id:receta.receta_id, almacen_id:almacen, cantidad, tandas,
        numero_lote:campo('rs-produccion-lote').value, peso_inicial:campo('rs-produccion-peso-inicial').value,
        peso_final:campo('rs-produccion-peso-final').value, operacion:solicitudProduccion
      }, r => 'Producción ' + r.produccion_id + ' registrada. Costo L ' + Number(r.costo).toFixed(2) + '.');
      if (!resultado) return;
      solicitudProduccion = null;
      if (pagina) {
        $(campo('rs-produccion-dialogo')).modal('hide');
        window.showNotify?.('success','Producción',estado.textContent);
      }
      refrescarHistorial();
      for (const id of ['cantidad','lote','peso-inicial','peso-final']) campo('rs-produccion-' + id).value = '';
    });
  }


function iniciarClientes(raiz, restPost, showAlert, autorizar) {
    const lista = document.getElementById('pos-cliente-lista');
    const filtro = document.getElementById('pos-cliente-buscar');
    const estado = document.getElementById('pos-clientes-estado');
    const dialogo = document.getElementById('modal-nuevo-cliente');
    const formulario = document.getElementById('form-nuevo-cliente');
    const editar = raiz.dataset.editarCliente === '1';
    const campos = {id:'cli-id',nombre:'cli-nombre',rtn:'cli-rtn',localidad:'cli-localidad',telefono:'cli-telefono',correo:'cli-correo'};
    let filas = [];
    let guardando = false;

    function abrir(control, fila) {
        formulario.reset();
        for (const [clave,id] of Object.entries(campos)) {
            const valor = clave === 'id' ? fila?.clientes_id : clave === 'rtn' ? fila?.identificacion : fila?.[clave];
            document.getElementById(id).value = valor ?? '';
        }
        dialogo.querySelector('.modal-title span').textContent = fila ? 'Editar cliente' : 'Nuevo cliente';
        $(dialogo).modal({backdrop:'static',keyboard:true,show:false}).modal('show',control);
        $(formulario).trigger('izzy:form-baseline');
    }
    function opcion(etiqueta, clase, callback) {
        const control = document.createElement('button');
        control.type = 'button';
        control.className = 'dropdown-item';
        const icono = document.createElement('i');
        icono.className = clase;
        icono.setAttribute('aria-hidden','true');
        control.append(icono,etiqueta);
        control.addEventListener('click', async () => { if (await autorizar(control.textContent.trim())) callback(control); });
        return control;
    }
    async function eliminar(fila) {
        if (!await swal({title:'¿Eliminar cliente?',text:fila.nombre,icon:'warning',buttons:['Cancelar','Eliminar'],dangerMode:true})) return;
        try {
            const resultado = await restPost('deleteClienteBasico',{clientes_id:fila.clientes_id,csrf:raiz.dataset.clientesCsrf});
            if (resultado.status !== 'success') throw Error(resultado.message || 'El cliente no se pudo eliminar.');
            showAlert('success','Clientes',resultado.message);
            await cargar();
        } catch (error) {showAlert('error','Clientes',error.message);}
    }
    function render() {
        const consulta = filtro.value.trim().toLocaleLowerCase('es-HN');
        const encontrados = filas.filter(fila => (fila.nombre+' '+fila.identificacion).toLocaleLowerCase('es-HN').includes(consulta));
        lista.replaceChildren(...encontrados.map(fila => {
            const renglon = document.createElement('tr');
            for (const dato of [fila.nombre,fila.identificacion,fila.correo || fila.telefono]) renglon.insertCell().textContent = dato || '—';
            const acciones = renglon.insertCell();
            if (!editar || Number(fila.clientes_id) === 1) {acciones.textContent = '—';return renglon;}
            const grupo = document.createElement('div');
            grupo.className = 'dropdown';
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'btn btn-secondary btn-sm dropdown-toggle';
            boton.dataset.toggle = 'dropdown';
            boton.setAttribute('aria-expanded','false');
            boton.innerHTML = '<i class="fas fa-cog" aria-hidden="true"></i> Acciones';
            const menu = document.createElement('div');
            menu.className = 'dropdown-menu dropdown-menu-right acciones-menu';
            menu.append(opcion('Editar','fas fa-pen text-primary',() => abrir(boton,fila)),
                opcion('Eliminar','fas fa-trash text-danger',() => eliminar(fila)));
            grupo.append(boton,menu);
            acciones.append(grupo);
            return renglon;
        }));
        estado.textContent = encontrados.length ? encontrados.length + ' clientes' : 'Sin clientes para esta búsqueda.';
    }
    async function cargar() {
        estado.textContent = 'Consultando clientes…';
        try {
            const datos = await restPost('loadClientesAdministracion');
            if (!datos.status) throw Error(datos.message || 'No se pudieron consultar los clientes.');
            filas = datos.clientes;
            render();
        } catch (error) {estado.textContent = error.message;}
    }

    filtro.addEventListener('input',render);
    document.getElementById('pos-cliente-nuevo')?.addEventListener('click',async evento => {
        const control = evento.currentTarget;
        if (await autorizar(control.textContent.trim())) abrir(control);
    });
    if (formulario) {
        $(dialogo).on('shown.bs.modal', () => {
            if (matchMedia('(pointer:fine)').matches) document.getElementById('cli-nombre').focus();
        });
        formulario.addEventListener('submit', async evento => {
            evento.preventDefault();
            if (guardando || !formulario.reportValidity()) return;
            guardando = true;
            const valores = Object.fromEntries(Object.entries(campos).map(([clave,id])=>[clave,document.getElementById(id).value.trim()]));
            try {
                if (!await swal({title:valores.id ? '¿Guardar cambios?' : '¿Registrar cliente?',text:valores.nombre,icon:'warning',buttons:['Cancelar','Guardar']})) return;
                const datos = await restPost(valores.id ? 'updateClienteBasico' : 'saveClienteBasico',
                    {...valores,clientes_id:valores.id,estado:1});
                if (!datos.status) throw Error(datos.message || 'No se pudo guardar el cliente.');
                $(formulario).trigger('izzy:form-baseline');
                $(dialogo).modal('hide');
                showAlert('success','Clientes','Cliente guardado.');
                await cargar();
            } catch (error) {showAlert('error','Clientes',error.message);}
            finally {guardando = false;}
        });
    }
    cargar();
}

function montarAdministracion() {
    const raiz = document.querySelector('[data-pos-administracion]');
    if (!raiz) return;
    const ciclo = new AbortController();
    let escrituras = 0;
    window.IzzyAdminPendiente = () => escrituras > 0;
    document.addEventListener('izzy:salir-vista',()=>ciclo.abort(),{once:true});
    const restPost = async (action, datos = {}) => {
        const escritura = !action.startsWith('load');
        if (escritura) escrituras++;
        try {
        const respuesta = await fetch(raiz.dataset.base+'core/facturasRestaurante/facturasRestauranteAjax.php', {
            method:'POST', body:new URLSearchParams({action,...datos}),signal:escritura ? undefined : AbortSignal.any([ciclo.signal,AbortSignal.timeout(12000)])
        });
        return await respuesta.json();
        } finally {if (escritura) escrituras--;}
    };
    const showAlert = (tipo,titulo,mensaje) => window.showNotify?.(tipo,titulo,mensaje);
    let validando = false;
    async function autorizar(accion) {
        if (validando) return false;
        validando = true;
        try {
            const respuesta = await restPost('loadConfiguracionOperacion');
            if (!respuesta.status) throw Error(respuesta.message || 'No se pudo verificar la configuración.');
            if (Number(respuesta.config?.solicitar_clave_gestion) !== 1) return true;
            if (typeof window.validarAdminSistema !== 'function') throw Error('No está disponible la validación administrativa.');
            return await new Promise(resolve => window.validarAdminSistema(acepta => {
                const modal = $('#modalAutenticacionAdminSistema');
                if (acepta && modal.data('bs.modal')?._isTransitioning) {
                    modal.one('hidden.bs.modal',() => queueMicrotask(() => resolve(true)));
                } else resolve(Boolean(acepta));
            },{modulo:'POS',accion}));
        } catch (error) {
            showAlert('error','Validación administrativa',error.message);
            return false;
        } finally {
            validando = false;
        }
    }
    const showConfirm = (titulo,texto,callback) => swal({title:titulo,text:texto,icon:'warning',buttons:['Cancelar','Confirmar']}).then(ok => {if(ok)callback();});
    const setButtonBusy = (boton,espera) => {boton.disabled = espera;boton.setAttribute('aria-busy',String(espera));};
    const escapeHtml = valor => String(valor).replace(/[&<>"']/g, signo => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[signo]);
    const rsFacturaMoney = valor => Number(valor).toLocaleString('es-HN',{style:'currency',currency:'HNL'});
    if (raiz.dataset.posAdministracion === 'produccion') iniciarEditorRecetas({restPost,rsFacturaMoney});
    if (raiz.dataset.posAdministracion === 'inventario') iniciarInventario({restPost,escapeHtml,showAlert,showConfirm,setButtonBusy,autorizar});
    if (raiz.dataset.posAdministracion === 'clientes') iniciarClientes(raiz,restPost,showAlert,autorizar);
}
document.addEventListener('DOMContentLoaded', montarAdministracion);
document.addEventListener('izzy:entrar-vista', montarAdministracion);
document.addEventListener('izzy:salir-vista', () => {
    delete window.IzzyAdminEditado;
    delete window.IzzyAdminPendiente;
    $(document).off('.restInv .restInvTab');
    $('[data-pos-administracion] select.select2-hidden-accessible').select2('destroy');
});

window.IzzyRestauranteAdmin = {iniciarInventario, iniciarEditorRecetas};
})(jQuery);
