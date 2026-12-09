'use strict';
const root = document.querySelector('#root');
const dialog = document.querySelector('#dialog');
const states = { open: 'Sin resolver', partial: 'Resuelta parcialmente', resolved: 'Resuelta totalmente' };
const sections = { doubts: 'Dudas', assets: 'Assets', rules: 'Reglas' };
let actor = '',
  csrf = '',
  data,
  timer;
const filters = { doubts: { q: '', state: '', tag: '' }, assets: { q: '', state: '' }, rules: { q: '' } };
const esc = (v) =>
  String(v ?? '').replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c],
  );
const fold = (v) => String(v).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
const date = (v) =>
  new Intl.DateTimeFormat('es-ES', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'Europe/Madrid',
  }).format(new Date(v));
const money = (v) =>
  v == null
    ? 'Precio sin indicar'
    : new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(v);
const btn = (label, action, style = 'btn') =>
  '<button type="button" class="' + style + '" data-action="' + action + '">' + esc(label) + '</button>';
const logo = '<span class="logo" aria-hidden="true"><i></i></span>';
const brand =
  '<div class="brand">' + logo + '<span>Several<small>Configurador de stands</small></span></div>';
const statusBadge = (d) => '<span class="state ' + esc(d.status) + '">' + esc(states[d.status]) + '</span>';
const tagList = (tags) =>
  '<div class="tags">' + tags.map((t) => '<span class="tag">' + esc(t) + '</span>').join('') + '</div>';
const fid = (a, id) => a.find((v) => Number(v.id) === Number(id));
const url = (r) => 'api.php?r=' + encodeURIComponent(r);
const fileUrl = (f) => url('files/' + Number(f.id));
const options = (entries, value) =>
  entries
    .map(
      ([key, label]) =>
        '<option value="' +
        esc(key) +
        '"' +
        (String(key) === String(value) ? ' selected' : '') +
        '>' +
        esc(label) +
        '</option>',
    )
    .join('');
const where = () => {
  const [key, id] = location.hash.slice(1).split('/');
  return { section: Object.hasOwn(sections, key) ? key : 'doubts', id: Number(id) || 0 };
};
function notify(message) {
  const n = document.querySelector('#notice');
  n.textContent = message;
  n.hidden = false;
  clearTimeout(timer);
  timer = setTimeout(() => {
    n.hidden = true;
  }, 6500);
}
async function request(path, method = 'GET', body) {
  const headers = {};
  let payload = body;
  if (csrf) headers['X-CSRF-Token'] = csrf;
  if (body && !(body instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }
  const res = await fetch(url(path), { method, headers, body: payload, cache: 'no-store' });
  let value;
  try {
    value = await res.json();
  } catch {
    throw Error(
      'El servidor no pudo completar la petición. Comprueba el tamaño del archivo o vuelve a intentarlo.',
    );
  }
  if (!res.ok) {
    if (res.status === 401 && actor) {
      actor = '';
      csrf = '';
      data = null;
      if (dialog.open) dialog.close();
      login();
    }
    throw Error(value.error || 'Error al guardar.');
  }
  return value;
}
function login() {
  root.removeAttribute('aria-busy');
  root.innerHTML =
    '<div class="login"><div class="drawing">' +
    brand +
    '<canvas width="840" height="630" aria-hidden="true"></canvas><div class="edition">Documentación técnica de stands</div></div><div class="loginbox"><form id="login"><div class="intro"><h1>Gestor de dudas</h1></div><label>Código de acceso<input name="code" type="password" autocomplete="current-password" maxlength="200" required></label><p class="formerror" role="alert"></p><button class="primary">Entrar</button></form></div></div>';
  drawStand();
}
function drawStand() {
  const ctx = document.querySelector('canvas').getContext('2d');
  const project = ([x, y, z]) => [411 + 62 * x - 61 * y, 360 + 27 * x + 28 * y - 73 * z];
  function surface(points, fill, stroke, width = 2) {
    ctx.beginPath();
    points.map(project).forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y)));
    if (fill) {
      ctx.closePath();
      ctx.fillStyle = fill;
      ctx.fill();
    }
    ctx.lineWidth = width;
    ctx.strokeStyle = stroke;
    ctx.stroke();
  }
  const edge = '#a8d1c4',
    light = '#568780';
  for (let i = -1; i <= 5; i++) {
    surface(
      [
        [i, -1, 0],
        [i, 5, 0],
      ],
      null,
      light,
      1,
    );
    surface(
      [
        [-1, i, 0],
        [5, i, 0],
      ],
      null,
      light,
      1,
    );
  }
  surface(
    [
      [0, 0, 0],
      [4, 0, 0],
      [4, 3, 0],
      [0, 3, 0],
    ],
    '#27474a',
    edge,
  );
  for (let i = 0; i < 4; i++)
    surface(
      [
        [i, 0, 0],
        [i + 1, 0, 0],
        [i + 1, 0, 3.8],
        [i, 0, 3.8],
      ],
      i % 2 ? '#2b5456' : '#345d5d',
      edge,
    );
  for (let i = 0; i < 3; i++)
    surface(
      [
        [0, i, 0],
        [0, i + 1, 0],
        [0, i + 1, 3.8],
        [0, i, 3.8],
      ],
      i % 2 ? '#25484c' : '#2c5054',
      edge,
    );
  surface(
    [
      [0, 3, 3.8],
      [4, 3, 3.8],
      [4, 0, 3.8],
    ],
    null,
    edge,
    4,
  );
  surface(
    [
      [4, 3, 0],
      [4, 3, 3.8],
    ],
    null,
    edge,
    4,
  );
  for (const z of [1.35, 1.95])
    surface(
      [
        [0.2, 0, z],
        [1.8, 0, z],
        [1.8, 0.47, z],
        [0.2, 0.47, z],
      ],
      '#96cdbb',
      edge,
    );
  surface(
    [
      [2.4, 0.035, 1.7],
      [3.6, 0.035, 1.7],
      [3.6, 0.035, 2.65],
      [2.4, 0.035, 2.65],
    ],
    '#102c31',
    edge,
  );
}
async function refresh() {
  data = await request('catalog');
  render();
}
function render() {
  root.removeAttribute('aria-busy');
  if (!actor || !data) return;
  const { section, id } = where();
  const nav = Object.entries(sections)
    .map(
      ([k, v], i) =>
        '<a class="navlink ' +
        (k === section ? 'active' : '') +
        '" ' +
        (k === section ? 'aria-current="page"' : '') +
        ' href="#' +
        k +
        '"><span class="navicon" aria-hidden="true">' +
        ['▤', '◇', '≡'][i] +
        '</span>' +
        v +
        '</a>',
    )
    .join('');
  root.innerHTML =
    '<header class="top">' +
    brand +
    '<div class="identity"><span class="avatar">' +
    esc(actor[0]) +
    '</span><span>' +
    esc(actor) +
    '</span>' +
    btn('Salir', 'logout', 'iconbtn') +
    '</div></header><div class="layout"><aside class="rail"><nav aria-label="Secciones">' +
    nav +
    '</nav></aside><div class="content" id="content"></div></div>';
  const content = document.querySelector('#content');
  if (id && section === 'doubts' && fid(data.doubts, id))
    content.innerHTML = doubtDetail(fid(data.doubts, id));
  else if (id && section === 'assets' && fid(data.assets, id))
    content.innerHTML = assetDetail(fid(data.assets, id));
  else {
    content.innerHTML = listView(section);
    updateList();
  }
  document.title = sections[section] + ' · Gestor de dudas';
}
const exportsMenu = () =>
  '<details><summary class="btn">Exportar ▾</summary><div class="menu"><a href="' +
  url('export/pdf') +
  '" download>Recopilatorio PDF</a><a href="' +
  url('export/json') +
  '" download>Datos JSON</a></div></details>';
function listView(section) {
  const f = filters[section],
    buttons =
      section === 'doubts'
        ? exportsMenu() + btn('+ Nueva duda', 'newDoubt', 'primary')
        : section === 'assets'
          ? btn('Añadir base', 'newBase') + btn('+ Nuevo asset', 'newAsset', 'primary')
          : '';
  let extra = '';
  if (section === 'doubts') {
    const tags = [...new Set(data.doubts.flatMap((d) => d.tags))].sort((a, b) => a.localeCompare(b, 'es'));
    extra =
      '<select aria-label="Estado" data-filter="state">' +
      options([['', 'Todos los estados'], ...Object.entries(states)], f.state) +
      '</select><select aria-label="Etiqueta" data-filter="tag">' +
      options([['', 'Todas las etiquetas'], ...tags.map((t) => [t, t])], f.tag) +
      '</select>';
  }
  if (section === 'assets')
    extra =
      '<select aria-label="Disponibilidad" data-filter="state">' +
      options(
        [
          ['', 'Todos los assets'],
          ['active', 'Activos'],
          ['inactive', 'De baja'],
        ],
        f.state,
      ) +
      '</select>';
  return (
    '<div class="heading"><div><h1>' +
    sections[section] +
    '</h1><p class="meta">' +
    {
      doubts: 'Consultas técnicas del configurador',
      assets: 'Componentes y versiones GLB',
      rules: 'Criterios vigentes de las dudas resueltas',
    }[section] +
    '</p></div><div class="tools">' +
    buttons +
    '</div></div><div class="toolbar"><input type="search" data-filter="q" aria-label="Buscar" placeholder="Buscar ' +
    sections[section].toLowerCase() +
    '…" value="' +
    esc(f.q) +
    '">' +
    extra +
    '</div><div class="list" id="list"></div>'
  );
}
function updateList() {
  const { section } = where(),
    f = filters[section];
  const records = data[section].filter((v) => {
    const words =
      section === 'doubts'
        ? [v.code, v.title, v.description, v.resolution, ...v.tags]
        : section === 'assets'
          ? [v.name, v.base, v.placement, v.compatibility]
          : [v.code, v.title, v.text];
    return (
      fold(words.join(' ')).includes(fold(f.q)) &&
      (!f.tag || v.tags.includes(f.tag)) &&
      (!f.state ||
        (section === 'doubts' ? v.status === f.state : (v.active ? 'active' : 'inactive') === f.state))
    );
  });
  let html = '';
  for (const v of records) {
    if (section === 'doubts') {
      const thumb = v.images[0]
        ? '<img class="thumb" alt="" loading="lazy" src="' + fileUrl(v.images[0]) + '">'
        : '<span class="thumb placeholder" aria-hidden="true">▤</span>';
      html +=
        '<a class="card" href="#doubts/' +
        v.id +
        '">' +
        thumb +
        '<div><span class="code">' +
        esc(v.code) +
        '</span><h3>' +
        esc(v.title) +
        '</h3>' +
        tagList(v.tags) +
        '</div>' +
        statusBadge(v) +
        '</a>';
    } else if (section === 'assets') {
      html +=
        '<a class="card assetcard" href="#assets/' +
        v.id +
        '"><div><span class="code">' +
        esc(v.base) +
        '</span><h3>' +
        esc(v.name) +
        '</h3><span class="meta">' +
        esc(v.placement || 'Colocación sin indicar') +
        ' · ' +
        esc(money(v.price)) +
        ' · ' +
        v.versions.length +
        ' versiones GLB</span></div><span class="tag">' +
        (v.active ? 'Activo' : 'De baja') +
        '</span></a>';
    } else
      html +=
        '<a class="card rule" href="#doubts/' +
        v.doubt_id +
        '"><div><span class="code">' +
        esc(v.code) +
        ' · ' +
        esc(v.doubt_code) +
        '</span><h3>' +
        esc(v.title) +
        '</h3><p class="pre">' +
        esc(v.text) +
        '</p></div></a>';
  }
  document.querySelector('#list').innerHTML =
    html ||
    '<div class="empty">' +
      (data[section].length
        ? 'No hay resultados con estos filtros.'
        : section === 'rules'
          ? 'Las reglas aparecerán cuando una duda quede resuelta totalmente.'
          : section === 'assets'
            ? 'Aún no hay assets registrados.'
            : 'Aún no hay dudas registradas.') +
      '</div>';
}
function panel(title, body) {
  return '<section class="panel"><h2>' + esc(title) + '</h2>' + body + '</section>';
}
function doubtDetail(d) {
  const images = d.images
    .map(
      (v) =>
        '<a href="' +
        fileUrl(v) +
        '" target="_blank" rel="noopener"><img src="' +
        fileUrl(v) +
        '" alt="' +
        esc(v.filename) +
        '">' +
        esc(v.filename) +
        '</a>',
    )
    .join('');
  const comments = d.comments
    .map(
      (v) =>
        '<div class="comment"><p class="meta"><strong>' +
        esc(v.author) +
        '</strong> · ' +
        date(v.created_at) +
        '</p><p class="pre">' +
        esc(v.body) +
        '</p></div>',
    )
    .join('');
  const linked = d.asset_ids
    .map((id) => fid(data.assets, id))
    .filter(Boolean)
    .map(
      (a) =>
        '<a class="assetlink" href="#assets/' +
        a.id +
        '">' +
        esc(a.name) +
        (a.active ? '' : ' (de baja)') +
        '</a>',
    )
    .join('');
  return (
    '<a class="back" href="#doubts">Volver a dudas</a><div class="heading"><div><div class="row"><span class="code">' +
    esc(d.code) +
    '</span>' +
    statusBadge(d) +
    '</div><h1 class="detail-title">' +
    esc(d.title) +
    '</h1><p class="meta record-meta">Alta por ' +
    esc(d.created_by) +
    ' · ' +
    date(d.created_at) +
    ' · Edición por ' +
    esc(d.updated_by) +
    ' · ' +
    date(d.updated_at) +
    '</p></div>' +
    btn('Editar duda', 'editDoubt') +
    '</div><div class="grid"><div class="stack">' +
    panel('Consulta', '<p class="pre">' + esc(d.description) + '</p>' + tagList(d.tags)) +
    panel(
      'Imágenes',
      (images ? '<div class="gallery">' + images + '</div>' : '<p class="muted">Sin imágenes.</p>') +
        '<div>' +
        btn('Añadir imágenes', 'images') +
        '</div>',
    ) +
    panel(
      'Comentarios',
      (comments || '<p class="muted">Sin comentarios.</p>') +
        '<form id="comment" class="stack"><label>Nuevo comentario<textarea name="body" required maxlength="12000"></textarea></label><p class="formerror" role="alert"></p><div><button class="primary">Añadir comentario</button></div></form>',
    ) +
    '</div><div class="stack">' +
    panel(
      'Resolución',
      (d.status === 'resolved'
        ? '<a class="code" href="#rules">REGLA_' + esc(d.code.slice(5)) + '</a>'
        : '') +
        '<p class="pre">' +
        esc(d.resolution || 'Pendiente de resolución.') +
        '</p><div>' +
        btn('Actualizar resolución', 'resolve') +
        '</div>',
    ) +
    panel(
      'Assets vinculados',
      (linked || '<p class="muted">Sin assets vinculados.</p>') +
        '<div>' +
        btn('Gestionar vínculos', 'editDoubt') +
        '</div>',
    ) +
    '</div></div>'
  );
}
function assetDetail(a) {
  const versions = [...a.versions]
    .reverse()
    .map(
      (v) =>
        '<div class="version"><div class="row"><strong class="code">GLB v' +
        v.version +
        '</strong><a href="' +
        fileUrl(v) +
        '" download>' +
        esc(v.filename) +
        '</a></div><p class="meta">' +
        esc(v.author) +
        ' · ' +
        date(v.created_at) +
        ' · ' +
        (v.bytes / 1024 / 1024).toFixed(2) +
        ' MB</p><p class="pre">' +
        esc(v.note || 'Sin comentario de versión.') +
        '</p></div>',
    )
    .join('');
  const links = data.doubts
    .filter((d) => d.asset_ids.includes(Number(a.id)))
    .map((d) => '<a href="#doubts/' + d.id + '">' + esc(d.code) + ' · ' + esc(d.title) + '</a>')
    .join('');
  return (
    '<a class="back" href="#assets">Volver a assets</a><div class="heading"><div><span class="code">' +
    esc(a.base) +
    '</span><h1 class="detail-title">' +
    esc(a.name) +
    '</h1></div><div class="tools">' +
    btn(a.active ? 'Dar de baja' : 'Reactivar', 'toggleAsset') +
    btn('Editar asset', 'editAsset', 'primary') +
    '</div></div><div class="grid"><div class="stack">' +
    panel(
      'Ficha del asset',
      '<p><b>Precio</b> · ' +
        esc(money(a.price)) +
        '</p><p><b>Colocación</b> · ' +
        esc(a.placement || 'Sin indicar') +
        '</p><p><b>Estado</b> · ' +
        (a.active ? 'Activo' : 'De baja') +
        '</p><div><b>Compatibilidades</b><p class="pre">' +
        esc(a.compatibility || 'Sin indicar') +
        '</p></div>',
    ) +
    panel(
      'Versiones GLB',
      (versions || '<p class="muted">Sin versiones.</p>') +
        (a.active ? '<div>' + btn('Subir versión GLB', 'glb') + '</div>' : ''),
    ) +
    '</div>' +
    panel('Dudas vinculadas', links || '<p class="muted">Sin dudas vinculadas.</p>') +
    '</div>'
  );
}
