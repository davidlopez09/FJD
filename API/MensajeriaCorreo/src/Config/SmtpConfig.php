<?php

namespace App\Correo\Config;

/**
 * Value object con los datos de conexion SMTP ya resueltos,
 * sin importar si vinieron de variables de entorno o de Firebird.
 */
class SmtpConfig
{
    /** @var string */
    private $host;

    /** @var int */
    private $puerto;

    /** @var string */
    private $usuario;

    /** @var string */
    private $clave;

    /** @var string */
    private $nombreRemitente;

    /** @var string */
    private $cifrado;

    public function __construct(
        string $host,
        int $puerto,
        string $usuario,
        string $clave,
        string $nombreRemitente,
        string $cifrado = ''
    ) {
        $this->host = $host;
        $this->puerto = $puerto;
        $this->usuario = $usuario;
        $this->clave = $clave;
        $this->nombreRemitente = $nombreRemitente;
        $this->cifrado = $cifrado;
    }

    public function getHost(): string
    {
        return $this->host;
    }

    public function getPuerto(): int
    {
        return $this->puerto;
    }

    public function getUsuario(): string
    {
        return $this->usuario;
    }

    public function getClave(): string
    {
        return $this->clave;
    }

    public function getNombreRemitente(): string
    {
        return $this->nombreRemitente;
    }

    public function getCifrado(): string
    {
        return $this->cifrado;
    }
}
