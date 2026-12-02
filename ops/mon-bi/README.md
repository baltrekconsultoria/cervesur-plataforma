# MON-BI-01D — Prueba de autenticación automática existente (SOLO LECTURA)

**Objetivo:** comprobar, sin depender del usuario interactivo de PowerShell, si las credenciales de aplicación de Power BI que ya conserva Cervesur permiten leer el historial de dos modelos de referencia en los espacios de trabajo existentes. La prueba **no crea aplicaciones**, **no concede permisos**, **no actualiza informes** ni modifica los horarios.

## Requisitos y ubicación

Ejecutar en un checkout que tenga acceso al backend PHP y a su archivo `backend/.env` operativo. Lo realiza el operador de VPS, no desde el navegador. Requiere PHP CLI 8+ y acceso saliente HTTPS a Microsoft y a la base MySQL de Cervesur. Nunca copiar el archivo `.env` al repositorio ni imprimir su contenido.

La herramienta utiliza `backend/lib/db.php` para leer las identidades almacenadas en `empresa` (`powerbi_tenant`, `powerbi_client`, `powerbi_clientsecret`). Reutiliza el **mismo endpoint OAuth v1** y `resource` que `PowerBIController::getAccessToken()`. Deduplica identidades y prueba como máximo 12 combinaciones existentes. Nunca muestra credenciales, token, respuestas completas ni datos del modelo.

## Comandos (ejecutar como bloque, desde la raíz del repositorio)

```sh
php -l ops/mon-bi/verify-app-auth-readonly.php

php ops/mon-bi/verify-app-auth-readonly.php \
  --target=90fbc024-1022-4994-bd37-17c9999f7804:CENTROS_A.Diaz \
  --target=5ee21d00-cfac-4456-9996-b04715964afb:CUENTAS_A.Corzo
```

El segundo comando realiza únicamente **SELECT** a MySQL, una solicitud `POST` al endpoint de autenticación OAuth para obtener el token y `GET` a Power BI para `groups`, `datasets` y `refreshes`. No solicita privilegios extra ni utiliza `PATCH`/`POST` de Power BI.

## Interpretación

| Salida | Significado |
|---|---|
| `APLICACIONES_CON_CREDENCIALES=0` | No hay identidades completas disponibles en las empresas activas; revisar si el secreto existe en otro almacén |
| `APP=... TOKEN=PASS` | El secreto existente sigue siendo válido para pedir token de la aplicación |
| `TOKEN=HTTP_400 ERROR=INVALID_CLIENT_...` | Revisar vencimiento/correspondencia de secreto y app; nunca pegar secreto en chat |
| `GROUPS=HTTP_401/403` | El token existe pero la aplicación puede estar restringida por configuración del tenant / API |
| `GROUPS=PASS COUNT=0` | La aplicación autenticada no tiene workspaces visibles |
| `TARGET_1=WORKSPACE_NOT_VISIBLE` | La app no ve el workspace de Cuenta 1 |
| `TARGET_2=WORKSPACE_NOT_VISIBLE` | La app no ve el workspace de Cuenta 2 |
| `TARGET_N=MODEL_NOT_FOUND` | La app ve el workspace pero no el modelo esperado; revisar asignación/visibilidad |
| `TARGET_N=HISTORY_HTTP_401/403` | Revisar la autorización de lectura de historial sobre ese modelo |
| `TARGET_N=HISTORY_PASS` | Acceso app-only a historial real confirmado |
| `RESUMEN_TARGET_1=PASS` y `RESUMEN_TARGET_2=PASS` | Puerta de autenticación app-only aprobada para los dos modelos de referencia; no prueba aún los 169 |
| `RESULTADO=REVISAR_CANTIDAD_APLICACIONES` | Falla cerrada si hay 0 o más de 12 identidades; revisar cuántas se usan antes de intentar todas |

Los fingerprints impresos (`APP=...`) son identificadores breves de aplicación y no revelan los tokens ni sus secretos.

## Si la prueba no pasa

1. **Token falla:** revisar en Microsoft Entra **certificados y secretos** de la aplicación existente sin copiar sus valores, así como tenant/client IDs. No rotar secretos sin evaluar el visor de informes.
2. **Token pasa pero GROUPS falla/está vacío:** el administrador de Power BI debe comprobar en su tenant la opción **Service principals can call Fabric public APIs** (antes **Allow service principals to use Power BI APIs**) y que la aplicación o su grupo esté autorizado. Esta opción **no significa comprar Microsoft Fabric**.
3. **Workspace no visible:** comprobar en Power BI > Workspace > Administrar acceso si la aplicación o su grupo de seguridad aparece como miembro (o nivel autorizado apropiado).
4. **Historial falla:** consultar el status 401/403, validar nivel de permisos de la identidad sobre el modelo. El endpoint de historial exige **Write** en el dataset.
5. Si la aplicación de visualización está excesivamente privilegiada o es compartida por distintas empresas, **recomendar una identidad dedicada al monitoreo** en vez de aumentar sus permisos de manera indiscriminada.

## Restricciones operativas

- No compartir `access_token`, `client_secret`, `backend/.env`, copia de base de datos, ni salida de depuración con credenciales.
- No activar cron ni nuevas programaciones Power BI. No alterar gateway, Oracle EBS o los 169 informes.
- No modificar `PowerBIRouter.php`: la ruta existente es para el visor y no debe exponerse como una API de monitoreo.
- El resultado **PASS de la sesión de usuario (02/12/2026)** no sustituye esta prueba; son identidades distintas.
- Tras el PASS de dos modelos, todavía faltará conciliar identificadores de los 169 informes contra modelos semánticos y resolver retención/alertas antes del despliegue.

Documentación Microsoft:
- https://learn.microsoft.com/en-us/rest/api/power-bi/datasets/get-refresh-history-in-group
- https://learn.microsoft.com/en-us/power-bi/developer/embedded/embed-service-principal


## VPS 02/12/2026 — Diagnóstico sin acceso al checkout por www-data

Comprobaciones reales: \`sudo -u www-data test -r /var/www/cervesur/backend/.env\` = **PASS**; \`sudo -u www-data test -r ~/cervesur-mon-bi-qa/ops/mon-bi/verify-app-auth-readonly.php\` = **BLOCKED**. El checkout QA está protegido por permisos 700 y www-data no puede atravesarlo. La autenticación app-only **aún no se ha ejecutado**.

**Alternativa:** crear un directorio temporal en \`/tmp\` con solo el script y sus 3 dependencias PHP; enlace simbólico temporal al \`.env\` existente. Dar al directorio raíz grupo \`www-data\` y modo 750; mantener originales de producción intactos. Ejecutar como \`www-data\`. Eliminar el directorio temporal al salir, sin tocar \`/var/www/cervesur\`.

\`\`\`bash
(
    set -eu
    umask 077
    ORIGEN="$HOME/cervesur-mon-bi-qa"
    ENV_REAL="/var/www/cervesur/backend/.env"
    TEMP_DIR="$(mktemp -d /tmp/cervesur-mon-bi.XXXXXXXX)"
    trap 'rm -rf -- "$TEMP_DIR"' EXIT

    test -r "$ORIGEN/ops/mon-bi/verify-app-auth-readonly.php"
    sudo -u www-data test -r "$ENV_REAL"

    mkdir -p "$TEMP_DIR/ops/mon-bi" "$TEMP_DIR/backend/lib"
    cp "$ORIGEN/ops/mon-bi/verify-app-auth-readonly.php" "$TEMP_DIR/ops/mon-bi/"
    cp "$ORIGEN/backend/lib/db.php" "$ORIGEN/backend/lib/env.php" "$ORIGEN/backend/lib/errors.php" "$TEMP_DIR/backend/lib/"
    ln -s "$ENV_REAL" "$TEMP_DIR/backend/.env"
    chmod 755 "$TEMP_DIR/ops" "$TEMP_DIR/ops/mon-bi" "$TEMP_DIR/backend" "$TEMP_DIR/backend/lib"
    chmod 644 "$TEMP_DIR/ops/mon-bi/verify-app-auth-readonly.php" "$TEMP_DIR/backend/lib/"*.php
    sudo chgrp www-data "$TEMP_DIR"
    chmod 750 "$TEMP_DIR"

    sudo -u www-data php -l "$TEMP_DIR/ops/mon-bi/verify-app-auth-readonly.php"
    sudo -u www-data php "$TEMP_DIR/ops/mon-bi/verify-app-auth-readonly.php" \
      --target=90fbc024-1022-4994-bd37-17c9999f7804:CENTROS_A.Diaz \
      --target=5ee21d00-cfac-4456-9996-b04715964afb:CUENTAS_A.Corzo
)
\`\`\`

Nota: no imprimir ni copiar el contenido del \`.env\`. La prueba puede devolver \`DB_QUERY_FAILED\` o \`APLICACIONES_CON_CREDENCIALES=0\` si esta configuración no es la activa para la integración: **no concluir permisos de Microsoft** antes de confirmar el backend correcto. En caso de error, entregar únicamente el resumen saneado del script.
