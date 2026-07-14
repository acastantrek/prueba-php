(() => {
  const CATEGORIA_LABEL = {
    SOPORTE_TECNICO: 'Soporte técnico',
    FACTURACION: 'Facturación',
    DEVOLUCION: 'Devolución',
    DUDAS_PRODUCTO: 'Dudas producto',
    OTRO: 'Otro',
    SPAM: 'Spam',
  };

  const CATEGORIA_CLASE = {
    SOPORTE_TECNICO: 'cat-soporte',
    FACTURACION: 'cat-facturacion',
    DEVOLUCION: 'cat-devolucion',
    DUDAS_PRODUCTO: 'cat-dudas',
    OTRO: 'cat-otro',
    SPAM: 'cat-spam',
  };

  const SENTIMIENTO_CLASE = {
    POSITIVO: 'sent-positivo',
    NEUTRAL: 'sent-neutral',
    NEGATIVO: 'sent-negativo',
    FRUSTRADO: 'sent-frustrado',
  };

  const el = {
    estadoCarga: document.getElementById('estadoCarga'),
    listaChats: document.getElementById('listaChats'),
    sinResultados: document.getElementById('sinResultados'),
    stats: document.getElementById('stats'),
    buscador: document.getElementById('buscador'),
    filtroCategoria: document.getElementById('filtroCategoria'),
    btnRefresh: document.getElementById('btnRefresh'),
  };

  let todosLosChats = [];

  async function cargarChats(forzarRefresco = false) {
    mostrarCarga(true);
    try {
      const url = forzarRefresco ? 'api.php?refresh=1' : 'api.php';
      const respuesta = await fetch(url);
      const datos = await respuesta.json();

      if (!datos.ok) {
        throw new Error(datos.error || 'Error desconocido del backend');
      }

      todosLosChats = datos.chats;
      construirFiltroCategorias(todosLosChats);
      renderStats(todosLosChats);
      aplicarFiltros();
    } catch (error) {
      el.listaChats.innerHTML = `
        <div class="analysis__error" style="margin-top:20px;">
          <strong>No se pudieron cargar los chats</strong>
          ${escapeHtml(error.message)}
        </div>`;
      el.listaChats.hidden = false;
    } finally {
      mostrarCarga(false);
    }
  }

  function mostrarCarga(activa) {
    el.estadoCarga.hidden = !activa;
    if (activa) {
      el.listaChats.hidden = true;
      el.sinResultados.hidden = true;
    }
  }

  function construirFiltroCategorias(chats) {
    const categorias = [...new Set(chats.map((c) => c.analisis.categoria).filter(Boolean))];
    const valorActual = el.filtroCategoria.value;

    el.filtroCategoria.innerHTML = '<option value="">Todas las categorías</option>' +
      categorias
        .map((cat) => `<option value="${cat}">${CATEGORIA_LABEL[cat] || cat}</option>`)
        .join('');

    if (categorias.includes(valorActual)) {
      el.filtroCategoria.value = valorActual;
    }
  }

  function renderStats(chats) {
    const total = chats.length;
    const conError = chats.filter((c) => c.analisis.error).length;
    const esperando = chats.filter((c) => c.analisis.espera_respuesta && c.analisis.categoria !== 'SPAM').length;
    const urgentes = chats.filter((c) => c.analisis.prioridad >= 4).length;

    el.stats.innerHTML = `
      <span><b>${total}</b> chats</span>
      <span><b>${urgentes}</b> prioridad alta</span>
      <span><b>${esperando}</b> esperando respuesta</span>
      ${conError ? `<span><b>${conError}</b> con error</span>` : ''}
    `;
  }

  function aplicarFiltros() {
    const texto = el.buscador.value.trim().toLowerCase();
    const categoria = el.filtroCategoria.value;

    const filtrados = todosLosChats.filter((chat) => {
      const coincideCategoria = !categoria || chat.analisis.categoria === categoria;
      if (!coincideCategoria) return false;

      if (!texto) return true;

      const enNombre = chat.cliente_nombre.toLowerCase().includes(texto);
      const enMensajes = chat.mensajes.some((m) => m.contenido.toLowerCase().includes(texto));
      const enChatId = chat.chat_id.toLowerCase().includes(texto);
      return enNombre || enMensajes || enChatId;
    });

    renderLista(filtrados);
  }

  function renderLista(chats) {
    el.listaChats.innerHTML = '';

    if (chats.length === 0) {
      el.sinResultados.hidden = false;
      el.listaChats.hidden = true;
      return;
    }

    el.sinResultados.hidden = true;
    el.listaChats.hidden = false;

    const fragmento = document.createDocumentFragment();
    chats.forEach((chat) => fragmento.appendChild(crearTarjeta(chat)));
    el.listaChats.appendChild(fragmento);
  }

  function crearTarjeta(chat) {
    const { analisis } = chat;
    const esSpam = analisis.categoria === 'SPAM';

    const card = document.createElement('article');
    card.className = 'chat-card' + (esSpam ? ' is-spam' : '');
    card.style.setProperty('--stripe-color', `var(--stripe-${Math.max(1, analisis.prioridad || 1)})`);

    const esperaChip = (analisis.espera_respuesta && !esSpam)
      ? '<span class="chip-espera">Esperando respuesta</span>'
      : '';

    const mensajesHtml = chat.mensajes.map((m) => `
      <div class="mensaje mensaje--${m.rol}">${escapeHtml(m.contenido)}</div>
    `).join('');

    const toggleSpamBtn = esSpam
      ? '<button type="button" class="btn-toggle-spam">Ver análisis</button>'
      : '';

    card.innerHTML = `
      <div class="chat-card__tag">${escapeHtml(chat.chat_id)}</div>
      <div class="transcript">
        <div class="transcript__head">
          <h2>${escapeHtml(chat.cliente_nombre)}</h2>
          ${esperaChip}
        </div>
        <div class="transcript__cuerpo">
          <div class="mensajes">${mensajesHtml}</div>
        </div>
        ${toggleSpamBtn}
      </div>
      <div class="analysis">
        ${renderAnalysisBody(analisis)}
      </div>
    `;

    if (esSpam) {
      card.querySelector('.btn-toggle-spam').addEventListener('click', () => {
        card.classList.toggle('is-expanded');
        card.querySelector('.btn-toggle-spam').textContent =
          card.classList.contains('is-expanded') ? 'Ocultar análisis' : 'Ver análisis';
      });
    }

    return card;
  }

  function renderAnalysisBody(analisis) {
    if (analisis.error) {
      return `
        <div class="analysis__error">
          <strong>⚠ No se pudo analizar este chat</strong>
          ${escapeHtml(analisis.error)}
        </div>`;
    }

    const catClase = CATEGORIA_CLASE[analisis.categoria] || 'cat-otro';
    const sentClase = SENTIMIENTO_CLASE[analisis.sentimiento] || 'sent-neutral';

    return `
      <div class="analysis__badges">
        <span class="badge" style="background:var(--${catClase})">${CATEGORIA_LABEL[analisis.categoria] || analisis.categoria}</span>
        <span class="badge" style="background:var(--${sentClase})">${analisis.sentimiento}</span>
        <span class="analysis__prioridad"><i></i>${analisis.prioridad}/5</span>
      </div>
      <p class="analysis__label">Resumen</p>
      <p class="analysis__resumen">${escapeHtml(analisis.resumen)}</p>
      <p class="analysis__label">Respuesta sugerida</p>
      <div class="analysis__respuesta">${escapeHtml(analisis.respuesta_sugerida)}</div>
    `;
  }

  function escapeHtml(texto) {
    const div = document.createElement('div');
    div.textContent = texto ?? '';
    return div.innerHTML;
  }

  el.buscador.addEventListener('input', aplicarFiltros);
  el.filtroCategoria.addEventListener('change', aplicarFiltros);

  el.btnRefresh.addEventListener('click', async () => {
    el.btnRefresh.disabled = true;
    el.btnRefresh.textContent = 'Reanalizando…';
    await cargarChats(true);
    el.btnRefresh.disabled = false;
    el.btnRefresh.textContent = '↻ Reanalizar todo';
  });

  cargarChats(false);
})();
