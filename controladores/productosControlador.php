<?php
// productosControlador.php
if ($peticionAjax) {
    require_once '../modelos/productosModelo.php';
} else {
    require_once './modelos/productosModelo.php';
}

class productosControlador extends productosModelo
{
    private function normalizarISVProducto(&$isv1, &$isv2, int $producto = 0)
    {
        $calcular = isset($_POST['producto_isv_factura']);

        if (!$calcular) {
            $isv1 = 0;
            $isv2 = 0;
            return null;
        }

        if ($isv1 && $isv2) {
            return mainModel::showNotification([
                'title'=>'Error en ISV', 'text'=>'Seleccione una sola tasa de ISV.', 'type'=>'error',
            ]);
        }

        $db = $this->connection();
        $activas = array_map('intval', array_column($db->query(
            'SELECT isv_id FROM isv WHERE isv_id IN (1,2) AND activar=1 ORDER BY isv_id'
        )->fetch_all(MYSQLI_ASSOC), 'isv_id'));
        $id = $isv1 ? 1 : ($isv2 ? 2 : ($activas[0] ?? 0));
        if (!in_array($id, $activas, true)) {
            $vigente = $producto > 0 ? $db->execute_query(
                'SELECT isv_venta,isv1,isv2 FROM productos WHERE productos_id=? AND empresa_id=?',
                [$producto, (int)$_SESSION['empresa_id_sd']]
            )->fetch_assoc() : null;
            if (!$id || (int)($vigente['isv_venta'] ?? 0) !== 1 || !(int)($vigente['isv'.$id] ?? 0)) {
                return mainModel::showNotification([
                    'title'=>'Error en ISV', 'text'=>'Seleccione una tasa de ISV habilitada.', 'type'=>'error',
                ]);
            }
        }
        $isv1 = (int)($id === 1);
        $isv2 = (int)($id === 2);
        return null;
    }

    private function procesarImagenProducto($campo = 'imagen_producto', $imagenActual = 'image_preview.png')
    {
        if (!isset($_FILES[$campo]) || empty($_FILES[$campo]['name'])) {
            return [
                'ok' => true,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => null
            ];
        }

        $upload = $_FILES[$campo];
        $error = isset($upload['error']) ? (int)$upload['error'] : UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            $mensajes = [
                UPLOAD_ERR_INI_SIZE => 'La imagen supera el tamaño permitido por el servidor',
                UPLOAD_ERR_FORM_SIZE => 'La imagen supera el tamaño permitido por el formulario',
                UPLOAD_ERR_PARTIAL => 'La imagen se cargó de forma incompleta',
                UPLOAD_ERR_NO_FILE => 'No se recibió la imagen seleccionada',
                UPLOAD_ERR_NO_TMP_DIR => 'El servidor no tiene disponible la carpeta temporal de carga',
                UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir la imagen en disco',
                UPLOAD_ERR_EXTENSION => 'Una extensión del servidor detuvo la carga de la imagen'
            ];
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => $mensajes[$error] ?? 'No se pudo procesar la imagen seleccionada',
                    'type' => 'error'
                ])
            ];
        }

        $tmp = $upload['tmp_name'] ?? '';
        $size = isset($upload['size']) ? (int)$upload['size'] : 0;
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => 'La imagen recibida no es un archivo de carga válido',
                    'type' => 'error'
                ])
            ];
        }

        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => 'La imagen debe tener contenido y no exceder 2MB',
                    'type' => 'error'
                ])
            ];
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)finfo_file($finfo, $tmp);
                finfo_close($finfo);
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $mime = (string)mime_content_type($tmp);
        }
        if ($mime === '') {
            $mime = (string)($upload['type'] ?? '');
        }

        $tipos = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp'
        ];
        if (!isset($tipos[$mime])) {
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => 'Solo se permiten imágenes JPG, PNG, GIF o WEBP',
                    'type' => 'error'
                ])
            ];
        }

        $destinoBase = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . DIRECTORY_SEPARATOR . trim(PRODUCT_PATH, '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($destinoBase) && !@mkdir($destinoBase, 0775, true)) {
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => 'No se pudo crear el directorio de imágenes de productos',
                    'type' => 'error'
                ])
            ];
        }
        if (!is_writable($destinoBase)) {
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => 'El directorio de imágenes de productos no tiene permisos de escritura',
                    'type' => 'error'
                ])
            ];
        }

        do {
            try {
                $idcorto = substr(bin2hex(random_bytes(6)), 0, 10);
            } catch (Exception $e) {
                $idcorto = uniqid('', true);
                $idcorto = preg_replace('/[^a-zA-Z0-9]/', '', $idcorto);
            }
            $archivo = 'prod_' . $idcorto . '.' . $tipos[$mime];
            $destino = $destinoBase . $archivo;
        } while (file_exists($destino));

        if (!move_uploaded_file($tmp, $destino)) {
            return [
                'ok' => false,
                'archivo' => $imagenActual,
                'subio' => false,
                'respuesta' => mainModel::showNotification([
                    'title' => 'Error en imagen',
                    'text' => 'No se pudo guardar la imagen en el directorio de productos',
                    'type' => 'error'
                ])
            ];
        }

        return [
            'ok' => true,
            'archivo' => $archivo,
            'subio' => true,
            'respuesta' => null
        ];
    }
    /* =========================
       AGREGAR PRODUCTO
       ========================= */
    private function datosRestauranteProducto(int $restaurante, bool $nuevo): array
    {
        $estacion = $restaurante ? ($_POST['producto_estacion'] ?? null) : null;
        if ($estacion === '') $estacion = null;
        if ($estacion !== null && !in_array($estacion,['ninguna','cocina','barra'],true))
            throw new DomainException('Selecciona una estación válida.');
        $datos = ['estacion'=>$estacion];
        $pos = ($_POST['producto_contexto'] ?? '') === 'pos';
        if ($nuevo || $pos) {
            $almacen = (int)($_POST['almacen'] ?? 0);
            if ($almacen && !$this->ejecutar_consulta_simple_preparada(
                'SELECT 1 FROM almacen WHERE almacen_id=? AND empresa_id=? AND estado=1','ii',[$almacen,(int)$_SESSION['empresa_id_sd']]
            )->num_rows) throw new DomainException('Selecciona un almacén de esta empresa.');
            if ($almacen) $datos['almacen_id'] = $almacen;
        }
        if ($pos && !$nuevo) {
            $datos['medida_id'] = (int)($_POST['medida'] ?? 0);
            $datos['categoria_id'] = (int)($_POST['producto_categoria'] ?? 0);
            if (!$this->ejecutar_consulta_simple_preparada('SELECT 1 FROM medida WHERE medida_id=?','i',[$datos['medida_id']])->num_rows)
                throw new DomainException('Selecciona una unidad de medida válida.');
            if ($datos['categoria_id'] && !$this->ejecutar_consulta_simple_preparada(
                'SELECT 1 FROM categoria WHERE categoria_id=?','i',[$datos['categoria_id']]
            )->num_rows) throw new DomainException('Selecciona una categoría válida.');
        }
        if ($nuevo && $restaurante) {
            require_once __DIR__.'/../core/services/IzzyInventario.php';
            $cantidad = IzzyInventario::unidades(($_POST['producto_inventario_inicial'] ?? '') ?: '0');
            if ($cantidad < 0) throw new DomainException('El inventario inicial debe ser mayor o igual a cero.');
            if ($cantidad && (int)($_POST['tipo_producto'] ?? 0) === 2)
                throw new DomainException('Un servicio no tiene inventario.');
            $datos['inventario_inicial'] = IzzyInventario::decimal($cantidad);
            $datos['vencimiento'] = (string)($_POST['producto_vencimiento'] ?? '');
        }
        return $datos;
    }

    private function descripcionFormulario(): array
    {
        if (!isset($_POST['descripcion_html'])) {
            return ['descripcion' => mainModel::cleanString((string)($_POST['descripcion'] ?? ''))];
        }
        if (!is_string($_POST['descripcion_html'])) {
            throw new DomainException('La descripción del producto no es válida.');
        }
        require_once __DIR__.'/../core/IzzyDescripcionProducto.php';
        [$html, $texto] = IzzyDescripcionProducto::limpiar($_POST['descripcion_html']);
        return ['descripcion' => IzzyDescripcionProducto::textoCompatible($texto), 'descripcion_html' => $html ?: null];
    }

    public function agregar_productos_controlador()
    {
        // Validar sesión
        $validacion = mainModel::validarSesion();
        if ($validacion['error']) {
            return mainModel::showNotification([
                "title"   => "Error de sesión",
                "text"    => $validacion['mensaje'],
                "type"    => "error",
                "funcion" => "window.location.href = '".$validacion['redireccion']."'"
            ]);
        }

        $empresa            = $_SESSION['empresa_id_sd'];
        $almacen_id         = 1;
        $medida_id          = mainModel::cleanStringConverterCase($_POST['medida'] ?? 0);
        $categoria_id       = mainModel::cleanStringConverterCase($_POST['producto_categoria'] ?? 0);
        $tipo_producto      = mainModel::cleanStringConverterCase($_POST['tipo_producto'] ?? 1);
        $nombre             = mainModel::cleanString($_POST['producto']);
        try {
            $descripcion = $this->descripcionFormulario();
            if (isset($_POST['producto_equivalencias'])) {
                $descripcion['equivalencias'] = IzzyUnidadesProducto::validar($_POST['producto_equivalencias']);
            }
            if (!empty($_POST['producto_config_comercial'])) {
                $descripcion['ficha_comercial'] = IzzyFichaComercial::datos($_POST['producto_config_comercial']);
            }
        } catch (DomainException $error) {
            return mainModel::showNotification(['type'=>'error','title'=>'Datos del producto','text'=>$error->getMessage()]);
        }
        $cantidad           = 0;
        $precio_compra      = mainModel::cleanString($_POST['precio_compra'] === '' ? 0 : $_POST['precio_compra']);
        $porcentaje_venta   = mainModel::cleanString($_POST['porcentaje_venta'] === '' ? 0 : $_POST['porcentaje_venta']);
        $precio_venta       = mainModel::cleanString($_POST['precio_venta'] === '' ? 0 : $_POST['precio_venta']);
        $cantidad_mayoreo   = mainModel::cleanString($_POST['cantidad_mayoreo'] === '' ? 3 : $_POST['cantidad_mayoreo']);
        $precio_mayoreo     = mainModel::cleanString($_POST['precio_mayoreo'] === '' ? 0 : $_POST['precio_mayoreo']);
        $cantidad_minima    = mainModel::cleanString($_POST['cantidad_minima'] === '' ? 0 : $_POST['cantidad_minima']);
        $cantidad_maxima    = mainModel::cleanString($_POST['cantidad_maxima'] === '' ? 0 : $_POST['cantidad_maxima']);

        $restaurante = isset($_POST['producto_restaurante']) ? 1 : 0;
        try {
            $datosRestaurante = $this->datosRestauranteProducto($restaurante, true);
        } catch (DomainException $error) {
            return mainModel::showNotification(['type'=>'error','title'=>'Producto','text'=>$error->getMessage()]);
        }
        $isv1        = isset($_POST['producto_isv1']) ? 1 : 0;
        $isv2        = isset($_POST['producto_isv2']) ? 1 : 0;

        // Normalizar ISV: con cálculo activo debe existir exactamente un tipo.
        $respuestaISV = $this->normalizarISVProducto($isv1, $isv2);
        if ($respuestaISV !== null) {
            return $respuestaISV;
        }

        // Requeridos
        $requiredFields = [
            'producto'      => 'Nombre del producto',
            'tipo_producto' => 'Tipo de producto',
            'medida'        => 'Medida',
        ];
        $missingFields = [];
        foreach ($requiredFields as $field => $name) {
            if (empty($_POST[$field]) || $_POST[$field] == '0') $missingFields[] = $name;
        }
        if (isset($_POST['tipo_producto'])) {
            $tipoProducto = mainModel::cleanStringConverterCase($_POST['tipo_producto']);
            if ($tipoProducto != 'Servicio' && (empty($_POST['producto_categoria']) || $_POST['producto_categoria'] == '0')) {
                $missingFields[] = 'Categoría';
            }
        }
        if (!empty($missingFields)) {
            return mainModel::showNotification([
                "title" => "Campos requeridos",
                "text"  => "Los siguientes campos son obligatorios: " . implode(", ", $missingFields),
                "type"  => "error"
            ]);
        }

        // Precios válidos
        // Validar que no esté vacío ANTES de convertir
        $precioVentaString = mainModel::cleanString($_POST['precio_venta']);
        if ($precioVentaString === '') {
            return mainModel::showNotification([
                "title" => "Campos requeridos",
                "text"  => "Los siguientes campos son obligatorios: Precio de venta",
                "type"  => "error"
            ]);
        }

        $precioVenta = (float)$precioVentaString;
        if ($precioVenta < 0) {
            return mainModel::showNotification([
                "title" => "Error en precios",
                "text"  => "El precio de venta no puede ser negativo",
                "type"  => "error"
            ]);
        }

        // Código de barras
        if ($_POST['bar_code_product'] == '') {
            $flag_barcode = true;
            while ($flag_barcode) {
                $tmp = mainModel::generarCodigoBarra();
                $result_barcode = productosModelo::valid_bar_code_productos_modelo($tmp, $empresa);
                if ($result_barcode->num_rows == 0) {
                    $bar_code_product = $tmp;
                    $flag_barcode = false;
                }
            }
        } else {
            $bar_code_product = mainModel::cleanString($_POST['bar_code_product']);
        }

        /* =========================
           IMAGEN
           ========================= */
        $imagenProcesada = $this->procesarImagenProducto('imagen_producto', 'image_preview.png');
        if (!$imagenProcesada['ok']) {
            return $imagenProcesada['respuesta'];
        }
        $file = $imagenProcesada['archivo'];

        // Duplicados
        $result = productosModelo::valid_bar_code_productos_modelo($bar_code_product, $empresa);
        if ($result->num_rows > 0) {
            // rollback de imagen única si se subió
            if ($file !== 'image_preview.png') {
                $destinoBase = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/';
                if (file_exists($destinoBase . $file)) { @unlink($destinoBase . $file); }
            }
            return mainModel::showNotification([
                "title" => "Error",
                "text"  => "El código de barra ya existe",
                "type"  => "error"
            ]);
        }

        $result_nombre = productosModelo::valid_nombre_producto_modelo($nombre, $empresa);
        if ($result_nombre->num_rows > 0) {
            if ($file !== 'image_preview.png') {
                $destinoBase = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/';
                if (file_exists($destinoBase . $file)) { @unlink($destinoBase . $file); }
            }
            return mainModel::showNotification([
                "title" => "Error",
                "text"  => "El nombre de producto ya existe",
                "type"  => "error"
            ]);
        }

        // Límite del plan
        $mainModel  = new mainModel();
        $planConfig = $mainModel->getPlanConfiguracionMainModel();
        if (isset($planConfig['productos'])) {
            $limiteProductos = (int)$planConfig['productos'];
            if ($limiteProductos === 0) {
                return $mainModel->showNotification([
                    "type"  => "error",
                    "title" => "Acceso restringido",
                    "text"  => "Su plan actual no permite registrar productos."
                ]);
            }
            $totalRegistrados = (int)productosModelo::getTotalProductosRegistrados();
            if ($totalRegistrados >= $limiteProductos) {
                return $mainModel->showNotification([
                    "type"  => "error",
                    "title" => "Límite alcanzado",
                    "text"  => "Límite de productos alcanzado (Máximo: $limiteProductos). Actualiza tu plan."
                ]);
            }
        }

        $colaborador_id = $_SESSION['colaborador_id_sd'];
        $fecha_registro = date('Y-m-d H:i:s');
        $estado         = ($_POST['producto_estado_presente'] ?? '') === '1' && !isset($_POST['producto_activo']) ? 2 : 1;
        $isv_venta      = isset($_POST['producto_isv_factura']) ? 1 : 2;
        $isv_compra     = isset($_POST['producto_isv_compra'])  ? 1 : 2;

        // IMPORTANTE: mantenemos las claves que tu modelo espera
        $datos = [
            'bar_code_product'    => $bar_code_product,
            'almacen_id'          => $almacen_id,
            'medida_id'           => $medida_id,
            'categoria_id'        => $categoria_id,
            'tipo_producto'       => $tipo_producto,
            'nombre'              => $nombre,
            'precio_compra'       => $precio_compra,
            'porcentaje_venta'    => $porcentaje_venta,
            'precio_venta'        => $precio_venta,
            'cantidad_mayoreo'    => $cantidad_mayoreo,
            'precio_mayoreo'      => $precio_mayoreo,
            'cantidad_minima'     => $cantidad_minima,
            'cantidad_maxima'     => $cantidad_maxima,
            'colaborador_id'      => $colaborador_id,
            'fecha_registro'      => $fecha_registro,
            'estado'              => $estado,
            'isv_venta'           => $isv_venta,
            'isv_compra'          => $isv_compra,
            'file'                => $file,
            'empresa'             => $empresa,
            'restaurante'         => $restaurante,
            'isv1'                => $isv1,
            'isv2'                => $isv2,
        ];

        // Insert
        try {
            $query = productosModelo::agregar_productos_modelo($descripcion + $datosRestaurante + $datos);
        } catch (Throwable $error) {
            if ($file !== 'image_preview.png') @unlink(rtrim($_SERVER['DOCUMENT_ROOT'],'/').'/'.trim(PRODUCT_PATH,'/').'/'.$file);
            if (!$error instanceof DomainException) error_log('IZZY: no se pudo registrar producto. Código '.$error->getCode());
            return mainModel::showNotification(['type'=>'error','title'=>'Producto',
                'text'=>$error instanceof DomainException ? $error->getMessage() : 'No se pudo registrar el producto.']);
        }
        if (!$query) {
            if ($file !== 'image_preview.png') {
                $destinoBase = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/';
                if (file_exists($destinoBase . $file)) { @unlink($destinoBase . $file); }
            }
            return mainModel::showNotification([
                "title" => "Error",
                "text"  => "No se pudo registrar el producto",
                "type"  => "error"
            ]);
        }

        // Historial
        mainModel::guardarHistorial([
            "modulo"           => 'Productos',
            "colaboradores_id" => $_SESSION['colaborador_id_sd'],
            "status"           => "Registro",
            "observacion"      => "Se registró el producto {$datos['nombre']} con código {$datos['bar_code_product']}",
            "fecha_registro"   => date("Y-m-d H:i:s")
        ]);

        return mainModel::showNotification([
            "type"    => "success",
            "title"   => "Registro exitoso",
            "text"    => "Producto registrado correctamente",
            "funcion" => "izzyProductoGuardado()"
        ]);
    }

    /* =========================
       EDITAR PRODUCTO
       ========================= */
    public function edit_productos_controlador()
    {
        // Validar sesión
        $validacion = mainModel::validarSesion();
        if($validacion['error']) {
            return mainModel::showNotification([
                "title"   => "Error de sesión",
                "text"    => $validacion['mensaje'],
                "type"    => "error",
                "funcion" => "window.location.href = '".$validacion['redireccion']."'"
            ]);
        }        

        // Requeridos
        $required = [
            'productos_id'  => "ID del producto",
            'producto'      => "Nombre del producto",
            'precio_compra' => "Precio de compra",
            'precio_venta'  => "Precio de venta"
        ];
        $missing = [];
        foreach ($required as $k => $label) {
            if (!isset($_POST[$k]) || $_POST[$k] === '') $missing[] = $label;
        }
        if (!empty($missing)) {
            return mainModel::showNotification([
                "title" => "Campos requeridos",
                "text"  => "Faltan los siguientes campos: ".implode(", ", $missing),
                "type"  => "error"
            ]);
        }

        // Datos
        $productos_id     = mainModel::cleanString($_POST['productos_id']);
        $nombre           = mainModel::cleanString($_POST['producto']);
        try {
            $descripcion = $this->descripcionFormulario();
            if (isset($_POST['producto_equivalencias'])) {
                $descripcion['equivalencias'] = IzzyUnidadesProducto::validar($_POST['producto_equivalencias']);
            }
            if (!empty($_POST['producto_config_comercial'])) {
                $descripcion['ficha_comercial'] = IzzyFichaComercial::datos($_POST['producto_config_comercial']);
            }
        } catch (DomainException $error) {
            return mainModel::showNotification(['type'=>'error','title'=>'Datos del producto','text'=>$error->getMessage()]);
        }
        $precio_compra    = (float)mainModel::cleanString($_POST['precio_compra']);
        $porcentaje_venta = (float)mainModel::cleanString($_POST['porcentaje_venta'] ?? 0);
        $precio_venta     = (float)mainModel::cleanString($_POST['precio_venta']);
        $precio_mayoreo   = (float)mainModel::cleanString($_POST['precio_mayoreo'] ?? 0);
        $cantidad_mayoreo = (float)mainModel::cleanString($_POST['cantidad_mayoreo'] ?? 0);
        $cantidad_minima  = (int)mainModel::cleanString($_POST['cantidad_minima'] ?? 0);
        $cantidad_maxima  = (int)mainModel::cleanString($_POST['cantidad_maxima'] ?? 0);

        $restaurante = isset($_POST['producto_restaurante']) ? 1 : 0;
        try {
            $datosRestaurante = $this->datosRestauranteProducto($restaurante, false);
        } catch (DomainException $error) {
            return mainModel::showNotification(['type'=>'error','title'=>'Producto','text'=>$error->getMessage()]);
        }

        $isv1        = isset($_POST['producto_isv1']) ? 1 : 0;
        $isv2        = isset($_POST['producto_isv2']) ? 1 : 0;

        // Normalizar ISV: con cálculo activo debe existir exactamente un tipo.
        $respuestaISV = $this->normalizarISVProducto($isv1, $isv2, (int)$productos_id);
        if ($respuestaISV !== null) {
            return $respuestaISV;
        }

        if ($precio_compra < 0 || $precio_venta < 0) {
            return mainModel::showNotification([
                "title" => "Error en precios",
                "text"  => "Los precios no pueden ser negativos",
                "type"  => "error"
            ]);
        }

        // Leer imagen actual desde DB (file_name)
        $conn = mainModel::connection();
        $imagenActual = 'image_preview.png';
        $rsActual = $conn->query("SELECT file_name AS file FROM productos WHERE productos_id = '{$productos_id}' LIMIT 1");
        if ($rsActual && $rsActual->num_rows > 0) {
            $row = $rsActual->fetch_assoc();
            if (!empty($row['file'])) $imagenActual = $row['file'];
        }

        // Subida opcional de imagen, conservando la actual si no se seleccionó otra.
        $retirarImagen = ($_POST['eliminar_imagen_producto'] ?? '') === '1';
        $imagenProcesada = $this->procesarImagenProducto('imagen_producto', $retirarImagen ? 'image_preview.png' : $imagenActual);
        if (!$imagenProcesada['ok']) {
            return $imagenProcesada['respuesta'];
        }
        $file = $imagenProcesada['archivo'];
        $subioNueva = (bool)$imagenProcesada['subio'];

        // Nombre duplicado (excluyendo el actual)
        $nombreExistente = productosModelo::valid_nombre_producto_modelo($nombre, $_SESSION['empresa_id_sd']);
        if ($nombreExistente->num_rows > 0) {
            $productoExistente = $nombreExistente->fetch_assoc();
            if (!empty($productoExistente['productos_id']) && (int)$productoExistente['productos_id'] !== (int)$productos_id) {
                if ($subioNueva) {
                    $nuevoPath = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/' . $file;
                    if (file_exists($nuevoPath)) { @unlink($nuevoPath); }
                }
                return mainModel::showNotification([
                    "title" => "Nombre duplicado",
                    "text"  => "Ya existe un producto con este nombre",
                    "type"  => "error"
                ]);
            }
        }

        // Estados según tu schema (1=activo, 2=inactivo)
        $estado     = isset($_POST['producto_activo']) ? 1 : 2;
        $isv_venta  = isset($_POST['producto_isv_factura']) ? 1 : 2;
        $isv_compra = isset($_POST['producto_isv_compra'])  ? 1 : 2;

        // Mantengo claves esperadas por tu modelo
        $datos = [
            'productos_id'     => $productos_id,
            'nombre'           => $nombre,
            'precio_compra'    => $precio_compra,
            'porcentaje_venta' => $porcentaje_venta,
            'precio_venta'     => $precio_venta,
            'precio_mayoreo'   => $precio_mayoreo,
            'cantidad_mayoreo'  => $cantidad_mayoreo,
            'cantidad_minima'  => $cantidad_minima,
            'cantidad_maxima'  => $cantidad_maxima,
            'estado'           => $estado,
            'isv_venta'        => $isv_venta,
            'isv_compra'       => $isv_compra,
            'file'             => $file,
            'cargarLogo'       => $subioNueva || $retirarImagen,
            'restaurante'      => $restaurante,
            'isv1'             => $isv1,
            'isv2'             => $isv2,
        ];

        // Update
        try {
            $query = productosModelo::edit_productos_modelo($descripcion + $datosRestaurante + $datos);
        } catch (Throwable $error) {
            if ($subioNueva) @unlink(rtrim($_SERVER['DOCUMENT_ROOT'],'/').'/'.trim(PRODUCT_PATH,'/').'/'.$file);
            if (!$error instanceof DomainException) error_log('IZZY: no se pudo editar producto. Código '.$error->getCode());
            return mainModel::showNotification(['type'=>'error','title'=>'Producto',
                'text'=>$error instanceof DomainException ? $error->getMessage() : 'No se pudo editar el producto.']);
        }
        if ($query) {
            // Si hubo nueva imagen, borro la anterior (no borrar el placeholder)
            if ($subioNueva && $imagenActual && $imagenActual !== 'image_preview.png' && $imagenActual !== $file) {
                $old = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/' . $imagenActual;
                if (file_exists($old)) { @unlink($old); }
            }

            mainModel::guardarHistorial([
                "modulo"           => 'Productos',
                "colaboradores_id" => $_SESSION['colaborador_id_sd'],
                "status"           => "Actualización",
                "observacion"      => "Se actualizó el producto {$nombre} (ID: {$productos_id})",
                "fecha_registro"   => date("Y-m-d H:i:s")
            ]);

            return mainModel::showNotification([
                "type"    => "success",
                "title"   => "Producto actualizado",
                "text"    => "El producto se ha actualizado correctamente",
                "funcion" => "izzyProductoGuardado()"
            ]);
        }

        // rollback si falló y había imagen nueva
        if ($subioNueva) {
            $nuevoPath = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/' . $file;
            if (file_exists($nuevoPath)) { @unlink($nuevoPath); }
        }

        return mainModel::showNotification([
            "title" => "Error al actualizar",
            "text"  => "No se pudo actualizar el producto",
            "type"  => "error"
        ]);
    }

    /* =========================
       TRANSFERENCIA ENTRE BODEGAS
       ========================= */
    public function edit_bodega_productos_controlador()
    {
        $validacion = mainModel::validarSesion();
        if($validacion['error']) {
            return mainModel::showNotification([
                "title"   => "Error de sesión",
                "text"    => $validacion['mensaje'],
                "type"    => "error",
                "funcion" => "window.location.href = '".$validacion['redireccion']."'"
            ]);
        }

        $productos_id  = mainModel::cleanString($_POST['productos_id']);
        $bodega_actual = mainModel::cleanString($_POST['id_bodega_actual']);
        $bodega        = mainModel::cleanString($_POST['id_bodega']);
        $cantidad      = mainModel::cleanString($_POST['cantidad_movimiento']);
        $lote_id       = mainModel::cleanString($_POST['lote_id_productos']);
        $empresa_id    = (int)$_SESSION['empresa_id_sd'];
        $saldoProducto = 0;

        $comentario = isset($_POST['movimiento_comentario']) ? mainModel::cleanString($_POST['movimiento_comentario']) : '';
        $clientes_id = 0;

        $fecha_registro = date('Y-m-d H:i:s');

        require_once __DIR__.'/../core/services/IzzySuperiorPendiente.php';
        try {
            $conexion = $this->connection();
            if (!$conexion->execute_query('SELECT 1 FROM productos WHERE empresa_id=? AND productos_id=?',
                [$empresa_id,(int)$productos_id])->fetch_row()) {
                throw new DomainException('El producto no pertenece a esta empresa.');
            }
            IzzySuperiorPendiente::validar($conexion, $empresa_id, [(int)$productos_id]);
        } catch (DomainException $error) {
            return mainModel::showNotification(["title" => "Transferencia pendiente", "text" => $error->getMessage(), "type" => "error"]);
        }

        $consultaSaldoBodegaActual = mainModel::getSaldoProductosMovimientosBodega($productos_id, $bodega_actual)->fetch_assoc();
        $saldoProductoBodegaActual = doubleval($consultaSaldoBodegaActual['saldo']);

        $consultaSaldoBodegaNueva  = mainModel::getSaldoProductosMovimientosBodega($productos_id, $bodega)->fetch_assoc();
        $saldoProductoBodegaNueva  = doubleval($consultaSaldoBodegaNueva['saldo']);

        $saldoBodegaNueva = $saldoProductoBodegaNueva + doubleval($cantidad);

        $datosIngreso = [
            'productos_id'     => $productos_id,
            'cantidad_entrada' => $cantidad,
            'cantidad_salida'  => 0,
            'saldo'            => $saldoBodegaNueva,
            'fecha_registro'   => $fecha_registro,
            'empresa'          => $empresa_id,
            'comentario'       => $comentario,
            'clientes_id'      => $clientes_id,
            'almacen_id'       => $bodega,
            'lote_id'          => $lote_id
        ];
        $queryIngreso = mainModel::agregar_movimiento_productos_modelo($datosIngreso);

        $saldoBodegaActual = $saldoProductoBodegaActual - doubleval($cantidad);

        $datosEgreso = [
            'productos_id'     => $productos_id,
            'cantidad_entrada' => 0,
            'cantidad_salida'  => $cantidad,
            'saldo'            => $saldoBodegaActual,
            'fecha_registro'   => $fecha_registro,
            'empresa'          => $empresa_id,
            'comentario'       => $comentario,
            'clientes_id'      => $clientes_id,
            'almacen_id'       => $bodega_actual,
            'lote_id'          => $lote_id
        ];
        $queryEgreso = mainModel::agregar_movimiento_productos_modelo($datosEgreso);

        if (!$queryEgreso || !$queryIngreso) {
            return mainModel::showNotification([
                "title" => "Error",
                "text"  => "No se pudo completar la transferencia entre bodegas",
                "type"  => "error"
            ]);
        }

        mainModel::guardarHistorial([
            "modulo"           => 'Productos',
            "colaboradores_id" => $_SESSION['colaborador_id_sd'],
            "status"           => "Transferencia",
            "observacion"      => "Se transfirió producto ID: {$productos_id} de bodega {$bodega_actual} a {$bodega}",
            "fecha_registro"   => date("Y-m-d H:i:s")
        ]);

        return mainModel::showNotification([
            "type"          => "success",
            "title"         => "Transferencia exitosa",
            "text"          => "El movimiento entre bodegas se realizó correctamente",
            "funcion"       => "inventario_transferencia();setValoresProduco();",
            "closeAllModals"=> true
        ]);
    }

    /* =========================
       ELIMINAR PRODUCTO
       ========================= */
    public function delete_productos_controlador()
    {
        // Validar sesión
        $validacion = mainModel::validarSesion();
        if ($validacion['error']) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "status"   => "error",
                "title"    => "Error de sesión",
                "message"  => $validacion['mensaje'],
                "redirect" => $validacion['redireccion']
            ]);
            exit();
        }

        if (!isset($_POST['productos_id']) || !is_numeric($_POST['productos_id'])) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "status"  => "error",
                "title"   => "Solicitud inválida",
                "message" => "Falta el ID del producto."
            ]);
            exit();
        }

        $productos_id = (int)$_POST['productos_id'];
        $conn = mainModel::connection();

        $empresa = (int)$_SESSION['empresa_id_sd'];
        require_once __DIR__.'/../core/services/IzzySuperiorPendiente.php';
        try {
            IzzySuperiorPendiente::validar($conn, $empresa, [$productos_id]);
        } catch (DomainException $error) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(["status" => "error", "title" => "No se puede eliminar", "message" => $error->getMessage()]);
            exit;
        }

        // Traer datos incluyendo el nombre del archivo desde file_name
        $sql = "SELECT nombre, barCode, file_name AS file FROM productos WHERE empresa_id = {$empresa} AND productos_id = {$productos_id} LIMIT 1";
        $res = $conn->query($sql);
        if (!$res || $res->num_rows === 0) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "status"  => "error",
                "title"   => "Error",
                "message" => "Producto no encontrado"
            ]);
            exit();
        }
        $producto = $res->fetch_assoc();

        $nombre   = $producto['nombre']  ?? '';
        $barcode  = $producto['barCode'] ?? '';
        $filename = $producto['file']    ?? '';

        // Validar movimientos
        if (productosModelo::valid_productos_movimientos($productos_id)->num_rows > 0) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "status"  => "error",
                "title"   => "No se puede eliminar",
                "message" => "El producto {$nombre} tiene movimientos asociados"
            ]);
            exit();
        }

        // Borrar en DB
        if (!productosModelo::delete_productos_modelo($productos_id)) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "status"  => "error",
                "title"   => "Error",
                "message" => "No se pudo eliminar el producto {$nombre}"
            ]);
            exit();
        }

        // Borrar imagen física (no borrar placeholder)
        $defaultPlaceholder = 'image_preview.png';
        if (!empty($filename) && $filename !== $defaultPlaceholder) {
            $path = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/' . trim(PRODUCT_PATH, '/') . '/' . basename($filename);
            if (file_exists($path)) { @unlink($path); }
        }

        // Historial
        if (method_exists('mainModel', 'guardarHistorial')) {
            mainModel::guardarHistorial([
                "modulo"           => 'Productos',
                "colaboradores_id" => $_SESSION['colaborador_id_sd'],
                "status"           => "Eliminación",
                "observacion"      => "Se eliminó el producto {$nombre}" . ($barcode ? " (Código: {$barcode})" : ""),
                "fecha_registro"   => date("Y-m-d H:i:s")
            ]);
        }

        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            "status"  => "success",
            "title"   => "Eliminado",
            "message" => "Producto {$nombre} eliminado correctamente"
        ]);
        exit();
    }
}
