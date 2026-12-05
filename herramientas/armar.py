"""Arma la carpeta de la nube (Vercel) a partir del sistema de la PC.

    python herramientas\\armar.py

Copia las páginas PHP de C:\\xampp\\htdocs\\asistencia\\asistencia a app/,
los estilos, scripts e imágenes de data/ a public/data/, y pone en app/ el
config.php de la nube (herramientas/config.nube.php, sin claves).
No copia: el config.php de la PC (tiene claves), los datos viejos en JSON,
los registros (logs), composer ni las versiones de MySQL y Supabase.
"""
import os
import shutil
import sys

ORIGEN = r'C:\xampp\htdocs\asistencia\asistencia'
AQUI = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
APP = os.path.join(AQUI, 'app')
PUBLICO = os.path.join(AQUI, 'public')

NO_COPIAR = {'config.php', 'composer-setup.php', 'db_supabase.php', 'db_mysql.php'}
ESTATICOS = ('.css', '.js', '.png', '.jpg', '.jpeg', '.svg', '.webp', '.ico')


def limpiar(carpeta):
    if os.path.isdir(carpeta):
        shutil.rmtree(carpeta)
    os.makedirs(carpeta)


def main():
    if not os.path.isdir(ORIGEN):
        sys.exit('No encuentro el sistema en ' + ORIGEN)

    limpiar(APP)
    limpiar(os.path.join(PUBLICO, 'data'))

    paginas = 0
    for nombre in sorted(os.listdir(ORIGEN)):
        ruta = os.path.join(ORIGEN, nombre)
        if os.path.isfile(ruta) and nombre.endswith('.php') and nombre not in NO_COPIAR:
            shutil.copy2(ruta, os.path.join(APP, nombre))
            paginas += 1

    os.makedirs(os.path.join(APP, 'includes'))
    for nombre in sorted(os.listdir(os.path.join(ORIGEN, 'includes'))):
        if nombre.endswith('.php'):
            shutil.copy2(os.path.join(ORIGEN, 'includes', nombre), os.path.join(APP, 'includes', nombre))

    shutil.copy2(os.path.join(AQUI, 'herramientas', 'config.nube.php'), os.path.join(APP, 'config.php'))

    archivos = 0
    for nombre in sorted(os.listdir(os.path.join(ORIGEN, 'data'))):
        if nombre.lower().endswith(ESTATICOS):
            shutil.copy2(os.path.join(ORIGEN, 'data', nombre), os.path.join(PUBLICO, 'data', nombre))
            archivos += 1

    print('Listo: %d archivos PHP en app/ y %d estilos/imágenes en public/data/' % (paginas, archivos))


if __name__ == '__main__':
    main()
