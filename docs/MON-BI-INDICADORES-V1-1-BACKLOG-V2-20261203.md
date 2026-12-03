# MON-BI · Indicadores V1.1 y backlog de medición real V2 (03/12/2026)

**Alcance:** solo libro maestro Excel privado en OneDrive/SharePoint de Baltrek y revisión por tarea semanal. **Sin cambios en la plataforma, Power BI, Oracle, gateway, permisos, refresh schedules ni cron en VPS.** No publicar el Excel o información sensible en GitHub.

## V1.1 — indicadores semanales (origen de alertas Outlook)

- Universo documental de referencia: **169 informes** (inventario; no conciliado aún con modelos semánticos únicos ni cobertura efectiva).
- **Modelos con fallo notificado en la semana:** contar de forma diferenciada por workspace ID + dataset ID + semana Lima, con reintentos/notificaciones repetidas de un mismo modelo contados una sola vez.
- **Porcentaje orientativo semanal**: modelos únicos con al menos un **error notificado** / 169 informes del inventario × 100. Ejemplos: 1/169 = 0,59 %; 5/169 = 2,96 %. Se debe etiquetar **“Modelos con fallo notificado / 169 (indicador orientativo)”**, jamás “tasa real de fallos de ejecuciones” o “% de éxito”. No se puede inferir qué modelos se ejecutaron, quedaron omitidos o actualizaron correctamente de la ausencia de notificaciones.
- Agregar gráfico semanal de porcentaje y tarjeta de semana vigente sin modificar el gráfico histórico de avisos o la tabla de incidentes.

## Tiempo teórico semanal (fuente documental provisional)

- Plan de lotes adaptativos **V0.2 del PR #37**: 169 registros, **53 lotes de 1–5**, ocupación proyectada **4.640 min = 77 h 20 min** y reserva **640 min = 10 h 40 min** respecto a **88 h** de ventanas disponibles.
- **Interpretación estricta:** los 4.640 minutos representan **ocupación teórica de las ventanas de calendario, con esperas y separaciones del plan**; no representan tiempo máquina acumulado ni suma de duraciones efectivas de todas las actualizaciones.
- La cifra se repite como escenario de comparación semana a semana, mientras sus parámetros no cambien. No extrapolar automáticamente que el plan se ejecutó.
- **Bloqueo de fuente:** el enlace del archivo XLSX exacto proporcionado por el usuario, alojado en otro OneDrive empresarial, devolvió **HTTP 403** con la conexión disponible el 03/12. Por tanto la V1.1 usa el dato **V0.2 documentado en GitHub solo como provisional**, no el XLSX verificado ni un valor medido; revalidar cuando se conceda acceso.
- Preferir parámetros de Excel editables, fórmulas para las métricas y gráficos ligados a las tablas semanales. Conservar los ajustes manuales existentes.

## Operación y supervisión

- Revisión de lunes **08:00 America/Lima**: semana previa completa, añadir avisos nuevos (deduplicación), actualizar libro, reportar estado del archivo.
- Supervisión independiente de lunes **09:00 America/Lima**: validar si la primera tarea se ejecutó o quedó sin confirmación.
- **Notificaciones:** a dos buzones expresamente aprobados por el responsable, no publicar sus direcciones en GitHub público. Distinguir FINALIZADA/PARCIAL/FALLIDA/BLOQUEADA/SIN CONFIRMACIÓN. No afirmar éxito si no se confirma persistencia y no prometer correo si Outlook falla.
- El libro **permanece privado en SharePoint/OneDrive**, no versionar sus datos personales, enlaces de Power BI ni identificadores de correo.

## Backlog V2 — tiempos reales y tasa de éxito de actualización

**No implementar todavía.** Requiere permisos de Power BI REST API y reconciliación 169 informes ↔ modelos semánticos reales (datasetId). Las dos cuentas y sus workspaces deben validarse separadamente, con permisos mínimos sobre historiales.

Objetivo futuro:
1. Consultar API Power BI de solo lectura de modelos e historiales de refresh, en forma segura desde backend autorizada o proceso de análisis, con control de accesos y retención.
2. Capturar fecha/hora de inicio y fin UTC, status Completed/Failed/Unknown, duración **real**, tipo Scheduled/OnDemand y modelo.
3. Definir denominador **ejecuciones esperadas** según refreshSchedule real y deduplicar reintentos; medir tasa REAL de éxito/fallo y ejecuciones omitidas.
4. Comparar cada semana horas de ocupación calendario, tiempos reales por empresa/modelo, percentiles, desviación respecto al plan y superposiciones.
5. Mantener confidencialidad y evitar mutaciones de horarios, modelos o gateway. Separar aprobación de app-only, tenant settings y permisos sobre workspaces (ver PR #38).

**Estado V2:** BACKLOG; identidad de servicio y autorización API no validadas en el punto de corte. Cualquier cambio de permisos necesita aprobación independiente.
