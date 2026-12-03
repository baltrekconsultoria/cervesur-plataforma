# Cervesur — MON-BI-EMAIL v1 · Monitoreo de alertas por correo (02/12/2026)

## Objetivo y alcance

Implementar una **primera versión operativa de detección de incidencias** de actualización de Power BI utilizando las notificaciones que llegan al buzón autorizado del responsable técnico, **sin exigir acceso administrativo al tenant Power BI**.

**Evidencia real de 02/12/2026:** conexión MCP de Microsoft Outlook verificada sobre el buzón autorizado. Se buscaron notificaciones de refresh y se consultaron 6 mensajes relacionados con Cervesur, sin cambiar, mover, enviar ni marcar correos.

### Resultado del sondeo

| Fecha evento (UTC) | Modelo | Workspace | Diagnóstico de correo | Estado de incidente |
|---|---|---|---|---|
| 2026-11-20 02:02–02:14 | A.Wedemeyer | PRESUPUESTO_CRED_TEXT | Oracle ODBC ORA-03113 | Histórico; se verificó posteriormente recuperación manual en piloto |
| 2026-11-20 02:02–02:14 | D.Vásquez | PRESUPUESTO_CRED_TEXT | Oracle ODBC ORA-03113 | Histórico; se verificó posteriormente recuperación manual en piloto |
| 2026-11-20 02:02–02:14 | C.Belon | PRESUPUESTO_CRED_TEXT | Oracle ODBC ORA-12170 | Histórico; se verificó posteriormente recuperación manual en piloto |
| 2026-11-20 02:02–02:14 | F.Vásquez | PRESUPUESTO_CRED_TEXT | Oracle ODBC ORA-12170 | Histórico; se verificó posteriormente recuperación manual en piloto |
| 2026-11-20 02:02–02:14 | T.Roconconi | PRESUPUESTO_CRED_TEXT | Oracle ODBC ORA-12170 | Histórico; se verificó posteriormente recuperación manual en piloto |
| 2026-11-29 22:30–23:23 | CUENTAS_A.Corzo | PRESUPUESTO_OTROS | Power BI gateway MashupDataAccessError / timeout de operación | Seguimiento: reintento manual del 02/12 tenía status Unknown al consultarse; resolución no confirmada |

Todas las horas son UTC (en Lima, UTC-05, restar 5 horas). No asumir que las cinco fallas simultáneas del piloto son cinco incidentes independientes de infraestructura: pudieron pertenecer al mismo episodio de conectividad. No publicar identificadores de mensajes del buzón, texto literal del cuerpo, direcciones personales, tokens ni enlaces protegidos.

## Hallazgos del formato de correo

La notificación incluye:
- Asunto ES: `No se pudo llevar a cabo la actualización: <modelo> no se pudo actualizar`.
- Asunto EN: `Refresh failed: <modelo> has failed to refresh`.
- Nombre de modelo; vínculo a `app.powerbi.com/groups/{workspaceId}/settings/datasets/{datasetId}` (reconocer UUID del workspace y dataset).
- Estructura `error.code`, `UnderlyingErrorMessage` y, si corresponde, códigos ODBC/Oracle.
- Hora de inicio y fin, próxima ejecución anunciada, ID de actividad y solicitud.
- Puede incluir enlaces reescritos (SafeLinks); no seguir automáticamente URLs externos ni confiar en HTML no verificado.

Los modelos `Completed` **no generan necesariamente correo**; la ausencia de alertas no demuestra éxito ni significa que todos los 169 informes se actualizaron.

## Estrategia de entrega progresiva

**A. Monitor operativo desde ChatGPT (disponible):** consulta de solo lectura en Outlook MCP de correos Power BI, clasificación de errores y resumen bajo demanda. Las seis notificaciones reales demostraron que funciona. No requiere elevar roles Microsoft Entra. El MCP de ChatGPT **no concede automáticamente a la VPS acceso al buzón**, ni instala un proceso periódico en el servidor.

**B. Módulo de incidencias en la plataforma administrativa (siguiente incremento):**
1. Guardar solo metadatos necesarios: workspaceId, datasetId, modelo, fecha y hora, tipo/causa, estado de triage, received_at y hash de identidad para deduplicación.
2. Origen de mensajes autorizado: una integración de correo separada (p.ej. Power Automate o Microsoft Graph con OAuth correctamente autorizado). Confirmar licenciamiento/permisos de la opción elegida. No copiar tokens de MCP a servidor.
3. Conectar un endpoint interno autenticado con autenticación fuerte, idempotencia, registros saneados, validación de emisor/plantilla, límites de tamaño y protección contra HTML adversarial. Nunca exponer credenciales en navegador.
4. Panel solo para administradores autorizados: incidencias recientes, clasificación, empresa/cuenta/workspace, responsable, seguimiento y fecha de último sondeo. Marcar explícitamente `Sin incidencias notificadas`, no `100 % exitoso`.
5. Registrar por separado el ciclo de vida de cada incidente: Nuevo / En revisión / Resuelto (verificado) / Falso positivo; un correo fallido no queda resuelto sin evidencia posterior.
6. Controles de seguridad: evitar almacenar cuerpo completo del correo, evitar su publicación en GitHub, limitar retención, registrar auditoría e incluir configuración de consentimiento del titular del buzón y cliente.

**C. Backlog opcional:** lectura Power BI REST API para éxitos, horas reales y controles de omisión de ejecución; depende de habilitar una identidad de servicio y permisos del tenant. No bloquear versión de alertas por esta fase.

## Decisión funcional

Priorizar MON-BI-EMAIL como **v1 de alertas**, con verificación manual MCP ya probada. Dejar PR #38 de Entra/app-only documentado para futuro, sin más privilegios, certificados ni secretos por ahora. El paso siguiente para codificar un panel automático es seleccionar/autorizar el mecanismo de **entrega continua desde Outlook a backend**; la conexión MCP personal usada en este chat no equivale a una cuenta/credencial del backend.

## Criterio de aceptación del MVP

- Reconoce plantillas ES/EN reales y extrae solo metadatos necesarios.
- Encuentra 6 avisos históricos en el conjunto de prueba, sin confundir una sola falla Oracle compartida con 5 causas independientes.
- Deduplica mensajes y ejecuciones; no marca automáticamente «resuelto».
- Muestra causa y fecha en America/Lima.
- No muestra KPI `169/169 exitosos` basándose en correos.
- No altera informes, gateway, Oracle, cuentas Entra ni programaciones.

