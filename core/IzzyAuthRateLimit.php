<?php

final class IzzyAuthRateLimit
{
    public static function consume(string $account, string $address, string $scope = 'mobile'): void
    {
        // The address limits volume. It does not identify or bind a session.
        $keys = $scope === 'mobile'
            ? ['account|'.strtolower(trim($account)).'|'.$address, 'ip|'.$address]
            : [$scope.'|account|'.strtolower(trim($account)).'|'.$address, $scope.'|ip|'.$address];
        $db = (new mainModel())->connectionDBLocal(DB_MAIN);
        try {
            foreach ($keys as $index => $key) {
                $digest = hash('sha256', $key);
                $stmt = $db->prepare('INSERT INTO api_auth_rate_limits (identifier_hash,window_start,attempts)
                    VALUES (?,NOW(),1) ON DUPLICATE KEY UPDATE
                    attempts=IF(window_start < NOW()-INTERVAL 15 MINUTE,1,attempts+1),
                    window_start=IF(window_start < NOW()-INTERVAL 15 MINUTE,NOW(),window_start)');
                $stmt->bind_param('s', $digest);
                $stmt->execute();
                $stmt->close();
                $stmt = $db->prepare('SELECT attempts FROM api_auth_rate_limits WHERE identifier_hash=?');
                $stmt->bind_param('s', $digest);
                $stmt->execute();
                $attempts = (int)$stmt->get_result()->fetch_row()[0];
                $stmt->close();
                if ($attempts > ($index === 0 ? 8 : 100)) {
                    throw new OverflowException('Demasiados intentos. Vuelva a intentarlo en 15 minutos.');
                }
            }
        } finally {
            $db->close();
        }
    }
}
