<?php

namespace App\Correo\Mailer;

use App\Correo\Config\ConfigProviderInterface;
use App\Correo\Config\SmtpConfig;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * Servicio de envio de correo por SMTP.
 *
 * Consolida en un solo lugar la logica que en apValledupar estaba
 * duplicada inline en init/send_2fa.php, init/resend_2fa.php y
 * init/recuperar_clave.php.
 */
class CorreoMailer
{
    /** @var ConfigProviderInterface */
    private $proveedorConfig;

    /** @var SmtpConfig|null Cache de la configuracion ya resuelta */
    private $config = null;

    /** @var callable|null Logger opcional: function(string $nivel, string $mensaje) */
    private $logger;

    /** @var bool Activa la traza SMTP de PHPMailer (solo para depurar) */
    private $depurar = false;

    public function __construct(ConfigProviderInterface $proveedorConfig, ?callable $logger = null)
    {
        $this->proveedorConfig = $proveedorConfig;
        $this->logger = $logger;
    }

    /**
     * Activa/desactiva la salida de depuracion SMTP.
     * No lo dejes activo en produccion: imprime la conversacion SMTP completa.
     */
    public function setDepurar(bool $depurar): void
    {
        $this->depurar = $depurar;
    }

    /**
     * Envia un correo HTML.
     *
     * @param string $destinatario Correo destino.
     * @param string $asunto       Asunto del mensaje.
     * @param string $cuerpoHtml   Cuerpo en HTML.
     * @param string $cuerpoTexto  Alternativa en texto plano (opcional pero recomendada).
     *
     * @throws CorreoException si el destinatario es invalido o el envio falla.
     */
    public function enviar(
        string $destinatario,
        string $asunto,
        string $cuerpoHtml,
        string $cuerpoTexto = ''
    ): bool {
        if (!filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
            throw new CorreoException("Correo electronico de destino no valido: {$destinatario}");
        }

        $config = $this->config ?: ($this->config = $this->proveedorConfig->obtener());

        try {
            $mail = new PHPMailer(true);

            $mail->isSMTP();
            $mail->Host = $config->getHost();
            $mail->Port = $config->getPuerto();
            $mail->SMTPAuth = true;
            $mail->Username = $config->getUsuario();
            $mail->Password = $config->getClave();

            if ($config->getCifrado() !== '') {
                $mail->SMTPSecure = $config->getCifrado();
            }

            if ($this->depurar) {
                $mail->SMTPDebug = 2;
            }

            $mail->CharSet = 'UTF-8';
            $mail->setFrom($config->getUsuario(), $config->getNombreRemitente());
            $mail->addAddress($destinatario);
            $mail->Subject = $asunto;
            $mail->isHTML(true);
            $mail->Body = $cuerpoHtml;

            if ($cuerpoTexto !== '') {
                $mail->AltBody = $cuerpoTexto;
            }

            $mail->send();

            $this->log('info', "Correo enviado a {$this->enmascarar($destinatario)} | asunto: {$asunto}");

            return true;
        } catch (PHPMailerException $e) {
            $this->log('error', "Fallo SMTP enviando a {$this->enmascarar($destinatario)}: " . $e->getMessage());
            throw new CorreoException('No fue posible enviar el correo: ' . $e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            $this->log('error', "Error inesperado enviando a {$this->enmascarar($destinatario)}: " . $e->getMessage());
            throw new CorreoException('Error inesperado al enviar el correo.', 0, $e);
        }
    }

    /**
     * Enmascara un correo para logs y para mostrar en pantalla.
     * Ej: usuario@dominio.com -> us*****@dominio.com
     */
    public static function enmascarar(string $email): string
    {
        if ($email === '' || strpos($email, '@') === false) {
            return '';
        }

        list($nombre, $dominio) = explode('@', $email, 2);

        if (strlen($nombre) > 2) {
            $nombre = substr($nombre, 0, 2) . str_repeat('*', strlen($nombre) - 2);
        }

        return $nombre . '@' . $dominio;
    }

    private function log(string $nivel, string $mensaje): void
    {
        if ($this->logger !== null) {
            call_user_func($this->logger, $nivel, $mensaje);
        }
    }
}
