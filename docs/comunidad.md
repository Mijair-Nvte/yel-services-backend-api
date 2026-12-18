# Comunidad: servidor y pendientes

Última actualización: 18 de diciembre de 2026

## Subir a producción

Orden: **backend → dashboard → app**. La app nueva necesita las rutas y tablas del backend.

### 1. Backend (servidor)

- [ ] Respaldar la base de datos. Es compartida con YEL Pro, YEL Investor y Créalo web.
- [ ] Bajar el código.
- [ ] `php artisan migrate --force`: crea 8 tablas nuevas y los permisos `view_community` y `manage_community`. No modifica tablas existentes.
- [ ] `php artisan permission:cache-reset`
- [ ] `php artisan optimize:clear` y, si el servidor usa caché, `php artisan optimize`.
- [ ] `php artisan queue:restart`

### 2. Cron (una sola vez)

Con el usuario del proyecto, `crontab -e`:

```
* * * * * cd /ruta/del/backend && php artisan schedule:run >> /dev/null 2>&1
```

- [ ] Revisar antes con `crontab -l` que no exista ya.
- [ ] Comprobar con `php artisan schedule:list`: debe salir `community:clean-uploads` a las 03:30.

Borra del bucket las fotos y audios que se subieron y nunca se publicaron (más de 24 horas).
Sin el cron todo funciona, pero esos archivos se acumulan.

### 3. App

- [ ] Compilar con el perfil `production`: ya apunta a `https://api.yel.services`. El `.env.local` solo afecta al desarrollo.
- [ ] App Store Connect, App Privacy: declarar audio y contenido creado por usuarios.

### 4. Comprobar en producción

- [ ] Dashboard: crear un grupo y publicar texto, foto y audio M4A o MP3.
- [ ] App en un teléfono real: grabar, publicar y escuchar, también con el iPhone en silencio.
- [ ] La cuenta de revisión de Apple puede abrir Comunidad.

## Pendientes

### 1. Editar publicaciones

- Solo el autor edita la suya. Un administrador no edita las de otros; puede ocultarlas o borrarlas.
- Mostrar "Editado" junto a la fecha.
- Primera versión: solo el texto. Para cambiar fotos o audio, se borra y se publica de nuevo.
- Ya existe: la columna `edited_at`, la etiqueta "editada" en app y dashboard, y `PUT /posts/{uid}` en el dashboard.
- Falta: la ruta de edición para la app, la pantalla de edición en ambos y limitar el cambio de texto al autor en `AdminPostController::update`.

### 2. Entrar directo si hay una sola comunidad

- Un solo grupo y ya es miembro: la pestaña Comunidad abre el grupo directamente.
- Un solo grupo y no es miembro: muestra la tarjeta para unirse o solicitar acceso.
- Dos o más grupos: la lista, como ahora.

### 3. Tiempo real

- Hoy **no hay**: las publicaciones y comentarios nuevos se ven al volver a entrar o deslizar para actualizar.
- Pusher ya se usa en el backend para el chat interno y las notificaciones del dashboard.
- Propuesta: canal privado por grupo, solo para miembros, y aviso de "Nuevas publicaciones".
- Revisar límites del plan de Pusher: conexiones simultáneas y mensajes.

### 4. Notificaciones push

- Hoy **no hay** en la app: falta `expo-notifications` y guardar el token de cada teléfono.
- Envío por cola, al publicar en un grupo, a sus miembros excepto el autor y quien lo haya bloqueado.
- Permitir silenciar un grupo.
- Requiere compilación nueva, clave de push de Apple (APNs) y Firebase para Android.
- El servidor necesita un worker de colas siempre activo.

### 5. Pantalla de reportes en el dashboard

- El backend ya recibe, lista y descarta reportes; falta la pantalla.

### Por revisar después

- Pagos en la app: cómo cobran con tarjeta guardada apps como Mercado Libre y qué aplica a Créalo.
- Actualizar librerías de Expo con `npx expo install --fix` (React Native 0.88.1 → 0.88.2 y otras) y volver a probar.
