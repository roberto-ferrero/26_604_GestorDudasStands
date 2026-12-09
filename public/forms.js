'use strict';
let submitModal;
function modal(title, fields, onSave, submit = 'Guardar') {
  dialog.innerHTML =
    '<header><h2 id="modal-title">' +
    esc(title) +
    '</h2>' +
    btn('Cerrar', 'dismiss', 'iconbtn') +
    '</header><form id="modalform"><div class="formgrid">' +
    fields +
    '</div><p class="formerror" role="alert"></p><div class="formactions">' +
    btn('Cancelar', 'dismiss') +
    '<button class="primary">' +
    esc(submit) +
    '</button></div></form>';
  dialog.setAttribute('aria-labelledby', 'modal-title');
  submitModal = onSave;
  dialog.showModal();
}
const line = (label, name, value = '', extra = '', cls = 'full') =>
  '<label class="' +
  cls +
  '">' +
  label +
  '<input name="' +
  name +
  '" value="' +
  esc(value) +
  '" ' +
  extra +
  '></label>';
const area = (label, name, value = '', extra = '') =>
  '<label class="full">' +
  label +
  '<textarea name="' +
  name +
  '" ' +
  extra +
  '>' +
  esc(value) +
  '</textarea></label>';
const choose = (label, name, opts, value) =>
  '<label class="full">' +
  label +
  '<select name="' +
  name +
  '" aria-label="' +
  esc(label) +
  '">' +
  options(opts, value) +
  '</select></label>';
const filesInput = (glb, required = false) =>
  '<label class="full">' +
  (glb ? 'Archivo GLB' : 'Imágenes PNG o JPEG') +
  '<input name="files" type="file" ' +
  (glb ? 'accept=".glb"' : 'accept="image/jpeg,image/png" multiple') +
  (required ? ' required' : '') +
  '></label>';
const formValue = (fd, k) => String(fd.get(k) ?? '').trim();
function formFiles(form) {
  return Array.from(form.elements.files?.files || []);
}
async function attach(path, files, note = '') {
  let n = 0;
  for (const f of files) {
    const body = new FormData();
    body.set('file', f);
    body.set('note', note);
    try {
      await request(path, 'POST', body);
      n++;
    } catch (e) {
      throw Error(
        'Se han adjuntado ' + n + ' de ' + files.length + ' archivos. ' + f.name + ' · ' + e.message,
      );
    }
  }
}
async function saved(record, section, path, files, note = '') {
  dialog.close();
  let message = 'Cambios guardados.';
  try {
    if (files.length) await attach(path, files, note);
  } catch (e) {
    message = 'La ficha está guardada. ' + e.message;
  }
  await refresh();
  location.hash = section + '/' + record.id;
  render();
  notify(message);
}
function doubtForm(d, resolve = false) {
  const assets = data.assets.filter((a) => a.active || d?.asset_ids.includes(Number(a.id)));
  const checks = assets
    .map(
      (a) =>
        '<label class="check"><input type="checkbox" name="assets" value="' +
        a.id +
        '" ' +
        (d?.asset_ids.includes(Number(a.id)) ? 'checked' : '') +
        '>' +
        esc(a.name) +
        (a.active ? '' : ' (de baja)') +
        '</label>',
    )
    .join('');
  const editor =
    (d ? '' : line('Identificador', 'code', data.next_code, 'required maxlength="28"')) +
    line('Título', 'title', d?.title, 'required maxlength="240"') +
    area('Descripción', 'description', d?.description, 'required maxlength="60000"') +
    line(
      'Etiquetas separadas por comas',
      'tags',
      d?.tags.join(', ') || '',
      'placeholder="baldas, puertas, colocación"',
    ) +
    '<fieldset class="fieldgroup full"><legend>Assets vinculados</legend><div class="checks">' +
    (checks || '<p class="meta">El catálogo de assets está vacío.</p>') +
    '</div></fieldset>';
  const resolution =
    choose('Estado', 'status', Object.entries(states), d?.status || 'open') +
    area('Resolución', 'resolution', d?.resolution, 'maxlength="60000"');
  modal(
    resolve ? 'Actualizar resolución' : d ? 'Editar duda' : 'Nueva duda',
    (resolve ? '' : editor) + resolution + (!d ? filesInput(false) : ''),
    async (form, fd) => {
      const body = { status: formValue(fd, 'status'), resolution: formValue(fd, 'resolution') };
      if (!resolve) {
        Object.assign(body, {
          title: formValue(fd, 'title'),
          description: formValue(fd, 'description'),
          tags: formValue(fd, 'tags')
            .split(',')
            .map((t) => t.trim())
            .filter(Boolean),
          asset_ids: fd.getAll('assets').map(Number),
        });
        if (!d && formValue(fd, 'code') !== data.next_code) body.code = formValue(fd, 'code');
      }
      if (d) body.revision = d.revision;
      const rec = await request(d ? 'doubts/' + d.id : 'doubts', d ? 'PATCH' : 'POST', body);
      await saved(rec, 'doubts', 'doubts/' + rec.id + '/images', formFiles(form));
    },
  );
}
function assetForm(a) {
  modal(
    a ? 'Editar asset' : 'Nuevo asset',
    line('Nombre', 'name', a?.name, 'required maxlength="180"') +
      choose(
        'Base de proyecto',
        'base_id',
        data.bases.map((b) => [b.id, b.name]),
        a?.base_id,
      ) +
      line('Precio (€)', 'price', a?.price, 'type="number" step=".01" min="0" max="9999999999.99"', '') +
      line('Colocación', 'placement', a?.placement, 'maxlength="120" placeholder="Pared, suelo…"', '') +
      area('Compatibilidades', 'compatibility', a?.compatibility, 'maxlength="16000"') +
      (!a ? filesInput(true) + area('Comentario de la versión GLB', 'note', '', 'maxlength="12000"') : ''),
    async (form, fd) => {
      const body = Object.fromEntries(
        ['name', 'price', 'base_id', 'placement', 'compatibility'].map((k) => [k, formValue(fd, k)]),
      );
      if (a) body.revision = a.revision;
      const rec = await request(a ? 'assets/' + a.id : 'assets', a ? 'PATCH' : 'POST', body);
      await saved(rec, 'assets', 'assets/' + rec.id + '/versions', formFiles(form), formValue(fd, 'note'));
    },
  );
}
async function action(key) {
  const { id } = where(),
    d = data && fid(data.doubts, id),
    a = data && fid(data.assets, id);
  if (key === 'dismiss') {
    dialog.close();
    return;
  }
  if (key === 'logout') {
    await request('session', 'DELETE');
    actor = '';
    csrf = '';
    data = null;
    login();
    return;
  }
  if (key === 'retry') {
    await refresh();
    return;
  }
  if (key === 'newDoubt' || key === 'editDoubt' || key === 'resolve') {
    doubtForm(key === 'newDoubt' ? null : d, key === 'resolve');
    return;
  }
  if (key === 'newAsset' || key === 'editAsset') {
    assetForm(key === 'newAsset' ? null : a);
    return;
  }
  if (key === 'newBase') {
    modal(
      'Añadir base de proyecto',
      line('Nombre de la base', 'name', '', 'required maxlength="150"'),
      async (_, fd) => {
        await request('bases', 'POST', { name: formValue(fd, 'name') });
        dialog.close();
        await refresh();
        notify('Base añadida.');
      },
    );
    return;
  }
  if (key === 'toggleAsset') {
    modal(
      a.active ? 'Dar de baja el asset' : 'Reactivar el asset',
      '<p class="full">' +
        (a.active
          ? 'La baja conserva las versiones GLB y los vínculos históricos.'
          : 'El asset volverá a estar disponible al vincular dudas.') +
        '</p>',
      async () => {
        await request('assets/' + a.id, 'PATCH', { revision: a.revision, active: !a.active });
        dialog.close();
        await refresh();
        notify('Estado del asset actualizado.');
      },
      a.active ? 'Dar de baja' : 'Reactivar',
    );
    return;
  }
  if (key === 'images' || key === 'glb') {
    const glb = key === 'glb',
      path = glb ? 'assets/' + id + '/versions' : 'doubts/' + id + '/images';
    modal(
      glb ? 'Subir versión GLB' : 'Añadir imágenes',
      filesInput(glb, true) + (glb ? area('Comentario de la versión', 'note', '', 'maxlength="12000"') : ''),
      async (form, fd) => {
        let message = 'Archivos guardados.';
        try {
          await attach(path, formFiles(form), formValue(fd, 'note'));
        } catch (e) {
          message = e.message;
        }
        dialog.close();
        await refresh();
        notify(message);
      },
      'Subir',
    );
    return;
  }
}
document.addEventListener('click', async (e) => {
  const el = e.target.closest('[data-action]');
  if (!el) return;
  try {
    await action(el.dataset.action);
  } catch (err) {
    notify(err.message);
  }
});
document.addEventListener('input', (e) => {
  if (e.target.dataset.filter) {
    filters[where().section][e.target.dataset.filter] = e.target.value;
    updateList();
  }
});
document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (!['login', 'comment', 'modalform'].includes(form.id)) return;
  e.preventDefault();
  if (form.dataset.busy) return;
  form.dataset.busy = '1';
  const fd = new FormData(form),
    submit = e.submitter;
  if (submit) submit.disabled = true;
  const err = form.querySelector('.formerror');
  err.textContent = '';
  try {
    if (form.id === 'login') {
      const session = await request('session', 'POST', { code: formValue(fd, 'code') });
      actor = session.actor;
      csrf = session.csrf;
      await refresh();
    } else if (form.id === 'comment') {
      await request('doubts/' + where().id + '/comments', 'POST', { body: formValue(fd, 'body') });
      await refresh();
      notify('Comentario añadido.');
    } else await submitModal(form, fd);
  } catch (error) {
    if (form.isConnected) err.textContent = error.message;
    else notify(error.message);
  } finally {
    delete form.dataset.busy;
    if (submit) submit.disabled = false;
  }
});
window.addEventListener('hashchange', () => {
  if (dialog.open) dialog.close();
  render();
  window.scrollTo(0, 0);
});
(async () => {
  try {
    const session = await request('session');
    actor = session.actor;
    csrf = session.csrf;
    await refresh();
  } catch (error) {
    if (!actor) {
      login();
    } else {
      root.innerHTML =
        '<div class="content">' +
        panel(
          'Gestor de dudas',
          '<p>' + esc(error.message) + '</p><div>' + btn('Reintentar', 'retry') + '</div>',
        ) +
        '</div>';
    }
  }
})();
