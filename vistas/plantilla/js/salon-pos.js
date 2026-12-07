(() => {
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const money = n => Number(n).toLocaleString('es-HN',{style:'currency',currency:'HNL'});
  const option = (v,t=v) => '<option value="'+esc(v)+'">'+esc(t)+'</option>';
  function iniciar() {
    const root = document.querySelector('[data-salon]');
    if (!root) return;
    const mesas = root.dataset.salon === 'mesas';
    const q = s => root.querySelector(s);
    const filtro = n => q('.salon-directorio [name="'+n+'"]');
    const dialog = q('.modal'), form = q('form'), body = q('.modal-body');
    const status = q('[role=status]');
    const cycle = new AbortController();
    let rows=[],page=0,tiles=mesas,request=0,busy=false,action='',selected,dirty=false;
    const title = r => mesas?'Mesa '+r.numero:'Comanda #'+r.id;
    const notify = (msg,type='error') => window.showNotify(type,mesas?'Mesas':'Comandas',msg);
    const zones = r => mesas?[r.ubicacion]:(r.estacion || '').split(',');
    const fields = r => mesas ? {'Salón':r.ubicacion,'Capacidad':r.capacidad,'Reserva':r.reserva?.cliente_nombre,'Hora':r.reserva?.hora_reserva}
        : {'Fecha':r.fecha,'Cliente':r.cliente,'Mesa o servicio':r.mesa,'Responsable':r.responsable,'Estación':r.estacion,'Importe':money(r.importe)};
    async function api(action,data={}) {
      const response=await fetch(root.dataset.base+'core/facturasRestaurante/facturasRestauranteAjax.php',{
        method:'POST',body:new URLSearchParams({action,...data,csrf:document.getElementById('izzy-salon-csrf').value}),signal:cycle.signal
      });
      const result=await response.json();
      if (!response.ok || !result.status) throw Error(result.message || 'No se pudo completar la operación.');
      return result;
    }
    function actions(r) {
      const item=(key,icon,text)=>'<button class="dropdown-item" data-op="'+key+'"><i class="fas fa-'+icon+'"></i> '+text+'</button>';
      let html=item('ver','eye','Consultar');
      if (mesas) {
        if (r.estado!=='mantenimiento') html+=item('atender','utensils','Atender mesa');
        html+=item('editar','pen','Editar');
        if (r.estado==='disponible') html+=item('reservar','calendar-plus','Reservar');
        if (r.reserva) html+=item('cancelarReservaMesa','calendar-times','Cancelar reserva');
        if (!r.reserva && !r.tiene_cuenta_abierta) {
          html+=item('estado','power-off',r.estado==='mantenimiento'?'Activar':'Desactivar')+item('deleteMesa','trash','Eliminar');
        }
      } else if (+r.editable) html+=item('continuar','shopping-cart','Continuar comanda')+item('closeFactura','ban','Cancelar cuenta');
      return '<div class="dropdown"><button class="btn btn-primary dropdown-toggle" data-toggle="dropdown" aria-expanded="false"><i class="fas fa-cog"></i> Acciones</button><div class="dropdown-menu dropdown-menu-right">'+html+'</div></div>';
    }
    function render() {
      const term=filtro('buscar').value.trim().toLowerCase(),state=filtro('estado').value,zone=filtro('zona').value;
      const coincideEstado = (r, estado) => !estado || (estado === 'preparacion' ? Number(r.en_preparacion) === 1
        : estado === 'urgentes' ? Number(r.urgente) === 1 : estado === r.estado);
      const list=rows.filter(r=>coincideEstado(r,state)&&(!zone || zones(r).includes(zone)) &&
        [title(r),r.estado,...Object.values(fields(r))].join(' ').toLowerCase().includes(term));
      const size=+filtro('tamano').value || list.length || 1,total=Math.max(1,Math.ceil(list.length/size));
      page=Math.min(total-1,Math.max(page,0));
      filtro('tamano').lastElementChild.textContent='Todos ('+list.length+')';
      q('[data-pagina]').textContent=(page+1)+' / '+total;
      q('[data-op=anterior]').disabled=!page;
      q('[data-op=siguiente]').disabled=page+1===total;
      for (const mode of ['detalle','miniatura']) q('[data-op='+mode+']').setAttribute('aria-pressed',String(tiles===(mode==='miniatura')));
      status.textContent=list.length?list.length+' resultados':'Sin registros para estos filtros.';
      const container=q('[data-lista]');
      container.className=tiles?'salon-tarjetas':'salon-filas';
      container.innerHTML=list.slice(page*size,(page+1)*size).map(r=>
        '<article data-id="'+Number(r.id)+'"><div><strong><i class="fas fa-'+(mesas?'chair':'clipboard-list')+'"></i> '+esc(title(r))+'</strong><br><span class="salon-estado" data-estado="'+esc(r.estado)+'">'+esc(r.estado)+'</span></div>'+
        Object.entries(fields(r)).map(([k,v])=>'<div><small>'+k+'</small>'+esc(v || '—')+'</div>').join('')+actions(r)+'</article>').join('');
    }
    async function load() {
      const id=++request;
      const dates=mesas?{}:{desde:filtro('desde').value,hasta:filtro('hasta').value};
      if (dates.hasta && dates.desde>dates.hasta) throw Error('Revise el intervalo de fechas.');
      status.textContent='Consultando…';
      const data=await api(mesas?'loadMesasAdministracion':'directorioComandas',dates);
      if (id!==request) return;
      rows=data.mesas || data.filas;
      const states=mesas?['disponible','ocupada','reservada','mantenimiento']:['abierta','pendiente','en preparación','preparacion','urgentes','preparada','completada','cerrada','cancelada'];
      for (const [key,values] of [['estado',states],['zona',[...new Set(rows.flatMap(zones).filter(Boolean))].sort()]]) {
        const select=filtro(key);
        const desdeDashboard = key === 'estado' && id === 1 && !mesas ? new URLSearchParams(location.search).get('estado') : null;
        const old=desdeDashboard || select.value;
        select.innerHTML=option('','Todos')+values.map(x=>option(x, {preparacion:'Con preparación en curso',urgentes:'Con pedidos urgentes'}[x] || x)).join('');
        if (values.includes(old)) select.value=old;
        $(select).trigger('change.select2');
      }
      const metrics=mesas?[['Disponibles','chair','disponible'],['Ocupadas','users','ocupada'],['Reservadas','calendar','reservada'],['Mantenimiento','tools','mantenimiento']]
        :[['Pendientes','clock','pendiente'],['En preparación','utensils','en preparación'],['Preparadas','check','preparada'],['Canceladas','ban','cancelada']];
      q('.salon-kpi').innerHTML=[['Total',mesas?'chair':'clipboard-list',''],...metrics].map(([label,icon,state])=>
        '<button data-op="filtrar" data-state="'+state+'"><i class="fas fa-'+icon+'"></i><span>'+label+'<strong>'+rows.filter(r=>!state || state===r.estado).length+'</strong></span></button>').join('');
      render();
    }
    async function open(op,r,trigger) {
      selected=r;dirty=false;action='';
      const input=(label,name,value='',attrs='')=>'<label>'+label+'<input class="form-control" required name="'+name+'" value="'+esc(value)+'" '+attrs+'></label>';
      let html='',heading=r?title(r):'Nueva mesa';
      if (op==='salones') {
        action='distribuirMesas';heading='Distribución por salón';
        const grupos=new Map();
        for (const mesa of rows) {
          const zona=mesa.ubicacion || '';
          if (!grupos.has(zona)) grupos.set(zona,[]);
          grupos.get(zona).push(mesa);
        }
        html='<p>Elige las mesas y escribe un salón nuevo o existente. Para renombrar o unir salones, selecciona todas las mesas del salón de origen.</p>'+
          input('Salón de destino','destino','','maxlength="80" list="salones-destino"')+
          '<datalist id="salones-destino">'+[...grupos.keys()].filter(Boolean).map(z=>option(z)).join('')+'</datalist>'+
          [...grupos].map(([zona,grupo])=>'<fieldset class="salon-grupo"><legend>'+esc(zona || 'Sin salón')+' · '+grupo.reduce((n,m)=>n+Number(m.capacidad),0)+' plazas</legend>'+
            '<label><input type="checkbox" data-grupo> Seleccionar todas</label>'+
            grupo.map(m=>'<label><input type="checkbox" data-mesa="'+Number(m.id)+'"> '+esc(title(m))+' · '+esc(m.estado)+' · '+Number(m.capacidad)+' plazas</label>').join('')+'</fieldset>').join('');
      } else if (op==='ver') {
        html='<h3>'+esc(title(r))+'</h3><p>'+esc(r.estado)+'</p>'+Object.entries(fields(r)).map(([k,v])=>'<p><b>'+k+'</b> '+esc(v || '—')+'</p>').join('');
        if (mesas && r.reserva) html+='<p>'+esc([r.reserva.fecha_reserva,r.reserva.personas+' personas',r.reserva.notas].join(' · '))+'</p>';
        if (!mesas) {
          const items=(await api('detalleComanda',{factura_id:r.id})).filas;
          html+='<hr>'+items.map(i=>'<p>'+Number(i.cantidad)+' × '+esc(i.nombre)+' · '+money(i.precio)+(Number(i.descuento)?' · Descuento '+money(i.descuento):'')+'</p>').join('')+'<p>'+esc(r.notas)+'</p>';
        }
      } else if (op==='reservar') {
        action='reservarMesa';
        const clients=(await api('loadClientes')).clientes;
        html='<label>Cliente<select required name="clientes_id" class="form-control">'+option('','Seleccione')+clients.map(c=>option(c.clientes_id,c.nombre)).join('')+'</select></label>'+
          input('Fecha','fecha_reserva','','type="date"')+input('Hora','hora_reserva','','type="time"')+input('Personas','personas',1,'type="number" min="1" max="'+Number(r.capacidad)+'"')+'<label>Notas<textarea class="form-control" name="notas" maxlength="250"></textarea></label>';
      } else {
        action=r?'updateMesa':'saveMesa';
        html=input('Número o nombre','numero',r?.numero,'maxlength="20"')+input('Capacidad','capacidad',r?.capacidad || 4,'type="number" min="1"')+
          input('Salón','ubicacion',r?.ubicacion || 'Interior','list="salon-opciones" maxlength="80"')+
          '<datalist id="salon-opciones">'+[...new Set(['Interior','Terraza','Barra',...rows.map(x=>x.ubicacion).filter(Boolean)])].map(v=>option(v)).join('')+'</datalist>';
      }
      q('#salon-titulo').textContent=heading;
      body.innerHTML=html;

      q('[type=submit]').hidden=!action;
      q('[data-op=imprimir]').hidden=mesas || !!action;
      $(body).find('select').attr('data-no-empty-option','1');window.izzyInitSelect2?.($(body).find('select'));
      $(dialog).modal('show',trigger);
    }
    function fail(e) {if (!cycle.signal.aborted) {status.textContent=e.message;notify(e.message);}}
    async function save(key,data) {
      if (busy) return;
      busy=true;
      q('[type=submit]').disabled=true;
      try {
        const result=await api(key,data);
        dirty=false;busy=false;
        $(dialog).modal('hide');
        notify(result.message || 'Operación registrada.','success');
        await load();
      } finally {busy=false;q('[type=submit]').disabled=false;}
    }
    async function click(b) {
      const op=b.dataset.op,r=rows.find(x=>+x.id===Number(b.closest('[data-id]')?.dataset.id));
      if (op==='actualizar') return load();
      if (op==='imprimir') return window.print();
      if (['ver','nueva','editar','reservar','salones'].includes(op)) return open(op,r,b);
      if (op==='atender' || op==='continuar') return location.assign(root.dataset.venta+'?'+op+'='+Number(r.id));
      if (['deleteMesa','cancelarReservaMesa','closeFactura','estado'].includes(op)) {
        if (!await swal({title:b.textContent.trim(),text:title(r),icon:'warning',buttons:['Volver','Confirmar']})) return;
        if (op==='estado') return save('updateMesa',{mesa_id:r.id,numero:r.numero,ubicacion:r.ubicacion,capacidad:r.capacidad,estado:r.estado==='mantenimiento'?'disponible':'mantenimiento'});
        return save(op,mesas?{mesa_id:r.id}:{factura_id:r.id});
      }
      if (op==='filtrar') {$(filtro('estado')).val(b.dataset.state).trigger('change.select2');page=0;}
      if (op==='anterior') page--;
      if (op==='siguiente') page++;
      if (['detalle','miniatura'].includes(op)) tiles=op==='miniatura';
      render();
    }
    root.addEventListener('click',e=>{const b=e.target.closest('[data-op]');if(b)click(b).catch(fail);});
    filtro('buscar').oninput=()=>{page=0;render();};
    $(root).on('change','.salon-filtros select,.salon-filtros input[type=date],[name=tamano]',e=>{
      page=0;if(e.target.type==='date')load().catch(fail);else render();
    });
    $(form).on('input change',()=>{dirty=true;});
    form.addEventListener('change',e=>{
      const grupo=e.target.closest('.salon-grupo');
      if (!grupo) return;
      const todos=grupo.querySelector('[data-grupo]'), checks=[...grupo.querySelectorAll('[data-mesa]')];
      if (e.target===todos) checks.forEach(c=>c.checked=todos.checked);
      todos.checked=checks.every(c=>c.checked);
      todos.indeterminate=!todos.checked && checks.some(c=>c.checked);
    });
    form.onsubmit=e=>{
      e.preventDefault();
      if (!action) return;
      const datos=Object.fromEntries(new FormData(form));
      if (action==='distribuirMesas') {
        const ids=new Set([...form.querySelectorAll('[data-mesa]:checked')].map(c=>Number(c.dataset.mesa)));
        if (!ids.size) return notify('Seleccione al menos una mesa.');
        datos.origen=JSON.stringify(Object.fromEntries(rows.filter(m=>ids.has(Number(m.id))).map(m=>[m.id,m.ubicacion || ''])));
      } else datos.mesa_id=selected?.id || 0;
      save(action,datos).catch(fail);
    };
    $(dialog).on('hide.bs.modal',e=>{
      if (busy || dirty) e.preventDefault();
      if (dirty && !busy) swal({title:'¿Descartar cambios?',buttons:['Seguir editando','Descartar']}).then(ok=>{if(ok){dirty=false;$(dialog).modal('hide');}});
    }).on('hidden.bs.modal',()=>$(body).find('.select2-hidden-accessible').select2('destroy'));
    document.addEventListener('izzy:salir-vista',()=>{cycle.abort();$(dialog).modal('dispose');},{once:true});
    load().catch(fail);
  }
  document.addEventListener('izzy:entrar-vista',iniciar);
  iniciar();
})();
