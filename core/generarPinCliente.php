<?php
// La emisión de PIN se realiza desde Mi perfil y requiere reautenticación.
http_response_code(410);
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success'=>false,'error'=>'Genere el PIN desde Mi perfil.']);
