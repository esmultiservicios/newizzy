<script>
function mostrarPerfilClientePos(rows) {
    const panel=document.getElementById('perfil-cliente-pos');
    const lista=document.getElementById('clientes_listado');
    const money=n=>Number(n).toLocaleString('es-HN',{style:'currency',currency:'HNL'});
    const botones=[];
    function seleccionar(row,abrir) {
        panel.hidden=!row;
        panel.dataset.id=row?.clientes_id || '';
        botones.forEach(([b,r])=>{
            b.setAttribute('aria-expanded',String(r===row));
            b.closest('article').classList.toggle('cliente-seleccionado',r===row);
        });
        panel.replaceChildren();
        if (!row) return;
        const cierre=document.createElement('button');
        cierre.className='btn btn-secondary float-right';
        cierre.title='Cerrar perfil';
        cierre.setAttribute('aria-label',cierre.title);
        cierre.innerHTML='<i class="fas fa-times"></i>';
        cierre.onclick=()=>{seleccionar(null);abrir?.focus();};
        panel.append(cierre);
        const campo=(icon,label,value)=>$('<div class="perfil-dato">')
            .append($('<i>').addClass('fas fa-'+icon),$('<span>').text(label),$('<strong>').text(value || '—')).appendTo(panel);
        $(panel).append('<i class="fas fa-user-circle fa-2x text-primary"></i>',
            $('<h2>').text(row.cliente),clientesUIEstadoBadge(row),'<hr><h3>Información del cliente</h3>');
        campo('id-card','Identificación',row.rtn);
        campo('envelope','Correo',row.correo);
        campo('phone','Teléfono',row.telefono);
        campo('map-marker-alt','Localidad',[row.localidad,row.municipio,row.departamento].filter(Boolean).join(', '));
        if ('compras' in row) {
            campo('shopping-cart','Compras ('+row.compras+')',money(row.total));
            campo('calendar','Última compra',row.ultima);
        }
        if ('saldo' in row) campo('wallet','Saldo pendiente',money(row.saldo));
    }
    lista.querySelectorAll('article[data-client-index]').forEach(item=>{
        const row=clientesUIState.rows[Number(item.dataset.clientIndex)];
        const b=document.createElement('button');
        b.type='button';b.className='btn btn-sm btn-info';
        b.title='Ver perfil de '+row.cliente;b.setAttribute('aria-label',b.title);
        b.setAttribute('aria-controls',panel.id);
        b.innerHTML='<i class="fas fa-eye"></i>';
        item.querySelector('.clientes-actions-dropdown').before(b);
        botones.push([b,row]);
        b.onclick=()=>{seleccionar(row,b);panel.querySelector('button').focus();};
    });
    const actual=rows.find(r=>String(r.clientes_id)===panel.dataset.id);
    const inicial=actual || (panel.dataset.id===undefined && innerWidth>=1200 ? rows[0] : null);
    seleccionar(inicial,botones.find(([,r])=>r===inicial)?.[0]);
}
function montarListadoClientes(){
    if(!$('#clientes_listado').length)return;
    getDepartamentoClientes();
    getEstadoClientes();
    clientesUIInicializarVista();
    clientesUIEventos();
    listar_clientes();
}
$(montarListadoClientes);
document.addEventListener('izzy:entrar-vista',montarListadoClientes);
document.addEventListener('izzy:salir-vista',()=>{
    clientesUIState.request?.abort();
    $(window).off('.clientesResponsive');
});
</script>
