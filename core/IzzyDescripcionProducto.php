<?php

final class IzzyDescripcionProducto
{
    private const MAXIMO_TEXTO = 100;
    private const FORMATOS = ['b', 'strong', 'i', 'em', 'u', 's', 'strike', 'p', 'div', 'br'];
    private const DESCARTAR = ['script', 'style', 'template', 'iframe', 'object', 'svg', 'math'];

    public static function limpiar(string $html): array
    {
        if (strlen($html) > 12000 || !mb_check_encoding($html, 'UTF-8')) {
            throw new DomainException('La descripción del producto no es válida o excede el tamaño permitido.');
        }
        $documento = new DOMDocument();
        $documento->loadHTML(
            '<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        $contenido = $documento->getElementsByTagName('body')->item(0);
        [$seguro, $texto] = $contenido ? self::contenido($contenido) : ['', ''];
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if (mb_strlen($texto, 'UTF-8') > self::MAXIMO_TEXTO) {
            throw new DomainException('La descripción del producto admite hasta 100 caracteres.');
        }
        return [$texto === '' ? '' : $seguro, $texto];
    }

    public static function textoCompatible(string $texto): string
    {
        // La columna original y sus consumidores conservan texto escapado de hasta 100 caracteres.
        $escapado = htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $recorte = mb_substr($escapado, 0, self::MAXIMO_TEXTO, 'UTF-8');
        $entidad = strrpos($recorte, '&');
        if ($entidad !== false && strpos($recorte, ';', $entidad) === false) {
            $recorte = substr($recorte, 0, $entidad);
        }
        return $recorte;
    }

    private static function contenido(DOMNode $nodo): array
    {
        $html = $texto = '';
        foreach ($nodo->childNodes as $hijo) {
            if ($hijo instanceof DOMText) {
                $texto .= $hijo->data;
                $html .= htmlspecialchars($hijo->data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }
            if (!$hijo instanceof DOMElement || in_array($hijo->tagName, self::DESCARTAR, true)) {
                continue;
            }
            $etiqueta = $hijo->tagName;
            [$interior, $plano] = self::contenido($hijo);
            $texto .= in_array($etiqueta, ['p', 'div', 'br'], true) ? ' '.$plano.' ' : $plano;
            $html .= match (true) {
                $etiqueta === 'br' => '<br>',
                in_array($etiqueta, self::FORMATOS, true) => '<'.$etiqueta.'>'.$interior.'</'.$etiqueta.'>',
                default => $interior,
            };
        }
        return [$html, $texto];
    }
}
