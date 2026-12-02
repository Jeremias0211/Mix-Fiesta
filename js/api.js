// =====================================================================
//  Funciones compartidas por todas las páginas de Mix Fiesta
//  Se incluye con:  <script src="../js/api.js"></script>
// =====================================================================

const API = '../php/';

// La página queda oculta hasta confirmar que hay sesión (evita que se vea
// un instante antes de redirigir al login)
document.documentElement.style.visibility = 'hidden';

// Llama a un endpoint PHP y devuelve el JSON.
//   api('productos.php?tipo=trago')                  -> GET
//   api('reservas.php', { accion: 'cancelar', id: 3 }) -> POST
//   api('bartenders.php', formData)                  -> POST con archivos
async function api(ruta, datos = null) {
    const opciones = { credentials: 'same-origin' };
    if (datos !== null) {
        opciones.method = 'POST';
        opciones.body = datos instanceof FormData ? datos : aFormData(datos);
    }

    let resp;
    try {
        resp = await fetch(API + ruta, opciones);
    } catch (e) {
        return { ok: false, mensaje: 'No se pudo conectar con el servidor. ¿Abriste la página desde http://localhost?' };
    }

    // Si la sesión venció (o el admin desactivó la cuenta) volvemos al login
    if (resp.status === 401) {
        window.location.href = 'index.html';
        return { ok: false, mensaje: 'Tenés que iniciar sesión.' };
    }

    try {
        return await resp.json();
    } catch (e) {
        return { ok: false, mensaje: 'Respuesta inválida del servidor.' };
    }
}

// { a: 1, lista: [1, 2] } -> FormData (a=1&lista[]=1&lista[]=2)
function aFormData(obj) {
    const fd = new FormData();
    for (const [clave, valor] of Object.entries(obj)) {
        if (Array.isArray(valor)) {
            valor.forEach(v => fd.append(clave + '[]', v));
        } else if (valor !== null && valor !== undefined) {
            fd.append(clave, valor);
        }
    }
    return fd;
}

// Escapa texto antes de meterlo en innerHTML (evita que un comentario o un
// nombre con <script> se ejecute en el navegador de otro usuario)
function esc(texto) {
    return String(texto ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// Las imágenes subidas se guardan como "uploads/..." (relativo a la raíz)
function urlImagen(url) {
    if (!url) return '';
    if (/^https?:\/\//i.test(url)) return url;
    if (url.startsWith('uploads/')) return '../' + url;
    return url;
}

// 52000 -> "$52.000"   3500.5 -> "$3.500,5"
function precio(valor) {
    return '$' + Number(valor).toLocaleString('es-AR', { maximumFractionDigits: 2 });
}

// Retrasa una función hasta que el usuario deja de escribir (buscadores).
function debounce(fn, ms = 300) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), ms);
    };
}

// Usuario logueado (lo completa protegerPagina)
let USUARIO = null;
let MI_BARTENDER = null;

// Protege la página: sin sesión -> login; rol no permitido -> inicio.
// Además:
//   - oculta los elementos con data-rol="admin" (o "bartender admin", etc.)
//     si el usuario no tiene ese rol
//   - agrega "Panel Admin" al menú si es administrador
async function protegerPagina(rolesPermitidos = null) {
    const res = await api('sesion.php');
    if (!res.ok) {
        window.location.href = 'index.html';
        return null;
    }

    USUARIO = res.usuario;
    MI_BARTENDER = res.bartender;

    if (rolesPermitidos && !rolesPermitidos.includes(USUARIO.rol)) {
        alert('No tenés permiso para entrar a esta página.');
        window.location.href = 'inicio.html';
        return null;
    }

    document.querySelectorAll('[data-rol]').forEach(el => {
        const roles = el.dataset.rol.split(' ');
        if (!roles.includes(USUARIO.rol)) el.remove();
    });

    if (USUARIO.rol === 'admin') {
        const salir = document.querySelector('.navbar-menu .cerrar-sesion');
        if (salir && !document.querySelector('.navbar-menu a[href="admin.html"]')) {
            const li = document.createElement('li');
            li.innerHTML = '<a href="admin.html" class="navbar-link">Panel Admin</a>';
            salir.closest('li').before(li);
        }
    }

    document.documentElement.style.visibility = '';
    return USUARIO;
}
