import { Link } from "react-router-dom";
import "../assets/css/legal.css";
import { LegalLayout } from "./LegalLayout";

export function TerminosConelecVehiculos() {
    return (
        <LegalLayout>
            <main className="doc">
                <div className="doc-head">
                    <h1>Condiciones del Servicio · Conelec Vehículos</h1>
                    <p className="doc-org">FJD GROUP S.A.S.</p>
                </div>

                <div className="meta">
                    <table>
                        <colgroup>
                            <col style={{ width: '50%' }} />
                            <col style={{ width: '50%' }} />
                        </colgroup>
                        <tbody>
                            <tr className="odd">
                                <td><strong>Aplicación</strong></td>
                                <td>Conelec Vehículos (Android)</td>
                            </tr>
                            <tr className="even">
                                <td><strong>Versión</strong></td>
                                <td>1.0</td>
                            </tr>
                            <tr className="odd">
                                <td><strong>Vigente desde</strong></td>
                                <td>28 de diciembre de 2026</td>
                            </tr>
                            <tr className="even">
                                <td><strong>URL de publicación</strong></td>
                                <td>https://fjdsas.com.co/legal/terminos-conelec-vehiculos</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <hr />

                <h2 id="quien-ofrece-la-app">1. Quién ofrece la app</h2>
                <p>Conelec Vehículos es un producto de <strong>FJD GROUP S.A.S.</strong>, sociedad comercial colombiana con NIT 901437071-8, domiciliada en Montería, Córdoba, Colombia (en adelante, «FJD» o «nosotros»). Sirve para registrar inspecciones y formatos de vehículos, gastos y novedades, y enviarlos al sistema de la empresa para la que trabajas.</p>

                <h2 id="quien-puede-usarla">2. Quién puede usarla</h2>
                <p>Solo las personas a quienes la empresa cliente de FJD (por ejemplo, tu empleador o contratante) autorice. No existe registro público: nadie puede crear su propia cuenta. Las cuentas las crea la empresa cliente o FJD a solicitud de ella. Para entrar necesitas tu código de usuario y una verificación en dos pasos (2FA). La app no guarda contraseñas.</p>

                <h2 id="tu-cuenta">3. Tu cuenta</h2>
                <ul>
                    <li>Tus credenciales son personales. No las compartas ni dejes tu sesión abierta en un teléfono ajeno.</li>
                    <li>Todo lo que se registre con tu cuenta se entiende hecho por ti.</li>
                    <li>Si pierdes el teléfono o sospechas que alguien usó tu cuenta, avisa de inmediato a tu empresa o a FJD.</li>
                </ul>

                <h2 id="uso-permitido">4. Uso permitido</h2>
                <ul>
                    <li>Registra solo información veraz y relacionada con tu trabajo.</li>
                    <li>Las fotos y firmas deben ser evidencia de la labor, del vehículo o del gasto. No fotografíes personas ajenas ni asuntos privados.</li>
                    <li>No intentes entrar a datos de otros usuarios, alterar la app, saltarte sus controles ni aplicar ingeniería inversa.</li>
                    <li>No uses la app para fines distintos a la operación para la que te dieron acceso.</li>
                </ul>

                <h2 id="datos-copias-de-respaldo-y-soporte">5. Datos, copias de respaldo y soporte</h2>
                <ul>
                    <li>La información que registras pertenece a la empresa cliente. FJD la trata por cuenta de ella, como Encargado del tratamiento, y no la usa para fines propios.</li>
                    <li>La app guarda tus registros en el teléfono y los envía a los servidores cuando hay conexión.</li>
                    <li>Puedes generar una copia de respaldo y subirla. El equipo de soporte de FJD puede acceder a ella para ayudarte a recuperar o revisar tus registros.</li>
                    <li>El tratamiento de datos personales se explica en la <Link to="/politicas-privacidad">Política de Privacidad</Link>. Para ejercer tus derechos como titular, escribe a tu empresa o a analistaadministrativo@fjdsas.com.co.</li>
                </ul>

                <h2 id="ubicacion-y-permisos">6. Ubicación y permisos</h2>
                <p>La app puede pedir cámara, ubicación y almacenamiento para capturar evidencia y cerrar gestiones. La ubicación se toma solo mientras la app está abierta y en uso. No accede al micrófono, contactos ni calendario. Puedes negar un permiso, pero esa función puede dejar de estar disponible.</p>

                <h2 id="propiedad-intelectual">7. Propiedad intelectual</h2>
                <p>La app, su código, diseño y la marca Conelec son de FJD. Se te concede un derecho de uso personal, limitado, no exclusivo y revocable, solo mientras tengas acceso autorizado. No puedes copiarla, distribuirla, sublicenciarla ni extraer su código.</p>

                <h2 id="disponibilidad-y-actualizaciones">8. Disponibilidad y actualizaciones</h2>
                <p>Procuramos que la app funcione sin interrupciones, pero puede haber mantenimientos, fallas de conexión o cambios. Cuando haya una actualización, es necesario que descargues e instales la última versión para seguir usando la app.</p>

                <h2 id="suspension">9. Suspensión</h2>
                <p>Se puede suspender o cerrar una cuenta si se incumplen estas condiciones, si termina tu vínculo con la empresa cliente, si la empresa lo solicita o por razones de seguridad.</p>

                <h2 id="responsabilidad">10. Responsabilidad</h2>
                <p>La app es una herramienta de trabajo y se ofrece tal como está. En lo que permita la ley, FJD no responde por pérdidas causadas por fallas ajenas a ella (red, teléfono, mal uso) ni por registros que no se hayan enviado por falta de conexión. Esto no limita derechos que la ley no permita limitar.</p>

                <h2 id="relacion-con-otros-documentos">11. Relación con otros documentos</h2>
                <p>Si existe un contrato entre FJD y tu empresa, ese contrato prevalece en lo que regule. En lo demás aplican estas condiciones y los <Link to="/legal/terminos-y-condiciones">Términos y Condiciones generales de FJD</Link>.</p>

                <h2 id="cambios">12. Cambios</h2>
                <p>Podemos actualizar estas condiciones. La versión vigente estará siempre en esta página, con su fecha. Si sigues usando la app, aceptas la versión vigente.</p>

                <h2 id="ley-aplicable">13. Ley aplicable</h2>
                <p>Estas condiciones se rigen por las leyes de la República de Colombia. Las controversias se someterán a los jueces competentes de Montería, Córdoba, sin perjuicio de los derechos que la ley reconozca a los consumidores.</p>

                <h2 id="contacto">14. Contacto</h2>
                <ul>
                    <li>Soporte: <a href="mailto:servicioalcliente@fjdsas.com.co">servicioalcliente@fjdsas.com.co</a></li>
                    <li>Datos personales (Habeas Data): <a href="mailto:analistaadministrativo@fjdsas.com.co">analistaadministrativo@fjdsas.com.co</a></li>
                    <li>Teléfono: +57 305 238 4659 · Montería, Córdoba, Colombia</li>
                </ul>
            </main>
        </LegalLayout>
    );
}
export default TerminosConelecVehiculos;
