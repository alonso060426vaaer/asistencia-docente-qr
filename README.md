# Asistencia docente con QR

Sistema web para controlar la entrada y salida de los docentes de un colegio.
Lo desarrollé como proyecto de tesis y hoy funciona en la nube (Vercel + PostgreSQL).

**En línea:** https://asistencia-docente-nube.vercel.app (entrar pide una cuenta del colegio).

La idea es simple: el administrador abre el QR de la docente, ella lo escanea con **su propio celular**,
elige Entrada o Salida y confirma con su PIN. No hace falta instalar nada ni comprar lectores.

## Qué hace

- **Registro de docentes** con nombre, DNI y PIN personal.
- **QR firmado por docente.** El enlace lleva un token con firma HMAC-SHA256 y fecha de vencimiento,
  así que no se puede inventar ni reutilizar el de otra persona.
- **Marcación desde el celular** (`marcar.php`): Entrada o Salida + PIN.
- **Acceso de emergencia con PIN** para cuando el QR no se puede usar: clave del sistema + DNI + PIN.
- **Reporte del día**: quién marcó, a qué hora, si llegó puntual (hasta las 08:10) o con tardanza, y quién salió.
- **Reportes en Excel**, personales y generales, por rango de fechas.
- **Recuperación de contraseña** del administrador por enlace de un solo uso que vence a los 30 minutos.
- **Primer administrador**: con la base vacía, el sistema pide crear la cuenta inicial una sola vez.

## Tecnología

| Parte | Uso |
|---|---|
| PHP 8 | Páginas y lógica, sin framework |
| PostgreSQL (Neon) | Base en la nube; las tablas se crean solas al primer uso |
| MySQL / MariaDB | Versión local de la tesis (XAMPP) |
| Vercel + `vercel-php` | Despliegue: `api/index.php` recibe cada pedido y abre la página que corresponde |
| HTML, CSS y JavaScript | Interfaz responsiva, pensada para celular y PC |

Las sesiones se guardan en la base (tabla `sesiones`) porque en Vercel cada pedido puede caer en un servidor distinto.

## Estructura

```
api/index.php          puerta de entrada en Vercel (bloquea config, db y auth)
app/                   páginas del sistema
app/includes/          menú lateral, cabecera e íconos
public/data/           estilos, script y logo
herramientas/          armado de la versión de la nube y servidor de prueba local
vercel.json
```

## Probarlo en tu PC

Con PHP 8 instalado, desde la carpeta del proyecto:

```powershell
php -S 127.0.0.1:8091 -t public herramientas\servidor_local.php
```

Abre `http://127.0.0.1:8091`. Usa una base SQLite de prueba en la carpeta temporal, nunca una base real.
La primera vez te pedirá crear el administrador.

## Desplegarlo en Vercel

1. Importa el repositorio en Vercel.
2. En **Storage** crea una base Postgres (Neon) y conéctala al proyecto: Vercel agrega `DATABASE_URL` sola.
3. Opcional: `APP_SECURITY_KEY` (firma de los QR) y `APP_PUBLIC_BASE_URL`. Si no las pones, la llave
   se deriva de la conexión a la base y la URL del dominio de Vercel.
4. Despliega y entra: el sistema te llevará a crear el primer administrador.

> El envío de correos para recuperar la contraseña necesita un servicio de correo; en Vercel no viene incluido.

## Autor

**Kelvin Alonso Campaña Salón** — Desarrollo de Software (SENATI)
