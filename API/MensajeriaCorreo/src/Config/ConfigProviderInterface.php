<?php

namespace App\Correo\Config;

/**
 * Contrato de las fuentes de configuracion SMTP (env, Firebird, etc.).
 */
interface ConfigProviderInterface
{
    public function obtener(): SmtpConfig;
}
