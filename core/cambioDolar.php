<?php

require_once __DIR__.'/izzyEnvironment.php';

function cambioDolar($amount, $date): object
{
    if (!is_scalar($amount) || !is_numeric($amount) || !is_finite((float)$amount)
        || !is_string($date) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)) {
        return new stdClass();
    }

    [$year, $month, $day] = array_map('intval', explode('-', $date));
    if (!checkdate($month, $day, $year) || !function_exists('curl_init')) {
        return new stdClass();
    }

    try {
        $file = defined('IZZY_ACTIVE_ENV_FILE') ? IZZY_ACTIVE_ENV_FILE
            : izzyResolveEnvFile((string)($_SERVER['SERVER_NAME'] ?? ''));
        $key = izzyLoadEnvFile(izzyPrivateEnvFile($file))['IZZY_APILAYER_CURRENCY_KEY'] ?? '';
    } catch (RuntimeException) {
        return new stdClass();
    }
    if ($key === '' || preg_match('/[^\x21-\x7e]/', $key)) {
        return new stdClass();
    }

    $query = http_build_query(['to' => 'USD', 'from' => 'HNL', 'amount' => $amount, 'date' => $date], '', '&', PHP_QUERY_RFC3986);
    $curl = curl_init('https://api.apilayer.com/currency_data/convert?'.$query);
    if ($curl === false) return new stdClass();

    try {
        $configured = curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'apikey: '.$key],
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        if (!$configured) return new stdClass();

        $response = curl_exec($curl);
        if (!is_string($response) || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            return new stdClass();
        }
        $result = json_decode($response);
        if (!$result instanceof stdClass || ($result->success ?? null) !== true
            || !is_numeric($result->result ?? null) || !is_finite((float)$result->result)) {
            return new stdClass();
        }

        return $result;
    } finally {
        curl_close($curl);
    }
}
