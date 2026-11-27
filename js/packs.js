// =====================================================================
//  Tarjetas de packs y promos (inicio.html y botellas.html)
//  Necesita js/api.js. El botón lleva a reservas.html con el pack elegido.
// =====================================================================

function iconoPack(p) {
    if (p.imagen_url) {
        return `<img src="${esc(urlImagen(p.imagen_url))}" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:12px;">`;
    }
    if (p.es_promo) return '🎉';
    const n = p.nombre.toLowerCase();
    if (n.includes('fernet')) return '🍹';
    if (n.includes('gin')) return '🍸';
    if (n.includes('vino') || n.includes('brindis')) return '🍷';
    if (n.includes('vodka')) return '🥃';
    return '🍾';
}

function tarjetaPack(p) {
    const agotado = p.disponibles <= 0;
    const incluye = p.incluye.map(i => `${esc(i.cantidad)} × ${esc(i.nombre)}`).join('<br>');

    return `
        <div class="drink-card" style="position:relative;">
            ${p.es_promo ? '<span style="position:absolute;top:14px;right:14px;background:#ef4444;color:#fff;font-weight:800;font-size:12px;padding:4px 10px;border-radius:10px;">PROMO</span>' : ''}
            <div class="drink-icon">${iconoPack(p)}</div>
            <h3 class="drink-name">${esc(p.nombre)}</h3>
            <p class="drink-description">${esc(p.descripcion)}</p>
            ${p.personas ? `<p class="drink-description">👥 Para ${esc(p.personas)} personas</p>` : ''}
            <details style="margin:8px 0;color:#d1d5db;font-size:13px;cursor:pointer;">
                <summary>Qué incluye</summary>
                <p style="margin-top:6px;line-height:1.5;">${incluye}</p>
            </details>
            <p class="drink-price">
                ${p.es_promo ? `<s style="font-size:.6em;opacity:.6;margin-right:6px;">${precio(p.precio_antes)}</s>` : ''}${precio(p.precio)}
            </p>
            ${agotado
                ? '<button class="btn-order" disabled style="opacity:.5;cursor:not-allowed">Sin stock</button>'
                : `<a class="btn-order" href="reservas.html?pack=${p.id}" style="display:block;text-align:center;text-decoration:none;">Reservar para mi evento</a>`}
        </div>`;
}

// Carga packs del backend y los dibuja en el contenedor
async function cargarPacks(contenedor, filtros) {
    const res = await api('packs.php?' + new URLSearchParams(filtros));
    if (!res.ok) {
        contenedor.innerHTML = `<p>${esc(res.mensaje)}</p>`;
        return;
    }
    contenedor.innerHTML = res.packs.length
        ? res.packs.map(tarjetaPack).join('')
        : '<p>No hay packs disponibles por ahora.</p>';
}
