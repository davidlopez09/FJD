<?php

namespace App\Correo\Config;

/**
 * Lee la configuracion SMTP desde variables de entorno (.env):
 * SMTP_HOST, SMTP_PORT, SMTP_USER, SMTP_PASS, SMTP_FROM_NAME, SMTP_SECURE.
 */
class EnvConfigProvider implements ConfigProviderInterface
{
    public function obtener(): SmtpConfig
    {
        return new SmtpConfig(
            (string) (getenv('SMTP_HOST') ?: ($_ENV['SMTP_HOST'] ?? '')),
            (int) (getenv('SMTP_PORT') ?: ($_ENV['SMTP_PORT'] ?? 465)),
            (string) (getenv('SMTP_USER') ?: ($_ENV['SMTP_USER'] ?? '')),
            (string) (getenv('SMTP_PASS') ?: ($_ENV['SMTP_PASS'] ?? '')),
            (string) (getenv('SMTP_FROM_NAME') ?: ($_ENV['SMTP_FROM_NAME'] ?? '')),
            (string) (getenv('SMTP_SECURE') ?: ($_ENV['SMTP_SECURE'] ?? 'ssl'))
        );
    }
}
