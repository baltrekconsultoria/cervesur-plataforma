# CERVESUR — MON-BI-01: diagnóstico de autorizaciones y diseño de lectura de históricos

Fecha: 2026-12-02  
Estado: **DISEÑO / READINESS — BLOQUEADO PARA CONEXIÓN REAL HASTA VERIFICAR PERMISOS**  
Alcance: módulo de monitoreo en la plataforma administrativa, **solo lectura** de estados/históricos de actualizaciones Power BI. No reprograma, ejecuta, cancela ni modifica modelos o refreshes.

## 1. Evidencia verificada en repositorio (main, solo lectura)

- `backend/controllers/PowerBIController.php` implementa obtención de un token con flujo OAuth 2.0 client_credentials para Power BI y configura el recurso de Power BI.
- `backend/models/PowerBIModel.php` consulta los campos de aplicación Power BI (`powerbi_client`, `powerbi_clientsecret`, `powerbi_tenant`) y referencias (`grupo_id`, `reporte_id`) asociadas a los reportes. **La existencia de estos campos no prueba que la aplicación tenga acceso a los historiales ni demuestra que las dos cuentas pertenezcan al mismo tenant.**
- `backend/router/PowerBIRouter.php` utiliza un flujo existente para obtener tokens de acceso a los reportes. Este flujo no debe reutilizarse exponiendo tokens administrativos en el navegador.
- No se localizó implementación del monitor de historiales en los archivos inspeccionados. No se consultaron valores productivos de secretos, y no se ejecutó autenticación de Power BI.

## 2. Requisitos efectivos Microsoft (pendientes de comprobar con el cliente)

1. **Identidad de Microsoft Entra:** identificar para cada cuenta el tenant ID (solo identificador), app/client ID (solo identificador), clase de identidad, expiración de credenciales y si es una identidad compartida. No solicitar el secreto en chat o correo; preferir identidad dedicada de monitoreo o reutilizar solo tras revisar el alcance y aislamiento.
2. **Configuración de tenant para service principal:** confirmar con Administrador de Fabric/Power BI que la identidad puede usar Power BI APIs/Fabric public APIs mediante grupo de seguridad específico, según el nombre mostrado en su tenant. No abrir privilegios a toda la organización.
3. **Autorización en los workspaces:** añadir o verificar la identidad en los espacios de trabajo que contienen los modelos. El endpoint de historial exige permiso de escritura sobre el modelo, pese a ser una operación GET. Asignar la mínima función de workspace que permita realmente el endpoint; probar un único modelo antes de extenderla.
4. **Dos cuentas y tenants:** validar si los dos usuarios de Power BI operan dentro de un tenant común o tenants diferentes. Si son distintos, gestionar identidad y autorización por tenant.
5. **IDs y conciliación:** comprobar groupId/workspaceId y datasetId (modelo semántico) reales; el inventario de 169 informes no implica 169 modelos distintos ni garantiza que `reporte_id` sea `datasetId`.
6. **Autorización funcional del cliente:** aprobar almacenamiento temporal y uso interno de metadatos de estados, errores y duración; definir personas autorizadas a ver el panel, periodo de retención y responsables de alertas. Evitar exponer consultas, credenciales, SQL o datos sensibles del origen.
7. **No es requisito dar acceso a Oracle:** el módulo consume metadatos devueltos por Power BI, no consulta la vista Oracle pendiente de los estados financieros.

## 3. Rutas API a validar SIN escrituras

- `GET /v1.0/myorg/groups/{groupId}/datasets` — conciliación de modelos accesibles.
- `GET /v1.0/myorg/groups/{groupId}/datasets/{datasetId}/refreshes?$top=...` — historial de refresh y errores; historial OneDrive excluido.
- `GET /v1.0/myorg/groups/{groupId}/datasets/{datasetId}/refreshSchedule` — calendario configurado.
- `GET /v1.0/myorg/groups/{groupId}/datasets/{datasetId}/refreshes/{refreshId}` — detalles de una ejecución, cuando aplique.

**No incorporar POST /refreshes, PATCH /refreshSchedule, endpoints administrativos tenant-wide ni cambios en gateway o credenciales.**

## 4. Diferencia de modalidades OAuth

- En modo **usuario delegado**, las llamadas requieren scopes OAuth pertinentes (ej. `Dataset.Read.All`) y el consentimiento que corresponda; permisos de dataset aplicables.
- En modo **service principal / app-only**, Microsoft indica que no se requieren scopes delegados configurados en la aplicación para las Power BI REST APIs de usuario; el acceso se administra con tenant settings y permisos de workspace/modelo. No agregar scopes amplios ni consentimiento global por inercia.
- Para este proyecto priorizar app-only con segregación y revisión de permisos. El hecho de obtener token OAuth no equivale a autorización a leer historial.

Documentación:
- https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-refresh-history-in-group
- https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-datasets-in-group
- https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-refresh-schedule-in-group
- https://learn.microsoft.com/en-us/power-bi/developer/embedded/embed-service-principal
- https://learn.microsoft.com/en-us/fabric/admin/service-admin-portal-developer

## 5. Puertas de entrega

**MON-BI-01A — Inventario seguro:** tabla de cuentas, tenants (sin secretos), workspaces, modelo y referencia a reporte; conciliación de cardinalidad y permisos vigentes. Solo lectura.

**MON-BI-01B — Validación de autenticación:** prueba manual de `GET` sobre 1 modelo por cuenta, registrar solo HTTP status, duración y errores saneados (401/403/200); no registrar access token ni secret. Gate: 200 y acceso verificable en ambos ámbitos.

**MON-BI-01C — Ingesta de monitoreo:** job servidor con credencial segura, llamadas acotadas con limitación de tasa/backoff, snapshots idempotentes de historial y calendario; auditoría y retención configurada. No almacenar el texto íntegro de posibles errores sensibles.

**MON-BI-02 — Vista administrativa:** ratio de cobertura semanal, estado del último refresh, atraso vs. horario, duración, seguimiento de fallos y filtros por cuenta/empresa/workspace. No interpretar 169 informes como 169 modelos sin conciliación.

**MON-BI-03 — Avisos:** notificaciones con deduplicación y permisos; no automáticos hasta aprobación explícita.

## 6. Pregunta única para resolver con el cliente o administrador de Microsoft

¿La identidad de aplicación existente de Cervesur está autorizada mediante las configuraciones del tenant y tiene permiso suficiente sobre los workspaces de **ambas** cuentas para consultar `GET refresh history`? Si no, solicitar la habilitación limitada o una identidad de monitoreo específica.

**Compromiso operativo:** no modificar programas de actualización ya funcionando; no cambiar Oracle/gateway; no recopilar contraseñas ni secretos en GitHub.


## 7. Evidencia de autenticación interactiva, 02/12/2026

La cuenta delegada `adminpbi@cercorp.com.pe` inició sesión mediante `Connect-PowerBIServiceAccount` en el tenant previamente identificado. Tres consultas iniciales a un workspace/modelo/historial devolvieron HTTP 401. Se cerró y reabrió la sesión de forma local, y se obtuvo token mediante `Get-PowerBIAccessToken` (sin imprimirlo).

**Prueba posterior:** `Invoke-PowerBIRestMethod -Url groups -Method Get` = PASS (2 workspaces); `Invoke-RestMethod` directo a `/v1.0/myorg/groups` = PASS (2 workspaces). No hay evidencia aún de que el workspace de `CUENTAS_A.Corzo` esté incluido en esos dos ni de que el dataset/historial devuelva HTTP 200. El 401 inicial no permite concluir que la cuenta carezca de permisos de escritura sobre el dataset.

**Puerta inmediata:** listar de forma saneada nombre e ID de los dos workspaces visibles, comparar contra workspace objetivo `PRESUPUESTO_OTROS`, y solo entonces probar GET dataset/historial. Si no está en la lista, verificar la segunda cuenta; **dos workspaces visibles no equivalen a dos cuentas Power BI**. No autorizar cambios de tenant, roles, client secrets ni programación hasta contar con resultados.

**Alcance del PASS:** demuestra autenticación delegada interactiva, no una identidad desatendida para ejecutar el monitor en la plataforma.

## 8. Conciliación de las dos cuentas, 02/12/2026

La matriz histórica de noviembre permite diferenciar los permisos por cuenta, no solo por workspace: **Cuenta 1** (usuario de publicación principal) tiene 71 registros: 61 en PRESUPUESTO_CRED_TEXT y 10 asociados históricamente a CERVESUR_PILOTO_CREDITEX. **Cuenta 2** tiene 98 registros asociados a PRESUPUESTO_OTROS. No guardar las credenciales de esas cuentas en este documento público.

El modelo CUENTAS_A.Corzo corresponde a Cuenta 2/PRESUPUESTO_OTROS; por tanto, la prueba GET con una sesión activa de Cuenta 1 no validaba ese recurso. El mensaje 401, sin comprobación de pertenencia/alcance, no demostraba falta de escritura sobre el dataset.

Para Cuenta 1 se selecciona como modelo control **CENTROS_A.Diaz**, cuya ubicación Raíz/PRESUPUESTO_CRED_TEXT coincide entre la matriz y la captura actual. Secuencia GET: enumerar workspaces -> resolver el workspace por ID/nombre -> GET datasets de ese workspace -> resolver datasetId por nombre exacto -> GET refresh history. No usar GUID del modelo de Cuenta 2.

**Discrepancia detectada:** CENTROS_A.Baquedano aparece en la matriz con workspace piloto pero con URL histórica al workspace principal; la captura actual lo muestra en la raíz de PRESUPUESTO_CRED_TEXT. Reconciliar con API antes de contar el modelo como existente en un workspace.

**Estado actual:** autenticación delegated API GET groups = PASS (2 workspaces); falta demostrar lectura GET datasets y refreshes de CENTROS_A.Diaz y repetir después con Cuenta 2. Sin escrituras, sin cambios de programación.

## 9. MON-BI-01B — GET historial PASS en Cuenta 1 (02/12/2026)

**Evidencia enviada por operador (PowerShell, solo lectura):** identidad interactiva de Cuenta 1, workspaces enumerados en respuesta API:
- `PRESUPUESTO_CRED_TEXT` — `90fbc024-1022-4994-bd37-17c9999f7804`.
- `CERVESUR_PILOTO_CREDITEX` — `a7c98bef-5578-4bbb-8457-89f0f00776db`.

Para modelo `CENTROS_A.Diaz`, en `PRESUPUESTO_CRED_TEXT`, llamadas GET a listado de workspaces, listado de datasets e historial del dataset = **PASS**. El ID real de dataset fue descubierto por la API, sin utilizar IDs de otro workspace. 

**Respuesta del historial:**

| Tipo | Inicio UTC | Fin UTC | Estado | Duración |
|---|---|---|---|---|
| Scheduled | 2026-12-02 05:01:07.227 | 2026-12-02 06:10:51.617 | Completed | 01:09:44.390 |
| Scheduled | 2026-11-25 05:01:05.127 | 2026-11-25 06:11:46.290 | Completed | 01:10:41.163 |
| WebModeling | 2026-11-03 03:51:50.150 | 2026-11-03 04:53:37.637 | Completed | 01:01:47.487 |
| OnDemand | 2026-07-06 16:17:19.070 | 2026-07-06 18:31:17.693 | Completed | 02:13:58.623 |

**Hallazgos:** cuenta 1 puede consultar historiales con autenticación **delegada interactiva**. Las dos últimas ejecuciones programadas de A.Diaz duran 69m44s y 70m41s (promedio ~70m13s), dato para calibrar carga. Las cuatro entradas retornadas no prueban cobertura ni estado del resto de los 169 informes.

**Siguiente gate:** cerrar sesión de Cuenta 1, iniciar sesión explícita con Cuenta 2, validar nombre de usuario antes de consultar y ejecutar `GET groups` → `GET datasets` → `GET refreshes` para modelo `CUENTAS_A.Corzo` en workspace `PRESUPUESTO_OTROS`. Seguidamente definir autenticación no interactiva del proceso servidor, con permisos adecuados y sin publicar tokens.

**No ejecutar cambios:** programación de refreshes, gateway, Microsoft Entra, ni Oracle EBS.

## 10. MON-BI-01D — Comprobación automática app-only preparada (02/12/2026)

**Estado: QA preparado en GitHub, NO ejecutado todavía contra las credenciales reales del servidor.**

- Revisión del backend: `PowerBIController::getAccessToken()` usa OAuth2 `client_credentials` con los identificadores/secretos de aplicación almacenados en `empresa`. Por ello existe una vía potencial para autenticar sin sesión humana. El acceso a `GET refreshes` no está demostrado solo por emitir tokens.
- Herramienta incorporada: `ops/mon-bi/verify-app-auth-readonly.php`, solo CLI. Consulta los registros activos de `empresa` vía `backend/lib/db.php`, deduplica credenciales de app y solicita tokens usando la misma configuración existente. Después ejecuta únicamente `GET groups`, `GET datasets` y `GET refreshes` para modelos seleccionados. La petición de token `POST` es parte de OAuth, NO ejecuta ningún refresh en Power BI.
- Runbook e interpretación de resultados: `ops/mon-bi/README.md`. El script está restringido a 12 identidades existentes y nunca imprime secretos, tokens ni respuesta completa de Microsoft.
- Los dos objetivos son `CENTROS_A.Diaz` en `PRESUPUESTO_CRED_TEXT` y `CUENTAS_A.Corzo` en `PRESUPUESTO_OTROS`, cuyos historiales ya se consultaron con usuarios delegados.
- El CI de backend revisa también la sintaxis PHP de `ops/mon-bi` en el PR; el resultado CI aún debe confirmarse.
- No se implementó job automático ni se modificaron las programaciones, roles de Microsoft, secretos, gateway, Oracle o producción.

**Puerta de aceptación:** `RESUMEN_TARGET_1=PASS` y `RESUMEN_TARGET_2=PASS` en el servidor autorizado. Si el token es válido pero el workspace no aparece o falla el historial con 401/403, no ampliar permisos automáticamente: registrar códigos, revisar habilitación de service principal mediante Microsoft Power BI Admin Portal y acceso de la aplicación al workspace.

**Nota de licenciamiento:** no se necesita comprar Microsoft Fabric como producto. La opción de tenant para identidades de servicio puede aparecer como `Service principals can call Fabric public APIs`/`Allow service principals to use Power BI APIs` incluso si el cliente solo usa Power BI.


## 11. MON-BI-01D — Preflight VPS realizado (02/12/2026)

El operador se conectó a la VPS `192.168.200.12`, clonó la rama de diagnóstico en `~/cervesur-mon-bi-qa`, verificó el archivo `ops/mon-bi/verify-app-auth-readonly.php` y obtuvo `No syntax errors detected` en PHP 8.3.6. Extensión `pdo_mysql` presente.

**Bloqueo pendiente:** el checkout aislado tiene `CONFIGURACION=NO_DISPONIBLE` porque `backend/.env` no se versiona. El probe de autenticación app-only **no se ha ejecutado**. Localizar el `.env` del backend operativo sin mostrar su contenido. Preferir acceso temporal de solo lectura desde el checkout QA, sin copiar secretos y eliminando toda referencia temporal al finalizar. Si no existe un `.env` utilizable, revisar el método real de provisión de configuración antes de ejecutar.

**No confundir:** PHP lint PASS no equivale a autenticación app-only PASS ni a acceso a los 169 modelos. No modificar producción, ni permisos de archivos de producción, ni programación de refreshes.


## 12. MON-BI-01D — Resultado real del probe app-only en VPS (02/12/2026)

El operador ejecutó el CLI en un entorno temporal de permisos apropiados como `www-data`, con acceso de lectura al `/var/www/cervesur/backend/.env`. PHP lint = PASS, la consulta SELECT a `empresa` no devolvió excepción, y el resultado del script fue:

```
MON_BI_APP_PROBE=READ_ONLY
APLICACIONES_CON_CREDENCIALES=0
RESULTADO=REVISAR_CANTIDAD_APLICACIONES
```

**Diagnóstico:** no se encontró ninguna terna tenant/client/secret que pasara los filtros del script entre las empresas activas de la base indicada por ese `.env`. Esto **no es** error de Microsoft ni evidencia de falta de permisos service principal: no se llegó a pedir token. Posibles motivos: credenciales ausentes, tenant/client que no cumplen el patrón de UUID, o `.env` de una instalación no correspondiente a la aplicación productiva. Tampoco se conoce aún cuántas empresas activas hay en esa base.

**Siguiente puerta de diagnóstico de solo lectura:** contar empresas activas y presencia/validez de cada uno de los tres campos, sin imprimir valores de credenciales, y confirmar que el backend activo usa la base esperada. No copiar secretos a GitHub ni alterar `.env`, permisos, datos o programaciones.


## 13. MON-BI-01D — Conteo de credenciales productivas consultadas (02/12/2026)

Auditoría de solo lectura, ejecutada por el operador con la identidad \`www-data\` sobre la base configurada en \`/var/www/cervesur/backend/.env\`:

| Indicador | Conteo |
|---|---:|
| EMPRESAS_ACTIVAS | 5 |
| TENANT_PRESENTE | 1 |
| TENANT_FORMATO_VALIDO | 0 |
| CLIENT_PRESENTE | 1 |
| CLIENT_FORMATO_VALIDO | 0 |
| SECRET_PRESENTE | 0 |
| CREDENCIALES_COMPLETAS | 0 |
| CREDENCIALES_VALIDAS | 0 |
| DIAGNOSTICO | PASS_SOLO_LECTURA |

**Interpretación:** la BD seleccionada no tiene tríos válidos \`tenant + client + secret\` y **no se efectuó ninguna llamada OAuth a Microsoft**. No significa que Microsoft esté rechazando credenciales ni que falte instalar un login; falta localizar la fuente de credenciales del despliegue operativo. El backend conserva soporte de código para \`client_credentials\`, pero eso no prueba que lo use la aplicación activa.

**Siguiente paso:** contrastar de forma solo lectura las ocho instalaciones \`/var/www/cervesur\`, \`/opt/cervesur-react-usuarios\`, \`/opt/cervesur-react-admin\`, \`/opt/cervesur-react-prueba\`, \`/opt/cervesur-react-piloto\`, \`/opt/cervesur-react-ro\`, \`/opt/cervesur-react-compat\`, \`/opt/cervesur-react-admin-qa\`. Contar empresas, campos de aplicación presentes y credenciales completas por base, sin revelar hosts, nombres de BD, credenciales o tokens. Verificar que la base elegida corresponda a despliegue activo antes de reutilizar identidades. No modificar \`.env\`, permisos, tenant, roles ni cron.


## 14. Resultado real — auditoría de ocho instalaciones (02/12/2026)

Salida resumida aportada por operador:

| Directorio | Estado de consulta | Empresas activas | Secretos Power BI | Credenciales completas |
|---|---|---:|---:|---:|
| /var/www/cervesur | BD PASS | 5 | 0 | 0 |
| /opt/cervesur-react-usuarios | BD NO_CONSULTABLE | ? | ? | ? |
| /opt/cervesur-react-admin | BD NO_CONSULTABLE | ? | ? | ? |
| /opt/cervesur-react-prueba | BD PASS | 3 | 0 | 0 |
| /opt/cervesur-react-piloto | BD NO_CONSULTABLE | ? | ? | ? |
| /opt/cervesur-react-ro | BD NO_CONSULTABLE | ? | ? | ? |
| /opt/cervesur-react-compat | BD PASS | 6 | 0 | 0 |
| /opt/cervesur-react-admin-qa | BD PASS | 6 | 0 | 0 |

**Interpretación confirmada:** ninguna de las cuatro bases efectivamente consultadas contiene \`powerbi_clientsecret\` para empresas activas. Las cuatro restantes son **indeterminadas**, no cero; \`NO_CONSULTABLE\` agrupa falta de lectura de .env, error de conexión, credenciales, y otros fallos. No hay evidencia de que la identidad existente carezca de autorización Microsoft: hasta ahora no se ha llamado al endpoint OAuth de la aplicación.

**Decisión:** antes de registrar/activar una nueva aplicación Microsoft Entra o modificar permisos, determinar cuál es el despliegue activo y clasificar sanitizadamente los cuatro \`NO_CONSULTABLE\`. Evitar registrar valores de los campos; basta con contadores por entorno y una categoría de bloqueo. Si se confirma que la plataforma productiva no tiene identidad de servicio, proponer principal de servicio dedicado al monitor, integrado mediante backend con secretos gestionados de forma segura y acceso a los workspaces necesarios; autorización del administrador Power BI requerida.

**Microsoft:** Para acceder a API con identidad de servicio, el tenant requiere permitir principals de servicio y el workspace debe conceder acceso a la app o grupo de seguridad. La nomenclatura de configuración del tenant menciona Fabric aunque el cliente utilice Power BI sin contratar capacidad Fabric. GET refresh history de modelo en workspace exige Write sobre el modelo según documentación oficial.


## 15. Cuatro instalaciones restantes: conexión/consulta fallida (02/12/2026)

Resultado saneado:

- \`cervesur-react-usuarios\`: \`BD_CONEXION_O_CONSULTA_FALLIDA\`
- \`cervesur-react-admin\`: \`BD_CONEXION_O_CONSULTA_FALLIDA\`
- \`cervesur-react-piloto\`: \`BD_CONEXION_O_CONSULTA_FALLIDA\`
- \`cervesur-react-ro\`: \`BD_CONEXION_O_CONSULTA_FALLIDA\`

No se revelaron secretos ni mensajes de errores DB. El diagnóstico agrupa causas distintas (conectividad, usuario/clave, permisos de SQL, esquema, etc.) y **no permite concluir que esas cuatro bases estén vacías o que carezcan de una identidad Microsoft**. Las otras cuatro consultadas sí tienen \`SECRETOS=0\`.

**Decisión propuesta:** detener auditorías genéricas de copias históricas, identificar qué backend está atendiendo producción, y comprobar allí la configuración del servicio. Si la instancia activa carece de un servicio principal válido, configurar una identidad dedicada al monitor mediante el administrador Microsoft Entra/Power BI, habilitar solo su grupo de seguridad para la API y asignarla a los 3 workspaces, sin alterar los refreshes. La consulta de historial se debe limitar al método GET (aunque Power BI exige permiso Write sobre el dataset). El acceso interactivo de las cuentas humanas ya está probado; no equivale a acceso app-only.

Fuentes oficiales:
- https://learn.microsoft.com/en-us/power-bi/developer/embedded/embed-service-principal
- https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-refresh-history-in-group


## 16. Revisión visual Entra App registrations (02/12/2026)

Capturas del operador: \`Microsoft Entra > Registros de aplicaciones > Todas las aplicaciones\` en tenant Cervesur, sesión \`adminpbi@cercorp.com.pe\`, **28 aplicaciones encontradas**. No se observa registro con nombre inequívoco \`Cervesur\`, \`PortalBI\` o \`Power BI Monitor\`. Existe \`Portals-Monitor TRN\` con credencial indicada como vigente, pero **la captura no demuestra relación alguna con Cervesur**. Hay aplicaciones \`REPORTES GENERALES UVA-PIURA\` y otras cuyo propósito no debe inferirse solo del nombre. La columna Certificados y secretos indica vigencia visual, no autorización API, acceso a workspaces ni legitimidad de reutilización.

**Decisión recomendada:** No reutilizar/modificar una app desconocida por parecido de nombre. Preparar un registro dedicado \`CERVESUR-MONITOR-POWERBI\` dentro del tenant, sujeto a autorización del administrador/cliente. Single tenant; registro sin redirect URI para client credentials. No generar ni compartir secretos durante inspección inicial. Comprobar primero opciones de permisos de registro y acceso del administrador Power BI al tenant setting para service principals. Crear grupo de seguridad dedicado y limitar habilitación al grupo, y permisos de workspace a los tres espacios. La herramienta de consulta usará GET y control de acceso en servidor; el permiso Write en dataset que exige el API no implica autorización operativa para modificar programaciones. No tocar el gateway ni los 169 refreshes.

Microsoft Learn: https://learn.microsoft.com/en-us/power-bi/developer/embedded/embed-service-principal (señala que no son necesarios permisos delegados/aplicación configurados en Azure Portal para un SP destinado a Power BI REST); https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-refresh-history-in-group .


## 17. Nueva aplicacion Microsoft Entra registrada (02/12/2026)

- Nombre: `CERVESUR-MONITOR-POWERBI`; registro confirmando en tenant Cervesur, app Activado.
- Application Client ID: `e55a94e2-6073-4a74-9fa9-935aa13221dc`.
- Tenant ID: `133919af-32d5-4173-8d08-38d6a64d1c99` (mismo de las cuentas previamente ensayadas).
- App registration Object ID: `9be79314-a327-48ad-97bc-b4cbb51d748d` (distinto del Enterprise Application / Service Principal Object ID).
- Single tenant, sin redireccion; no se ha creado secreto/certificado.

Estado: APP_REGISTRATION=PASS, SECURITY_GROUP=PENDING, TENANT_SETTING=PENDING, WORKSPACE_ACCESS=PENDING, APP_ONLY_TOKEN=PENDING, APP_ONLY_GET_HISTORY=PENDING.

Proximo: grupo security dedicado `CERVESUR-PBI-MONITOR-SERVICE` con miembro exclusivamente la enterprise application / service principal de esta app; verificar ajuste Power BI tenant `Service principals can call Fabric public APIs` limitandolo a ese grupo. Agregar app/grupo a los tres workspaces cuando se compruebe autorizacion. El `GET refreshes` requiere Write sobre dataset, por lo que la app debe estar controlada para hacer exclusivamente GET desde backend. No habilitar los permisos de APIs de administrador ni opciones de crear workspaces o embedding (no requeridos por monitor). Elegir almacen seguro de credencial; certificado preferible para produccion.

Fuentes: https://learn.microsoft.com/en-us/power-bi/developer/embedded/embed-service-principal ; https://learn.microsoft.com/en-us/power-bi/admin/service-admin-portal-about-tenant-settings


## 18. Grupo de seguridad creado en Microsoft Entra (02/12/2026)

Capturas del operador confirman:

- Grupo: `CERVESUR-PBI-MONITOR-SERVICE`.
- Object ID del grupo: `658f56a0-336b-42a4-aeeb-a54d3368ed28`.
- Tipo `Seguridad`, membresia `Asignado`.
- Creacion confirmada por notificacion de Entra; listado `1 grupo encontrado`.
- **Membresia de la aplicacion todavia NO confirmada**; paso siguiente: Grupos > CERVESUR-PBI-MONITOR-SERVICE > Miembros > Agregar miembros > buscar `CERVESUR-MONITOR-POWERBI` y confirmar. Si la UI no permite localizar el service principal, resolver su Enterprise Application Object ID y evaluar Microsoft Graph con permisos adecuados. No confundir App Registration Object ID con Enterprise Application Object ID.
- **No se han creado certificados/secretos ni activado acceso a API tenant ni workspaces**.


## 19. Membresía del service principal confirmada (02/12/2026)

Dos capturas de Microsoft Entra confirman que el grupo \`CERVESUR-PBI-MONITOR-SERVICE\` lista **1 miembro directo**: \`CERVESUR-MONITOR-POWERBI\`, tipo \`Entidad de servicio\`. Por tanto, \`SECURITY_GROUP_MEMBERSHIP=PASS\`.

Tercera captura: sesión Power BI ubicada en el workspace \`PRESUPUESTO_CRED_TEXT\`, con el engranaje global de configuración en la parte superior. No hay evidencia aún de acceso a Tenant settings ni de haber habilitado la configuración.

**Siguiente puerta:** entrar desde engranaje global > Portal de administración > Configuración del inquilino, o en experiencia nueva OneLake catalog > Govern > Configurations > Tenant settings. Buscar Developer settings > \`Service principals can call Fabric public APIs\` (antes \`Allow service principals to use Power BI APIs\`). Si está desactivado, restringir habilitación al grupo \`CERVESUR-PBI-MONITOR-SERVICE\` previa autorización; si ya está habilitado para toda la organización, **no cambiar la política global inadvertidamente**. Si la configuración no aparece, determinar si el usuario tiene el rol de administración necesario (Fabric/Power BI service admin o administrador global), no confundir con administrador de workspace.

No habilitar \`Service principals can create workspaces, connections, and deployment pipelines\`, \`Service principals can access read-only admin APIs\`, ni \`Embed content in apps\` para este objetivo exclusivo de leer refresh history sin evidencia de necesidad.

**Mantener:** \`APP_ONLY_TOKEN=PENDING\` y \`APP_ONLY_GET_HISTORY=PENDING\`, ya que aún no existe credencial de aplicación para prueba.


## 20. Gate administrativo — Tenant settings no visible (02/12/2026)

El operador accedio correctamente al portal de administracion Power BI con `adminpbi@cercorp.com.pe`, pero la navegacion solo muestra **Configuracion de la capacidad**, actualizar resumen, ayuda/soporte, estado del servicio y problemas conocidos. **Configuracion del inquilino/Tenant settings no esta visible**. Microsoft documenta que, sin el rol de administracion pertinente (Fabric Administrator / Power Platform Administrator / Global Administrator), el portal ofrece vistas reducidas y no permite administrar tenant settings. No es un requisito de comprar capacidad Fabric.

**Siguiente paso:** comprobar en Microsoft Entra > Entra ID > Roles y administradores > `Administrador de Fabric` y `Administrador global` las asignaciones vigentes. Si la cuenta no tiene el rol apropiado, un administrador autorizado del cliente debe concederlo temporalmente segun principio de minimo privilegio o realizar directamente el cambio en tenant settings. No cambiar roles de forma unilateral.

**Configuracion prevista una vez habilitado el acceso**: Tenant settings > Developer settings > `Service principals can call Fabric public APIs` restringido al grupo `CERVESUR-PBI-MONITOR-SERVICE` (Id. grupo `658f56a0-336b-42a4-aeeb-a54d3368ed28`), verificando politicas existentes antes de modificar; no habilitar globalmente. Persisten pendientes: permisos workspace y credenciales de aplicacion.

Fuente Microsoft Learn: https://learn.microsoft.com/en-us/power-bi/admin/service-admin-administering-power-bi-in-your-organization ; https://learn.microsoft.com/en-us/power-bi/service-admin-role .


## 21. Pantalla de asignaciones Administrador de Fabric (02/12/2026)

Evidencia visual: en Entra > Roles y administradores > Administrador de Fabric > Asignaciones, el boton `Agregar asignaciones` aparece deshabilitado en la sesion `adminpbi@cercorp.com.pe`. La tabla presenta **cuatro grupos** asignados: `AdminAgents`, `Cloud SaaS`, `HelpdeskAgents`, `SalesAgents`. Se rectifica la lectura previa de `0` en una pantalla de resumen: no corresponde concluir que el rol carece de asignaciones.

**Interpretacion:** la sesion no puede gestionar ese rol desde la UI actual; no se ha verificado si `adminpbi` es miembro efectivo de alguno de los grupos o si tiene una asignacion PIM elegible. Es preciso revisar Roles asignados del usuario y PIM si aplica. No asignar el rol al grupo creado para la identidad de servicio, ni alterar los cuatro grupos existentes. Para otorgar un rol administrativo normalmente se requiere Global Administrator o Privileged Role Administrator. Alternativa de menor privilegio: que el administrador autorizado cambie directamente en Power BI Tenant settings la habilitacion de service principals restringida al grupo `CERVESUR-PBI-MONITOR-SERVICE`.

Referencia: https://learn.microsoft.com/en-us/entra/identity/role-based-access-control/manage-roles-portal .


## 22. Verificacion roles de AdminPBI y alternativa Microsoft 365 (02/12/2026)

Capturas de Entra > Usuarios > AdminPBI > Roles asignados muestran 8 roles directos: Administrador de Exito, Administrador de SharePoint, Administrador de soporte, Administrador de Teams, Administrador de usuarios, Administrador del departamento de soporte tecnico, Lector de IA y Lector global. No aparece Administrador de Fabric, Administrador global, ni Administrador de roles con privilegios. Esto concuerda con que el portal Power BI de la cuenta no ofrece Configuracion del inquilino y que Entra tiene `Agregar asignaciones` deshabilitado.

**Nuevo control antes de escalar:** la guia oficial de Fabric señala que administradores de usuarios de Microsoft 365 pueden asignar el rol Fabric Administrator desde el Centro de administracion Microsoft 365 (Usuarios > Usuarios activos > Administrar roles) segun politicas del tenant, aunque la asignacion de Entra requiera Privileged Role Administrator. Comprobar si la funcion esta disponible en la sesion actual; no autoasignar sin aprobacion del cliente. Alternativa preferible: el administrador autorizado modifica directamente el unico tenant setting del monitor.

Fuente: https://learn.microsoft.com/en-us/fabric/admin/roles ; https://learn.microsoft.com/en-us/microsoft-365/admin/add-users/assign-admin-roles?view=o365-worldwide ; https://learn.microsoft.com/en-us/entra/identity/role-based-access-control/manage-roles-portal


## 23. Microsoft 365: autoasignacion administrativa bloqueada (02/12/2026)

Capturas de la consola Microsoft 365 sobre el usuario `adminpbi@cercorp.com.pe`, en Usuarios activos > AdminPBI > Administrar roles, muestran: `No tiene permiso para guardar los cambios` y `No puede editar su propia configuracion`. El control de roles esta deshabilitado. Los 8 roles existentes no incluyen Administrador de Fabric, Administrador global ni Administrador de roles con privilegios. **La ruta M365 no puede ser usada para autoasignacion desde esta cuenta.**

**Siguiente decision:** no intentar elevacion por otras pantallas ni usar grupos administrativos existentes. Una identidad administrativa autorizada puede verificar el estado actual de `Tenant settings > Developer settings > Service principals can call Fabric public APIs` y, si hace falta, habilitar **solo** `CERVESUR-PBI-MONITOR-SERVICE`. Debido a que nuevos tenants pueden tener la opcion activa, comprobar antes de cambiar configuracion global. Alternativamente puede otorgarse rol de Fabric Administrator con autorizacion expresa y de duracion limitada a un operador, pero es mas amplio que ejecutar el unico ajuste.

**Trabajo independiente que puede seguir:** con cada cuenta de Power BI administradora de sus workspaces, asignar a la identidad dedicada o al grupo su acceso a los tres workspaces para GET refresh history, solo cuando el cliente autorice el nivel de permisos. Microsoft exige Write sobre el dataset para ese endpoint: `Viewer` no basta. Considerar Contributor/Member y restringir programaticamente el backend a GET. No modificar las 169 programaciones.

Fuente Microsoft: https://learn.microsoft.com/en-us/fabric/admin/service-admin-portal-developer ; https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-refresh-history-in-group ; https://learn.microsoft.com/en-us/power-bi/collaborate-share/service-give-access-new-workspaces .
